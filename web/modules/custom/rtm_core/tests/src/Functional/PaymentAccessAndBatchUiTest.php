<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for payment ACL, immutability of payment_item, and batch UI.
 */
#[Group('rtm_core')]
final class PaymentAccessAndBatchUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * @var array<int, string>
   */
  protected static $modules = [
    'rtm_core',
  ];

  /**
   * Tests batch payment UI, CDA isolation (403), item immutability, and PDF.
   */
  public function testBatchPaymentIsolationImmutabilityAndPdf(): void {
    $cdaOne = RtmCda::create(['name' => 'CDA Pago Uno', 'nit' => '900111222-8', 'city' => 'Bogota', 'status' => TRUE]);
    $cdaOne->save();

    $cdaTwo = RtmCda::create(['name' => 'CDA Pago Dos', 'nit' => '900333444-9', 'city' => 'Cali', 'status' => TRUE]);
    $cdaTwo->save();

    $payerOne = User::create([
      'name' => 'payer_cda1',
      'mail' => 'payer_cda1@example.com',
      'pass' => 'TestPass123!',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cdaOne->id(),
    ]);
    $payerOne->save();
    $payerOne->passRaw = 'TestPass123!';

    $payerTwo = User::create([
      'name' => 'payer_cda2',
      'mail' => 'payer_cda2@example.com',
      'pass' => 'TestPass123!',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cdaTwo->id(),
    ]);
    $payerTwo->save();
    $payerTwo->passRaw = 'TestPass123!';

    $distribuidor = User::create([
      'name' => 'dist_payer',
      'mail' => 'dist_payer@example.com',
      'pass' => 'TestPass123!',
      'status' => 1,
      'roles' => ['distribuidor'],
    ]);
    $distribuidor->save();
    $distribuidor->passRaw = 'TestPass123!';

    $due = date('Y-m-d', strtotime('+5 days'));
    $reqA = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-000501',
      'uid' => $payerOne->id(),
      'cda_id' => $cdaOne->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'due_date' => $due,
      'amount' => '200000.00',
      'paid_amount' => '0.00',
      'rate_source' => 'vehicle_type_table',
      'rate_reference' => '1',
      'vehicle_plate' => 'BBB111',
      'holder_doc_type' => 'CC',
      'holder_doc_number' => '101010',
      'holder_name' => 'Titular A',
      'holder_email' => 'a@example.com',
      'holder_phone' => '3001112233',
      'scheduled_date' => date('Y-m-d'),
    ]);
    $reqA->save();

    $reqB = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-000502',
      'uid' => $payerOne->id(),
      'cda_id' => $cdaOne->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'due_date' => $due,
      'amount' => '150000.00',
      'paid_amount' => '0.00',
      'rate_source' => 'vehicle_type_table',
      'rate_reference' => '2',
      'vehicle_plate' => 'CCC222',
      'holder_doc_type' => 'CC',
      'holder_doc_number' => '202020',
      'holder_name' => 'Titular B',
      'holder_email' => 'b@example.com',
      'holder_phone' => '3001112244',
      'scheduled_date' => date('Y-m-d'),
    ]);
    $reqB->save();

    // 1. Payer from CDA 1 pays both requests via /solicitudes/por-pagar.
    $this->drupalLogin($payerOne);
    $this->drupalGet('/solicitudes/por-pagar');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([
      'requests[' . $reqA->id() . ']' => TRUE,
      'requests[' . $reqB->id() . ']' => TRUE,
    ], 'Pagar seleccionadas');

    // Redirected to FakeGateway checkout -> follow return link to approve.
    $this->assertSession()->linkExists('Continuar y consultar resultado del pago');
    $this->clickLink('Continuar y consultar resultado del pago');

    $paymentStorage = $this->container->get('entity_type.manager')->getStorage('payment');
    $paymentStorage->resetCache();
    $paymentIds = $paymentStorage->getQuery()->accessCheck(FALSE)->execute();
    $this->assertCount(1, $paymentIds);
    /** @var \Drupal\rtm_core\Entity\PaymentInterface $payment */
    $payment = $paymentStorage->load(reset($paymentIds));
    $this->assertSame(PaymentInterface::STATUS_APROBADO, $payment->getStatus());
    $this->assertSame('350000.00', $payment->getTotalAmount());

    // Collaborator does NOT see gateway_cost or net_amount on /pagos/{id}.
    $this->assertSession()->pageTextContains($payment->getPaymentNumber());
    $this->assertSession()->pageTextNotContains('Costo pasarela (Distribuidor)');
    $this->assertSession()->pageTextNotContains('Neto recibido (Distribuidor)');
    $this->assertSession()->pageTextContains('RTM-2026-000501');
    $this->assertSession()->pageTextContains('RTM-2026-000502');

    // Collaborator cannot edit a payment_item amount (403 on edit route + ACL).
    $itemStorage = $this->container->get('entity_type.manager')->getStorage('payment_item');
    $itemIds = $itemStorage->getQuery()->accessCheck(FALSE)->condition('payment_id', $payment->id())->execute();
    $this->assertCount(2, $itemIds);
    /** @var \Drupal\rtm_core\Entity\PaymentItemInterface $firstItem */
    $firstItem = $itemStorage->load(reset($itemIds));
    $this->assertFalse($firstItem->get('amount')->access('edit', $payerOne));
    $this->drupalGet('/pagos/linea/' . $firstItem->id() . '/edit');
    $this->assertSession()->statusCodeEquals(403);

    // Download receipt PDF via Entity Print + dompdf.
    $this->drupalGet('/pagos/' . $payment->id() . '/comprobante');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringStartsWith('%PDF-', (string) $this->getSession()->getPage()->getContent());
    $this->drupalLogout();

    // 2. CDA 2 user gets 403 on CDA 1 payment and does not see it in list.
    $this->drupalLogin($payerTwo);
    $this->drupalGet('/pagos/' . $payment->id());
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/pagos');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains($payment->getPaymentNumber());
    $this->drupalLogout();

    // 3. Distribuidor sees gateway_cost and net_amount, cannot edit item.
    $this->drupalLogin($distribuidor);
    $this->drupalGet('/pagos/' . $payment->id());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Costo pasarela (Distribuidor)');
    $this->assertSession()->pageTextContains('Neto recibido (Distribuidor)');
    $this->assertFalse($firstItem->get('amount')->access('edit', $distribuidor));
  }

}
