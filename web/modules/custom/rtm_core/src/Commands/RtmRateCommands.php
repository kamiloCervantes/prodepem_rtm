<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\taxonomy\TermInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for migrating legacy rates into RTM Core.
 */
final class RtmRateCommands extends DrushCommands {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * Imports legacy vehicle types and quotation rules without altering them.
   *
   * @param array<string, mixed> $options
   *   Command options.
   */
  #[CLI\Command(name: 'rtm-core:migrate-legacy-rates', aliases: ['rtm-migrate-rates'])]
  #[CLI\Option(name: 'valid-from', description: 'Fecha de vigencia inicial (YYYY-MM-DD) para las tarifas migradas.')]
  #[CLI\Usage(name: 'drush rtm-core:migrate-legacy-rates --valid-from=2026-01-01', description: 'Migra tipos de vehículo y reglas de cotización existentes a vehicle_type y service_rate de forma idempotente.')]
  public function migrateLegacyRates(array $options = ['valid-from' => NULL]): int {
    $validFrom = is_string($options['valid-from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $options['valid-from'])
      ? $options['valid-from']
      : date('Y-m-d');

    $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
    $rateStorage = $this->entityTypeManager->getStorage('service_rate');

    $legacyTids = $termStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', 'tipos_de_vehiculos_para_soat')
      ->execute();

    $termMap = [];
    $termsCreated = 0;
    $ratesCreated = 0;

    foreach ($termStorage->loadMultiple($legacyTids) as $legacyTerm) {
      $label = trim($legacyTerm->label());
      if ($label === '') {
        continue;
      }

      $code = $this->buildCode($label, (int) $legacyTerm->id());
      $existing = $termStorage->loadByProperties([
        'vid' => 'vehicle_type',
        'code' => $code,
      ]);
      if ($existing === []) {
        $existing = $termStorage->loadByProperties([
          'vid' => 'vehicle_type',
          'name' => $label,
        ]);
      }

      $targetTerm = $existing !== [] ? reset($existing) : NULL;
      if (!$targetTerm instanceof TermInterface) {
        $targetTerm = $termStorage->create([
          'vid' => 'vehicle_type',
          'name' => $label,
          'code' => $code,
          'applies_to' => 'rtm',
          'weight' => (int) ($legacyTerm->get('weight')->value ?? 0),
        ]);
        $targetTerm->save();
        $termsCreated++;
      }

      $termMap[(int) $legacyTerm->id()] = (int) $targetTerm->id();
    }

    if ($this->entityTypeManager->hasDefinition('node')) {
      $nodeStorage = $this->entityTypeManager->getStorage('node');
      $nids = $nodeStorage->getQuery()->accessCheck(FALSE)->execute();
      foreach ($nodeStorage->loadMultiple($nids) as $node) {
        if (!$node->hasField('field_reglas_de_cotizacion')) {
          continue;
        }
        $paragraphs = $node->get('field_reglas_de_cotizacion')->referencedEntities();
        foreach ($paragraphs as $paragraph) {
          if (
            !$paragraph instanceof FieldableEntityInterface
            || !$paragraph->hasField('field_tipo_de_vehiculo')
            || !$paragraph->hasField('field_valor_cotizacion')
            || $paragraph->get('field_tipo_de_vehiculo')->isEmpty()
          ) {
            continue;
          }

          $legacyVehicleId = (int) $paragraph->get('field_tipo_de_vehiculo')->target_id;
          $amount = $paragraph->get('field_valor_cotizacion')->value;
          if (!isset($termMap[$legacyVehicleId]) || !is_numeric($amount) || (float) $amount <= 0) {
            continue;
          }

          $newVehicleId = $termMap[$legacyVehicleId];
          $existingRates = $rateStorage->loadByProperties([
            'request_type' => 'rtm',
            'vehicle_type' => $newVehicleId,
            'valid_from' => $validFrom,
          ]);
          if ($existingRates !== []) {
            continue;
          }

          $rateStorage->create([
            'request_type' => 'rtm',
            'vehicle_type' => $newVehicleId,
            'amount' => number_format((float) $amount, 2, '.', ''),
            'valid_from' => $validFrom,
            'source_file' => 'legacy_migration',
          ])->save();
          $ratesCreated++;
        }
      }
    }

    $this->logger()?->success(dt('Migración de tarifario finalizada: @terms tipos creados, @rates tarifas RTM creadas.', [
      '@terms' => $termsCreated,
      '@rates' => $ratesCreated,
    ]));

    return self::EXIT_SUCCESS;
  }

  /**
   * Generates a deterministic uppercase code for a migrated vehicle type.
   */
  private function buildCode(string $label, int $legacyTid): string {
    $normalized = strtoupper((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $label));
    $normalized = trim($normalized, '_');
    return $normalized !== '' ? substr($normalized, 0, 56) : 'LEGACY_' . $legacyTid;
  }

}
