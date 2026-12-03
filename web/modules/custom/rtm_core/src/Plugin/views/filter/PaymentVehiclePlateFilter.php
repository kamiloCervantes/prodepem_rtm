<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\filter;

use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\StringFilter;
use Drupal\views\Plugin\views\query\Sql;

/**
 * Filters payments by associated vehicle_plate without row duplication.
 */
#[ViewsFilter('rtm_payment_vehicle_plate')]
final class PaymentVehiclePlateFilter extends StringFilter {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();
    if (!$this->query instanceof Sql) {
      return;
    }

    $val = strtoupper(trim((string) $this->value));
    if ($val === '') {
      return;
    }

    $table = $this->tableAlias;
    $this->query->addWhereExpression(
      $this->options['group'],
      "EXISTS (SELECT 1 FROM {payment_item} pi INNER JOIN {service_request} sr ON sr.id = pi.service_request_id WHERE pi.payment_id = $table.id AND sr.vehicle_plate LIKE :plate)",
      [':plate' => '%' . $this->connection->escapeLike($val) . '%'],
    );
  }

}
