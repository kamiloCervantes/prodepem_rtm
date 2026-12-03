<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\filter;

use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\BooleanOperator;
use Drupal\views\Plugin\views\query\Sql;

/**
 * Filters overdue service requests (vencida or por_pagar past due_date).
 */
#[ViewsFilter('rtm_service_request_overdue')]
final class ServiceRequestOverdueFilter extends BooleanOperator {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();
    if (!$this->query instanceof Sql) {
      return;
    }

    $table = $this->tableAlias;
    $today = (new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota')))->format('Y-m-d');
    if ((string) $this->value === '1') {
      $this->query->addWhereExpression(
        $this->options['group'],
        "($table.status = :vencida OR ($table.status = :por_pagar AND $table.due_date < :today))",
        [
          ':vencida' => ServiceRequestInterface::STATUS_VENCIDA,
          ':por_pagar' => ServiceRequestInterface::STATUS_POR_PAGAR,
          ':today' => $today,
        ],
      );
    }
    elseif ((string) $this->value === '0') {
      $this->query->addWhereExpression(
        $this->options['group'],
        "($table.status <> :vencida AND NOT ($table.status = :por_pagar AND $table.due_date < :today))",
        [
          ':vencida' => ServiceRequestInterface::STATUS_VENCIDA,
          ':por_pagar' => ServiceRequestInterface::STATUS_POR_PAGAR,
          ':today' => $today,
        ],
      );
    }
  }

}
