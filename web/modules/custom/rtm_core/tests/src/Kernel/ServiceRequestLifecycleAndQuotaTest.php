<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequest;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Exception\CreditRuleViolationException;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies credit quota, overdue blocking, transitions, and request bundles.
 */
#[Group('rtm_core')]
final class ServiceRequestLifecycleAndQuotaTest extends KernelTestBase {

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
  protected function setUp(): void {
    parent::setUp();

    $this->installSchema('rtm_core', ['rtm_core_sequences']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('rtm_cda');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('service_request');
    $this->installConfig(['user', 'filter', 'rtm_core']);
  }

  /**
   * Tests 7-day credit limit math (1,000,000 limit - 800,000 used) and overdue.
   */
  public function testCreditQuotaAndOverdueBlock(): void {
    $cda = RtmCda::create([
      'name' => 'CDA Cupo Test',
      'nit' => '900888777-1',
      'city' => 'Bogota',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $owner = User::create([
      'name' => 'quota_user',
      'mail' => 'quota@example.com',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cda->id(),
    ]);
    $owner->save();

    /** @var \Drupal\rtm_core\Service\RequestNumberGenerator $generator */
    $generator = $this->container->get('rtm_core.request_number_generator');
    $num1 = $generator->generate('rtm', new \DateTimeImmutable('2026-06-01'));
    $num2 = $generator->generate('rtm', new \DateTimeImmutable('2026-06-01'));
    $this->assertSame('RTM-2026-000001', $num1);
    $this->assertSame('RTM-2026-000002', $num2);

    $request = ServiceRequest::create([
      'type' => 'rtm',
      'request_number' => $num1,
      'uid' => $owner->id(),
      'cda_id' => $cda->id(),
      'payment_mode' => 'pago_7_dias',
      'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
      'amount' => '800000.00',
      'paid_amount' => '0.00',
      'rate_source' => 'vehicle_type_table',
      'rate_reference' => '1',
      'vehicle_plate' => 'ABC123',
      'holder_doc_type' => 'CC',
      'holder_doc_number' => '100200300',
      'holder_name' => 'Titular Test',
      'holder_email' => 'titular@example.com',
      'holder_phone' => '3001112233',
      'scheduled_date' => '2026-06-10',
    ]);
    $request->save();

    $this->assertSame('800000.00', $request->getBalance());
    $this->assertTrue($request->hasField('scheduled_date'));
    $this->assertFalse($request->hasField('soat_category'));

    /** @var \Drupal\rtm_core\Service\CreditQuotaService $quotaService */
    $quotaService = $this->container->get('rtm_core.credit_quota');
    $this->assertSame(800000.0, $quotaService->getUsedCredit((int) $cda->id()));
    $this->assertSame(200000.0, $quotaService->getAvailableCredit($cda));

    // 200,000 fits exactly in remaining 200,000 quota.
    $quotaService->assertCanUseCredit($cda, 200000.0);

    // 300,000 exceeds remaining 200,000 quota.
    $rejected = FALSE;
    try {
      $quotaService->assertCanUseCredit($cda, 300000.0);
    }
    catch (CreditRuleViolationException) {
      $rejected = TRUE;
    }
    $this->assertTrue($rejected, 'Expected CreditRuleViolationException for 300,000 over 200,000 available.');

    // Once the request becomes overdue (vencida), even small credit fails.
    $request->setStatus(ServiceRequestInterface::STATUS_VENCIDA)->save();
    $this->expectException(CreditRuleViolationException::class);
    $quotaService->assertCanUseCredit($cda, 10000.0);
  }

  /**
   * Tests allowed and forbidden state transitions and revision creation.
   */
  public function testStateTransitionsAndValidation(): void {
    $cda = RtmCda::create([
      'name' => 'CDA State Test',
      'nit' => '900111999-2',
      'city' => 'Cali',
      'status' => TRUE,
    ]);
    $cda->save();

    Role::create([
      'id' => 'site_super',
      'label' => 'Site Super',
      'permissions' => ['administer rtm settings', 'update service_request progress'],
    ])->save();

    // Create UID 1 root first so role-permission assertions test UID > 1.
    User::create([
      'name' => 'root_uid1',
      'mail' => 'root@example.com',
      'status' => 1,
    ])->save();

    $distribuidor = User::create([
      'name' => 'dist_actor',
      'mail' => 'dist@example.com',
      'status' => 1,
      'roles' => ['distribuidor'],
    ]);
    $distribuidor->save();

    $admin = User::create([
      'name' => 'super_actor',
      'mail' => 'super@example.com',
      'status' => 1,
      'roles' => ['site_super'],
    ]);
    $admin->save();

    $request = ServiceRequest::create([
      'type' => 'soat',
      'request_number' => 'SOAT-2026-000001',
      'uid' => $distribuidor->id(),
      'cda_id' => $cda->id(),
      'payment_mode' => 'prepago',
      'status' => ServiceRequestInterface::STATUS_PENDIENTE_PAGO,
      'amount' => '488500.00',
      'paid_amount' => '0.00',
      'rate_source' => 'soat_table',
      'rate_reference' => '410',
      'vehicle_plate' => 'XYZ987',
      'holder_doc_type' => 'CC',
      'holder_doc_number' => '987654321',
      'holder_name' => 'Titular SOAT',
      'holder_email' => 'soat@example.com',
      'holder_phone' => '3112223344',
      'policy_start_date' => '2026-06-15',
      'vehicle_use' => 'particular',
      'soat_category' => 'autos_familiares',
      'vehicle_model_year' => 2023,
    ]);
    $request->save();

    $this->assertTrue($request->hasField('soat_category'));
    $this->assertFalse($request->hasField('scheduled_date'));

    /** @var \Drupal\rtm_core\Service\RequestStateManager $stateManager */
    $stateManager = $this->container->get('rtm_core.request_state_manager');

    // Invalid jump pendiente_pago -> finalizada must throw DomainException.
    $invalidThrew = FALSE;
    try {
      $stateManager->transition($request, ServiceRequestInterface::STATUS_FINALIZADA, $distribuidor);
    }
    catch (\DomainException) {
      $invalidThrew = TRUE;
    }
    $this->assertTrue($invalidThrew);

    // Valid flow: pendiente_pago -> pagada -> en_proceso -> finalizada.
    $stateManager->transition($request, ServiceRequestInterface::STATUS_PAGADA, $distribuidor, 'Pago confirmado');
    $stateManager->transition($request, ServiceRequestInterface::STATUS_EN_PROCESO, $distribuidor, 'En pista');
    $stateManager->transition($request, ServiceRequestInterface::STATUS_FINALIZADA, $distribuidor, 'Certificado emitido');
    $this->assertSame(ServiceRequestInterface::STATUS_FINALIZADA, $request->getStatus());

    // Distribuidor cannot revert finalizada -> en_proceso.
    $this->assertFalse($stateManager->canTransition($request, ServiceRequestInterface::STATUS_EN_PROCESO, $distribuidor));

    // Administrator with 'administer rtm settings' can revert finalized state.
    $stateManager->transition($request, ServiceRequestInterface::STATUS_EN_PROCESO, $admin, 'Corrección administrativa');
    $this->assertSame(ServiceRequestInterface::STATUS_EN_PROCESO, $request->getStatus());
  }

}
