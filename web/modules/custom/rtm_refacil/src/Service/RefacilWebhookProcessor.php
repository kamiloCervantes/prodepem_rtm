<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\UserSession;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\PaymentTransactionInterface;
use Drupal\rtm_core\Service\PaymentStateManager;
use Psr\Log\LoggerInterface;

/**
 * Processes verified Refácil webhook payloads idempotently.
 */
final class RefacilWebhookProcessor {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PaymentStateManager $paymentStateManager,
    private readonly RefacilStatusMapper $statusMapper,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Processes one Refácil webhook notification payload.
   *
   * @param array<string, mixed> $payload
   *   Decoded webhook JSON payload.
   * @param int $httpCode
   *   HTTP status code to record on the transaction log.
   *
   * @return string
   *   Outcome key: approved, in_revision, failed, in_progress,
   *   already_approved, ignored, or not_found.
   */
  public function processPayload(array $payload, int $httpCode = 200): string {
    $payment = $this->findPayment($payload);
    if (!$payment instanceof PaymentInterface) {
      $this->logger->warning('Webhook Refácil recibido para referencia desconocida (@ref).', [
        '@ref' => (string) ($payload['reference1'] ?? $payload['referenceKey'] ?? 'N/A'),
      ]);
      return 'not_found';
    }

    $rawStatus = $payload['status'] ?? '';
    $sanitized = $payload;
    unset($sanitized['sign'], $sanitized['hashKey'], $sanitized['token'], $sanitized['password']);

    $this->entityTypeManager->getStorage('payment_transaction')->create([
      'payment_id' => $payment->id(),
      'operation' => PaymentTransactionInterface::OP_WEBHOOK,
      'request_payload' => json_encode($sanitized, JSON_THROW_ON_ERROR),
      'response_payload' => json_encode(['accepted' => TRUE], JSON_THROW_ON_ERROR),
      'gateway_status' => (string) $rawStatus,
      'http_code' => $httpCode,
    ])->save();

    if ($payment->getStatus() === PaymentInterface::STATUS_APROBADO) {
      $this->logger->notice('Webhook Refácil repetido para pago ya aprobado @num; se omite.', [
        '@num' => $payment->getPaymentNumber(),
      ]);
      return 'already_approved';
    }

    if ($payment->getStatus() === PaymentInterface::STATUS_ANULADO) {
      $this->logger->warning('Webhook Refácil recibido para pago anulado @num; se omite.', [
        '@num' => $payment->getPaymentNumber(),
      ]);
      return 'ignored';
    }

    $mappedStatus = $this->statusMapper->map(is_int($rawStatus) || is_string($rawStatus) ? $rawStatus : 1);
    $txId = (string) ($payload['referenceKey'] ?? $payload['referenceId'] ?? $payment->getGatewayTransactionId());
    $gatewayCost = $this->formatDecimal($payload['cost'] ?? 0);
    $netAmount = $this->formatDecimal($payload['amount'] ?? 0);

    if ($mappedStatus === PaymentInterface::STATUS_APROBADO) {
      $realAmountRaw = $payload['realAmount'] ?? NULL;
      $realAmount = $this->formatDecimal($realAmountRaw);
      $expectedAmount = $this->formatDecimal($payment->getTotalAmount());
      if ($realAmountRaw === NULL || $realAmount !== $expectedAmount) {
        $payment->set('gateway_cost', $gatewayCost);
        $payment->set('net_amount', $netAmount);
        $this->paymentStateManager->markInRevision($payment, $txId);
        $this->logger->alert('Alerta: pago @num quedó en_revision por diferencia de monto (esperado: @expected, realAmount: @real).', [
          '@num' => $payment->getPaymentNumber(),
          '@expected' => $payment->getTotalAmount(),
          '@real' => $realAmount,
        ]);
        return 'in_revision';
      }

      $actor = new UserSession(['uid' => 0, 'name' => 'refacil-webhook']);
      $this->paymentStateManager->approve($payment, $actor, [
        'transaction_id' => $txId,
        'gateway_cost' => $gatewayCost,
        'net_amount' => $netAmount,
      ], sprintf('Pago %s aprobado vía webhook Refácil.', $payment->getPaymentNumber()));

      return 'approved';
    }

    if (in_array($mappedStatus, [PaymentInterface::STATUS_RECHAZADO, PaymentInterface::STATUS_EXPIRADO], TRUE)) {
      if (in_array($payment->getStatus(), [
        PaymentInterface::STATUS_PENDIENTE,
        PaymentInterface::STATUS_EN_PROCESO,
        PaymentInterface::STATUS_EN_REVISION,
      ], TRUE)) {
        $reason = $this->extractErrorReason($payload);
        $this->paymentStateManager->markFailed($payment, $mappedStatus, $reason);
        return 'failed';
      }
      return 'ignored';
    }

    if ($mappedStatus === PaymentInterface::STATUS_EN_PROCESO && $payment->getStatus() === PaymentInterface::STATUS_PENDIENTE) {
      $this->paymentStateManager->markInProgress($payment, $txId);
      return 'in_progress';
    }

    return 'ignored';
  }

  /**
   * Resolves a Payment entity by reference1 (UUID) or referenceKey.
   *
   * @param array<string, mixed> $payload
   *   Decoded webhook payload.
   */
  private function findPayment(array $payload): ?PaymentInterface {
    $storage = $this->entityTypeManager->getStorage('payment');

    $reference1 = trim((string) ($payload['reference1'] ?? ''));
    if ($reference1 !== '') {
      $matches = $storage->loadByProperties(['gateway_reference' => $reference1]);
      $payment = $matches !== [] ? reset($matches) : NULL;
      if ($payment instanceof PaymentInterface) {
        return $payment;
      }
    }

    $referenceKey = trim((string) ($payload['referenceKey'] ?? $payload['referenceId'] ?? ''));
    if ($referenceKey !== '') {
      $matches = $storage->loadByProperties(['gateway_transaction_id' => $referenceKey]);
      $payment = $matches !== [] ? reset($matches) : NULL;
      if ($payment instanceof PaymentInterface) {
        return $payment;
      }
    }

    return NULL;
  }

  /**
   * Extracts error code and message from rejected/failed Refácil webhooks.
   *
   * @param array<string, mixed> $payload
   *   Decoded webhook payload.
   */
  private function extractErrorReason(array $payload): string {
    $error = $payload['error'] ?? NULL;
    if (!is_array($error)) {
      return '';
    }
    $code = trim((string) ($error['code'] ?? ''));
    $msg = trim((string) ($error['message'] ?? ''));
    if ($code !== '' && $msg !== '') {
      return sprintf('[%s] %s', $code, $msg);
    }
    return $msg !== '' ? $msg : $code;
  }

  /**
   * Formats numeric amount to 2-decimal string.
   */
  private function formatDecimal(mixed $value): string {
    return is_numeric($value) ? number_format((float) $value, 2, '.', '') : '0.00';
  }

}
