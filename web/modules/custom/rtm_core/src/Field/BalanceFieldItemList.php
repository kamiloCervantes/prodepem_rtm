<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Field;

use Drupal\Core\Field\FieldItemList;
use Drupal\Core\TypedData\ComputedItemListTrait;
use Drupal\rtm_core\Entity\ServiceRequestInterface;

/**
 * Computed field item list for service_request balance (amount - paid_amount).
 *
 * @extends \Drupal\Core\Field\FieldItemList<\Drupal\Core\Field\Plugin\Field\FieldType\DecimalItem>
 */
final class BalanceFieldItemList extends FieldItemList {

  use ComputedItemListTrait;

  /**
   * Computes the remaining balance value on demand.
   */
  protected function computeValue(): void {
    $entity = $this->getEntity();
    if (!$entity instanceof ServiceRequestInterface) {
      return;
    }
    $amount = (float) $entity->getAmount();
    $paid = (float) $entity->getPaidAmount();
    $balance = max(0.0, round($amount - $paid, 2));
    $this->list[0] = $this->createItem(0, number_format($balance, 2, '.', ''));
  }

}
