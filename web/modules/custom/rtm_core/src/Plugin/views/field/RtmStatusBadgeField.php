<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\field;

use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Renders a color-coded status badge for service_request and payment rows.
 */
#[ViewsField('rtm_status_badge')]
final class RtmStatusBadgeField extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // Status is read directly from the loaded entity.
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>|string
   *   Render array or empty string.
   */
  public function render(ResultRow $values): array|string {
    $entity = $this->getEntity($values);
    if ($entity instanceof ServiceRequestInterface) {
      $status = $entity->getStatus();
      $label = ServiceRequestInterface::STATUS_LABELS[$status] ?? $status;
    }
    elseif ($entity instanceof PaymentInterface) {
      $status = $entity->getStatus();
      $label = PaymentInterface::STATUS_LABELS[$status] ?? $status;
    }
    else {
      return '';
    }

    return [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#value' => $label,
      '#attributes' => [
        'class' => ['rtm-badge', 'rtm-badge--' . $status],
      ],
    ];
  }

}
