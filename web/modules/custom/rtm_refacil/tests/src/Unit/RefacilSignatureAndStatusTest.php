<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_refacil\Unit;

use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_refacil\Service\RefacilSignatureVerifier;
use Drupal\rtm_refacil\Service\RefacilStatusMapper;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies Refácil HMAC-SHA1 signature verification and status mapping.
 */
#[Group('rtm_refacil')]
final class RefacilSignatureAndStatusTest extends UnitTestCase {

  /**
   * Tests valid, tampered, and malformed webhook signatures.
   */
  public function testSignatureVerification(): void {
    $verifier = new RefacilSignatureVerifier();
    $hashKey = 'test_secret_hash_key_123';

    $payload = [
      'referenceId' => 'REF-987654',
      'resourceId' => 'RES-112233',
      'amount' => '145000',
      'updatedAt' => '2026-12-03T14:00:00Z',
    ];

    $expectedSign = hash_hmac(
      'sha1',
      'REF-987654-RES-112233-145000-2026-12-03T14:00:00Z-test_secret_hash_key_123',
      $hashKey,
    );
    $payload['sign'] = $expectedSign;

    $this->assertTrue($verifier->verify($payload, $hashKey));
    $this->assertTrue($verifier->verify(['sign' => strtoupper($expectedSign)] + $payload, $hashKey));

    $tampered = $payload;
    $tampered['amount'] = '1000';
    $this->assertFalse($verifier->verify($tampered, $hashKey));

    $wrongSign = $payload;
    $wrongSign['sign'] = str_repeat('a', 40);
    $this->assertFalse($verifier->verify($wrongSign, $hashKey));

    $this->assertFalse($verifier->verify($payload, ''));
    unset($payload['updatedAt']);
    $this->assertFalse($verifier->verify($payload, $hashKey));
  }

  /**
   * Tests Refácil numeric status code mapping to internal payment statuses.
   */
  public function testStatusMapping(): void {
    $mapper = new RefacilStatusMapper();

    $this->assertSame(PaymentInterface::STATUS_APROBADO, $mapper->map(2));
    $this->assertSame(PaymentInterface::STATUS_EN_PROCESO, $mapper->map(1));
    $this->assertSame(PaymentInterface::STATUS_EN_PROCESO, $mapper->map(9));
    $this->assertSame(PaymentInterface::STATUS_RECHAZADO, $mapper->map(0));
    $this->assertSame(PaymentInterface::STATUS_RECHAZADO, $mapper->map(3));
    $this->assertSame(PaymentInterface::STATUS_EXPIRADO, $mapper->map(5));
  }

}
