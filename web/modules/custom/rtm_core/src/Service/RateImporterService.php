<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\ServiceRateInterface;
use Drupal\rtm_core\Entity\SoatRateInterface;
use Drupal\taxonomy\TermInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Parses, validates, diffs, and imports Excel rate sheets.
 */
final class RateImporterService {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Parses and validates a service_rate spreadsheet (.xlsx or .csv).
   *
   * Expected columns: request_type, vehicle_code, vehicle_name, amount,
   * valid_from, valid_to, applies_to.
   *
   * @phpstan-return array{
   *   rows: array<int, array<string, mixed>>,
   *   summary: array<string, int>,
   *   errors: array<int, string>,
   * }
   *
   * @return array
   *   Parsed preview result and validation errors.
   */
  public function previewServiceRates(string $filePath, ?string $defaultValidFrom = NULL): array {
    $rawRows = $this->readSpreadsheetRows($filePath);
    if ($rawRows === []) {
      return [
        'rows' => [],
        'summary' => ['create' => 0, 'update' => 0, 'unchanged' => 0, 'new_vehicles' => 0],
        'errors' => ['El archivo no contiene filas de datos.'],
      ];
    }

    $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
    $rateStorage = $this->entityTypeManager->getStorage('service_rate');
    $errors = [];
    $rows = [];
    $seenKeys = [];
    $newVehicleCodes = [];
    $summary = ['create' => 0, 'update' => 0, 'unchanged' => 0, 'new_vehicles' => 0];

    foreach ($rawRows as $index => $raw) {
      $lineNumber = $index + 2;
      $requestType = strtolower(trim((string) ($raw['request_type'] ?? '')));
      $vehicleCode = trim((string) ($raw['vehicle_code'] ?? ''));
      $vehicleName = trim((string) ($raw['vehicle_name'] ?? ''));
      $amountRaw = $raw['amount'] ?? NULL;
      $validFrom = trim((string) ($raw['valid_from'] ?? ($defaultValidFrom ?? '')));
      $validTo = trim((string) ($raw['valid_to'] ?? ''));
      $appliesTo = strtolower(trim((string) ($raw['applies_to'] ?? $requestType)));

      if (!in_array($requestType, ['rtm', 'soat'], TRUE)) {
        $errors[] = sprintf('Fila %d: request_type inválido "%s" (use rtm o soat).', $lineNumber, $requestType);
        continue;
      }
      if ($vehicleCode === '' || $vehicleName === '') {
        $errors[] = sprintf('Fila %d: vehicle_code y vehicle_name son obligatorios.', $lineNumber);
        continue;
      }
      if (!is_numeric($amountRaw) || (float) $amountRaw <= 0) {
        $errors[] = sprintf('Fila %d: el valor amount debe ser mayor que cero.', $lineNumber);
        continue;
      }
      if (!$this->isValidDate($validFrom)) {
        $errors[] = sprintf('Fila %d: valid_from "%s" no tiene formato YYYY-MM-DD.', $lineNumber, $validFrom);
        continue;
      }
      if ($validTo !== '' && (!$this->isValidDate($validTo) || $validTo < $validFrom)) {
        $errors[] = sprintf('Fila %d: valid_to "%s" inválido o anterior a valid_from.', $lineNumber, $validTo);
        continue;
      }
      if (!in_array($appliesTo, ['rtm', 'soat', 'ambos'], TRUE)) {
        $appliesTo = $requestType;
      }

      $uniqueKey = $requestType . '|' . $vehicleCode . '|' . $validFrom;
      if (isset($seenKeys[$uniqueKey])) {
        $errors[] = sprintf('Fila %d: fila duplicada para (%s, %s, %s).', $lineNumber, $requestType, $vehicleCode, $validFrom);
        continue;
      }
      $seenKeys[$uniqueKey] = TRUE;

      $existingTerms = $termStorage->loadByProperties([
        'vid' => 'vehicle_type',
        'code' => $vehicleCode,
      ]);
      $existingTerm = $existingTerms !== [] ? reset($existingTerms) : NULL;
      $willCreateVehicle = !$existingTerm instanceof TermInterface;
      if ($willCreateVehicle && !isset($newVehicleCodes[$vehicleCode])) {
        $newVehicleCodes[$vehicleCode] = TRUE;
        $summary['new_vehicles']++;
      }

      $formattedAmount = number_format((float) $amountRaw, 2, '.', '');
      $action = 'create';
      $existingRateId = NULL;

      if ($existingTerm instanceof TermInterface) {
        $existingRates = $rateStorage->loadByProperties([
          'request_type' => $requestType,
          'vehicle_type' => (int) $existingTerm->id(),
          'valid_from' => $validFrom,
        ]);
        if ($existingRates !== []) {
          /** @var \Drupal\rtm_core\Entity\ServiceRateInterface $existingRate */
          $existingRate = reset($existingRates);
          $existingRateId = (int) $existingRate->id();
          $sameAmount = number_format((float) $existingRate->getAmount(), 2, '.', '') === $formattedAmount;
          $sameValidTo = ($existingRate->getValidTo() ?? '') === $validTo;
          $action = ($sameAmount && $sameValidTo) ? 'unchanged' : 'update';
        }
      }

      $summary[$action]++;
      $rows[] = [
        'line' => $lineNumber,
        'action' => $action,
        'will_create_vehicle' => $willCreateVehicle,
        'existing_rate_id' => $existingRateId,
        'request_type' => $requestType,
        'vehicle_code' => $vehicleCode,
        'vehicle_name' => $vehicleName,
        'applies_to' => $appliesTo,
        'amount' => $formattedAmount,
        'valid_from' => $validFrom,
        'valid_to' => $validTo !== '' ? $validTo : NULL,
      ];
    }

    return [
      'rows' => $rows,
      'summary' => $summary,
      'errors' => $errors,
    ];
  }

