<?php

declare(strict_types=1);

namespace Drupal\site_seed;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Psr\Log\LoggerInterface;

/**
 * What the seed last wanted for every field, so it never undoes an edit.
 *
 * Used by seed files with `site_seed: { keep_edits: true }`. A value on the
 * site that is not the one the seed last wanted was put there by somebody, and
 * stays. A value nobody touched follows the seed when the seed changes.
 *
 * The first run on a site that already has content cannot tell the two apart,
 * so it keeps everything it finds and only takes note.
 *
 * Rows of the key-value collection:
 * - `file:<name>`: when that seed file first completed a run;
 * - `key:<hash>`: the uuid of the entity a seed row stands for, so one that was
 *   renamed is still found, and one that was deleted is not made again;
 * - `entity:<type>:<uuid>`: field => hash of the value the seed last wanted,
 *   and `*` when the seed itself created the entity.
 */
final class SeedLedger {

  private const COLLECTION = 'site_seed.ledger';

  /**
   * Values kept because somebody changed them on the site.
   */
  public int $kept = 0;

  /**
   * Seed rows skipped because the site deleted what they stand for.
   */
  public int $deleted = 0;

  /**
   * The collection.
   */
  private readonly KeyValueStoreInterface $store;

  /**
   * The rows as the run found them.
   *
   * @var array<string, mixed>
   */
  private readonly array $start;

  /**
   * The rows as they stand now.
   *
   * @var array<string, mixed>
   */
  private array $rows;

  /**
   * Entities created in this run, by ledger row.
   *
   * @var array<string, true>
   */
  private array $created = [];

  public function __construct(
    KeyValueFactoryInterface $keyValue,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
    private readonly string $file,
  ) {
    $this->store = $keyValue->get(self::COLLECTION);
    $this->start = $this->rows = $this->store->getAll();
  }

  /**
   * Whether the seed may write a field, taking note of what it wants.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string $field
   *   The field's name.
   * @param mixed $have
   *   The value on the site, as scalars or an array of them.
   * @param mixed $want
   *   The seed's value, in the same form.
   */
  public function allows(ContentEntityInterface $entity, string $field, mixed $have, mixed $want): bool {
    $row = self::row($entity);
    $last = $this->rows[$row][$field] ?? NULL;
    $wanted = self::hash($want);
    $this->rows[$row][$field] = $wanted;
    $found = self::hash($have);
    if ($found === $wanted) {
      return FALSE;
    }
    if ($entity->isNew() || isset($this->created[$row])) {
      return TRUE;
    }
    if ($last !== NULL) {
      if ($found === $last) {
        return TRUE;
      }
      if ($wanted !== $last) {
        $this->logger->warning('Seed: @type @id keeps the @field given on the site; the seed has a new value for it.', [
          '@type' => $entity->getEntityTypeId(),
          '@id' => $entity->id(),
          '@field' => $field,
        ]);
      }
    }
    elseif (in_array($have, [NULL, '', 0, []], TRUE)
      && (isset($this->start[$row]['*']) || isset($this->start['file:' . $this->file]))) {
      // A field the seed did not cover before, still empty.
      return TRUE;
    }
    $this->kept++;
    return FALSE;
  }

  /**
   * The entity a seed row stands for.
   *
   * @param string $type
   *   The entity type.
   * @param string[] $keys
   *   The row's key in the seed, then the keys it used to have.
   * @param \Drupal\Core\Entity\ContentEntityInterface|null $found
   *   The entity that carries the key on the site, if any.
   * @param \Drupal\Core\Entity\ContentEntityInterface|null $parent
   *   What the entity is a part of (a variation's product). A part missing
   *   from a parent the ledger meets for the first time counts as deleted.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|false|null
   *   The entity; FALSE when the site deleted it; NULL when it is new to the
   *   site.
   */
  public function find(string $type, array $keys, ?ContentEntityInterface $found, ?ContentEntityInterface $parent = NULL): ContentEntityInterface|false|null {
    $key = self::key($type, $keys[0]);
    if ($found) {
      $this->rows[$key] = $found->uuid();
      return $found;
    }
    foreach ($keys as $name) {
      $uuid = $this->rows[self::key($type, $name)] ?? NULL;
      if ($uuid === NULL) {
        continue;
      }
      $this->rows[$key] = $uuid;
      if ($entity = $this->known($type, $name)) {
        return $entity;
      }
      $this->deleted++;
      return FALSE;
    }
    if ($parent && !$parent->isNew() && !isset($this->start[self::row($parent)]) && !isset($this->created[self::row($parent)])) {
      $this->rows[$key] = '';
      $this->deleted++;
      return FALSE;
    }
    return NULL;
  }

  /**
   * The entity a seed key is known to stand for, whatever its name is now.
   */
  public function known(string $type, string $key): ?ContentEntityInterface {
    $uuid = (string) ($this->rows[self::key($type, $key)] ?? '');
    $hit = $uuid === '' ? [] : $this->entityTypeManager->getStorage($type)->loadByProperties(['uuid' => $uuid]);
    $entity = reset($hit);
    return $entity instanceof ContentEntityInterface ? $entity : NULL;
  }

  /**
   * Takes note of an entity the seed created.
   *
   * @param string $key
   *   The row's key in the seed.
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param array<string, mixed> $values
   *   Field => the value it was made with, in the form allows() compares, for
   *   fields the handler does not ask allows() about in this same run.
   */
  public function created(string $key, ContentEntityInterface $entity, array $values = []): void {
    $row = self::row($entity);
    $this->rows[self::key($entity->getEntityTypeId(), $key)] = $entity->uuid();
    $this->rows[$row] = ['*' => TRUE] + array_map(self::hash(...), $values);
    $this->created[$row] = TRUE;
  }

  /**
   * Stores the ledger.
   *
   * @param bool $completed
   *   Whether the run ended well. After a failed one only what was created is
   *   stored: a value noted as written may never have been saved.
   */
  public function commit(bool $completed): void {
    $rows = $this->rows;
    if ($completed) {
      $rows += ['file:' . $this->file => time()];
    }
    else {
      $rows = $this->start;
      foreach (array_keys($this->created) as $row) {
        $rows[$row] = ['*' => TRUE];
      }
      foreach ($this->rows as $name => $value) {
        if (is_string($value) && $value !== '' && !isset($rows[$name])) {
          $rows[$name] = $value;
        }
      }
    }
    $changed = array_filter($rows, fn (mixed $value, string $name): bool => ($this->start[$name] ?? NULL) !== $value, ARRAY_FILTER_USE_BOTH);
    if ($changed) {
      $this->store->setMultiple($changed);
    }
  }

  /**
   * The hash of a value.
   */
  private static function hash(mixed $value): string {
    return hash('xxh128', (string) json_encode($value, JSON_THROW_ON_ERROR));
  }

  /**
   * An entity's row.
   */
  private static function row(ContentEntityInterface $entity): string {
    return 'entity:' . $entity->getEntityTypeId() . ':' . $entity->uuid();
  }

  /**
   * A seed key's row, whatever the key's letter case.
   *
   * Hashed: the column is ASCII and short, a key may not be.
   */
  private static function key(string $type, string $key): string {
    return 'key:' . hash('xxh128', $type . ':' . mb_strtolower($key));
  }

}
