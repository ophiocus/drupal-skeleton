<?php

declare(strict_types=1);

namespace Drupal\Tests\ad_inventory\Kernel;

use Drupal\ad_inventory\AdCounter;
use Drupal\ad_inventory\Controller\ReportController;
use Drupal\ad_inventory\Entity\AdCreative;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\ad_inventory\Traits\AdFixturesTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The report's CSV speaks the site's language, not the counter's codes.
 *
 * Column names and sources go through the translator, as the page does; a
 * reader never sees "booking:12" or "house".
 */
#[Group('ad_inventory')]
#[RunTestsInSeparateProcesses]
final class ReportCsvTest extends KernelTestBase {

  use AdFixturesTrait;
  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'block',
    'adstxt',
    'ad_inventory',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('ad_creative');
    $this->installEntitySchema('ad_booking');
    $this->installEntitySchema('ad_override');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('ad_inventory', ['ad_inventory_count']);
    $this->installConfig(['system', 'image', 'media', 'ad_inventory']);
    $this->createMediaType('image', ['id' => 'image']);
    $this->createSlot('spot');
  }

  /**
   * Header, sources and file name come out as people read them.
   */
  public function testColumnsAndSourcesAreWords(): void {
    $today = $this->container->get('ad_inventory.site_day')->today();
    $paid = $this->createCreative(['leaderboard'], ['state' => AdCreative::APPROVED]);
    $booking = $this->createBooking($paid, ['spot'], $today, $today);
    $house = $this->createCreative(['leaderboard'], ['state' => AdCreative::APPROVED, 'house' => 1, 'label' => 'Casa']);

    $counter = $this->container->get('ad_inventory.counter');
    $counter->view('spot', (int) $paid->id(), AdCounter::bookingSource((int) $booking->id()), 4);
    $counter->click('spot', (int) $paid->id(), AdCounter::bookingSource((int) $booking->id()));
    $counter->view('spot', (int) $house->id(), 'house', 2);

    $response = ReportController::create($this->container)->csv();
    $lines = array_map(static fn (string $l): array => str_getcsv($l, ',', '"', ''), explode("\n", trim((string) $response->getContent())));

    $this->assertSame(['Booking or house banner', 'Advertiser', 'Day', 'Space', 'Source', 'Views', 'Clicks'], $lines[0]);
    $sources = array_column(array_slice($lines, 1), 4);
    sort($sources);
    $this->assertSame(['booking', 'house banner'], $sources);
    $this->assertStringNotContainsString('booking:', (string) $response->getContent());
    $this->assertStringContainsString('filename="banners-report.csv"', (string) $response->headers->get('Content-Disposition'));
  }

}