  /**
   * Parses and validates a soat_rate spreadsheet (.xlsx or .csv).
   *
   * @phpstan-return array{
   *   rows: array<int, array<string, mixed>>,
   *   summary: array{create: int, update: int, unchanged: int},
   *   errors: array<int, string>,
   * }
   *
   * @return array
   *   Parsed preview result and validation errors.
   */
  public function previewSoatRates(string $filePath, ?string $defaultValidFrom = NULL): array {
    $rawRows = $this->readSpreadsheetRows($filePath);
    if ($rawRows === []) {
      return [
        'rows' => [],
        'summary' => ['create' => 0, 'update' => 0, 'unchanged' => 0],
        'errors' => ['El archivo SOAT no contiene filas de datos.'],
      ];
    }

    $rateStorage = $this->entityTypeManager->getStorage('soat_rate');
    $errors = [];
    $rows = [];
    $summary = ['create' => 0, 'update' => 0, 'unchanged' => 0];
    $categoriesPresent = [];

    foreach ($rawRows as $index => $raw) {
      $lineNumber = $index + 2;
      $code = trim((string) ($raw['code'] ?? ''));
      $category = trim((string) ($raw['category'] ?? ''));
      $serviceType = trim((string) ($raw['service_type'] ?? ''));
      $validFrom = trim((string) ($raw['valid_from'] ?? ($defaultValidFrom ?? '')));
      $validTo = trim((string) ($raw['valid_to'] ?? ''));

      if ($code === '') {
        $errors[] = sprintf('Fila %d: code es obligatorio.', $lineNumber);
        continue;
      }
      if (!array_key_exists($category, SoatRateInterface::CATEGORIES)) {
        $errors[] = sprintf('Fila %d: categoría SOAT inválida "%s".', $lineNumber, $category);
        continue;
      }
      if (!array_key_exists($serviceType, SoatRateInterface::SERVICE_TYPES)) {
        $errors[] = sprintf('Fila %d: tipo de servicio inválido "%s".', $lineNumber, $serviceType);
        continue;
      }
      if (!$this->isValidDate($validFrom)) {
        $errors[] = sprintf('Fila %d: valid_from "%s" inválido (use YYYY-MM-DD).', $lineNumber, $validFrom);
        continue;
      }
      if ($validTo !== '' && (!$this->isValidDate($validTo) || $validTo < $validFrom)) {
        $errors[] = sprintf('Fila %d: valid_to "%s" inválido o menor a valid_from.', $lineNumber, $validTo);
        continue;
      }

      $premium = $raw['premium'] ?? NULL;
      $adres = $raw['adres_contribution'] ?? NULL;
      $runt = $raw['runt_fee'] ?? NULL;
      $total = $raw['total'] ?? NULL;
      if (!is_numeric($premium) || !is_numeric($adres) || !is_numeric($runt) || !is_numeric($total)) {
        $errors[] = sprintf('Fila %d (%s): premium, adres_contribution, runt_fee y total deben ser numéricos.', $lineNumber, $code);
        continue;
      }

      $computedTotal = round((float) $premium + (float) $adres + (float) $runt, 2);
      if (abs($computedTotal - round((float) $total, 2)) > 0.01) {
        $errors[] = sprintf(
          'Fila %d (%s): el total (%.2f) no coincide con prima + ADRES + RUNT (%.2f).',
          $lineNumber,
          $code,
          (float) $total,
          $computedTotal,
        );
        continue;
      }

      $ccMin = $this->toNullableInt($raw['cc_min'] ?? NULL);
      $ccMax = $this->toNullableInt($raw['cc_max'] ?? NULL);
      $ageMin = $this->toNullableInt($raw['age_min'] ?? NULL);
      $ageMax = $this->toNullableInt($raw['age_max'] ?? NULL);
      $passengersMin = $this->toNullableInt($raw['passengers_min'] ?? NULL);
      $passengersMax = $this->toNullableInt($raw['passengers_max'] ?? NULL);
      $tonsMin = $this->toNullableFloat($raw['tons_min'] ?? NULL);
      $tonsMax = $this->toNullableFloat($raw['tons_max'] ?? NULL);

      foreach ([
        'cc' => [$ccMin, $ccMax],
        'age' => [$ageMin, $ageMax],
        'passengers' => [$passengersMin, $passengersMax],
        'tons' => [$tonsMin, $tonsMax],
      ] as $dim => [$min, $max]) {
        if ($min !== NULL && $max !== NULL && $min > $max) {
          $errors[] = sprintf('Fila %d (%s): rango %s inválido (mínimo > máximo).', $lineNumber, $code, $dim);
          continue 2;
        }
      }

      $specialRaw = strtolower(trim((string) ($raw['special_rate'] ?? '0')));
      $specialRate = in_array($specialRaw, ['1', 'true', 'si', 'sí', 'yes'], TRUE);

      $categoriesPresent[$category] = TRUE;

      $existingRates = $rateStorage->loadByProperties([
        'code' => $code,
        'valid_from' => $validFrom,
      ]);
      $action = 'create';
      $existingId = NULL;
      if ($existingRates !== []) {
        /** @var \Drupal\rtm_core\Entity\SoatRateInterface $existing */
        $existing = reset($existingRates);
        $existingId = (int) $existing->id();
        $action = number_format((float) $existing->getTotal(), 2, '.', '') === number_format((float) $total, 2, '.', '')
          ? 'unchanged'
          : 'update';
      }

      $summary[$action]++;
      $rows[] = [
        'line' => $lineNumber,
        'action' => $action,
        'existing_rate_id' => $existingId,
        'code' => $code,
        'category' => $category,
        'service_type' => $serviceType,
        'cc_min' => $ccMin,
        'cc_max' => $ccMax,
        'age_min' => $ageMin,
        'age_max' => $ageMax,
        'passengers_min' => $passengersMin,
        'passengers_max' => $passengersMax,
        'tons_min' => $tonsMin,
        'tons_max' => $tonsMax,
        'premium' => number_format((float) $premium, 2, '.', ''),
        'adres_contribution' => number_format((float) $adres, 2, '.', ''),
        'runt_fee' => number_format((float) $runt, 2, '.', ''),
        'total' => number_format((float) $total, 2, '.', ''),
        'special_rate' => $specialRate,
        'valid_from' => $validFrom,
        'valid_to' => $validTo !== '' ? $validTo : NULL,
      ];
    }

    // Validate no overlaps among parsed SOAT rows of the same category+service.
    $rowCount = count($rows);
    for ($i = 0; $i < $rowCount; $i++) {
      for ($j = $i + 1; $j < $rowCount; $j++) {
        if ($this->soatRowsOverlap($rows[$i], $rows[$j])) {
          $errors[] = sprintf(
            'Solapamiento entre fila %d (%s) y fila %d (%s) en categoría "%s" (%s).',
            $rows[$i]['line'],
            $rows[$i]['code'],
            $rows[$j]['line'],
            $rows[$j]['code'],
            $rows[$i]['category'],
            $rows[$i]['service_type'],
          );
        }
      }
    }

    // Validate every official SOAT category has at least one row.
    $missingCategories = array_diff(array_keys(SoatRateInterface::CATEGORIES), array_keys($categoriesPresent));
    if ($missingCategories !== []) {
      $errors[] = 'Faltan categorías SOAT obligatorias en el archivo: ' . implode(', ', $missingCategories) . '.';
    }

    return [
      'rows' => $rows,
      'summary' => $summary,
      'errors' => $errors,
    ];
  }

