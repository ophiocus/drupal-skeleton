<?php

declare(strict_types=1);

namespace Drupal\site_seed\Handler;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\site_seed\SeedContext;
use Drupal\site_seed\SeedException;

/**
 * Section `stores:`, Commerce stores matched by name (or a former name).
 *
 * The default store is born under the uuid config/sync names in
 * commerce_store.settings, so a fresh build and its config agree and no
 * config import points the default at a store that does not exist.
 *
 * A row's optional `location:` puts the store on the map: the Maper point
 * field that holds its place, and its latitude and longitude. A point already
 * holding the same numbers (at the column's seven decimals) is left alone.
 *
 * @code
 * stores:
 *   - name: 'Example store'
 *     location: {field: field_location, lat: 4.6097100, lon: -74.0817500}
 * @endcode
 */
final class StoreHandler implements SeedHandlerInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function section(): string {
    return 'stores';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 0;
  }

  /**
   * {@inheritdoc}
   */
  public function applies(): bool {
    return $this->entityTypeManager->hasDefinition('commerce_store');
  }

  /**
   * {@inheritdoc}
   */
  public function converge(array $rows, SeedContext $context): void {
    $storage = $this->entityTypeManager->getStorage('commerce_store');
    $by_name = [];
    foreach ($storage->loadMultiple() as $store) {
      if ($store instanceof ContentEntityInterface) {
        $by_name[(string) $store->label()] = $store;
      }
    }

    foreach ($rows as $row) {
      $store = $context->find('commerce_store', [$row['name'], ...($row['formerly'] ?? [])], SeedContext::match($by_name, $row));
      if ($store === FALSE) {
        continue;
      }
      if (!$store) {
        $values = [
          'type' => $row['type'] ?? 'online',
          'uid' => 1,
          'name' => $row['name'],
          'mail' => $row['mail'] ?? '',
          'default_currency' => $row['currency'] ?? 'COP',
          'timezone' => $row['timezone'] ?? 'America/Bogota',
          'address' => $row['address'] ?? ['country_code' => 'CO'],
          'billing_countries' => $row['billing_countries'] ?? ['CO'],
        ];
        $configured = $this->configFactory->get('commerce_store.settings')->get('default_store');
        if (!empty($row['default']) && is_string($configured) && $configured !== ''
          && !$storage->loadByProperties(['uuid' => $configured])) {
          $values['uuid'] = $configured;
        }
        $store = $storage->create($values);
        assert($store instanceof ContentEntityInterface);
        self::locate($store, $row, $context);
        $context->save($store);
        $context->created($row['name'], $store, array_filter([
          'name' => (string) $row['name'],
          'mail' => isset($row['mail']) ? (string) $row['mail'] : NULL,
          'address' => isset($row['address']) ? array_map('strval', $row['address']) : NULL,
        ], static fn (mixed $value): bool => $value !== NULL));
        self::locate($store, $row, $context);
        $by_name[$row['name']] = $store;
        $context->count('stores');
      }
      else {
        $dirty = FALSE;
        if ($context->changes($store, 'name', (string) $store->label(), (string) $row['name'])) {
          unset($by_name[(string) $store->label()]);
          $store->set('name', $row['name']);
          $dirty = TRUE;
        }
        // Products name their store as the seed does, whatever its name now.
        $by_name[$row['name']] = $store;
        if (isset($row['mail']) && $context->changes($store, 'mail', (string) $store->get('mail')->value, (string) $row['mail'])) {
          $store->set('mail', $row['mail']);
          $dirty = TRUE;
        }
        // Only the keys the seed names are compared, so a field the seed
        // leaves out (a postal code, say) is not erased by a re-seed.
        if (isset($row['address'])) {
          $have = $store->get('address')->first()?->toArray() ?? [];
          $want = array_map('strval', $row['address']);
          $current = array_map(static fn (string $key): string => (string) ($have[$key] ?? ''), array_combine(array_keys($want), array_keys($want)));
          if ($context->changes($store, 'address', $current, $want)) {
            $store->set('address', array_merge($have, $row['address']));
            $dirty = TRUE;
          }
        }
        if (self::locate($store, $row, $context)) {
          $dirty = TRUE;
        }
        if ($dirty) {
          $context->save($store);
          $context->count('updated');
        }
      }

      if (!empty($row['default'])) {
        $settings = $this->configFactory->getEditable('commerce_store.settings');
        if ($settings->get('default_store') !== $store->uuid() && $context->writes()) {
          $settings->set('default_store', $store->uuid())->save();
        }
      }
    }
    $context->stores = $by_name;
  }

  /**
   * Puts a row's `location` into the store's Maper point field.
   *
   * @return bool
   *   Whether the point changed.
   *
   * @throws \Drupal\site_seed\SeedException
   *   When the store has no such field.
   */
  private static function locate(ContentEntityInterface $store, array $row, SeedContext $context): bool {
    if (!isset($row['location'])) {
      return FALSE;
    }
    $field = (string) ($row['location']['field'] ?? '');
    if (!$store->hasField($field)) {
      throw new SeedException(sprintf('stores: store "%s" has no field "%s" for its location.', $row['name'], $field));
    }
    $want = ['lat' => (float) $row['location']['lat'], 'lon' => (float) $row['location']['lon']];
    $item = $store->get($field)->first();
    $have = $item && !$item->isEmpty()
      ? self::point((float) $item->get('lat')->getValue(), (float) $item->get('lon')->getValue())
      : NULL;
    if (!$context->changes($store, $field, $have, self::point($want['lat'], $want['lon']))) {
      return FALSE;
    }
    $store->set($field, $want);
    return TRUE;
  }

  /**
   * A point as compared: seven decimals, the column's precision.
   */
  private static function point(float $lat, float $lon): string {
    return sprintf('%.7F,%.7F', $lat, $lon);
  }

}
