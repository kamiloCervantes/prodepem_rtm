<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Event\PaymentReminderEvent;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Verifies queued email notifications for all RTM events and standard mail.
 */
#[Group('rtm_core')]
final class NotificationDeliveryTest extends KernelTestBase {

  use AssertMailTrait;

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
    $this->installConfig(['system', 'user', 'filter', 'rtm_core']);

    $this->config('system.mail')
      ->set('interface.default', 'test_mail_collector')
      ->save();
  }

  /**
   * Tests queued notifications for requests, payments, reminders, and alerts.
   */
  public function testAllEventsEnqueueAndDeliverToCorrectRecipients(): void {
    $cda = RtmCda::create([
      'name' => 'CDA Mail',
      'nit' => '900777888',
      'city' => 'Bogotá',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $creator = User::create([
      'name' => 'creator_mail',
      'mail' => 'creator@example.com',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cda->id(),
    ]);
    $creator->save();

    $cdaAdmin = User::create([
      'name' => 'admin_mail',
      'mail' => 'cda-admin@example.com',
      'status' => 1,
      'roles' => ['cda_admin'],
      'cda_id' => $cda->id(),
    ]);
    $cdaAdmin->save();

    $distribuidor = User::create([
      'name' => 'dist_mail',
      'mail' => 'distribuidor@example.com',
      'status' => 1,
      'roles' => ['distribuidor'],
    ]);
    $distribuidor->save();

    // 1. Request created -> creator + cda_admin.
    $request = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-600001',
      'cda_id' => $cda->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'due_date' => '2026-12-20',
      'amount' => '150000.00',
      'paid_amount' => '0.00',
      'vehicle_plate' => 'MAI001',
      'holder_name' => 'Titular Mail',
      'doc_type' => 'CC',
      'doc_number' => '123456',
      'uid' => $creator->id(),
    ]);
    $request->save();

    // 2. Reminder events.
    $dispatcher = $this->container->get('event_dispatcher');
    $dispatcher->dispatch(
      new PaymentReminderEvent($request, PaymentReminderEvent::TYPE_DUE_IN_2_DAYS, '2026-12-20', 2),
      PaymentReminderEvent::EVENT_NAME,
    );
    $dispatcher->dispatch(
      new PaymentReminderEvent($request, PaymentReminderEvent::TYPE_DUE_TODAY, '2026-12-20', 0),
      PaymentReminderEvent::EVENT_NAME,
    );

    // 3. Payment in_revision -> alert to distribuidor.
    $builder = $this->container->get('rtm_core.payment_builder');
    $payState = $this->container->get('rtm_core.payment_state_manager');
    $payment1 = $builder->createForRequests([$request], PaymentInterface::CHANNEL_REFACIL, $creator);
    $payState->markInProgress($payment1, 'TX-REV-1');
    $payState->markInRevision($payment1, 'TX-REV-1');

    // 4. Payment approved -> creator + cda_admin, then progress transitions.
    $payState->approve($payment1, $distribuidor);
    $reqState = $this->container->get('rtm_core.request_state_manager');
    $reqState->transition($request, ServiceRequestInterface::STATUS_EN_PROCESO, $distribuidor);
    $reqState->transition($request, ServiceRequestInterface::STATUS_FINALIZADA, $distribuidor);

    // Drain notification queue via worker.
    $queue = $this->container->get('queue')->get('rtm_core_notification_queue');
    $worker = $this->container->get('plugin.manager.queue_worker')->createInstance('rtm_core_notification_queue');
    while (is_object($item = $queue->claimItem())) {
      $worker->processItem($item->data);
      $queue->deleteItem($item);
    }

    $mails = $this->getMails();
    $this->assertNotEmpty($mails);

    $subjectsByRecipient = [];
    foreach ($mails as $mail) {
      $subjectsByRecipient[$mail['to']][] = $mail['subject'];
    }

    $this->assertArrayHasKey('creator@example.com', $subjectsByRecipient);
    $this->assertArrayHasKey('cda-admin@example.com', $subjectsByRecipient);
    $this->assertArrayHasKey('distribuidor@example.com', $subjectsByRecipient);

    $this->assertContains('Solicitud creada: RTM-2026-600001', $subjectsByRecipient['creator@example.com']);
    $this->assertContains('Solicitud creada: RTM-2026-600001', $subjectsByRecipient['cda-admin@example.com']);
    $this->assertContains('Pago aprobado: ' . $payment1->getPaymentNumber(), $subjectsByRecipient['creator@example.com']);
    $this->assertContains('Alerta: pago en revisión ' . $payment1->getPaymentNumber(), $subjectsByRecipient['distribuidor@example.com']);
    $this->assertContains('Solicitud en proceso: RTM-2026-600001', $subjectsByRecipient['creator@example.com']);
    $this->assertContains('Solicitud finalizada: RTM-2026-600001', $subjectsByRecipient['creator@example.com']);

    // 5. Standard Drupal mail (non-RTM) continues dispatching cleanly.
    $stdResult = $this->container->get('plugin.manager.mail')->mail(
      'rtm_core',
      'standard_check',
      'webform-test@example.com',
      'es',
      ['subject' => 'Prueba Webform estándar', 'body' => 'Contenido de prueba'],
    );
    $this->assertTrue((bool) ($stdResult['result'] ?? FALSE));
  }

}