  /**
   * Persists validated service_rate rows cleanly (creating vehicle types too).
   *
   * @phpstan-param array<int, array<string, mixed>> $rows
   */
  public function importServiceRateRows(array $rows, string $sourceFile = ''): int {
    $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
    $rateStorage = $this->entityTypeManager->getStorage('service_rate');
    $processed = 0;

    foreach ($rows as $row) {
      $code = (string) $row['vehicle_code'];
      $terms = $termStorage->loadByProperties([
        'vid' => 'vehicle_type',
        'code' => $code,
      ]);
      $term = $terms !== [] ? reset($terms) : NULL;

      if (!$term instanceof TermInterface) {
        $term = $termStorage->create([
          'vid' => 'vehicle_type',
          'name' => $row['vehicle_name'],
          'code' => $code,
          'applies_to' => $row['applies_to'],
        ]);
        $term->save();
      }

      if (($row['action'] ?? '') === 'unchanged') {
        continue;
      }

      $existingRates = $rateStorage->loadByProperties([
        'request_type' => $row['request_type'],
        'vehicle_type' => (int) $term->id(),
        'valid_from' => $row['valid_from'],
      ]);

      $rate = $existingRates !== []
        ? reset($existingRates)
        : $rateStorage->create([
          'request_type' => $row['request_type'],
          'vehicle_type' => (int) $term->id(),
          'valid_from' => $row['valid_from'],
        ]);

      assert($rate instanceof ServiceRateInterface);
      $rate->set('amount', $row['amount']);
      $rate->set('valid_to', $row['valid_to']);
      $rate->set('source_file', $sourceFile);
      $rate->save();
      $processed++;
    }

    return $processed;
  }

