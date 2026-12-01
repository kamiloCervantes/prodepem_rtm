<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\RateCalculator;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Attribute\RateCalculator;
use Drupal\rtm_core\Exception\NoRateFoundException;
use Drupal\rtm_core\RateCalculator\RateResult;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Calculates SOAT rates from the versioned soat_rate range table.
 */
#[RateCalculator(
  id: 'soat_table',
  label: new TranslatableMarkup('Tarifario SOAT oficial/simulado'),
  description: new TranslatableMarkup('Calcula la tarifa SOAT vigente desde soat_rate evaluando categoría, servicio, cilindraje, antigüedad, pasajeros y toneladas.'),
)]
final class SoatTableCalculator extends PluginBase implements RateCalculatorInterface, ContainerFactoryPluginInterface {

  /**
   * Constructs a SoatTableCalculator plugin.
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
    $category = trim((string) ($variables['category'] ?? $variables['soat_category'] ?? ''));
    $serviceType = trim((string) ($variables['service_type'] ?? $variables['vehicle_use'] ?? ''));
    if ($category === '' || $serviceType === '') {
      throw new NoRateFoundException('La categoría y el tipo de servicio son obligatorios para calcular SOAT.');
    }

    $dateString = $date->format('Y-m-d');
    $storage = $this->entityTypeManager->getStorage('soat_rate');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('category', $category)
      ->condition('service_type', $serviceType)
      ->condition('valid_from', $dateString, '<=');

    $endGroup = $query->orConditionGroup()
      ->notExists('valid_to')
      ->condition('valid_to', $dateString, '>=');
    $query->condition($endGroup);

    $ids = $query->execute();
    if ($ids === []) {
      throw new NoRateFoundException(sprintf(
        'No existen tarifas SOAT vigentes para %s (%s) en %s.',
        $category,
        $serviceType,
        $dateString,
      ));
    }

    /** @var \Drupal\rtm_core\Entity\SoatRateInterface[] $candidates */
    $candidates = $storage->loadMultiple($ids);
    return $this->resolveFromCandidates($candidates, $variables, $date);
  }

  /**
   * Evaluates SOAT rate candidates and ensures exactly one matching row.
   *
   * @param array<int|string, \Drupal\rtm_core\Entity\SoatRateInterface> $candidates
   *   Loaded candidate SOAT rate entities.
   * @param array<string, mixed> $variables
   *   Input vehicle variables.
   * @param \DateTimeInterface $date
   *   Calculation date used to compute vehicle age and verify validity.
   */
  public function resolveFromCandidates(array $candidates, array $variables, \DateTimeInterface $date): RateResult {
    $category = trim((string) ($variables['category'] ?? $variables['soat_category'] ?? ''));
    $serviceType = trim((string) ($variables['service_type'] ?? $variables['vehicle_use'] ?? ''));
    $dateString = $date->format('Y-m-d');

    $age = $this->resolveAge($variables, $date);
    $cc = $this->extractNullableFloat($variables['cc'] ?? $variables['vehicle_cc'] ?? NULL);
    $passengers = $this->extractNullableFloat($variables['passengers'] ?? $variables['passenger_capacity'] ?? NULL);
    $tons = $this->extractNullableFloat($variables['tons'] ?? $variables['tonnage'] ?? NULL);

    $matches = [];
    foreach ($candidates as $candidate) {
      if ($candidate->getCategory() !== $category || $candidate->getServiceType() !== $serviceType) {
        continue;
      }
      if ($candidate->getValidFrom() > $dateString) {
        continue;
      }
      $validTo = $candidate->getValidTo();
      if ($validTo !== NULL && $validTo < $dateString) {
        continue;
      }
      if (!$this->matchesNumericRange($cc, $candidate->getCcMin(), $candidate->getCcMax())) {
        continue;
      }
      if (!$this->matchesNumericRange($age !== NULL ? (float) $age : NULL, $candidate->getAgeMin(), $candidate->getAgeMax())) {
        continue;
      }
      if (!$this->matchesNumericRange($passengers, $candidate->getPassengersMin(), $candidate->getPassengersMax())) {
        continue;
      }
      if (!$this->matchesNumericRange($tons, $candidate->getTonsMin(), $candidate->getTonsMax())) {
        continue;
      }
      $matches[] = $candidate;
    }

    if ($matches === []) {
      throw new NoRateFoundException(sprintf(
        'No se encontró una fila SOAT coincidente para %s (%s).',
        $category,
        $serviceType,
      ));
    }

    if (count($matches) > 1) {
      throw new \RuntimeException(sprintf(
        'Conflicto en tarifario SOAT: %d filas coinciden para %s (%s).',
        count($matches),
        $category,
        $serviceType,
      ));
    }

    $matched = $matches[0];
    return new RateResult(
      amount: number_format((float) $matched->getTotal(), 2, '.', ''),
      source: 'soat_table',
      reference: $matched->getCode(),
      details: [
        'rate_id' => $matched->id(),
        'code' => $matched->getCode(),
        'category' => $category,
        'service_type' => $serviceType,
        'age' => $age,
        'cc' => $cc,
        'passengers' => $passengers,
        'tons' => $tons,
        'premium' => number_format((float) $matched->getPremium(), 2, '.', ''),
        'adres_contribution' => number_format((float) $matched->getAdresContribution(), 2, '.', ''),
        'runt_fee' => number_format((float) $matched->getRuntFee(), 2, '.', ''),
        'total' => number_format((float) $matched->getTotal(), 2, '.', ''),
        'special_rate' => $matched->isSpecialRate(),
        'valid_from' => $matched->getValidFrom(),
        'valid_to' => $matched->getValidTo(),
      ],
    );
  }

  /**
   * Computes vehicle age from model_year relative to the calculation date.
   *
   * @phpstan-param array<string, mixed> $variables
   */
  private function resolveAge(array $variables, \DateTimeInterface $date): ?int {
    $modelYear = $variables['model_year'] ?? $variables['vehicle_model_year'] ?? NULL;
    if (is_numeric($modelYear)) {
      $age = ((int) $date->format('Y')) - (int) $modelYear;
      return max(0, $age);
    }

    if (isset($variables['age']) && is_numeric($variables['age'])) {
      return max(0, (int) $variables['age']);
    }

    return NULL;
  }

  /**
   * Checks whether a value satisfies optional inclusive [min, max] bounds.
   */
  private function matchesNumericRange(?float $value, int|float|null $min, int|float|null $max): bool {
    if ($min === NULL && $max === NULL) {
      return TRUE;
    }
    if ($value === NULL) {
      return FALSE;
    }
    if ($min !== NULL && $value < (float) $min) {
      return FALSE;
    }
    if ($max !== NULL && $value > (float) $max) {
      return FALSE;
    }
    return TRUE;
  }

  /**
   * Extracts a nullable float from mixed input.
   */
  private function extractNullableFloat(mixed $raw): ?float {
    if ($raw === NULL || $raw === '') {
      return NULL;
    }
    return is_numeric($raw) ? (float) $raw : NULL;
  }

}
