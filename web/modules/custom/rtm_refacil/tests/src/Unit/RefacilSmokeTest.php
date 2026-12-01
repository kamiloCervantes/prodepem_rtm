<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_refacil\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Smoke test verifying RTM Refácil module metadata exists in Etapa 0.
 */
#[Group('rtm_refacil')]
final class RefacilSmokeTest extends TestCase {

  /**
   * Verifies the RTM Refácil module metadata file exists.
   */
  public function testModuleMetadataExists(): void {
    $webRoot = dirname(__DIR__, 6);
    $this->assertFileExists($webRoot . '/modules/custom/rtm_refacil/rtm_refacil.info.yml');
  }

}