  /**
   * Persists validated soat_rate rows.
   *
   * @phpstan-param array<int, array<string, mixed>> $rows
   */
  public function importSoatRateRows(array $rows, string $sourceFile = ''): int {
    $rateStorage = $this->entityTypeManager->getStorage('soat_rate');
    $processed = 0;

    foreach ($rows as $row) {
      if (($row['action'] ?? '') === 'unchanged') {
        continue;
      }

      $existingRates = $rateStorage->loadByProperties([
        'code' => $row['code'],
        'valid_from' => $row['valid_from'],
      ]);
      $rate = $existingRates !== []
        ? reset($existingRates)
        : $rateStorage->create([
          'code' => $row['code'],
          'valid_from' => $row['valid_from'],
        ]);

      assert($rate instanceof SoatRateInterface);
      foreach ([
        'category',
        'service_type',
        'cc_min',
        'cc_max',
        'age_min',
        'age_max',
        'passengers_min',
        'passengers_max',
        'tons_min',
        'tons_max',
        'premium',
        'adres_contribution',
        'runt_fee',
        'total',
        'special_rate',
        'valid_to',
      ] as $field) {
        $rate->set($field, $row[$field] ?? NULL);
      }
      $rate->set('source_file', $sourceFile);
      $rate->save();
      $processed++;
    }

    return $processed;
  }

  /**
   * Builds a downloadable Spreadsheet template for rate imports.
   */
  public function buildTemplateSpreadsheet(string $type): Spreadsheet {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    if ($type === 'soat_rate') {
      $headers = [
        'code', 'category', 'service_type', 'cc_min', 'cc_max',
        'age_min', 'age_max', 'passengers_min', 'passengers_max',
        'tons_min', 'tons_max', 'premium', 'adres_contribution',
        'runt_fee', 'total', 'special_rate', 'valid_from', 'valid_to',
      ];
      $example = [
        '110', 'motos', 'particular', '0', '99', '0', '9', '', '', '', '',
        '243400.00', '126568.00', '2100.00', '372068.00', '0', '2026-01-01', '2026-12-31',
      ];
    }
    else {
      $headers = [
        'request_type', 'vehicle_code', 'vehicle_name', 'amount', 'valid_from', 'valid_to', 'applies_to',
      ];
      $example = [
        'rtm', 'LIVIANO', 'Automóvil / Camioneta Liviana', '310000.00', '2026-01-01', '', 'rtm',
      ];
    }

    foreach ($headers as $colIndex => $header) {
      $sheet->setCellValue([$colIndex + 1, 1], $header);
    }
    foreach ($example as $colIndex => $value) {
      $sheet->setCellValue([$colIndex + 1, 2], $value);
    }

    return $spreadsheet;
  }

