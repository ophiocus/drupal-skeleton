<?php

declare(strict_types=1);

namespace Drupal\site_seed;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;

/**
 * One run of the seeder: the seed file, what handlers share, and the tally.
 */
final class SeedContext {

  /**
   * What changed, by kind, in the order the seeders have always printed it.
   *
   * @var array<string, int>
   */
  public array $tally = [
    'stores' => 0,
    'terms' => 0,
    'products' => 0,
    'variations' => 0,
    'menu_links' => 0,
    'updated' => 0,
    'unchanged' => 0,
  ];

  /**
   * Stores by name, filled by the stores handler, read by products.
   *
   * @var array<string, \Drupal\Core\Entity\ContentEntityInterface>|null
   */
  public ?array $stores = NULL;

  /**
   * Terms by vocabulary, then by name.
   *
   * @var array<string, array<string, \Drupal\Core\Entity\ContentEntityInterface>>
   */
  public array $terms = [];

  /**
   * Starts a run.
   *
   * @param string $dir
   *   The directory of the seed file; images/ and the like are relative to it.
   * @param array<string, mixed> $options
   *   The seed file's `site_seed:` section: field names and the like.
   * @param bool $check
   *   Count what would change and write nothing: every handler writes through
   *   save() and writes(), which do nothing in a check.
   * @param \Drupal\site_seed\SeedLedger|null $ledger
   *   What the seed last wanted, when the file keeps the site's edits.
   */
  public function __construct(
    public readonly string $dir,
    public readonly array $options = [],
    public readonly bool $check = FALSE,
    public readonly ?SeedLedger $ledger = NULL,
  ) {}

  /**
   * Whether the seed must write a field.
   *
   * Without a ledger: whenever the site's value is not the seed's. With one
   * (`keep_edits`), not when somebody changed that value on the site.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string $field
   *   The field's name.
   * @param mixed $have
   *   The site's value, as scalars or an array of them; NULL when empty.
   * @param mixed $want
   *   The seed's value, in the same form and types.
   */
  public function changes(ContentEntityInterface $entity, string $field, mixed $have, mixed $want): bool {
    return $this->ledger ? $this->ledger->allows($entity, $field, $have, $want) : $have !== $want;
  }

  /**
   * The entity a row stands for: the one found, or the one the ledger knows.
   *
   * @param string $type
   *   The entity type.
   * @param string|string[] $keys
   *   The row's key in the seed, then any it used to have.
   * @param \Drupal\Core\Entity\ContentEntityInterface|null $found
   *   The entity that carries the key on the site, if any.
   * @param \Drupal\Core\Entity\ContentEntityInterface|null $parent
   *   What the entity is a part of, if anything.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|false|null
   *   The entity; FALSE when the site deleted it, and the row is skipped; NULL
   *   when the handler is to create it.
   */
  public function find(string $type, string|array $keys, ?ContentEntityInterface $found, ?ContentEntityInterface $parent = NULL): ContentEntityInterface|false|null {
    return $this->ledger ? $this->ledger->find($type, (array) $keys, $found, $parent) : $found;
  }

  /**
   * Takes note of an entity a handler created for a row.
   *
   * @param string $key
   *   The row's key in the seed, as given to find().
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param array<string, mixed> $values
   *   Field => the seed's value, in the form given to changes(), for every
   *   field the handler does not pass through changes() in this same run.
   */
  public function created(string $key, ContentEntityInterface $entity, array $values = []): void {
    $this->ledger?->created($key, $entity, $values);
  }

  /**
   * Saves an entity, unless this run is a check.
   */
  public function save(EntityInterface $entity): void {
    if (!$this->check) {
      $entity->save();
    }
  }

  /**
   * Whether this run may write (config, files, strings): FALSE in a check.
   */
  public function writes(): bool {
    return !$this->check;
  }

  /**
   * Counts one change (or several) of a kind.
   */
  public function count(string $kind, int $n = 1): void {
    $this->tally[$kind] = ($this->tally[$kind] ?? 0) + $n;
  }

  /**
   * An option from the seed file's `site_seed:` section, or its default.
   */
  public function option(string $name, mixed $default): mixed {
    return $this->options[$name] ?? $default;
  }

  /**
   * Finds the entity a row describes, by its name or a name it used to have.
   *
   * Stores and terms carry no other stable key in the seed, so a rename would
   * otherwise create a second entity beside the first. A row lists its old
   * names under `formerly:` and the entity is renamed in place; the current
   * name wins when both exist.
   *
   * @param array<string, \Drupal\Core\Entity\ContentEntityInterface> $by_name
   *   The existing entities, keyed by name.
   * @param array<string, mixed> $row
   *   The seed row.
   */
  public static function match(array $by_name, array $row): ?ContentEntityInterface {
    foreach ([$row['name'], ...($row['formerly'] ?? [])] as $name) {
      if (isset($by_name[$name])) {
        return $by_name[$name];
      }
    }
    return NULL;
  }

}
