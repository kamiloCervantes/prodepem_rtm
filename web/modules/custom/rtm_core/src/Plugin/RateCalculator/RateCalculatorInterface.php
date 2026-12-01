<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\RateCalculator;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\rtm_core\RateCalculator\RateResult;

/**
 * Defines an interface for RTM/SOAT rate calculator plugins.
 */
interface RateCalculatorInterface extends PluginInspectionInterface {

  /**
   * Calculates the rate for the given input variables on a reference date.
   *
   * @param array<string, mixed> $variables
   *   Input variables (e.g. request_type, vehicle_type, category, service_type,
   *   cc, model_year, passengers, tons).
   * @param \DateTimeInterface $date
   *   The effective date for which the rate should be resolved.
   *
   * @throws \Drupal\rtm_core\Exception\NoRateFoundException
   *   When no valid active rate matches the input parameters.
   * @throws \RuntimeException
   *   When rate resolution fails or matches ambiguously.
   */
  public function calculate(array $variables, \DateTimeInterface $date): RateResult;

}
