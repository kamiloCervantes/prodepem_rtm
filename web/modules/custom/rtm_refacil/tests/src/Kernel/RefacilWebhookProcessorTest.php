<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_refacil\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Verifies Refácil webhook processing, idempotency, and amount mismatch rules.
 */
#[Group('rtm_refacil')]
final class RefacilWebhookProcessorTest extends KernelTestBase {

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
    'key',
    'rtm_core',
    'rtm_refacil',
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
    $this->installConfig(['user', 'filter', 'key', 'rtm_core', 'rtm_refacil']);
  }

  /**
   * Tests approval and idempotency when the same approved webhook repeats.
   */
  public function testRepeatedApprovedWebhookIsIdempotent(): void {
    [$payment, $request] = $this->createPendingPayment('150000.00');
    $processor = $this->container->get('rtm_refacil.webhook_processor');

    $payload = [
      'reference1' => $payment->getGatewayReference(),
      'referenceKey' => 'REF-KEY-1',
      'status' => 2,
      'realAmount' => '150000',
      'amount' => '148000',
      'cost' => '2000',
      'updatedAt' => '2026-12-03T15:00:00Z',
    ];

    $this->assertSame('approved', $processor->processPayload($payload));
    $this->assertSame('already_approved', $processor->processPayload($payload));

    $paymentStorage = $this->container->get('entity_type.manager')->getStorage('payment');
    $paymentStorage->resetCache([$payment->id()]);
    $reloadedPayment = $paymentStorage->load($payment->id());
    $this->assertInstanceOf(PaymentInterface::class, $reloadedPayment);
    $this->assertSame(PaymentInterface::STATUS_APROBADO, $reloadedPayment->getStatus());
    $this->assertSame('2000.00', $reloadedPayment->getGatewayCost());
    $this->assertSame('148000.00', $reloadedPayment->getNetAmount());

    $reqStorage = $this->container->get('entity_type.manager')->getStorage('service_request');
    $reqStorage->resetCache([$request->id()]);
    $reloadedReq = $reqStorage->load($request->id());
    $this->assertInstanceOf(ServiceRequestInterface::class, $reloadedReq);
    $this->assertSame(ServiceRequestInterface::STATUS_PAGADA, $reloadedReq->getStatus());
    $this->assertSame('150000.00', $reloadedReq->getPaidAmount());

    $txIds = $this->container->get('entity_type.manager')
      ->getStorage('payment_transaction')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('payment_id', $payment->id())
      ->execute();
    $this->assertCount(2, $txIds);
  }

  /**
   * Tests that a realAmount mismatch puts the payment into en_revision.
   */
  public function testAmountMismatchMarksPaymentInRevision(): void {
    [$payment, $request] = $this->createPendingPayment('200000.00');
    $processor = $this->container->get('rtm_refacil.webhook_processor');

    $outcome = $processor->processPayload([
      'reference1' => $payment->getGatewayReference(),
      'referenceKey' => 'REF-KEY-MISMATCH',
      'status' => 2,
      'realAmount' => '195000',
      'amount' => '193000',
      'cost' => '2000',
    ]);

    $this->assertSame('in_revision', $outcome);

    $paymentStorage = $this->container->get('entity_type.manager')->getStorage('payment');
    $paymentStorage->resetCache([$payment->id()]);
    $reloadedPayment = $paymentStorage->load($payment->id());
    $this->assertInstanceOf(PaymentInterface::class, $reloadedPayment);
    $this->assertSame(PaymentInterface::STATUS_EN_REVISION, $reloadedPayment->getStatus());

    $reqStorage = $this->container->get('entity_type.manager')->getStorage('service_request');
    $reqStorage->resetCache([$request->id()]);
    $reloadedReq = $reqStorage->load($request->id());
    $this->assertInstanceOf(ServiceRequestInterface::class, $reloadedReq);
    $this->assertSame(ServiceRequestInterface::STATUS_POR_PAGAR, $reloadedReq->getStatus());
    $this->assertSame('0.00', $reloadedReq->getPaidAmount());
  }

  /**
   * Tests rejected (0/3) and expired (5) webhook status transitions.
   */
  public function testRejectedAndExpiredWebhooks(): void {
    [$rejectedPayment] = $this->createPendingPayment('100000.00');
    [$expiredPayment] = $this->createPendingPayment('120000.00');
    $processor = $this->container->get('rtm_refacil.webhook_processor');

    $this->assertSame('failed', $processor->processPayload([
      'reference1' => $rejectedPayment->getGatewayReference(),
      'referenceKey' => 'REF-REJ',
      'status' => 3,
      'error' => ['code' => 'E01', 'message' => 'Fondos insuficientes'],
    ]));

    $this->assertSame('failed', $processor->processPayload([
      'reference1' => $expiredPayment->getGatewayReference(),
      'referenceKey' => 'REF-EXP',
      'status' => 5,
    ]));

    $paymentStorage = $this->container->get('entity_type.manager')->getStorage('payment');
    $paymentStorage->resetCache([$rejectedPayment->id(), $expiredPayment->id()]);

    $loadedRej = $paymentStorage->load($rejectedPayment->id());
    $loadedExp = $paymentStorage->load($expiredPayment->id());
    $this->assertInstanceOf(PaymentInterface::class, $loadedRej);
    $this->assertInstanceOf(PaymentInterface::class, $loadedExp);
    $this->assertSame(PaymentInterface::STATUS_RECHAZADO, $loadedRej->getStatus());
    $this->assertSame('[E01] Fondos insuficientes', $loadedRej->getVoidReason());
    $this->assertSame(PaymentInterface::STATUS_EXPIRADO, $loadedExp->getStatus());
  }

  /**
   * Creates a CDA, user, service_request, and in_proceso payment.
   *
   * @return array{0: \Drupal\rtm_core\Entity\PaymentInterface, 1: \Drupal\rtm_core\Entity\ServiceRequestInterface}
   *   The created payment and service request.
   */
  private function createPendingPayment(string $amount): array {
    $cda = RtmCda::create([
      'name' => 'CDA Prueba ' . uniqid(),
      'nit' => '900' . random_int(100000, 999999),
      'city' => 'Bogotá',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $user = User::create([
      'name' => 'user_' . uniqid(),
      'mail' => uniqid() . '@example.com',
      'status' => 1,
      'cda_id' => $cda->id(),
    ]);
    $user->save();

    $request = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-' . random_int(100000, 999999),
      'cda_id' => $cda->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'amount' => $amount,
      'paid_amount' => '0.00',
      'vehicle_plate' => 'ABC123',
      'holder_name' => 'Titular Prueba',
      'doc_type' => 'CC',
      'doc_number' => '123456789',
      'uid' => $user->id(),
    ]);
    $request->save();

    $paymentBuilder = $this->container->get('rtm_core.payment_builder');
    $payment = $paymentBuilder->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $user);
    $this->container->get('rtm_core.payment_state_manager')->markInProgress($payment, 'TX-INIT-' . $payment->id());

    return [$payment, $request];
  }

}
