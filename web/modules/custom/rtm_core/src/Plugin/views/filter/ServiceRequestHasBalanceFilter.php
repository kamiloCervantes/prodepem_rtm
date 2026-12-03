<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\filter;

use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\BooleanOperator;
use Drupal\views\Plugin\views\query\Sql;

/**
 * Filters service requests with remaining balance (amount > paid_amount).
 */
#[ViewsFilter('rtm_service_request_has_balance')]
final class ServiceRequestHasBalanceFilter extends BooleanOperator {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();
    if (!$this->query instanceof Sql) {
      return;
    }

    $table = $this->tableAlias;
    if ((string) $this->value === '1') {
      $this->query->addWhereExpression($this->options['group'], "$table.amount > $table.paid_amount");
    }
    elseif ((string) $this->value === '0') {
      $this->query->addWhereExpression($this->options['group'], "$table.amount <= $table.paid_amount");
    }
  }

}
