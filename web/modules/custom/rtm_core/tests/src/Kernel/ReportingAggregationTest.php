<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\PaymentTransactionInterface;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Verifies aggregated dashboard and report totals against known test data.
 */
#[Group('rtm_core')]
final class ReportingAggregationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var array<int, string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'telephone',
    'link',
    'file',
    'options',
    'taxonomy',
    'datetime',
    'views',
    'rtm_core',
  ];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('lock', DatabaseLockBackend::class)
      ->addArgument(new Reference('database'));
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installSchema('rtm_core', ['rtm_core_sequences']);
    $this->installSchema('file', ['file_usage']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('rtm_cda');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('service_request');
    $this->installEntitySchema('payment');
    $this->installEntitySchema('payment_item');
    $this->installEntitySchema('payment_transaction');
    $this->installConfig(['user', 'filter', 'rtm_core']);
  }

  /**
   * Tests revenue totals, portfolio aging buckets, and CDA ranking.
   */
  public function testRevenueAndPortfolioAgingMatchKnownData(): void {
    $cdaA = RtmCda::create([
      'name' => 'CDA Uno',
      'nit' => '900100100',
      'city' => 'Bogotá',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cdaA->save();

    $cdaB = RtmCda::create([
      'name' => 'CDA Dos',
      'nit' => '900200200',
      'city' => 'Cali',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cdaB->save();

    $user = User::create([
      'name' => 'rep_user',
      'mail' => 'rep@example.com',
      'status' => 1,
      'cda_id' => $cdaA->id(),
    ]);
    $user->save();

    $tz = new \DateTimeZone('America/Bogota');
    $refDate = new \DateTimeImmutable('2026-12-15 12:00:00', $tz);

    // 1. Approved payment for CDA A (150,000 gross, 2,000 cost, 148,000 net).
    $paidReq = $this->createReq((int) $cdaA->id(), (int) $user->id(), 'RTM-2026-700001', 'prepago', ServiceRequestInterface::STATUS_PENDIENTE_PAGO, NULL, '150000.00');
    $payment = $this->container->get('rtm_core.payment_builder')
      ->createForRequests([$paidReq], PaymentInterface::CHANNEL_REFACIL, $user);
    $this->container->get('rtm_core.payment_state_manager')->approve($payment, $user, [
      'transaction_id' => 'TX-REP-1',
      'gateway_cost' => '2000.00',
      'net_amount' => '148000.00',
    ]);
    $this->container->get('entity_type.manager')->getStorage('payment_transaction')->create([
      'payment_id' => $payment->id(),
      'operation' => PaymentTransactionInterface::OP_WEBHOOK,
      'gateway_status' => '2',
      'http_code' => 200,
    ])->save();

    // 2. Portfolio aging requests for CDA A across 4 buckets.
    $this->createReq((int) $cdaA->id(), (int) $user->id(), 'RTM-2026-700002', 'pago_7_dias', ServiceRequestInterface::STATUS_POR_PAGAR, '2026-12-12', '100000.00');
    $this->createReq((int) $cdaA->id(), (int) $user->id(), 'RTM-2026-700003', 'pago_7_dias', ServiceRequestInterface::STATUS_VENCIDA, '2026-12-05', '200000.00');
    $this->createReq((int) $cdaA->id(), (int) $user->id(), 'RTM-2026-700004', 'pago_7_dias', ServiceRequestInterface::STATUS_VENCIDA, '2026-11-25', '300000.00');
    $this->createReq((int) $cdaB->id(), (int) $user->id(), 'RTM-2026-700005', 'pago_7_dias', ServiceRequestInterface::STATUS_VENCIDA, '2026-11-01', '400000.00');

    // 3. Pending sin_metodo order.
    $this->createReq((int) $cdaB->id(), (int) $user->id(), 'RTM-2026-700006', 'sin_metodo', ServiceRequestInterface::STATUS_ORDEN_GENERADA, NULL, '50000.00');

    $reporting = $this->container->get('rtm_core.reporting');

    // Scoped to CDA A.
    $revA = $reporting->getRevenueByPeriod((int) $cdaA->id(), 'month');
    $this->assertCount(1, $revA);
    $this->assertSame(150000.0, $revA[0]['gross']);
    $this->assertSame(2000.0, $revA[0]['cost']);
    $this->assertSame(148000.0, $revA[0]['net']);

    $agingA = $reporting->getPortfolioAging((int) $cdaA->id(), $refDate);
    $this->assertSame(100000.0, $agingA['0_7']['balance']);
    $this->assertSame(200000.0, $agingA['8_15']['balance']);
    $this->assertSame(300000.0, $agingA['16_30']['balance']);
    $this->assertSame(0.0, $agingA['over_30']['balance']);

    // Global portfolio includes CDA B's 400,000 in >30 days.
    $agingGlobal = $reporting->getPortfolioAging(NULL, $refDate);
    $this->assertSame(400000.0, $agingGlobal['over_30']['balance']);

    $pendingOrders = $reporting->getPendingManualOrders();
    $this->assertCount(1, $pendingOrders);
    $this->assertSame('RTM-2026-700006', $pendingOrders[0]['request_number']);

    $reconciliation = $reporting->getRefacilReconciliation();
    $this->assertCount(1, $reconciliation);
    $this->assertSame('Conciliado', $reconciliation[0]['match_status']);

    $ranking = $reporting->getCdaRanking();
    $this->assertSame('CDA Uno', $ranking[0]['cda_name']);
    $this->assertSame(150000.0, $ranking[0]['approved_revenue']);
  }

  /**
   * Helper to create a service_request entity.
   */
  private function createReq(
    int $cdaId,
    int $uid,
    string $number,
    string $mode,
    string $status,
    ?string $dueDate,
    string $amount,
  ): ServiceRequestInterface {
    $req = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => $number,
      'cda_id' => $cdaId,
      'payment_mode' => $mode,
      'status' => $status,
      'due_date' => $dueDate,
      'amount' => $amount,
      'paid_amount' => '0.00',
      'vehicle_plate' => 'REP123',
      'holder_name' => 'Titular Reporte',
      'doc_type' => 'CC',
      'doc_number' => '123456',
      'uid' => $uid,
    ]);
    $req->save();
    return $req;
  }

}
