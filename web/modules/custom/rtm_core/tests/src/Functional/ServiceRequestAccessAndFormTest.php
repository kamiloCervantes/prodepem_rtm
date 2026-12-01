<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRate;
use Drupal\taxonomy\Entity\Term;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for service_request creation form, permissions, and CDA ACL.
 */
#[Group('rtm_core')]
final class ServiceRequestAccessAndFormTest extends BrowserTestBase {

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
   * Tests payment mode permissions, server validation, and CDA isolation.
   */
  public function testServiceRequestCreationAndOrganizationIsolation(): void {
    $vehicle = Term::create([
      'vid' => 'vehicle_type',
      'name' => 'Automovil Test',
      'code' => 'AUTO_TEST',
      'applies_to' => 'rtm',
    ]);
    $vehicle->save();

    ServiceRate::create([
      'request_type' => 'rtm',
      'vehicle_type' => $vehicle->id(),
      'amount' => '310000.00',
      'valid_from' => '2026-01-01',
      'source_file' => 'functional_test',
    ])->save();

    $cdaOne = RtmCda::create([
      'name' => 'CDA Uno',
      'nit' => '900111222-1',
      'city' => 'Bogota',
      'status' => TRUE,
    ]);
    $cdaOne->save();

    $cdaTwo = RtmCda::create([
      'name' => 'CDA Dos',
      'nit' => '900333444-2',
      'city' => 'Cali',
      'status' => TRUE,
    ]);
    $cdaTwo->save();

    $colabOneA = User::create([
      'name' => 'cda1_col1',
      'mail' => 'cda1_col1@example.com',
      'pass' => 'TestPass123!',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cdaOne->id(),
    ]);
    $colabOneA->save();
    $colabOneA->passRaw = 'TestPass123!';

    $colabOneB = User::create([
      'name' => 'cda1_col2',
      'mail' => 'cda1_col2@example.com',
      'pass' => 'TestPass123!',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cdaOne->id(),
    ]);
    $colabOneB->save();
    $colabOneB->passRaw = 'TestPass123!';

    $colabTwo = User::create([
      'name' => 'cda2_col1',
      'mail' => 'cda2_col1@example.com',
      'pass' => 'TestPass123!',
      'status' => 1,
      'roles' => ['cda_colaborador'],
      'cda_id' => $cdaTwo->id(),
    ]);
    $colabTwo->save();
    $colabTwo->passRaw = 'TestPass123!';

    // 1. Collaborator A sees prepago, does NOT see pago_7_dias nor sin_metodo.
    $this->drupalLogin($colabOneA);
    $this->drupalGet('/solicitudes/nueva/rtm');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('payment_mode');
    $this->assertSession()->pageTextContains('Prepago');
    $this->assertSession()->pageTextNotContains('Pago a 7 días');
    $this->assertSession()->pageTextNotContains('Sin método de pago');

    // Submitting a forged disallowed payment_mode must be rejected server-side.
    $this->assertSession()->elementNotExists('css', 'input[name="payment_mode"][value="pago_7_dias"]');
    $this->assertSession()->elementNotExists('css', 'input[name="payment_mode"][value="sin_metodo"]');

    $page = $this->getSession()->getPage();
    $formToken = $page->find('css', 'form#rtm-core-service-request-create-form input[name="form_token"]')->getValue();
    $formBuildId = $page->find('css', 'form#rtm-core-service-request-create-form input[name="form_build_id"]')->getValue();
    $response = $this->getHttpClient()->request('POST', $this->buildUrl('/solicitudes/nueva/rtm'), [
      'cookies' => $this->getSessionCookies(),
      'http_errors' => FALSE,
      'form_params' => [
        'form_id' => 'rtm_core_service_request_create_form',
        'form_build_id' => $formBuildId,
        'form_token' => $formToken,
        'payment_mode' => 'sin_metodo',
        'vehicle_plate' => 'ABC123',
        'vehicle_class' => (string) $vehicle->id(),
        'scheduled_date' => date('Y-m-d'),
        'holder_doc_type' => 'CC',
        'holder_doc_number' => '123456789',
        'holder_name' => 'Carlos Perez',
        'holder_email' => 'carlos@example.com',
        'holder_phone' => '3001234567',
        'op' => 'Crear solicitud',
      ],
    ]);
    $this->assertStringContainsString('is not allowed', strtolower((string) $response->getBody()));
    $this->assertCount(
      0,
      $this->container->get('entity_type.manager')->getStorage('service_request')->loadMultiple(),
      'Forged payment_mode submission must not create a service_request.',
    );

    // Valid submission creates request with frozen rate from rate calculator.
    $this->drupalGet('/solicitudes/nueva/rtm');
    $this->submitForm([
      'payment_mode' => 'prepago',
      'vehicle_plate' => 'abc123',
      'vehicle_class' => (string) $vehicle->id(),
      'scheduled_date' => date('Y-m-d'),
      'holder_doc_type' => 'CC',
      'holder_doc_number' => '123456789',
      'holder_name' => 'Carlos Perez',
      'holder_email' => 'carlos@example.com',
      'holder_phone' => '3001234567',
    ], 'Crear solicitud');

    $storage = $this->container->get('entity_type.manager')->getStorage('service_request');
    $storage->resetCache();
    $ids = $storage->getQuery()->accessCheck(FALSE)->execute();
    $this->assertCount(1, $ids);
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface $created */
    $created = $storage->load(reset($ids));
    $this->assertSame('310000.00', $created->getAmount());
    $this->assertSame('ABC123', $created->getVehiclePlate());
    $this->assertSame('pendiente_pago', $created->getStatus());
    $this->drupalLogout();

    // 2. Another collaborator in the SAME CDA sees the request.
    $this->drupalLogin($colabOneB);
    $this->drupalGet('/solicitudes/' . $created->id());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains($created->getRequestNumber());
    $this->assertSession()->pageTextContains('ABC123');
    $this->drupalGet('/solicitudes');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains($created->getRequestNumber());
    $this->drupalLogout();

    // 3. Collaborator in a DIFFERENT CDA receives 403 and does not see it.
    $this->drupalLogin($colabTwo);
    $this->drupalGet('/solicitudes/' . $created->id());
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/solicitudes');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains($created->getRequestNumber());
  }

}
