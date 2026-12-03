<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\field;

use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Renders the computed remaining balance for a service_request row.
 */
#[ViewsField('rtm_service_request_balance')]
final class ServiceRequestBalanceField extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // Computed from entity amount and paid_amount; no extra SQL column needed.
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): string {
    $entity = $this->getEntity($values);
    if (!$entity instanceof ServiceRequestInterface) {
      return '';
    }
    return '$' . number_format((float) $entity->getBalance(), 0, ',', '.');
  }

}
