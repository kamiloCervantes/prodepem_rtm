<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\rtm_core\Entity\RtmCda;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies role-based login redirects, email login, and flood protection.
 */
#[Group('rtm_core')]
final class LoginRedirectAndSecurityTest extends BrowserTestBase {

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
    'login_redirect_per_role',
    'rtm_core',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('theme_installer')->install(['rtm_theme']);
  }

  /**
   * Tests role-based redirect, email login, ?destination=, and flood block.
   */
  public function testRoleRedirectsEmailLoginAndFlood(): void {
    $cda = RtmCda::create([
      'name' => 'CDA Login',
      'nit' => '900888999',
      'city' => 'Bogotá',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $admin = $this->drupalCreateUser(['access content overview', 'administer site configuration']);
    $admin->addRole('administrator');
    $admin->setPassword('TestPass123!');
    $admin->save();

    $distribuidor = $this->drupalCreateUser(['access rtm dashboard', 'view any service_request']);
    $distribuidor->addRole('distribuidor');
    $distribuidor->setPassword('TestPass123!');
    $distribuidor->save();

    $colaborador = $this->drupalCreateUser(['access rtm dashboard', 'view own service_request']);
    $colaborador->addRole('cda_colaborador');
    $colaborador->set('cda_id', $cda->id());
    $colaborador->setPassword('TestPass123!');
    $colaborador->save();

    // 1. Login page renders rtm_theme labels & forgot password link.
    $this->drupalGet('/user/login');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Correo o usuario');
    $this->assertSession()->pageTextContains('Contraseña');
    $this->assertSession()->pageTextContains('¿Olvidó su contraseña?');

    // 2. Administrator lands on /admin/content.
    $this->submitLoginForm($admin->getAccountName(), 'TestPass123!');
    $this->assertSession()->addressEquals('/admin/content');
    $this->drupalLogout();

    // 3. Distribuidor logs in by email and lands on /bienvenida.
    $this->submitLoginForm((string) $distribuidor->getEmail(), 'TestPass123!');
    $this->assertSession()->addressEquals('/bienvenida');
    $this->assertSession()->pageTextContains('Distribuidor');
    $this->assertSession()->pageTextContains('Cerrar sesión');
    $this->drupalLogout();

    // 4. Colaborador lands on /bienvenida; ?destination= is respected.
    $this->submitLoginForm($colaborador->getAccountName(), 'TestPass123!');
    $this->assertSession()->addressEquals('/bienvenida');
    $this->assertSession()->pageTextContains('Colaborador de organización CDA');
    $this->drupalLogout();

    $this->drupalGet('/user/login', ['query' => ['destination' => '/solicitudes']]);
    $this->submitForm([
      'name' => $colaborador->getAccountName(),
      'pass' => 'TestPass123!',
    ], 'Iniciar sesión');
    $this->assertSession()->addressEquals('/solicitudes');
    $this->drupalLogout();

    // 5. Flood control blocks after 5 failed attempts.
    for ($i = 0; $i < 6; $i++) {
      $this->submitLoginForm($colaborador->getAccountName(), 'wrong-pass-' . $i);
    }
    $this->assertSession()->pageTextContains('demasiados intentos');
  }

  /**
   * Submits /user/login with given credentials.
   */
  private function submitLoginForm(string $identifier, string $password): void {
    $this->drupalGet('/user/login');
    $this->submitForm([
      'name' => $identifier,
      'pass' => $password,
    ], 'Iniciar sesión');
  }

}
