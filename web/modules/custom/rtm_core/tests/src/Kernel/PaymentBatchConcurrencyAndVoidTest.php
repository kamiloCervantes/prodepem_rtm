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
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Verifies M:N batch payments, concurrency locks, balance recalc, and void.
 */
#[Group('rtm_core')]
final class PaymentBatchConcurrencyAndVoidTest extends KernelTestBase {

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
   * Helper creating a saved service_request.
   */
  private function createRequest(
    int $cdaId,
    int $uid,
    string $number,
    string $dueDate,
    string $amount = '310000.00',
  ): ServiceRequestInterface {
    $req = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => $number,
      'uid' => $uid,
      'cda_id' => $cdaId,
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'due_date' => $dueDate,
      'amount' => $amount,
      'paid_amount' => '0.00',
      'rate_source' => 'vehicle_type_table',
      'rate_reference' => '1',
      'vehicle_plate' => 'ABC12' . substr($number, -1),
      'holder_doc_type' => 'CC',
      'holder_doc_number' => '100200300',
      'holder_name' => 'Titular Test',
      'holder_email' => 'titular@example.com',
      'holder_phone' => '3001112233',
      'scheduled_date' => '2026-06-15',
    ]);
    $req->save();
    return $req;
  }

  /**
   * Tests batch payment of 3 requests, bidirectional lookup, and void recalc.
   */
  public function testBatchPaymentOfThreeAndVoidRecalculation(): void {
    $cda = RtmCda::create([
      'name' => 'CDA Batch Test',
      'nit' => '900777888-1',
      'city' => 'Bogota',
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    User::create(['name' => 'root_u', 'mail' => 'root@example.com', 'status' => 1])->save();
    $actor = User::create([
      'name' => 'batch_payer',
      'mail' => 'batch@example.com',
      'status' => 1,
      'roles' => ['distribuidor'],
      'cda_id' => $cda->id(),
    ]);
    $actor->save();

    $futureDue = date('Y-m-d', strtotime('+5 days'));
    $pastDue = date('Y-m-d', strtotime('-2 days'));

    $r1 = $this->createRequest((int) $cda->id(), (int) $actor->id(), 'RTM-2026-000101', $futureDue);
    $r2 = $this->createRequest((int) $cda->id(), (int) $actor->id(), 'RTM-2026-000102', $pastDue);
    $r3 = $this->createRequest((int) $cda->id(), (int) $actor->id(), 'RTM-2026-000103', $futureDue);

    /** @var \Drupal\rtm_core\Service\PaymentBuilder $builder */
    $builder = $this->container->get('rtm_core.payment_builder');
    /** @var \Drupal\rtm_core\Service\PaymentStateManager $stateManager */
    $stateManager = $this->container->get('rtm_core.payment_state_manager');
    /** @var \Drupal\rtm_core\Service\CreditQuotaService $quotaService */
    $quotaService = $this->container->get('rtm_core.credit_quota');

    $this->assertSame(930000.0, $quotaService->getUsedCredit((int) $cda->id()));

    $payment = $builder->createForRequests([$r1, $r2, $r3], PaymentInterface::CHANNEL_REFACIL, $actor);
    $this->assertSame('930000.00', $payment->getTotalAmount());

    $linkedRequests = $builder->loadPaymentRequests((int) $payment->id());
    $this->assertCount(3, $linkedRequests);
    foreach ([$r1, $r2, $r3] as $req) {
      $payments = $builder->loadRequestPayments((int) $req->id());
      $this->assertArrayHasKey((int) $payment->id(), $payments);
    }

    $stateManager->approve($payment, $actor, [
      'transaction_id' => 'TX-BATCH-1',
      'gateway_cost' => '2500.00',
    ]);

    $this->assertSame(PaymentInterface::STATUS_APROBADO, $payment->getStatus());
    $this->assertSame(0.0, $quotaService->getUsedCredit((int) $cda->id()));

    $reqStorage = $this->container->get('entity_type.manager')->getStorage('service_request');
    $reqStorage->resetCache();
    foreach ([$r1->id(), $r2->id(), $r3->id()] as $id) {
      /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface $loaded */
      $loaded = $reqStorage->load($id);
      $this->assertSame(ServiceRequestInterface::STATUS_PAGADA, $loaded->getStatus());
      $this->assertSame('310000.00', $loaded->getPaidAmount());
      $this->assertSame('0.00', $loaded->getBalance());
    }

    // Voiding requires a non-empty reason.
    $voidRejected = FALSE;
    try {
      $stateManager->void($payment, '   ', $actor);
    }
    catch (\InvalidArgumentException) {
      $voidRejected = TRUE;
    }
    $this->assertTrue($voidRejected);

    // Void with valid reason restores por_pagar / vencida and restores credit.
    $stateManager->void($payment, 'Reverso bancario', $actor);
    $this->assertSame(PaymentInterface::STATUS_ANULADO, $payment->getStatus());

    $reqStorage->resetCache();
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface $reloaded1 */
    $reloaded1 = $reqStorage->load($r1->id());
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface $reloaded2 */
    $reloaded2 = $reqStorage->load($r2->id());
    $this->assertSame(ServiceRequestInterface::STATUS_POR_PAGAR, $reloaded1->getStatus());
    $this->assertSame(ServiceRequestInterface::STATUS_VENCIDA, $reloaded2->getStatus());
    $this->assertSame('0.00', $reloaded1->getPaidAmount());
    $this->assertSame('310000.00', $reloaded1->getBalance());
    $this->assertSame(930000.0, $quotaService->getUsedCredit((int) $cda->id()));
  }

  /**
   * Tests concurrent lock and in-flight prevention on the same request.
   */
  public function testConcurrentPaymentCreationBlocked(): void {
    $cda = RtmCda::create(['name' => 'CDA Lock', 'nit' => '900999888-1', 'city' => 'Cali', 'status' => TRUE]);
    $cda->save();

    $actor = User::create([
      'name' => 'lock_payer',
      'mail' => 'lock@example.com',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cda->id(),
    ]);
    $actor->save();

    $request = $this->createRequest((int) $cda->id(), (int) $actor->id(), 'RTM-2026-000201', date('Y-m-d', strtotime('+5 days')));

    /** @var \Drupal\rtm_core\Service\PaymentBuilder $builder */
    $builder = $this->container->get('rtm_core.payment_builder');

    // Simulate a second concurrent worker holding the lock in semaphore table.
    $otherWorkerLock = new DatabaseLockBackend($this->container->get('database'));
    $lockName = 'rtm_core_pay_request_' . $request->id();
    $this->assertTrue($otherWorkerLock->acquire($lockName, 30.0));

    $lockBlocked = FALSE;
    try {
      $builder->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $actor);
    }
    catch (\RuntimeException) {
      $lockBlocked = TRUE;
    }
    finally {
      $otherWorkerLock->release($lockName);
    }
    $this->assertTrue($lockBlocked, 'Second payment creation while lock is held must fail.');

    // Create first in-flight payment cleanly; second creation must fail too.
    $firstPayment = $builder->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $actor);
    $this->assertNotNull($firstPayment->id());

    $this->expectException(\RuntimeException::class);
    $builder->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $actor);
  }

}
