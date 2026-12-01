<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\rtm_core\Commands\RtmCdaCommands;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies CDA organization user limits, role requirements, and taxonomy sync.
 */
#[Group('rtm_core')]
final class OrganizationUserLimitTest extends KernelTestBase {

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
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['user', 'rtm_core']);
  }

  /**
   * Verifies max active user enforcement and slot freeing in a CDA.
   */
  public function testMaxActiveUsersPerCda(): void {
    $cda = RtmCda::create([
      'name' => 'CDA Prueba Limite',
      'nit' => '900123456-1',
      'city' => 'Bogota',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $users = [];
    for ($i = 1; $i <= 10; $i++) {
      $user = User::create([
        'name' => 'cda_user_' . $i,
        'mail' => 'cda_user_' . $i . '@example.com',
        'status' => 1,
        'roles' => [$i === 1 ? 'cda_admin' : 'cda_colaborador'],
        'cda_id' => $cda->id(),
      ]);
      $violations = $user->validate();
      $this->assertCount(0, $violations, sprintf('User %d should validate cleanly.', $i));
      $user->save();
      $users[$i] = $user;
    }

    // Attempting to create an 11th active user in the same CDA must fail.
    $eleventh = User::create([
      'name' => 'cda_user_11',
      'mail' => 'cda_user_11@example.com',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cda->id(),
    ]);
    $violations = $eleventh->validate();
    $this->assertGreaterThan(0, $violations->count());
    $messages = [];
    foreach ($violations as $violation) {
      $messages[] = (string) $violation->getMessage();
    }
    $this->assertStringContainsString('10', implode(' | ', $messages));

    // Blocking one active user frees a slot for the 11th user.
    $users[10]->block();
    $this->assertCount(0, $users[10]->validate());
    $users[10]->save();

    $this->assertCount(0, $eleventh->validate());
    $eleventh->save();

    // Unblocking the previously blocked user while at capacity must fail.
    $users[10]->activate();
    $unblockViolations = $users[10]->validate();
    $this->assertGreaterThan(0, $unblockViolations->count());
  }

  /**
   * Verifies cda_id is required for CDA roles and optional for admins.
   */
  public function testCdaRequiredForCdaRolesAndOptionalForAdmin(): void {
    if (Role::load('administrator') === NULL) {
      Role::create([
        'id' => 'administrator',
        'label' => 'Administrator',
        'is_admin' => TRUE,
      ])->save();
    }

    $adminWithoutCda = User::create([
      'name' => 'global_admin',
      'mail' => 'global_admin@example.com',
      'status' => 1,
      'roles' => ['administrator'],
    ]);
    $this->assertCount(0, $adminWithoutCda->validate());

    $distribuidorWithoutCda = User::create([
      'name' => 'global_distribuidor',
      'mail' => 'global_distribuidor@example.com',
      'status' => 1,
      'roles' => ['distribuidor'],
    ]);
    $this->assertCount(0, $distribuidorWithoutCda->validate());

    $cdaUserWithoutCda = User::create([
      'name' => 'orphan_cda_user',
      'mail' => 'orphan@example.com',
      'status' => 1,
      'roles' => ['cda_colaborador'],
    ]);
    $violations = $cdaUserWithoutCda->validate();
    $this->assertGreaterThan(0, $violations->count());
  }

  /**
   * Verifies idempotent synchronization from legacy cdas taxonomy.
   */
  public function testSyncCdasFromTaxonomyIdempotency(): void {
    Vocabulary::create([
      'vid' => 'cdas',
      'name' => 'CDAs',
    ])->save();

    Term::create([
      'vid' => 'cdas',
      'name' => 'CDA Norte Legacy',
    ])->save();

    $command = new RtmCdaCommands($this->container->get('entity_type.manager'));
    $this->assertSame(0, $command->syncCdasFromTaxonomy());
    $this->assertSame(0, $command->syncCdasFromTaxonomy());

    $cdas = $this->container->get('entity_type.manager')
      ->getStorage('rtm_cda')
      ->loadByProperties(['name' => 'CDA Norte Legacy']);
    $this->assertCount(1, $cdas);
  }

}
