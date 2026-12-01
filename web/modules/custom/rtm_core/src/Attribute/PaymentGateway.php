<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a PaymentGateway attribute object.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class PaymentGateway extends Plugin {

  /**
   * Constructs a PaymentGateway attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   Human-readable label.
   * @param class-string|null $deriver
   *   Optional deriver class.
   */
  public function __construct(
    string $id,
    public readonly ?TranslatableMarkup $label = NULL,
    ?string $deriver = NULL,
  ) {
    parent::__construct($id, $deriver);
  }

}
