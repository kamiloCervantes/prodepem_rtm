<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for /admin/config/rtm/settings, request types, and modes.
 */
#[Group('rtm_core')]
final class RtmSettingsAndConfigTest extends BrowserTestBase {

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
   * Tests settings form, config listings, and role access boundaries.
   */
  public function testRtmSettingsAndConfigAdminAccess(): void {
    // Distribuidor must NOT access administer rtm settings routes.
    $distribuidor = $this->drupalCreateUser([], 'dist_settings_test', FALSE, [
      'roles' => ['distribuidor'],
      'mail' => 'dist_settings@example.com',
    ]);
    $this->drupalLogin($distribuidor);
    $this->drupalGet('/admin/config/rtm/settings');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/admin/config/rtm/service-request-types');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/admin/config/rtm/payment-modes');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogout();

    // User with 'administer rtm settings' manages settings and listings.
    $siteAdmin = $this->drupalCreateUser(['administer rtm settings']);
    $this->drupalLogin($siteAdmin);

    $this->drupalGet('/admin/config/rtm/settings');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([
      'credit_due_days' => '10',
      'block_on_overdue' => FALSE,
      'payment_link_ttl_minutes' => '45',
    ], 'Save configuration');

    $settings = $this->config('rtm_core.settings');
    $this->assertSame(10, $settings->get('credit_due_days'));
    $this->assertFalse((bool) $settings->get('block_on_overdue'));
    $this->assertSame(45, $settings->get('payment_link_ttl_minutes'));

    $this->drupalGet('/admin/config/rtm/service-request-types');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('SOAT');

    $this->drupalGet('/admin/config/rtm/payment-modes');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Prepago');
  }

}
