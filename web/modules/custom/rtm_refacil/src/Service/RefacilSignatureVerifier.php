<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Service;

/**
 * Computes and verifies HMAC-SHA1 signatures for Refácil webhooks.
 */
final class RefacilSignatureVerifier {

  /**
   * Computes expected HMAC-SHA1 hex signature for Refácil webhook fields.
   */
  public function computeSignature(
    string $referenceId,
    string $resourceId,
    string $amount,
    string $updatedAt,
    string $hashKey,
  ): string {
    $data = sprintf('%s-%s-%s-%s-%s', $referenceId, $resourceId, $amount, $updatedAt, $hashKey);
    return hash_hmac('sha1', $data, $hashKey);
  }

  /**
   * Verifies a Refácil webhook payload signature in constant time.
   *
   * @param array<string, mixed> $payload
   *   Decoded JSON webhook body.
   * @param string $hashKey
   *   Secret HASH_KEY from Key module.
   */
  public function verify(array $payload, string $hashKey): bool {
    if ($hashKey === '') {
      return FALSE;
    }

    $required = ['referenceId', 'resourceId', 'amount', 'updatedAt', 'sign'];
    foreach ($required as $field) {
      if (!array_key_exists($field, $payload) || (!is_string($payload[$field]) && !is_numeric($payload[$field]))) {
        return FALSE;
      }
    }

    $sign = strtolower(trim((string) $payload['sign']));
    if ($sign === '') {
      return FALSE;
    }

    $expected = $this->computeSignature(
      (string) $payload['referenceId'],
      (string) $payload['resourceId'],
      (string) $payload['amount'],
      (string) $payload['updatedAt'],
      $hashKey,
    );

    return hash_equals($expected, $sign);
  }

}
