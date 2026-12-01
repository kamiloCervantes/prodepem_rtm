<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_core\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Smoke test verifying PHPUnit and RTM Core autoloading in Etapa 0.
 */
#[Group('rtm_core')]
final class Etapa0SmokeTest extends TestCase {

  /**
   * Verifies the RTM Core, RTM Refácil and RTM Theme metadata files exist.
   */
  public function testModuleFilesExist(): void {
    $webRoot = dirname(__DIR__, 6);
    $this->assertFileExists($webRoot . '/modules/custom/rtm_core/rtm_core.info.yml');
    $this->assertFileExists($webRoot . '/modules/custom/rtm_refacil/rtm_refacil.info.yml');
    $this->assertFileExists($webRoot . '/themes/custom/rtm_theme/rtm_theme.info.yml');
  }

}