  /**
   * Reads header-mapped associative rows from an XLSX/CSV file.
   *
   * @return array<int, array<string, mixed>>
   *   Rows mapped by lowercase column headers.
   */
  private function readSpreadsheetRows(string $filePath): array {
    $spreadsheet = IOFactory::load($filePath);
    $sheet = $spreadsheet->getActiveSheet();
    $rawData = $sheet->toArray(NULL, TRUE, TRUE, FALSE);
    if (count($rawData) < 2) {
      return [];
    }

    $rawHeaders = array_shift($rawData);
    $headers = array_map(
      static fn(mixed $h): string => strtolower(trim((string) $h)),
      $rawHeaders,
    );

    $mappedRows = [];
    foreach ($rawData as $rawRow) {
      $isEmptyRow = TRUE;
      foreach ($rawRow as $cell) {
        if (trim((string) $cell) !== '') {
          $isEmptyRow = FALSE;
          break;
        }
      }
      if ($isEmptyRow) {
        continue;
      }

      $assoc = [];
      foreach ($headers as $idx => $key) {
        if ($key !== '') {
          $assoc[$key] = $rawRow[$idx] ?? NULL;
        }
      }
      $mappedRows[] = $assoc;
    }

    return $mappedRows;
  }

  /**
   * Determines whether two parsed SOAT rows overlap in ranges and dates.
   *
   * @param array<string, mixed> $a
   *   First parsed SOAT row.
   * @param array<string, mixed> $b
   *   Second parsed SOAT row.
   */
  private function soatRowsOverlap(array $a, array $b): bool {
    if ($a['category'] !== $b['category'] || $a['service_type'] !== $b['service_type']) {
      return FALSE;
    }

    $aFrom = (string) $a['valid_from'];
    $aTo = $a['valid_to'] !== NULL ? (string) $a['valid_to'] : '9999-12-31';
    $bFrom = (string) $b['valid_from'];
    $bTo = $b['valid_to'] !== NULL ? (string) $b['valid_to'] : '9999-12-31';
    if ($aFrom > $bTo || $bFrom > $aTo) {
      return FALSE;
    }

    return $this->numericRangesOverlap($a['cc_min'], $a['cc_max'], $b['cc_min'], $b['cc_max'])
      && $this->numericRangesOverlap($a['age_min'], $a['age_max'], $b['age_min'], $b['age_max'])
      && $this->numericRangesOverlap($a['passengers_min'], $a['passengers_max'], $b['passengers_min'], $b['passengers_max'])
      && $this->numericRangesOverlap($a['tons_min'], $a['tons_max'], $b['tons_min'], $b['tons_max']);
  }

  /**
   * Checks whether two nullable numeric ranges overlap.
   */
  private function numericRangesOverlap(int|float|null $minA, int|float|null $maxA, int|float|null $minB, int|float|null $maxB): bool {
    $lowA = $minA !== NULL ? (float) $minA : -INF;
    $highA = $maxA !== NULL ? (float) $maxA : INF;
    $lowB = $minB !== NULL ? (float) $minB : -INF;
    $highB = $maxB !== NULL ? (float) $maxB : INF;

    return max($lowA, $lowB) <= min($highA, $highB);
  }

  /**
   * Checks whether a string matches YYYY-MM-DD calendar date format.
   */
  private function isValidDate(string $value): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
      return FALSE;
    }
    $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
    return $dt !== FALSE && $dt->format('Y-m-d') === $value;
  }

  /**
   * Converts numeric/empty spreadsheet value to nullable int.
   */
  private function toNullableInt(mixed $value): ?int {
    if ($value === NULL || trim((string) $value) === '') {
      return NULL;
    }
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * Converts numeric/empty spreadsheet value to nullable float.
   */
  private function toNullableFloat(mixed $value): ?float {
    if ($value === NULL || trim((string) $value) === '') {
      return NULL;
    }
    return is_numeric($value) ? (float) $value : NULL;
  }

}
