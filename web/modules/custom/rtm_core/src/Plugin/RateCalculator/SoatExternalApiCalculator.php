<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\RateCalculator;

use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Attribute\RateCalculator;
use Drupal\rtm_core\Exception\NoRateFoundException;
use Drupal\rtm_core\RateCalculator\RateResult;

/**
 * Placeholder plugin for future external SOAT quotation API integration.
 */
#[RateCalculator(
  id: 'soat_external_api',
  label: new TranslatableMarkup('API externo de SOAT (pendiente)'),
  description: new TranslatableMarkup('Esqueleto intercambiable para cotizar SOAT mediante un proveedor externo.'),
)]
final class SoatExternalApiCalculator extends PluginBase implements RateCalculatorInterface {

  /**
   * {@inheritdoc}
   */
  public function calculate(array $variables, \DateTimeInterface $date): RateResult {
    // @todo Implementar integración HTTP con proveedor externo SOAT/Refácil.
    throw new NoRateFoundException('El calculador externo de SOAT aún no está implementado.');
  }

}
