<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\rtm_core\Entity\RtmCda;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies role access to /panel and /reportes (CDA vs Distribuidor).
 */
#[Group('rtm_core')]
final class DashboardAndReportsAccessTest extends BrowserTestBase {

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
   * Tests that CDA users are blocked (403) from Distribuidor-only reports.
   */
  public function testCdaCannotAccessDistributorReports(): void {
    $cda = RtmCda::create([
      'name' => 'CDA Reportes',
      'nit' => '900555666',
      'city' => 'Bogotá',
      'max_users' => 10,
      'credit_enabled' => TRUE,
      'credit_limit' => '1000000.00',
      'status' => TRUE,
    ]);
    $cda->save();

    $cdaUser = $this->drupalCreateUser([
      'access rtm dashboard',
      'access rtm reports',
      'view own service_request',
      'view own payment',
    ]);
    $cdaUser->addRole('cda_colaborador');
    $cdaUser->set('cda_id', $cda->id());
    $cdaUser->save();

    $distribuidor = $this->drupalCreateUser([
      'access rtm dashboard',
      'access rtm reports',
      'view any service_request',
      'view any payment',
    ]);
    $distribuidor->addRole('distribuidor');
    $distribuidor->save();

    $this->drupalLogin($cdaUser);
    $this->drupalGet('/panel');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Cupo disponible:');

    $this->drupalGet('/reportes');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('/reportes/revenue');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('/reportes/portfolio');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('/reportes/requests_summary');
    $this->assertSession()->statusCodeEquals(200);

    foreach (['pending_orders', 'reconciliation', 'cda_ranking'] as $restricted) {
      $this->drupalGet('/reportes/' . $restricted);
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalLogin($distribuidor);
    foreach (['revenue', 'portfolio', 'requests_summary', 'pending_orders', 'reconciliation', 'cda_ranking'] as $report) {
      $this->drupalGet('/reportes/' . $report);
      $this->assertSession()->statusCodeEquals(200);
    }
  }

}
