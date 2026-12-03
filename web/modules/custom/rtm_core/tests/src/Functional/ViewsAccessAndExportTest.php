<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies role-scoped Views listings, filters, and exports.
 */
#[Group('rtm_core')]
final class ViewsAccessAndExportTest extends BrowserTestBase {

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
    'better_exposed_filters',
    'views_bulk_operations',
    'views_data_export',
    'rtm_core',
  ];

  /**
   * Tests CDA vs Distribuidor scope, hidden filters, and export scope.
   */
  public function testViewsScopeFiltersAndExport(): void {
    $cdaA = RtmCda::create([
      'name' => 'CDA Alfa',
      'nit' => '900111222',
      'city' => 'Bogotá',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cdaA->save();

    $cdaB = RtmCda::create([
      'name' => 'CDA Beta',
      'nit' => '900333444',
      'city' => 'Cali',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cdaB->save();

    $userA = $this->drupalCreateUser([
      'view own service_request',
      'view own payment',
      'pay service_request',
    ]);
    $userA->addRole('cda_colaborador');
    $userA->set('cda_id', $cdaA->id());
    $userA->save();

    $distribuidor = $this->drupalCreateUser([
      'view any service_request',
      'view any payment',
      'administer rtm_cda',
    ]);
    $distribuidor->addRole('distribuidor');
    $distribuidor->save();

    $reqA = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-800001',
      'cda_id' => $cdaA->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'due_date' => '2026-12-20',
      'amount' => '150000.00',
      'paid_amount' => '0.00',
      'vehicle_plate' => 'AAA111',
      'holder_name' => 'Titular Alfa',
      'doc_type' => 'CC',
      'doc_number' => '111111',
      'uid' => $userA->id(),
    ]);
    $reqA->save();

    $reqB = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-800002',
      'cda_id' => $cdaB->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'due_date' => '2026-12-20',
      'amount' => '160000.00',
      'paid_amount' => '0.00',
      'vehicle_plate' => 'BBB222',
      'holder_name' => 'Titular Beta',
      'doc_type' => 'CC',
      'doc_number' => '222222',
      'uid' => $distribuidor->id(),
    ]);
    $reqB->save();

    $builder = $this->container->get('rtm_core.payment_builder');
    $payA = $builder->createForRequests([$reqA], PaymentInterface::CHANNEL_REFACIL, $userA);
    $payB = $builder->createForRequests([$reqB], PaymentInterface::CHANNEL_REFACIL, $distribuidor);

    // 1. CDA A sees only its own rows and does not see cda_id filter.
    $this->drupalLogin($userA);
    $this->drupalGet('/solicitudes');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('RTM-2026-800001');
    $this->assertSession()->pageTextNotContains('RTM-2026-800002');
    $this->assertSession()->fieldNotExists('cda_id');

    $this->drupalGet('/pagos');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains($payA->getPaymentNumber());
    $this->assertSession()->pageTextNotContains($payB->getPaymentNumber());
    $this->assertSession()->fieldNotExists('cda_id');

    // CSV export respects CDA scope.
    $this->drupalGet('/solicitudes/exportar.csv');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseContains('RTM-2026-800001');
    $this->assertSession()->responseNotContains('RTM-2026-800002');

    // 2. Distribuidor sees both CDAs and can filter by cda_id.
    $this->drupalLogin($distribuidor);
    $this->drupalGet('/solicitudes');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('RTM-2026-800001');
    $this->assertSession()->pageTextContains('RTM-2026-800002');
    $this->assertSession()->fieldExists('cda_id');

    $this->drupalGet('/solicitudes', ['query' => ['cda_id' => (string) $cdaB->id()]]);
    $this->assertSession()->pageTextNotContains('RTM-2026-800001');
    $this->assertSession()->pageTextContains('RTM-2026-800002');

    // XLSX export responds 200 with binary content.
    $this->drupalGet('/solicitudes/exportar.xlsx', ['query' => ['cda_id' => (string) $cdaB->id()]]);
    $this->assertSession()->statusCodeEquals(200);
  }

}
