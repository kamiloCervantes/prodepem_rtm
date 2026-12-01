<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a RateCalculator attribute object.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class RateCalculator extends Plugin {

  /**
   * Constructs a RateCalculator attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   The human-readable label of the calculator.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   A brief description of the calculator.
   * @param class-string|null $deriver
   *   Optional deriver class name.
   */
  public function __construct(
    string $id,
    public readonly ?TranslatableMarkup $label = NULL,
    public readonly ?TranslatableMarkup $description = NULL,
    ?string $deriver = NULL,
  ) {
    parent::__construct($id, $deriver);
  }

}
