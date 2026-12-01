<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\RateCalculator;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Attribute\RateCalculator;
use Drupal\rtm_core\Entity\ServiceRateInterface;
use Drupal\rtm_core\Exception\NoRateFoundException;
use Drupal\rtm_core\RateCalculator\RateResult;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Calculates rates from the versioned service_rate table per vehicle type.
 */
#[RateCalculator(
  id: 'vehicle_type_table',
  label: new TranslatableMarkup('Tarifario por tipo de vehículo'),
  description: new TranslatableMarkup('Calcula la tarifa vigente desde service_rate según tipo de solicitud y tipo de vehículo.'),
)]
final class VehicleTypeTableCalculator extends PluginBase implements RateCalculatorInterface, ContainerFactoryPluginInterface {

  /**
   * Constructs a VehicleTypeTableCalculator plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function calculate(array $variables, \DateTimeInterface $date): RateResult {
    $requestType = (string) ($variables['request_type'] ?? 'rtm');
    $vehicleTypeId = $this->resolveVehicleTypeId($variables);
    if ($vehicleTypeId === NULL) {
      throw new NoRateFoundException('No se especificó un tipo de vehículo válido.');
    }

    $dateString = $date->format('Y-m-d');
    $storage = $this->entityTypeManager->getStorage('service_rate');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('request_type', $requestType)
      ->condition('vehicle_type', $vehicleTypeId)
      ->condition('valid_from', $dateString, '<=');

    $endGroup = $query->orConditionGroup()
      ->notExists('valid_to')
      ->condition('valid_to', $dateString, '>=');
    $query->condition($endGroup);

    $ids = $query
      ->sort('valid_from', 'DESC')
      ->sort('id', 'DESC')
      ->range(0, 1)
      ->execute();

    if ($ids === []) {
      throw new NoRateFoundException(sprintf(
        'No hay tarifa vigente para "%s" y tipo de vehículo %d en la fecha %s.',
        $requestType,
        $vehicleTypeId,
        $dateString,
      ));
    }

    $rate = $storage->load(reset($ids));
    if (!$rate instanceof ServiceRateInterface) {
      throw new NoRateFoundException('No se pudo cargar la tarifa encontrada.');
    }

    return new RateResult(
      amount: number_format((float) $rate->getAmount(), 2, '.', ''),
      source: 'vehicle_type_table',
      reference: (string) $rate->id(),
      details: [
        'rate_id' => (int) $rate->id(),
        'request_type' => $requestType,
        'vehicle_type_id' => $vehicleTypeId,
        'valid_from' => $rate->getValidFrom(),
        'valid_to' => $rate->getValidTo(),
        'calculation_date' => $dateString,
      ],
    );
  }

  /**
   * Resolves a vehicle_type term ID from ID or code variables.
   *
   * @param array<string, mixed> $variables
   *   Input variables.
   */
  private function resolveVehicleTypeId(array $variables): ?int {
    $rawId = $variables['vehicle_type_id'] ?? $variables['vehicle_type'] ?? NULL;
    if (is_numeric($rawId) && (int) $rawId > 0) {
      return (int) $rawId;
    }

    $code = $variables['vehicle_type_code'] ?? (is_string($rawId) ? trim($rawId) : '');
    if ($code === '') {
      return NULL;
    }

    $terms = $this->entityTypeManager
      ->getStorage('taxonomy_term')
      ->loadByProperties([
        'vid' => 'vehicle_type',
        'code' => $code,
      ]);
    if ($terms === []) {
      return NULL;
    }

    $term = reset($terms);
    return (int) $term->id();
  }

}
