<?php

declare(strict_types=1);

namespace Drupal\Tests\site_seed\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The shop catalogue: stores, products, variations.
 *
 * Runs wherever Commerce is installed (every shop's own CI runs it, since the
 * test gate covers web/modules/upstream); skipped where it is not, such as the
 * upstream itself.
 */
#[Group('site_seed')]
#[RunTestsInSeparateProcesses]
final class SeedRunnerCommerceTest extends KernelTestBase {

  /**
   * The uuid config/sync names for the default store.
   */
  private const CONFIGURED_STORE = '0b9d5c0e-1d1a-4c3c-9d33-7d1a4f8c2a10';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'options',
    'datetime',
    'address',
    'entity',
    'inline_entity_form',
    'views',
    'path',
    'path_alias',
    'link',
    'taxonomy',
    'menu_link_content',
    'commerce',
    'commerce_price',
    'commerce_store',
    'commerce_product',
    'maper',
    'site_seed',
    'site_seed_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    // web/modules/upstream/site_seed/tests/src/Kernel -> web/modules.
    if (!is_dir(dirname(__DIR__, 5) . '/contrib/commerce')) {
      $this->markTestSkipped('Commerce is not installed here.');
    }
    parent::setUp();
    foreach (['user', 'path_alias', 'commerce_currency', 'commerce_store', 'commerce_product',
      'commerce_product_variation', 'commerce_product_attribute', 'commerce_product_attribute_value',
      'taxonomy_term', 'menu_link_content',
    ] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['commerce_store', 'commerce_product']);
    $this->container->get('commerce_price.currency_importer')->import('COP');
    $this->container->get('entity_type.manager')->getStorage('taxonomy_vocabulary')
      ->create(['vid' => 'categoria', 'name' => 'Categoría'])->save();
    $this->config('commerce_store.settings')->set('default_store', self::CONFIGURED_STORE)->save();
    // The store's place, as a shop with a map keeps it.
    $this->container->get('entity_type.manager')->getStorage('field_storage_config')->create([
      'field_name' => 'field_location',
      'entity_type' => 'commerce_store',
      'type' => 'maper_point',
    ])->save();
    $this->container->get('entity_type.manager')->getStorage('field_config')->create([
      'field_name' => 'field_location',
      'entity_type' => 'commerce_store',
      'bundle' => 'online',
      'label' => 'Location',
    ])->save();
  }

  /**
   * Runs the catalogue fixture.
   *
   * @return array<string, int>
   *   The tally.
   */
  private function seed(bool $check = FALSE): array {
    return $this->container->get('site_seed.runner')
      ->run(dirname(__DIR__, 2) . '/fixtures/seeds/catalogue.yml', $check)['tally'];
  }

  /**
   * Loads entities of a type, fresh from the database.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface[]
   *   Keyed by id.
   */
  private function all(string $type): array {
    $storage = $this->container->get('entity_type.manager')->getStorage($type);
    $storage->resetCache();
    return $storage->loadMultiple();
  }

  /**
   * A fresh build: everything created, titled, priced, and in config's store.
   */
  public function testFreshBuild(): void {
    $tally = $this->seed();
    $this->assertSame(1, $tally['stores']);
    $this->assertSame(2, $tally['terms']);
    $this->assertSame(2, $tally['products']);
    $this->assertSame(3, $tally['variations']);
    $this->assertSame(1, $tally['menu_links']);

    $stores = $this->all('commerce_store');
    $store = reset($stores);
    $this->assertSame(self::CONFIGURED_STORE, $store->uuid(), 'The default store is born under the uuid config names.');
    $this->assertSame(self::CONFIGURED_STORE, $this->config('commerce_store.settings')->get('default_store'));

    $titles = [];
    foreach ($this->all('commerce_product_variation') as $variation) {
      $titles[$variation->get('sku')->value] = (string) $variation->get('title')->value;
    }
    ksort($titles);
    $this->assertSame([
      'ARROZ-1000' => 'Arroz integral',
      'ARROZ-500' => 'Arroz integral',
      'CAFE-250' => 'Café de origen',
    ], $titles, 'Every variation has a title, so add-to-cart can print it.');
  }

  /**
   * The second run on an unchanged seed changes nothing.
   */
  public function testIdempotent(): void {
    $this->seed();
    $tally = $this->seed();
    foreach (['stores', 'terms', 'products', 'variations', 'menu_links', 'updated'] as $kind) {
      $this->assertSame(0, $tally[$kind], "second run: $kind");
    }
    $this->assertSame(3, $tally['unchanged']);
    $this->assertCount(2, $this->all('commerce_product'));
  }

  /**
   * A variation left untitled by an older seeder gets its product's title.
   */
  public function testUntitledVariationIsRepaired(): void {
    $this->seed();
    $variations = $this->container->get('entity_type.manager')->getStorage('commerce_product_variation')
      ->loadByProperties(['sku' => 'CAFE-250']);
    $variation = reset($variations);
    // What the old seeders left behind: a title of NULL, written straight to
    // the table, as a variation saved before its product used to get.
    $this->container->get('database')->update('commerce_product_variation_field_data')
      ->fields(['title' => NULL])->condition('variation_id', $variation->id())->execute();
    $this->container->get('cache.entity')->deleteAll();
    $this->container->get('entity_type.manager')->getStorage('commerce_product_variation')->resetCache();

    $tally = $this->seed();
    $this->assertGreaterThan(0, $tally['updated']);
    $this->assertSame('Café de origen', (string) $this->all('commerce_product_variation')[$variation->id()]->get('title')->value);
  }

  /**
   * A store and a term under a former name are renamed, keeping their ids.
   */
  public function testFormerlyRenamesInPlace(): void {
    $etm = $this->container->get('entity_type.manager');
    $store = $etm->getStorage('commerce_store')->create([
      'type' => 'online',
      'name' => 'Tienda vieja',
      'mail' => 'vieja@example.com',
      'default_currency' => 'COP',
      'timezone' => 'America/Bogota',
      'address' => ['country_code' => 'CO'],
    ]);
    $store->save();

    $tally = $this->seed();
    $this->assertSame(0, $tally['stores']);
    $stores = $this->all('commerce_store');
    $this->assertCount(1, $stores);
    $this->assertSame('Tienda de prueba', $stores[$store->id()]->label());
    $this->assertSame('tienda@example.com', $stores[$store->id()]->get('mail')->value);
  }

  /**
   * A store row's location fills the store's point, and a moved point returns.
   */
  public function testStoreLocation(): void {
    $this->seed();
    $stores = $this->all('commerce_store');
    $store = reset($stores);
    $this->assertEqualsWithDelta(4.6097100, (float) $store->get('field_location')->lat, 0.0000001);
    $this->assertEqualsWithDelta(-74.0817500, (float) $store->get('field_location')->lon, 0.0000001);

    // Somebody moved it by hand: the seed owns the point and puts it back.
    $store->set('field_location', ['lat' => 1.0, 'lon' => 2.0])->save();
    $tally = $this->seed();
    $this->assertSame(1, $tally['updated']);
    $stores = $this->all('commerce_store');
    $this->assertEqualsWithDelta(4.6097100, (float) reset($stores)->get('field_location')->lat, 0.0000001);
  }

  /**
   * A check run reports what it would do and writes nothing.
   */
  public function testCheckWritesNothing(): void {
    $tally = $this->seed(TRUE);
    $this->assertSame(2, $tally['products']);
    $this->assertCount(0, $this->all('commerce_product'));
    $this->assertCount(0, $this->all('commerce_store'));
    $this->assertSame(self::CONFIGURED_STORE, $this->config('commerce_store.settings')->get('default_store'));
  }

  /**
   * Runs the catalogue fixture with `keep_edits`, changed by a callback.
   *
   * @return array<string, int>
   *   The tally.
   */
  private function seedKeeping(?callable $change = NULL): array {
    $doc = Yaml::decode((string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/seeds/catalogue.yml'));
    $doc['site_seed']['keep_edits'] = TRUE;
    if ($change) {
      $doc = $change($doc);
    }
    $file = $this->siteDirectory . '/keeping.yml';
    file_put_contents($file, Yaml::encode($doc));
    return $this->container->get('site_seed.runner')->run($file)['tally'];
  }

  /**
   * One variation by its SKU.
   */
  private function variation(string $sku): ?ContentEntityInterface {
    foreach ($this->all('commerce_product_variation') as $variation) {
      if ($variation->get('sku')->value === $sku) {
        return $variation;
      }
    }
    return NULL;
  }

  /**
   * A shop owner's work in the admin survives every deploy.
   */
  public function testKeepsTheOwnersEdits(): void {
    // Seeded for months without the option, then edited, then turned on.
    $this->seed();
    $arroz = $this->variation('ARROZ-500')?->get('product_id')->entity;
    assert($arroz instanceof ContentEntityInterface);
    $this->variation('ARROZ-500')?->set('price', ['number' => '13500', 'currency_code' => 'COP'])->save();
    $arroz->set('title', 'Arroz integral de la casa')->set('status', FALSE)->save();
    $stores = $this->all('commerce_store');
    reset($stores)->set('mail', 'ventas@example.com')->set('field_location', ['lat' => 1.0, 'lon' => 2.0])->save();

    for ($run = 1; $run <= 2; $run++) {
      $tally = $this->seedKeeping();
      foreach (['stores', 'terms', 'products', 'variations', 'updated', 'deleted_on_site'] as $kind) {
        $this->assertSame(0, $tally[$kind], "run $run: $kind");
      }
      $this->assertSame(13500.0, (float) $this->variation('ARROZ-500')?->get('price')->number);
      $product = $this->all('commerce_product')[$arroz->id()];
      $this->assertSame('Arroz integral de la casa', $product->label());
      $this->assertFalse((bool) $product->get('status')->value);
      $stores = $this->all('commerce_store');
      $this->assertSame('ventas@example.com', reset($stores)->get('mail')->value);
      $this->assertEqualsWithDelta(1.0, (float) reset($stores)->get('field_location')->lat, 0.0000001);
    }

    // A new price list reaches what the owner did not touch, and only that.
    $this->seedKeeping(static function (array $doc): array {
      $doc['products'][0]['variations'][0]['price'] = 14000;
      $doc['products'][0]['variations'][1]['price'] = 23000;
      return $doc;
    });
    $this->assertSame(13500.0, (float) $this->variation('ARROZ-500')?->get('price')->number);
    $this->assertSame(23000.0, (float) $this->variation('ARROZ-1000')?->get('price')->number);
  }

  /**
   * Products and sizes deleted, added or renamed by the owner stay so.
   */
  public function testKeepsTheOwnersCatalogue(): void {
    $this->seedKeeping();
    $etm = $this->container->get('entity_type.manager');
    $arroz = $this->variation('ARROZ-500')?->get('product_id')->entity;
    assert($arroz instanceof ContentEntityInterface);
    $this->variation('ARROZ-1000')?->delete();
    $this->variation('CAFE-250')?->get('product_id')->entity?->delete();
    $extra = $etm->getStorage('commerce_product_variation')->create([
      'type' => 'default',
      'sku' => 'ARROZ-2000',
      'price' => ['number' => '40000', 'currency_code' => 'COP'],
    ]);
    $extra->save();
    $arroz = $this->all('commerce_product')[$arroz->id()];
    $arroz->get('variations')->appendItem($extra);
    $arroz->save();
    $have = array_column($this->all('commerce_product')[$arroz->id()]->get('variations')->getValue(), 'target_id');
    $this->assertCount(2, $have);

    for ($run = 1; $run <= 2; $run++) {
      $tally = $this->seedKeeping();
      $this->assertSame(0, $tally['products'] + $tally['variations'] + $tally['updated'], "run $run");
      $this->assertSame(2, $tally['deleted_on_site'], "run $run");
      $this->assertCount(1, $this->all('commerce_product'));
      $this->assertSame($have, array_column($this->all('commerce_product')[$arroz->id()]->get('variations')->getValue(), 'target_id'));
    }

    // A size new to the seed joins the owner's.
    $this->seedKeeping(static function (array $doc): array {
      $doc['products'][0]['variations'][] = ['sku' => 'ARROZ-5000', 'price' => 90000, 'currency' => 'COP'];
      return $doc;
    });
    $now = array_column($this->all('commerce_product')[$arroz->id()]->get('variations')->getValue(), 'target_id');
    $this->assertSame([...$have, $this->variation('ARROZ-5000')?->id()], $now);
  }

  /**
   * A size deleted before the ledger's first run is not brought back by it.
   */
  public function testFirstRunLeavesMissingSizesOut(): void {
    $this->seed();
    $this->variation('ARROZ-1000')?->delete();
    $tally = $this->seedKeeping();
    $this->assertSame(0, $tally['variations']);
    $this->assertNull($this->variation('ARROZ-1000'));
    $this->assertSame(0, $this->seedKeeping()['variations']);
  }

}
