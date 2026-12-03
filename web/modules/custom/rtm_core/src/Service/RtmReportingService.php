<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\RtmCdaInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;

/**
 * Provides aggregated SQL metrics for the dashboard and operational reports.
 */
final class RtmReportingService {

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly CreditQuotaService $creditQuota,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Returns dashboard KPI summary scoped to a CDA or global (NULL).
   *
   * @return array<string, mixed>
   *   Dashboard metrics.
   */
  public function getDashboardSummary(?int $cdaId, ?\DateTimeInterface $now = NULL): array {
    $tz = new \DateTimeZone('America/Bogota');
    $baseDate = $now !== NULL
      ? \DateTimeImmutable::createFromInterface($now)->setTimezone($tz)
      : (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($tz);
    $monthStart = $baseDate->modify('first day of this month')->setTime(0, 0, 0)->getTimestamp();

    $reqQuery = $this->database->select('service_request', 'sr');
    $reqQuery->fields('sr', ['status']);
    $reqQuery->addExpression('COUNT(*)', 'cnt');
    $reqQuery->addExpression('COALESCE(SUM(sr.amount), 0)', 'total');
    $reqQuery->addExpression('COALESCE(SUM(sr.amount - sr.paid_amount), 0)', 'balance');
    if ($cdaId !== NULL) {
      $reqQuery->condition('sr.cda_id', $cdaId);
    }
    $reqQuery->groupBy('sr.status');

    $byStatus = [];
    $toPayCount = 0;
    $toPayBalance = 0.0;
    $overdueCount = 0;
    $overdueBalance = 0.0;

    foreach ($reqQuery->execute() as $row) {
      $status = (string) $row->status;
      $cnt = (int) $row->cnt;
      $total = round((float) $row->total, 2);
      $balance = round((float) $row->balance, 2);
      $byStatus[$status] = [
        'count' => $cnt,
        'total' => $total,
        'balance' => $balance,
      ];

      if (in_array($status, [
        ServiceRequestInterface::STATUS_POR_PAGAR,
        ServiceRequestInterface::STATUS_VENCIDA,
        ServiceRequestInterface::STATUS_PENDIENTE_PAGO,
      ], TRUE)) {
        $toPayCount += $cnt;
        $toPayBalance += $balance;
      }
      if ($status === ServiceRequestInterface::STATUS_VENCIDA) {
        $overdueCount = $cnt;
        $overdueBalance = $balance;
      }
    }

    $payQuery = $this->database->select('payment', 'p');
    $payQuery->addExpression('COUNT(*)', 'cnt');
    $payQuery->addExpression('COALESCE(SUM(p.total_amount), 0)', 'gross');
    $payQuery->addExpression('COALESCE(SUM(p.gateway_cost), 0)', 'cost');
    $payQuery->addExpression('COALESCE(SUM(p.net_amount), 0)', 'net');
    $payQuery->condition('p.status', PaymentInterface::STATUS_APROBADO);
    $payQuery->condition('p.created', $monthStart, '>=');
    if ($cdaId !== NULL) {
      $payQuery->condition('p.cda_id', $cdaId);
    }
    $payRow = $payQuery->execute()->fetchObject();

    $credit = NULL;
    if ($cdaId !== NULL) {
      $cda = $this->entityTypeManager->getStorage('rtm_cda')->load($cdaId);
      if ($cda instanceof RtmCdaInterface) {
        $credit = [
          'enabled' => $cda->isCreditEnabled(),
          'limit' => round((float) $cda->getCreditLimit(), 2),
          'used' => $this->creditQuota->getUsedCredit($cdaId),
          'available' => $this->creditQuota->getAvailableCredit($cda),
        ];
      }
    }

    return [
      'by_status' => $byStatus,
      'to_pay' => [
        'count' => $toPayCount,
        'balance' => round($toPayBalance, 2),
      ],
      'overdue' => [
        'count' => $overdueCount,
        'balance' => round($overdueBalance, 2),
      ],
      'monthly_revenue' => [
        'count' => (int) ($payRow->cnt ?? 0),
        'gross' => round((float) ($payRow->gross ?? 0), 2),
        'cost' => round((float) ($payRow->cost ?? 0), 2),
        'net' => round((float) ($payRow->net ?? 0), 2),
      ],
      'credit' => $credit,
    ];
  }

  /**
   * Returns approved payment revenue grouped by period (day, week, month).
   *
   * @return array<int, array{period: string, channel: string, count: int, gross: float, cost: float, net: float}>
   *   Aggregated revenue rows.
   */
  public function getRevenueByPeriod(?int $cdaId, string $granularity = 'month'): array {
    $query = $this->database->select('payment', 'p');
    $query->fields('p', ['created', 'channel', 'total_amount', 'gateway_cost', 'net_amount']);
    $query->condition('p.status', PaymentInterface::STATUS_APROBADO);
    if ($cdaId !== NULL) {
      $query->condition('p.cda_id', $cdaId);
    }
    $query->orderBy('p.created', 'DESC');

    $tz = new \DateTimeZone('America/Bogota');
    $grouped = [];
    foreach ($query->execute() as $row) {
      $dt = (new \DateTimeImmutable('@' . (int) $row->created))->setTimezone($tz);
      $period = match ($granularity) {
        'day' => $dt->format('Y-m-d'),
        'week' => $dt->format('o-\WW'),
        default => $dt->format('Y-m'),
      };
      $channel = (string) $row->channel;
      $key = $period . '|' . $channel;
      if (!isset($grouped[$key])) {
        $grouped[$key] = [
          'period' => $period,
          'channel' => $channel,
          'count' => 0,
          'gross' => 0.0,
          'cost' => 0.0,
          'net' => 0.0,
        ];
      }
      $grouped[$key]['count']++;
      $grouped[$key]['gross'] += (float) $row->total_amount;
      $grouped[$key]['cost'] += (float) $row->gateway_cost;
      $grouped[$key]['net'] += (float) $row->net_amount;
    }

    foreach ($grouped as &$item) {
      $item['gross'] = round($item['gross'], 2);
      $item['cost'] = round($item['cost'], 2);
      $item['net'] = round($item['net'], 2);
    }

    return array_values($grouped);
  }

  /**
   * Returns 7-day credit portfolio aging buckets (0-7, 8-15, 16-30, >30).
   *
   * @return array<string, array{label: string, count: int, balance: float}>
   *   Aging buckets keyed by bucket code.
   */
  public function getPortfolioAging(?int $cdaId, ?\DateTimeInterface $now = NULL): array {
    $tz = new \DateTimeZone('America/Bogota');
    $today = ($now !== NULL
      ? \DateTimeImmutable::createFromInterface($now)->setTimezone($tz)
      : (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($tz)
    )->setTime(0, 0, 0);

    $buckets = [
      '0_7' => ['label' => '0–7 días', 'count' => 0, 'balance' => 0.0],
      '8_15' => ['label' => '8–15 días', 'count' => 0, 'balance' => 0.0],
      '16_30' => ['label' => '16–30 días', 'count' => 0, 'balance' => 0.0],
      'over_30' => ['label' => '> 30 días', 'count' => 0, 'balance' => 0.0],
    ];

    $query = $this->database->select('service_request', 'sr');
    $query->fields('sr', ['due_date', 'amount', 'paid_amount']);
    $query->condition('sr.payment_mode', 'pago_7_dias');
    $query->condition('sr.status', [
      ServiceRequestInterface::STATUS_POR_PAGAR,
      ServiceRequestInterface::STATUS_VENCIDA,
    ], 'IN');
    $query->where('sr.amount > sr.paid_amount');
    if ($cdaId !== NULL) {
      $query->condition('sr.cda_id', $cdaId);
    }

    foreach ($query->execute() as $row) {
      $balance = round((float) $row->amount - (float) $row->paid_amount, 2);
      if ($balance <= 0.0) {
        continue;
      }

      $daysPastDue = 0;
      if (is_string($row->due_date) && $row->due_date !== '') {
        $due = \DateTimeImmutable::createFromFormat('Y-m-d', $row->due_date, $tz);
        if ($due instanceof \DateTimeImmutable && $due < $today) {
          $daysPastDue = (int) $due->diff($today)->days;
        }
      }

      $bucketKey = match (TRUE) {
        $daysPastDue <= 7 => '0_7',
        $daysPastDue <= 15 => '8_15',
        $daysPastDue <= 30 => '16_30',
        default => 'over_30',
      };

      $buckets[$bucketKey]['count']++;
      $buckets[$bucketKey]['balance'] = round($buckets[$bucketKey]['balance'] + $balance, 2);
    }

    return $buckets;
  }

  /**
   * Returns request counts and totals grouped by bundle type and status.
   *
   * @return array<int, array{type: string, status: string, count: int, total: float, balance: float}>
   *   Grouped request summary.
   */
  public function getRequestsByTypeAndStatus(?int $cdaId): array {
    $query = $this->database->select('service_request', 'sr');
    $query->fields('sr', ['type', 'status']);
    $query->addExpression('COUNT(*)', 'cnt');
    $query->addExpression('COALESCE(SUM(sr.amount), 0)', 'total');
    $query->addExpression('COALESCE(SUM(sr.amount - sr.paid_amount), 0)', 'balance');
    if ($cdaId !== NULL) {
      $query->condition('sr.cda_id', $cdaId);
    }
    $query->groupBy('sr.type');
    $query->groupBy('sr.status');
    $query->orderBy('sr.type', 'ASC');
    $query->orderBy('sr.status', 'ASC');

    $rows = [];
    foreach ($query->execute() as $row) {
      $rows[] = [
        'type' => (string) $row->type,
        'status' => (string) $row->status,
        'count' => (int) $row->cnt,
        'total' => round((float) $row->total, 2),
        'balance' => round((float) $row->balance, 2),
      ];
    }
    return $rows;
  }

  /**
   * Returns pending sin_metodo orders (Distribuidor only).
   *
   * @return array<int, array{id: int, request_number: string, cda_name: string, vehicle_plate: string, amount: float, created: int}>
   *   Pending order rows.
   */
  public function getPendingManualOrders(): array {
    $query = $this->database->select('service_request', 'sr');
    $query->leftJoin('rtm_cda', 'c', 'c.id = sr.cda_id');
    $query->fields('sr', ['id', 'request_number', 'vehicle_plate', 'amount', 'created']);
    $query->addField('c', 'name', 'cda_name');
    $query->condition('sr.payment_mode', 'sin_metodo');
    $query->condition('sr.status', ServiceRequestInterface::STATUS_ORDEN_GENERADA);
    $query->where('sr.amount > sr.paid_amount');
    $query->orderBy('sr.created', 'DESC');

    $rows = [];
    foreach ($query->execute() as $row) {
      $rows[] = [
        'id' => (int) $row->id,
        'request_number' => (string) $row->request_number,
        'cda_name' => (string) ($row->cda_name ?? 'N/A'),
        'vehicle_plate' => (string) $row->vehicle_plate,
        'amount' => round((float) $row->amount, 2),
        'created' => (int) $row->created,
      ];
    }
    return $rows;
  }

  /**
   * Compares locally approved Refácil payments with payment_transaction logs.
   *
   * @return array<int, array{payment_number: string, total_amount: float, gateway_cost: float, net_amount: float, tx_count: int, approved_tx_count: int, match_status: string}>
   *   Reconciliation rows.
   */
  public function getRefacilReconciliation(): array {
    $query = $this->database->select('payment', 'p');
    $query->leftJoin('payment_transaction', 'pt', 'pt.payment_id = p.id');
    $query->fields('p', ['id', 'payment_number', 'total_amount', 'gateway_cost', 'net_amount']);
    $query->addExpression('COUNT(pt.id)', 'tx_count');
    $query->addExpression("SUM(CASE WHEN pt.gateway_status = '2' THEN 1 ELSE 0 END)", 'approved_tx_count');
    $query->condition('p.channel', PaymentInterface::CHANNEL_REFACIL);
    $query->condition('p.status', PaymentInterface::STATUS_APROBADO);
    $query->groupBy('p.id');
    $query->groupBy('p.payment_number');
    $query->groupBy('p.total_amount');
    $query->groupBy('p.gateway_cost');
    $query->groupBy('p.net_amount');
    $query->orderBy('p.id', 'DESC');

    $rows = [];
    foreach ($query->execute() as $row) {
      $txCount = (int) $row->tx_count;
      $approvedTxCount = (int) $row->approved_tx_count;
      $rows[] = [
        'payment_number' => (string) $row->payment_number,
        'total_amount' => round((float) $row->total_amount, 2),
        'gateway_cost' => round((float) $row->gateway_cost, 2),
        'net_amount' => round((float) $row->net_amount, 2),
        'tx_count' => $txCount,
        'approved_tx_count' => $approvedTxCount,
        'match_status' => $approvedTxCount > 0 ? 'Conciliado' : 'Sin log aprobado',
      ];
    }
    return $rows;
  }

  /**
   * Returns request volume and approved revenue ranking per CDA.
   *
   * @return array<int, array{cda_id: int, cda_name: string, request_count: int, request_total: float, approved_count: int, approved_revenue: float}>
   *   CDA ranking rows sorted by approved revenue DESC.
   */
  public function getCdaRanking(): array {
    $cdaQuery = $this->database->select('rtm_cda', 'c');
    $cdaQuery->fields('c', ['id', 'name']);
    $ranking = [];
    foreach ($cdaQuery->execute() as $row) {
      $id = (int) $row->id;
      $ranking[$id] = [
        'cda_id' => $id,
        'cda_name' => (string) $row->name,
        'request_count' => 0,
        'request_total' => 0.0,
        'approved_count' => 0,
        'approved_revenue' => 0.0,
      ];
    }

    $reqQuery = $this->database->select('service_request', 'sr');
    $reqQuery->fields('sr', ['cda_id']);
    $reqQuery->addExpression('COUNT(*)', 'cnt');
    $reqQuery->addExpression('COALESCE(SUM(sr.amount), 0)', 'total');
    $reqQuery->groupBy('sr.cda_id');
    foreach ($reqQuery->execute() as $row) {
      $id = (int) $row->cda_id;
      if (isset($ranking[$id])) {
        $ranking[$id]['request_count'] = (int) $row->cnt;
        $ranking[$id]['request_total'] = round((float) $row->total, 2);
      }
    }

    $payQuery = $this->database->select('payment', 'p');
    $payQuery->fields('p', ['cda_id']);
    $payQuery->addExpression('COUNT(*)', 'cnt');
    $payQuery->addExpression('COALESCE(SUM(p.total_amount), 0)', 'total');
    $payQuery->condition('p.status', PaymentInterface::STATUS_APROBADO);
    $payQuery->groupBy('p.cda_id');
    foreach ($payQuery->execute() as $row) {
      $id = (int) $row->cda_id;
      if (isset($ranking[$id])) {
        $ranking[$id]['approved_count'] = (int) $row->cnt;
        $ranking[$id]['approved_revenue'] = round((float) $row->total, 2);
      }
    }

    usort($ranking, static fn(array $a, array $b): int => $b['approved_revenue'] <=> $a['approved_revenue']);
    return $ranking;
  }

}
