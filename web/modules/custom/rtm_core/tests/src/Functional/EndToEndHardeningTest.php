<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies role x route permission matrix, audit trail, and hardening rules.
 */
#[Group('rtm_core')]
final class EndToEndHardeningTest extends BrowserTestBase {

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
    'rtm_core',
  ];

  /**
   * Tests the role x route access matrix and /admin/rtm/auditoria.
   */
  public function testPermissionMatrixAndAuditTrail(): void {
    $cda = RtmCda::create([
      'name' => 'CDA Hardening',
      'nit' => '900444555',
      'city' => 'Bogotá',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $colaborador = $this->drupalCreateUser([
      'access rtm dashboard',
      'access rtm reports',
      'view own service_request',
      'view own payment',
    ]);
    $colaborador->addRole('cda_colaborador');
    $colaborador->set('cda_id', $cda->id());
    $colaborador->save();

    $cdaAdmin = $this->drupalCreateUser([
      'access rtm dashboard',
      'access rtm reports',
      'view own service_request',
      'view own payment',
      'manage own organization users',
    ]);
    $cdaAdmin->addRole('cda_admin');
    $cdaAdmin->set('cda_id', $cda->id());
    $cdaAdmin->save();

    $distribuidor = $this->drupalCreateUser([
      'access rtm dashboard',
      'access rtm reports',
      'view any service_request',
      'view any payment',
      'administer rtm_cda',
      'register manual payment',
      'update service_request progress',
    ]);
    $distribuidor->addRole('distribuidor');
    $distribuidor->save();

    $request = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => 'RTM-2026-500001',
      'cda_id' => $cda->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_PAGADA,
      'amount' => '150000.00',
      'paid_amount' => '150000.00',
      'vehicle_plate' => 'AUD001',
      'holder_name' => 'Titular Auditoria',
      'doc_type' => 'CC',
      'doc_number' => '123456',
      'uid' => $colaborador->id(),
    ]);
    $request->save();

    $this->container->get('rtm_core.request_state_manager')->transition(
      $request,
      ServiceRequestInterface::STATUS_EN_PROCESO,
      $distribuidor,
      'Inicio revisión técnica.',
    );

    // 1. Anonymous cannot access internal RTM routes.
    foreach (['/panel', '/solicitudes', '/pagos', '/admin/rtm/cda', '/admin/rtm/auditoria'] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }

    // 2. Colaborador cannot access restricted org/manual/admin/audit routes.
    $this->drupalLogin($colaborador);
    foreach (['/organizacion/usuarios', '/pagos/manual', '/admin/rtm/cda', '/admin/rtm/auditoria'] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }

    // 3. CDA admin accesses org users (200) but not admin/audit (403).
    $this->drupalLogin($cdaAdmin);
    $this->drupalGet('/organizacion/usuarios');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('/admin/rtm/cda');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/admin/rtm/auditoria');
    $this->assertSession()->statusCodeEquals(403);

    // 4. Distribuidor accesses /admin/rtm/auditoria and sees revision log.
    $this->drupalLogin($distribuidor);
    $this->drupalGet('/admin/rtm/auditoria');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('RTM-2026-500001');
    $this->assertSession()->pageTextContains('Inicio revisión técnica.');
  }

}
