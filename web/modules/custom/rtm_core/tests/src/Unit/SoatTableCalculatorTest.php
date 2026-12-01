<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Unit;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\SoatRateInterface;
use Drupal\rtm_core\Exception\NoRateFoundException;
use Drupal\rtm_core\Plugin\RateCalculator\SoatTableCalculator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for boundary evaluation and error handling in SoatTableCalculator.
 */
#[Group('rtm_core')]
final class SoatTableCalculatorTest extends UnitTestCase {

  /**
   * Builds an in-memory mock SoatRateInterface row.
   */
  private function buildSoatRow(
    string $code,
    string $category,
    string $serviceType,
    ?int $ccMin,
    ?int $ccMax,
    ?int $ageMin,
    ?int $ageMax,
    string $total,
  ): SoatRateInterface {
    $row = $this->createMock(SoatRateInterface::class);
    $row->method('id')->willReturn((int) $code);
    $row->method('getCode')->willReturn($code);
    $row->method('getCategory')->willReturn($category);
    $row->method('getServiceType')->willReturn($serviceType);
    $row->method('getCcMin')->willReturn($ccMin);
    $row->method('getCcMax')->willReturn($ccMax);
    $row->method('getAgeMin')->willReturn($ageMin);
    $row->method('getAgeMax')->willReturn($ageMax);
    $row->method('getPassengersMin')->willReturn(NULL);
    $row->method('getPassengersMax')->willReturn(NULL);
    $row->method('getTonsMin')->willReturn(NULL);
    $row->method('getTonsMax')->willReturn(NULL);
    $row->method('getPremium')->willReturn($total);
    $row->method('getAdresContribution')->willReturn('0.00');
    $row->method('getRuntFee')->willReturn('0.00');
    $row->method('getTotal')->willReturn($total);
    $row->method('isSpecialRate')->willReturn(FALSE);
    $row->method('getValidFrom')->willReturn('2026-01-01');
    $row->method('getValidTo')->willReturn('2026-12-31');
    return $row;
  }

  /**
   * Tests boundary values on cylinder capacity and vehicle age.
   */
  public function testBoundaryRangesMatchExactRow(): void {
    $calculator = new SoatTableCalculator(
      [],
      'soat_table',
      [],
      $this->createMock(EntityTypeManagerInterface::class),
    );

    $candidates = [
      $this->buildSoatRow('110', 'motos', 'particular', 0, 99, 0, 9, '275700.00'),
      $this->buildSoatRow('120', 'motos', 'particular', 100, 200, 0, 9, '366900.00'),
      $this->buildSoatRow('135', 'motos', 'particular', 0, 200, 10, NULL, '397300.00'),
    ];
    $date = new \DateTimeImmutable('2026-06-15');

    // Upper boundary cc=99, age=9 (2026 - 2017).
    $r1 = $calculator->resolveFromCandidates($candidates, [
      'category' => 'motos',
      'service_type' => 'particular',
      'cc' => 99,
      'model_year' => 2017,
    ], $date);
    $this->assertSame('275700.00', $r1->amount);
    $this->assertSame('110', $r1->reference);

    // Lower/upper boundary cc=100, age=9.
    $r2 = $calculator->resolveFromCandidates($candidates, [
      'category' => 'motos',
      'service_type' => 'particular',
      'cc' => 100,
      'model_year' => 2017,
    ], $date);
    $this->assertSame('366900.00', $r2->amount);
    $this->assertSame('120', $r2->reference);

    // Boundary age=10 (2026 - 2016) jumps to code 135.
    $r3 = $calculator->resolveFromCandidates($candidates, [
      'category' => 'motos',
      'service_type' => 'particular',
      'cc' => 150,
      'model_year' => 2016,
    ], $date);
    $this->assertSame('397300.00', $r3->amount);
    $this->assertSame('135', $r3->reference);
  }

  /**
   * Tests NoRateFoundException when zero rows match.
   */
  public function testThrowsWhenNoRowMatches(): void {
    $calculator = new SoatTableCalculator(
      [],
      'soat_table',
      [],
      $this->createMock(EntityTypeManagerInterface::class),
    );
    $candidates = [
      $this->buildSoatRow('110', 'motos', 'particular', 0, 99, 0, 9, '275700.00'),
    ];

    $this->expectException(NoRateFoundException::class);
    $calculator->resolveFromCandidates($candidates, [
      'category' => 'motos',
      'service_type' => 'particular',
      'cc' => 250,
      'model_year' => 2024,
    ], new \DateTimeImmutable('2026-06-15'));
  }

  /**
   * Tests RuntimeException when two rows overlap for the same vehicle.
   */
  public function testThrowsWhenMultipleRowsMatch(): void {
    $calculator = new SoatTableCalculator(
      [],
      'soat_table',
      [],
      $this->createMock(EntityTypeManagerInterface::class),
    );
    $candidates = [
      $this->buildSoatRow('110', 'motos', 'particular', 0, 100, 0, 9, '275700.00'),
      $this->buildSoatRow('120', 'motos', 'particular', 100, 200, 0, 9, '366900.00'),
    ];

    $this->expectException(\RuntimeException::class);
    $calculator->resolveFromCandidates($candidates, [
      'category' => 'motos',
      'service_type' => 'particular',
      'cc' => 100,
      'model_year' => 2024,
    ], new \DateTimeImmutable('2026-06-15'));
  }

}
