<?php

declare(strict_types=1);

namespace Drupal\site_seed\Handler;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\site_seed\SeedContext;
use Drupal\site_seed\SeedException;

/**
 * Section `products:`, Commerce products located through their variations.
 *
 * Titles are editable copy; SKUs are keys, so a product is never matched by
 * its title. Each row may set:
 * - title, type, status, body, stores (names), category (a term name in the
 *   category vocabulary), image ({file, alt} from the seed's images/);
 * - variations: [{sku, price, currency, status, title}].
 *
 * Field names default to the shop format and can be changed in the seed
 * file's `site_seed:` section: category_field (field_categoria),
 * category_vocabulary (categoria), image_field (field_image),
 * image_directory (public://productos/seed), body_format (basic_html).
 */
final class ProductHandler implements SeedHandlerInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function section(): string {
    return 'products';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 20;
  }

  /**
   * {@inheritdoc}
   */
  public function applies(): bool {
    return $this->entityTypeManager->hasDefinition('commerce_product')
      && $this->entityTypeManager->hasDefinition('commerce_product_variation');
  }

  /**
   * {@inheritdoc}
   */
  public function converge(array $rows, SeedContext $context): void {
    $product_storage = $this->entityTypeManager->getStorage('commerce_product');
    $variation_storage = $this->entityTypeManager->getStorage('commerce_product_variation');
    $stores = $context->stores ?? $this->storesByName();
    $category_field = (string) $context->option('category_field', 'field_categoria');
    $category_vocabulary = (string) $context->option('category_vocabulary', 'categoria');
    $image_field = (string) $context->option('image_field', 'field_image');

    foreach ($rows as $row) {
      $type = $row['type'] ?? 'default';
      $product = NULL;
      $variations = [];
      foreach ($row['variations'] ?? [] as $vrow) {
        $hit = $variation_storage->loadByProperties(['sku' => $vrow['sku']]);
        $variation = $hit ? reset($hit) : NULL;
        if ($variation instanceof ContentEntityInterface) {
          $variations[$vrow['sku']] = $variation;
          $owner = $variation->get('product_id')->entity;
          $product ??= $owner instanceof ContentEntityInterface ? $owner : NULL;
        }
      }
      $key = (string) ($row['variations'][0]['sku'] ?? $row['title']);
      $product = $context->find('commerce_product', $key, $product);
      if ($product === FALSE) {
        continue;
      }
      if (!$product) {
        $product = $product_storage->create(['type' => $type, 'title' => $row['title']]);
        assert($product instanceof ContentEntityInterface);
        $context->save($product);
        $context->created($key, $product);
        $context->count('products');
      }

      // Variations.
      $variation_ids = [];
      $new_ids = [];
      foreach ($row['variations'] ?? [] as $vrow) {
        $variation = $context->find('commerce_product_variation', (string) $vrow['sku'], $variations[$vrow['sku']] ?? NULL, $product);
        if ($variation === FALSE) {
          continue;
        }
        if (!$variation) {
          $variation = $variation_storage->create([
            'type' => $vrow['type'] ?? $type,
            'sku' => $vrow['sku'],
            'product_id' => $product->id(),
          ]);
          assert($variation instanceof ContentEntityInterface);
          $context->created((string) $vrow['sku'], $variation);
          $context->count('variations');
        }
        $dirty = $is_new = $variation->isNew();
        $currency = (string) ($vrow['currency'] ?? 'COP');
        $have = $variation->get('price')->first()?->getValue() ?? [];
        if ($context->changes($variation, 'price', $have ? self::price((string) $have['number'], (string) $have['currency_code']) : NULL, self::price((string) $vrow['price'], $currency))) {
          $variation->set('price', ['number' => (string) $vrow['price'], 'currency_code' => $currency]);
          $dirty = TRUE;
        }
        $status = (bool) ($vrow['status'] ?? TRUE);
        if ($context->changes($variation, 'status', (bool) $variation->get('status')->value, $status)) {
          $variation->set('status', $status);
          $dirty = TRUE;
        }
        // A variation saved without a title breaks add-to-cart: the cart
        // message prints its label, and a NULL label is a TypeError, a 500 on
        // every click. Where the variation type generates titles, Commerce
        // owns the title and only an empty one is repaired (saving with the
        // product set regenerates it); elsewhere the row's title, or the
        // product's, is the title.
        $have_title = (string) $variation->get('title')->value;
        $want_title = (string) ($vrow['title'] ?? $row['title']);
        if (trim($have_title) === '' || (!$this->generatesTitle((string) $variation->bundle()) && $context->changes($variation, 'title', $have_title, $want_title))) {
          $variation->set('title', $want_title);
          $dirty = TRUE;
        }
        if ($dirty) {
          $context->save($variation);
          $context->count('updated');
        }
        else {
          $context->count('unchanged');
        }
        $variation_ids[] = (int) $variation->id();
        if ($is_new) {
          $new_ids[] = (int) $variation->id();
        }
      }

      // The product.
      $dirty = FALSE;
      if ($context->changes($product, 'title', (string) $product->label(), (string) $row['title'])) {
        $product->set('title', $row['title']);
        $dirty = TRUE;
      }
      $status = (bool) ($row['status'] ?? TRUE);
      if ($context->changes($product, 'status', (bool) $product->get('status')->value, $status)) {
        $product->set('status', $status);
        $dirty = TRUE;
      }
      if (isset($row['body']) && $product->hasField('body')
        && $context->changes($product, 'body', (string) $product->get('body')->value, (string) $row['body'])) {
        $product->set('body', [
          'value' => $row['body'],
          'format' => (string) $context->option('body_format', 'basic_html'),
        ]);
        $dirty = TRUE;
      }
      if (isset($row['stores'])) {
        $want = [];
        foreach ($row['stores'] as $name) {
          if (isset($stores[$name])) {
            $want[] = (int) $stores[$name]->id();
          }
        }
        $have = array_map(static fn ($item): int => (int) $item['target_id'], $product->get('stores')->getValue());
        sort($want);
        sort($have);
        if ($context->changes($product, 'stores', $have, $want)) {
          $product->set('stores', $want);
          $dirty = TRUE;
        }
      }
      if (!empty($row['category']) && $product->hasField($category_field)) {
        $term = $context->terms[$category_vocabulary][$row['category']] ?? $this->term($category_vocabulary, $row['category']);
        if ($term && $context->changes($product, $category_field, (int) ($product->get($category_field)->target_id ?? 0), (int) $term->id())) {
          $product->set($category_field, (int) $term->id());
          $dirty = TRUE;
        }
      }
      // The photo is seed-owned while the row names one: a file of that name
      // with that alt text is left alone, anything else is replaced.
      if (!empty($row['image']['file']) && $product->hasField($image_field)) {
        $want_alt = (string) ($row['image']['alt'] ?? $row['title']);
        $item = $product->get($image_field)->first();
        $have_file = $item?->get('entity')->getValue()?->getFilename();
        $have_image = $have_file === NULL ? NULL : [(string) $have_file, (string) $item?->get('alt')->getValue()];
        if ($context->changes($product, $image_field, $have_image, [(string) $row['image']['file'], $want_alt])) {
          $file = $this->file($context, $context->dir . '/images/' . $row['image']['file']);
          $product->set($image_field, ['target_id' => $file->id(), 'alt' => $want_alt]);
          $context->count('images');
          $dirty = TRUE;
        }
      }
      $have_variations = array_map(static fn ($item): int => (int) $item['target_id'], $product->get('variations')->getValue());
      if ($context->ledger) {
        // Variations added, removed or put in another order on the site stay
        // so: only the ones this run created join the list.
        $variation_ids = [...$have_variations, ...array_values(array_diff($new_ids, $have_variations))];
      }
      if ($have_variations !== $variation_ids) {
        $product->set('variations', $variation_ids);
        $dirty = TRUE;
      }
      if ($dirty) {
        $context->save($product);
        $context->count('updated');
      }
    }
  }

  /**
   * Whether a variation type generates its variations' titles.
   */
  private function generatesTitle(string $bundle): bool {
    $type = $this->entityTypeManager->getStorage('commerce_product_variation_type')->load($bundle);
    return $type && (bool) $type->get('generateTitle');
  }

  /**
   * A price as compared: six decimals, the column's precision, and currency.
   */
  private static function price(string $number, string $currency): string {
    return ($number === '' ? '' : sprintf('%.6F', (float) $number)) . ' ' . $currency;
  }

  /**
   * Stores by name, when the seed file has no stores section of its own.
   *
   * @return array<string, \Drupal\Core\Entity\ContentEntityInterface>
   *   Keyed by store name.
   */
  private function storesByName(): array {
    $by_name = [];
    if ($this->entityTypeManager->hasDefinition('commerce_store')) {
      foreach ($this->entityTypeManager->getStorage('commerce_store')->loadMultiple() as $store) {
        if ($store instanceof ContentEntityInterface) {
          $by_name[(string) $store->label()] = $store;
        }
      }
    }
    return $by_name;
  }

  /**
   * A term by vocabulary and name, when the seed file did not seed it.
   */
  private function term(string $vid, string $name): ?ContentEntityInterface {
    $hit = $this->entityTypeManager->getStorage('taxonomy_term')->loadByProperties(['vid' => $vid, 'name' => $name]);
    $term = $hit ? reset($hit) : NULL;
    return $term instanceof ContentEntityInterface ? $term : NULL;
  }

  /**
   * The managed file for a seed image, copied into public:// when needed.
   *
   * One file entity per seed image, found by its URI, so re-seeding never
   * piles up copies. A fresh files directory gets the bytes again under the
   * same entity.
   *
   * @throws \Drupal\site_seed\SeedException
   *   When the seed names an image that is not there.
   */
  private function file(SeedContext $context, string $source): ContentEntityInterface {
    if (!is_file($source)) {
      throw new SeedException('seed image missing: ' . basename($source));
    }
    $dir = (string) $context->option('image_directory', 'public://productos/seed');
    $uri = $dir . '/' . basename($source);
    if (!is_file($uri) && $context->writes()) {
      $this->fileSystem->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
      $this->fileSystem->copy($source, $uri, FileExists::Replace);
    }
    $storage = $this->entityTypeManager->getStorage('file');
    $hit = $storage->loadByProperties(['uri' => $uri]);
    $file = $hit ? reset($hit) : NULL;
    if (!$file instanceof ContentEntityInterface) {
      $file = $storage->create(['uri' => $uri, 'uid' => 1, 'status' => 1]);
      assert($file instanceof ContentEntityInterface);
      $context->save($file);
    }
    return $file;
  }

}
