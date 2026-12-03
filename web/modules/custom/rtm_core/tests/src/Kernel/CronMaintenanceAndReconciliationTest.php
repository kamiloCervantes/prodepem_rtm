<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Event\PaymentReminderEvent;
use Drupal\rtm_core\Exception\CreditRuleViolationException;
use Drupal\rtm_core\Plugin\PaymentGateway\FakeGateway;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Verifies daily overdue/reminder cron tasks and payment reconciliation.
 */
#[Group('rtm_core')]
final class CronMaintenanceAndReconciliationTest extends KernelTestBase {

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
   * Tests 7-day due_date reminders, D+8 overdue block, and unlock on payment.
   */
  public function testOverdueBlocksAndPayingUnblocks(): void {
    [$cda, $user] = $this->createCdaAndUser();
    $tz = new \DateTimeZone('America/Bogota');
    $createdDay = new \DateTimeImmutable('2026-12-01 10:00:00', $tz);

    $stateManager = $this->container->get('rtm_core.request_state_manager');
    $initial = $stateManager->resolveInitialState('pago_7_dias', $createdDay);
    $this->assertSame(ServiceRequestInterface::STATUS_POR_PAGAR, $initial['status']);
    $this->assertSame('2026-12-08', $initial['due_date']);

    $request = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-900001',
      'cda_id' => $cda->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => $initial['status'],
      'due_date' => $initial['due_date'],
      'amount' => '180000.00',
      'paid_amount' => '0.00',
      'vehicle_plate' => 'XYZ123',
      'holder_name' => 'Titular Cron',
      'doc_type' => 'CC',
      'doc_number' => '100200300',
      'uid' => $user->id(),
    ]);
    $request->save();

    $dispatchedEvents = [];
    $this->container->get('event_dispatcher')->addListener(
      PaymentReminderEvent::EVENT_NAME,
      static function (PaymentReminderEvent $event) use (&$dispatchedEvents): void {
        $dispatchedEvents[] = $event->reminderType;
      },
    );

    $maintenance = $this->container->get('rtm_core.request_maintenance');

    // D+5 (2 days before due_date): 2-day reminder dispatched once.
    $res2d = $maintenance->processOverdueAndReminders(new \DateTimeImmutable('2026-12-06 08:00:00', $tz));
    $this->assertSame(0, $res2d['overdue']);
    $this->assertSame(1, $res2d['reminders_2d']);
    $this->assertSame([PaymentReminderEvent::TYPE_DUE_IN_2_DAYS], $dispatchedEvents);

    // Re-running on same day must not duplicate reminders.
    $res2dRepeat = $maintenance->processOverdueAndReminders(new \DateTimeImmutable('2026-12-06 18:00:00', $tz));
    $this->assertSame(0, $res2dRepeat['reminders_2d']);

    // D+7 (due_date): same-day reminder dispatched, still por_pagar.
    $resToday = $maintenance->processOverdueAndReminders(new \DateTimeImmutable('2026-12-08 08:00:00', $tz));
    $this->assertSame(0, $resToday['overdue']);
    $this->assertSame(1, $resToday['reminders_today']);

    // D+8 (past due_date): transitions to vencida and blocks new 7-day credit.
    $resOverdue = $maintenance->processOverdueAndReminders(new \DateTimeImmutable('2026-12-09 00:05:00', $tz));
    $this->assertSame(1, $resOverdue['overdue']);

    $reqStorage = $this->container->get('entity_type.manager')->getStorage('service_request');
    $reqStorage->resetCache([$request->id()]);
    $reloaded = $reqStorage->load($request->id());
    $this->assertInstanceOf(ServiceRequestInterface::class, $reloaded);
    $this->assertSame(ServiceRequestInterface::STATUS_VENCIDA, $reloaded->getStatus());

    $quota = $this->container->get('rtm_core.credit_quota');
    $blocked = FALSE;
    try {
      $quota->assertCanUseCredit($cda, 100000.0);
    }
    catch (CreditRuleViolationException) {
      $blocked = TRUE;
    }
    $this->assertTrue($blocked, 'CDA with vencida request must be blocked from new 7-day credit.');

    // Paying the overdue request unblocks 7-day credit.
    $payment = $this->container->get('rtm_core.payment_builder')
      ->createForRequests([$reloaded], PaymentInterface::CHANNEL_REFACIL, $user);
    $this->container->get('rtm_core.payment_state_manager')->approve($payment, $user);

    $quota->assertCanUseCredit($cda, 100000.0);
  }

  /**
   * Tests reconciliation approves stale in_proceso payment without webhook.
   */
  public function testReconciliationAppliesApprovedWithoutWebhook(): void {
    [$cda, $user] = $this->createCdaAndUser();

    $request = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-900002',
      'cda_id' => $cda->id(),
      'payment_mode' => 'prepago',
      'status' => ServiceRequestInterface::STATUS_PENDIENTE_PAGO,
      'amount' => '140000.00',
      'paid_amount' => '0.00',
      'vehicle_plate' => 'REC001',
      'holder_name' => 'Titular Conciliacion',
      'doc_type' => 'CC',
      'doc_number' => '99887766',
      'uid' => $user->id(),
    ]);
    $request->save();

    $nowTs = $this->container->get('datetime.time')->getRequestTime();
    $payment = $this->container->get('rtm_core.payment_builder')
      ->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $user);
    $this->container->get('rtm_core.payment_state_manager')->markInProgress($payment, 'FAKE-TX-1');
    $payment->set('created', $nowTs - (35 * 60));
    $payment->save();

    $this->container->get('state')->set(FakeGateway::STATE_OUTCOME_KEY, PaymentInterface::STATUS_APROBADO);

    $counters = $this->container->get('rtm_core.payment_reconciliation')
      ->reconcileAndExpire(new \DateTimeImmutable('@' . $nowTs));

    $this->assertSame(1, $counters['reconciled']);
    $this->assertSame(1, $counters['approved']);
    $this->assertSame(0, $counters['expired']);

    $paymentStorage = $this->container->get('entity_type.manager')->getStorage('payment');
    $paymentStorage->resetCache([$payment->id()]);
    $reloadedPayment = $paymentStorage->load($payment->id());
    $this->assertInstanceOf(PaymentInterface::class, $reloadedPayment);
    $this->assertSame(PaymentInterface::STATUS_APROBADO, $reloadedPayment->getStatus());

    $reqStorage = $this->container->get('entity_type.manager')->getStorage('service_request');
    $reqStorage->resetCache([$request->id()]);
    $reloadedRequest = $reqStorage->load($request->id());
    $this->assertInstanceOf(ServiceRequestInterface::class, $reloadedRequest);
    $this->assertSame(ServiceRequestInterface::STATUS_PAGADA, $reloadedRequest->getStatus());
  }

  /**
   * Tests expired links transition to expirado and allow retrying payment.
   */
  public function testExpiredPaymentLinkAllowsRetry(): void {
    [$cda, $user] = $this->createCdaAndUser();

    $request = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-900003',
      'cda_id' => $cda->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'due_date' => '2026-12-20',
      'amount' => '160000.00',
      'paid_amount' => '0.00',
      'vehicle_plate' => 'EXP001',
      'holder_name' => 'Titular Expirado',
      'doc_type' => 'CC',
      'doc_number' => '44556677',
      'uid' => $user->id(),
    ]);
    $request->save();

    $nowTs = $this->container->get('datetime.time')->getRequestTime();
    $payment = $this->container->get('rtm_core.payment_builder')
      ->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $user);
    $this->container->get('rtm_core.payment_state_manager')->markInProgress($payment, 'FAKE-TX-EXP');
    $payment->set('created', $nowTs - (75 * 60));
    $payment->save();

    $this->container->get('state')->set(FakeGateway::STATE_OUTCOME_KEY, PaymentInterface::STATUS_EN_PROCESO);

    $counters = $this->container->get('rtm_core.payment_reconciliation')
      ->reconcileAndExpire(new \DateTimeImmutable('@' . $nowTs));

    $this->assertSame(1, $counters['expired']);

    $paymentStorage = $this->container->get('entity_type.manager')->getStorage('payment');
    $paymentStorage->resetCache([$payment->id()]);
    $reloadedPayment = $paymentStorage->load($payment->id());
    $this->assertInstanceOf(PaymentInterface::class, $reloadedPayment);
    $this->assertSame(PaymentInterface::STATUS_EXPIRADO, $reloadedPayment->getStatus());

    // A new retry payment can now be created for the same service request.
    $retryPayment = $this->container->get('rtm_core.payment_builder')
      ->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $user);
    $this->assertNotSame($payment->id(), $retryPayment->id());
  }

  /**
   * Creates a test CDA organization and active user.
   *
   * @return array{0: \Drupal\rtm_core\Entity\RtmCda, 1: \Drupal\user\Entity\User}
   *   The CDA and user entities.
   */
  private function createCdaAndUser(): array {
    $cda = RtmCda::create([
      'name' => 'CDA Cron ' . uniqid(),
      'nit' => '901' . random_int(100000, 999999),
      'city' => 'Medellín',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $user = User::create([
      'name' => 'cron_user_' . uniqid(),
      'mail' => uniqid() . '@example.com',
      'status' => 1,
      'cda_id' => $cda->id(),
    ]);
    $user->save();

    return [$cda, $user];
  }

}
