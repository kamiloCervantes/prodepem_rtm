<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Entity\PaymentMode;
use Drupal\rtm_core\Entity\ServiceRequestType;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies service_request_type, payment_mode, settings, and dynamic perms.
 */
#[Group('rtm_core')]
final class ServiceRequestTypeAndPaymentModeTest extends KernelTestBase {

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
    'options',
    'taxonomy',
    'datetime',
    'rtm_core',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('rtm_cda');
    $this->installConfig(['user', 'rtm_core']);
  }

  /**
   * Verifies default request types, payment modes, settings, and role perms.
   */
  public function testDefaultConfigEntitiesAndRolePermissions(): void {
    $rtm = ServiceRequestType::load('rtm');
    $soat = ServiceRequestType::load('soat');
    $this->assertNotNull($rtm);
    $this->assertNotNull($soat);
    $this->assertSame('vehicle_type_table', $rtm->getRateCalculator());
    $this->assertSame('soat_table', $soat->getRateCalculator());
    $this->assertTrue($rtm->allowsPaymentMode('prepago'));
    $this->assertTrue($rtm->allowsPaymentMode('pago_7_dias'));
    $this->assertTrue($rtm->allowsPaymentMode('sin_metodo'));

    $prepago = PaymentMode::load('prepago');
    $pago7 = PaymentMode::load('pago_7_dias');
    $sinMetodo = PaymentMode::load('sin_metodo');
    $this->assertNotNull($prepago);
    $this->assertNotNull($pago7);
    $this->assertNotNull($sinMetodo);

    $this->assertTrue($prepago->isOnlineCharge());
    $this->assertSame(0, $prepago->getDueDays());
    $this->assertFalse($prepago->allowsBatch());

    $this->assertTrue($pago7->isOnlineCharge());
    $this->assertSame(7, $pago7->getDueDays());
    $this->assertTrue($pago7->allowsBatch());

    $this->assertFalse($sinMetodo->isOnlineCharge());
    $this->assertSame(0, $sinMetodo->getDueDays());
    $this->assertTrue($sinMetodo->allowsBatch());

    $settings = $this->config('rtm_core.settings');
    $this->assertSame(7, $settings->get('credit_due_days'));
    $this->assertTrue((bool) $settings->get('block_on_overdue'));
    $this->assertSame(60, $settings->get('payment_link_ttl_minutes'));

    $colabRole = Role::load('cda_colaborador');
    $adminRole = Role::load('cda_admin');
    $distRole = Role::load('distribuidor');
    $this->assertNotNull($colabRole);
    $this->assertNotNull($adminRole);
    $this->assertNotNull($distRole);

    $this->assertTrue($colabRole->hasPermission('create service_request rtm'));
    $this->assertTrue($colabRole->hasPermission('create service_request soat'));
    $this->assertTrue($colabRole->hasPermission('use payment mode prepago'));
    $this->assertFalse($colabRole->hasPermission('use payment mode sin_metodo'));
    $this->assertTrue($adminRole->hasPermission('manage own organization users'));
    $this->assertTrue($adminRole->hasPermission('create service_request rtm'));
    $this->assertTrue($distRole->hasPermission('use payment mode sin_metodo'));
    $this->assertTrue($distRole->hasPermission('register manual payment'));
    $this->assertFalse($distRole->hasPermission('administer rtm settings'));
  }

  /**
   * Verifies creating new request types and payment modes adds permissions.
   */
  public function testDynamicPermissionsGeneratedForNewTypesAndModes(): void {
    PaymentMode::create([
      'id' => 'credito_30_dias',
      'label' => 'Crédito 30 días',
      'online_charge' => TRUE,
      'due_days' => 30,
      'allows_batch' => TRUE,
      'weight' => 5,
      'status' => TRUE,
    ])->save();

    ServiceRequestType::create([
      'id' => 'preventiva',
      'label' => 'Revisión Preventiva',
      'allowed_payment_modes' => ['prepago', 'credito_30_dias'],
      'rate_calculator' => 'rtm_rate_table',
      'status' => TRUE,
    ])->save();

    /** @var \Drupal\user\PermissionHandlerInterface $permissionHandler */
    $permissionHandler = $this->container->get('user.permissions');
    $permissions = $permissionHandler->getPermissions();

    $this->assertArrayHasKey('use payment mode credito_30_dias', $permissions);
    $this->assertArrayHasKey('create service_request preventiva', $permissions);
    $this->assertSame('rtm_core', $permissions['use payment mode credito_30_dias']['provider']);
    $this->assertSame('rtm_core', $permissions['create service_request preventiva']['provider']);
  }

}
