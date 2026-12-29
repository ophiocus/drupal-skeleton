<?php

declare(strict_types=1);

namespace Drupal\site_seed\Handler;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\site_seed\SeedContext;

/**
 * Section `taxonomy:`, terms by vocabulary matched by name (or a former one).
 *
 * The section is keyed by vocabulary id; each row has `name`, an optional
 * `weight` and an optional `formerly:` list.
 */
final class TaxonomyHandler implements SeedHandlerInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function section(): string {
    return 'taxonomy';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 10;
  }

  /**
   * {@inheritdoc}
   */
  public function applies(): bool {
    return $this->entityTypeManager->hasDefinition('taxonomy_term');
  }

  /**
   * {@inheritdoc}
   */
  public function converge(array $rows, SeedContext $context): void {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    foreach ($rows as $vid => $terms) {
      $by_name = [];
      foreach ($storage->loadByProperties(['vid' => $vid]) as $term) {
        if ($term instanceof ContentEntityInterface) {
          $by_name[(string) $term->label()] = $term;
        }
      }
      foreach ((array) $terms as $row) {
        $weight = (int) ($row['weight'] ?? 0);
        $names = [$row['name'], ...($row['formerly'] ?? [])];
        $keys = array_map(static fn (string $name): string => $vid . ':' . $name, $names);
        $term = $context->find('taxonomy_term', $keys, SeedContext::match($by_name, $row));
        if ($term === FALSE) {
          continue;
        }
        if (!$term) {
          $term = $storage->create(['vid' => $vid, 'name' => $row['name'], 'weight' => $weight]);
          assert($term instanceof ContentEntityInterface);
          $context->save($term);
          $context->created($keys[0], $term, ['name' => (string) $row['name'], 'weight' => $weight]);
          $by_name[$row['name']] = $term;
          $context->count('terms');
          continue;
        }
        $dirty = FALSE;
        if ($context->changes($term, 'name', (string) $term->label(), (string) $row['name'])) {
          unset($by_name[(string) $term->label()]);
          $term->set('name', $row['name']);
          $dirty = TRUE;
        }
        if ($context->changes($term, 'weight', (int) $term->get('weight')->value, $weight)) {
          $term->set('weight', $weight);
          $dirty = TRUE;
        }
        if ($dirty) {
          $context->save($term);
          $context->count('updated');
        }
        // Products name their category as the seed does, whatever its name now.
        $by_name[$row['name']] = $term;
      }
      $context->terms[(string) $vid] = $by_name;
    }
  }

}
