<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\rtm_core\Entity\RtmCda;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for CDA management and organization user isolation.
 */
#[Group('rtm_core')]
final class OrganizationUserManagementTest extends BrowserTestBase {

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
   * Tests Distribuidor CDA creation and CDA organization user isolation.
   */
  public function testDistributorAndOrganizationUserFlows(): void {
    // 1. Public self-registration is disabled.
    $this->drupalGet('/user/register');
    $this->assertSession()->statusCodeEquals(403);

    // 2. Distribuidor can create CDAs via /admin/rtm/cda/add.
    $distribuidor = $this->drupalCreateUser([], 'distribuidor_user', FALSE, [
      'roles' => ['distribuidor'],
      'mail' => 'distribuidor@example.com',
    ]);
    $this->assertInstanceOf(User::class, $distribuidor);
    $this->drupalLogin($distribuidor);

    $this->drupalGet('/admin/rtm/cda/add');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([
      'name[0][value]' => 'CDA Principal Functional',
      'nit[0][value]' => '901111222-3',
      'city[0][value]' => 'Medellin',
      'max_users[0][value]' => '10',
      'credit_limit[0][value]' => '1000000.00',
    ], 'Save');

    $cdas = $this->container->get('entity_type.manager')
      ->getStorage('rtm_cda')
      ->loadByProperties(['name' => 'CDA Principal Functional']);
    $this->assertCount(1, $cdas);
    /** @var \Drupal\rtm_core\Entity\RtmCda $cdaOne */
    $cdaOne = reset($cdas);

    // Create a second CDA and a user inside it for cross-org isolation tests.
    $cdaTwo = RtmCda::create([
      'name' => 'CDA Vecino',
      'nit' => '902222333-4',
      'city' => 'Cali',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cdaTwo->save();

    $otherOrgUser = User::create([
      'name' => 'other_org_user',
      'mail' => 'other_org@example.com',
      'pass' => 'TestPass123!',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cdaTwo->id(),
    ]);
    $otherOrgUser->save();

    $this->drupalLogout();

    // 3. CDA admin creates collaborator, sees counter, cannot assign
    // distribuidor and gets 403 on users from other organizations.
    $cdaAdmin = User::create([
      'name' => 'cda1_admin',
      'mail' => 'cda1_admin@example.com',
      'pass' => 'AdminPass123!',
      'status' => 1,
      'roles' => ['cda_admin'],
      'cda_id' => $cdaOne->id(),
    ]);
    $cdaAdmin->save();
    $cdaAdmin->passRaw = 'AdminPass123!';
    $this->drupalLogin($cdaAdmin);

    $this->drupalGet('/organizacion/usuarios');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('1 de 10 usuarios');
    $this->assertSession()->linkExists('Nuevo usuario');

    $this->drupalGet('/organizacion/usuarios/nuevo');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldNotExists('roles[distribuidor]');
    $this->assertSession()->fieldNotExists('roles[administrator]');

    $edit = [
      'mail' => 'cda1_colab@example.com',
      'pass[pass1]' => 'ColabPass123!',
      'pass[pass2]' => 'ColabPass123!',
      'roles[cda_colaborador]' => 'cda_colaborador',
    ];
    if ($this->getSession()->getPage()->findField('name') !== NULL) {
      $edit['name'] = 'cda1_colab';
    }
    $this->submitForm($edit, 'Crear usuario');

    $this->assertSession()->addressEquals('/organizacion/usuarios');
    $this->assertSession()->pageTextContains('2 de 10 usuarios');
    $this->assertSession()->pageTextContains('cda1_colab');

    // Attempt to edit a user from CDA Two via org route and core edit route.
    $this->drupalGet('/organizacion/usuarios/' . $otherOrgUser->id() . '/edit');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/user/' . $otherOrgUser->id() . '/edit');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogout();

    // 4. Collaborator gets 403 on organization management routes.
    $colabStorage = $this->container->get('entity_type.manager')->getStorage('user');
    $colabs = $colabStorage->loadByProperties(['name' => 'cda1_colab']);
    $this->assertCount(1, $colabs);
    /** @var \Drupal\user\UserInterface $colabUser */
    $colabUser = reset($colabs);
    $this->assertSame((int) $cdaOne->id(), (int) $colabUser->get('cda_id')->target_id);

    $colabUser->passRaw = 'ColabPass123!';
    $this->drupalLogin($colabUser);
    $this->drupalGet('/organizacion/usuarios');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/organizacion/usuarios/nuevo');
    $this->assertSession()->statusCodeEquals(403);
  }

}
