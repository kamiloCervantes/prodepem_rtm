<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\filter;

use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\StringFilter;
use Drupal\views\Plugin\views\query\Sql;

/**
 * Filters service requests by payment_number without row duplication.
 */
#[ViewsFilter('rtm_service_request_payment_number')]
final class ServiceRequestPaymentNumberFilter extends StringFilter {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();
    if (!$this->query instanceof Sql) {
      return;
    }

    $val = trim((string) $this->value);
    if ($val === '') {
      return;
    }

    $table = $this->tableAlias;
    $this->query->addWhereExpression(
      $this->options['group'],
      "EXISTS (SELECT 1 FROM {payment_item} pi INNER JOIN {payment} p ON p.id = pi.payment_id WHERE pi.service_request_id = $table.id AND p.payment_number LIKE :pnum)",
      [':pnum' => '%' . $this->connection->escapeLike($val) . '%'],
    );
  }

}
