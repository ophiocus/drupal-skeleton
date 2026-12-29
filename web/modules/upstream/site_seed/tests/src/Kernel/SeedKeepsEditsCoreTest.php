<?php

declare(strict_types=1);

namespace Drupal\Tests\site_seed\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Terms, menu links and aliases with keep_edits: what people change stays.
 */
#[Group('site_seed')]
#[RunTestsInSeparateProcesses]
final class SeedKeepsEditsCoreTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'link',
    'path_alias',
    'taxonomy',
    'menu_link_content',
    'site_seed',
  ];

  /**
   * The seed.
   */
  private const SEED = [
    'site_seed' => ['keep_edits' => TRUE],
    'taxonomy' => [
      'categoria' => [
        ['name' => 'Granos', 'weight' => 0],
        ['name' => 'Café', 'weight' => 1],
      ],
    ],
    'menu' => [
      ['menu' => 'main', 'uri' => 'internal:/tienda', 'title' => 'Tienda', 'weight' => 0],
      [
        'menu' => 'main',
        'uri' => 'internal:/tienda/cafe',
        'title' => 'Café',
        'weight' => 1,
        'parent' => 'internal:/tienda',
      ],
    ],
    'aliases' => [['path' => '/user/login', 'alias' => '/entrar']],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'path_alias', 'taxonomy_term', 'menu_link_content'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->container->get('entity_type.manager')->getStorage('taxonomy_vocabulary')
      ->create(['vid' => 'categoria', 'name' => 'Categoría'])->save();
  }

  /**
   * Runs a seed.
   *
   * @param array<string, mixed> $seed
   *   The seed.
   * @param bool $check
   *   Whether to only check.
   *
   * @return array<string, int>
   *   The tally.
   */
  private function seed(array $seed = self::SEED, bool $check = FALSE): array {
    $file = $this->siteDirectory . '/seed.yml';
    file_put_contents($file, Yaml::encode($seed));
    return $this->container->get('site_seed.runner')->run($file, $check)['tally'];
  }

  /**
   * One entity by its label.
   */
  private function one(string $type, string $label): ?ContentEntityInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage($type);
    $storage->resetCache();
    foreach ($storage->loadMultiple() as $entity) {
      if ($entity instanceof ContentEntityInterface && (string) $entity->label() === $label) {
        return $entity;
      }
    }
    return NULL;
  }

  /**
   * Edits stay, run after run, and nothing is made twice.
   */
  public function testEditsStay(): void {
    $this->seed();
    $this->one('taxonomy_term', 'Granos')?->set('name', 'Granos y despensa')->set('weight', 7)->save();
    $this->one('menu_link_content', 'Tienda')?->set('title', 'Comprar')->save();
    $alias = $this->one('path_alias', '/entrar');
    $alias?->set('alias', '/acceso')->save();

    for ($run = 1; $run <= 2; $run++) {
      $tally = $this->seed();
      $this->assertSame(0, $tally['updated'], "run $run");
      $this->assertSame(0, $tally['terms'], "run $run");
      $this->assertSame(4, $tally['kept'], "run $run");
      $this->assertSame('7', (string) $this->one('taxonomy_term', 'Granos y despensa')?->get('weight')->value);
      $this->assertNull($this->one('taxonomy_term', 'Granos'));
      $this->assertNotNull($this->one('menu_link_content', 'Comprar'));
      $this->assertNotNull($this->one('path_alias', '/acceso'));
      $this->assertNull($this->one('path_alias', '/entrar'));
    }
  }

  /**
   * What nobody touched follows the seed; an edited field beside it does not.
   */
  public function testUntouchedFollowsTheSeed(): void {
    $this->seed();
    $this->one('taxonomy_term', 'Granos')?->set('weight', 7)->save();
    $seed = self::SEED;
    $seed['taxonomy']['categoria'][0] = ['name' => 'Granos nuevos', 'formerly' => ['Granos'], 'weight' => 3];
    $this->assertSame(1, $this->seed($seed)['updated']);
    $term = $this->one('taxonomy_term', 'Granos nuevos');
    $this->assertSame('7', (string) $term?->get('weight')->value);

    // The seed's own value entered by hand gives the field back to the seed.
    $term?->set('weight', 3)->save();
    $this->seed($seed);
    $seed['taxonomy']['categoria'][0]['weight'] = 5;
    $this->seed($seed);
    $this->assertSame('5', (string) $this->one('taxonomy_term', 'Granos nuevos')?->get('weight')->value);
  }

  /**
   * A seed changed right after it created everything is not taken for an edit.
   */
  public function testChangeAfterTheFirstRun(): void {
    $this->seed();
    $seed = self::SEED;
    $seed['taxonomy']['categoria'][0]['weight'] = 4;
    $seed['menu'][0]['title'] = 'Comprar';
    $seed['aliases'][0]['alias'] = '/acceso';
    $tally = $this->seed($seed);
    $this->assertSame(3, $tally['updated']);
    $this->assertSame(0, $tally['kept']);
    $this->assertNotNull($this->one('menu_link_content', 'Comprar'));
    $this->assertNotNull($this->one('path_alias', '/acceso'));
  }

  /**
   * What the site deleted is not made again; its children stay usable.
   */
  public function testDeletedStaysDeleted(): void {
    $this->seed();
    $this->one('taxonomy_term', 'Café')?->delete();
    $this->one('path_alias', '/entrar')?->delete();
    $this->one('menu_link_content', 'Tienda')?->delete();
    for ($run = 1; $run <= 2; $run++) {
      $tally = $this->seed();
      $this->assertSame(3, $tally['deleted_on_site'], "run $run");
      $this->assertNull($this->one('taxonomy_term', 'Café'));
      $this->assertNull($this->one('path_alias', '/entrar'));
      $this->assertNull($this->one('menu_link_content', 'Tienda'));
      $this->assertSame('', (string) $this->one('menu_link_content', 'Café')?->get('parent')->value);
    }
  }

  /**
   * Turned on over a site seeded without it: every difference stays.
   */
  public function testFirstRunKeepsWhatItFinds(): void {
    $before = self::SEED;
    unset($before['site_seed']);
    $this->seed($before);
    $this->one('taxonomy_term', 'Granos')?->set('weight', 7)->save();
    $tally = $this->seed();
    $this->assertSame(0, $tally['updated']);
    $this->assertSame(1, $tally['kept']);
    $this->assertSame('7', (string) $this->one('taxonomy_term', 'Granos')?->get('weight')->value);

    // And from then on the untouched fields follow the seed.
    $seed = self::SEED;
    $seed['taxonomy']['categoria'][0]['weight'] = 4;
    $seed['taxonomy']['categoria'][1]['weight'] = 9;
    $this->seed($seed);
    $this->assertSame('7', (string) $this->one('taxonomy_term', 'Granos')?->get('weight')->value);
    $this->assertSame('9', (string) $this->one('taxonomy_term', 'Café')?->get('weight')->value);
  }

  /**
   * A check leaves the ledger alone.
   */
  public function testCheckLeavesTheLedger(): void {
    $ledger = $this->container->get('keyvalue')->get('site_seed.ledger');
    $this->seed(self::SEED, TRUE);
    $this->assertSame([], $ledger->getAll());
    $this->seed();
    $rows = $ledger->getAll();
    $this->assertNotSame([], $rows);
    $seed = self::SEED;
    $seed['taxonomy']['categoria'][0]['weight'] = 4;
    $this->assertSame(1, $this->seed($seed, TRUE)['updated']);
    $this->assertEquals($rows, $ledger->getAll());
  }

  /**
   * Without the option the seed owns its fields and keeps no ledger.
   */
  public function testOffByDefault(): void {
    $seed = self::SEED;
    unset($seed['site_seed']);
    $this->seed($seed);
    $this->one('taxonomy_term', 'Granos')?->set('weight', 7)->save();
    $this->assertSame(1, $this->seed($seed)['updated']);
    $this->assertSame('0', (string) $this->one('taxonomy_term', 'Granos')?->get('weight')->value);
    $this->assertSame([], $this->container->get('keyvalue')->get('site_seed.ledger')->getAll());
  }

}
