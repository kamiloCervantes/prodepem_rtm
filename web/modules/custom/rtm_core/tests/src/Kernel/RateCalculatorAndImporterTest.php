<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Commands\RtmRateCommands;
use Drupal\rtm_core\Entity\ServiceRate;
use Drupal\rtm_core\Exception\NoRateFoundException;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for rate validity dates, Excel importer validation, and Drush.
 */
#[Group('rtm_core')]
final class RateCalculatorAndImporterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var array<int, string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'options',
    'taxonomy',
    'datetime',
    'rtm_core',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('service_rate');
    $this->installEntitySchema('soat_rate');
    $this->installConfig(['taxonomy', 'rtm_core']);
  }

  /**
   * Verifies active vs future effective rate resolution by date.
   */
  public function testCurrentVsFutureRateByDate(): void {
    $vehicle = Term::create([
      'vid' => 'vehicle_type',
      'name' => 'Motocicleta Prueba',
      'code' => 'MOTO_TEST',
      'applies_to' => 'rtm',
    ]);
    $vehicle->save();

    ServiceRate::create([
      'request_type' => 'rtm',
      'vehicle_type' => $vehicle->id(),
      'amount' => '210000.00',
      'valid_from' => '2026-01-01',
      'valid_to' => '2026-06-30',
      'source_file' => 'test',
    ])->save();

    ServiceRate::create([
      'request_type' => 'rtm',
      'vehicle_type' => $vehicle->id(),
      'amount' => '245000.00',
      'valid_from' => '2026-07-01',
      'source_file' => 'test',
    ])->save();

    /** @var \Drupal\rtm_core\Plugin\RateCalculator\RateCalculatorInterface $calculator */
    $calculator = $this->container
      ->get('plugin.manager.rtm_rate_calculator')
      ->createInstance('vehicle_type_table');

    $juneResult = $calculator->calculate([
      'request_type' => 'rtm',
      'vehicle_type' => $vehicle->id(),
    ], new \DateTimeImmutable('2026-06-30'));
    $this->assertSame('210000.00', $juneResult->amount);
    $this->assertSame('vehicle_type_table', $juneResult->source);

    $julyResult = $calculator->calculate([
      'request_type' => 'rtm',
      'vehicle_type' => $vehicle->id(),
    ], new \DateTimeImmutable('2026-07-01'));
    $this->assertSame('245000.00', $julyResult->amount);

    $this->expectException(NoRateFoundException::class);
    $calculator->calculate([
      'request_type' => 'rtm',
      'vehicle_type' => $vehicle->id(),
    ], new \DateTimeImmutable('2025-12-31'));
  }

  /**
   * Verifies importer accepts valid files and rejects overlaps and bad totals.
   */
  public function testImporterValidationAndPersistence(): void {
    /** @var \Drupal\rtm_core\Service\RateImporterService $importer */
    $importer = $this->container->get('rtm_core.rate_importer');
    $fixturesDir = dirname(__DIR__, 2) . '/fixtures';

    // Reject overlapping SOAT rows.
    $overlapPreview = $importer->previewSoatRates($fixturesDir . '/soat_rates_overlap.csv');
    $this->assertNotEmpty($overlapPreview['errors']);
    $this->assertStringContainsString('Solapamiento', implode(' | ', $overlapPreview['errors']));

    // Reject bad total and missing categories.
    $badTotalPreview = $importer->previewSoatRates($fixturesDir . '/soat_rates_bad_total.csv');
    $this->assertNotEmpty($badTotalPreview['errors']);
    $this->assertStringContainsString('no coincide con prima + ADRES + RUNT', implode(' | ', $badTotalPreview['errors']));

    // Accept valid SOAT fixture and calculate via soat_table plugin.
    $validSoatPreview = $importer->previewSoatRates($fixturesDir . '/soat_rates_valid.csv');
    $this->assertSame([], $validSoatPreview['errors']);
    $importedSoat = $importer->importSoatRateRows($validSoatPreview['rows'], 'soat_rates_valid.csv');
    $this->assertGreaterThanOrEqual(10, $importedSoat);

    /** @var \Drupal\rtm_core\Plugin\RateCalculator\RateCalculatorInterface $soatCalculator */
    $soatCalculator = $this->container
      ->get('plugin.manager.rtm_rate_calculator')
      ->createInstance('soat_table');
    $soatResult = $soatCalculator->calculate([
      'category' => 'autos_familiares',
      'service_type' => 'particular',
      'cc' => 1600,
      'model_year' => 2022,
    ], new \DateTimeImmutable('2026-06-15'));
    $this->assertSame('594900.00', $soatResult->amount);
    $this->assertSame('420', $soatResult->reference);

    // Accept valid service_rate fixture and auto-create vehicle_type terms.
    $servicePreview = $importer->previewServiceRates($fixturesDir . '/service_rates_valid.csv');
    $this->assertSame([], $servicePreview['errors']);
    $this->assertSame(3, $servicePreview['summary']['new_vehicles']);
    $this->assertSame(3, $importer->importServiceRateRows($servicePreview['rows'], 'service_rates_valid.csv'));

    /** @var \Drupal\rtm_core\Plugin\RateCalculator\RateCalculatorInterface $rtmCalculator */
    $rtmCalculator = $this->container
      ->get('plugin.manager.rtm_rate_calculator')
      ->createInstance('vehicle_type_table');
    $rtmResult = $rtmCalculator->calculate([
      'request_type' => 'rtm',
      'vehicle_type_code' => 'LIVIANO',
    ], new \DateTimeImmutable('2026-06-15'));
    $this->assertSame('310000.00', $rtmResult->amount);
  }

  /**
   * Verifies legacy vehicle type migration command is idempotent.
   */
  public function testLegacyMigrationCommandIdempotency(): void {
    Vocabulary::create([
      'vid' => 'tipos_de_vehiculos_para_soat',
      'name' => 'Tipos heredados',
    ])->save();

    Term::create([
      'vid' => 'tipos_de_vehiculos_para_soat',
      'name' => 'Campero Heredado',
    ])->save();

    $command = new RtmRateCommands($this->container->get('entity_type.manager'));
    $this->assertSame(0, $command->migrateLegacyRates(['valid-from' => '2026-01-01']));
    $this->assertSame(0, $command->migrateLegacyRates(['valid-from' => '2026-01-01']));

    $migrated = $this->container->get('entity_type.manager')
      ->getStorage('taxonomy_term')
      ->loadByProperties([
        'vid' => 'vehicle_type',
        'name' => 'Campero Heredado',
      ]);
    $this->assertCount(1, $migrated);
  }

}
