<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\PaymentItemInterface;
use Drupal\rtm_core\Entity\PaymentModeInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;

/**
 * Builds M:N payments for one or more service requests with concurrency locks.
 */
final class PaymentBuilder {

  /**
   * Payment statuses considered in-flight (blocking concurrent payments).
   *
   * @var array<int, string>
   */
  private const ACTIVE_INFLIGHT_STATUSES = [
    PaymentInterface::STATUS_PENDIENTE,
    PaymentInterface::STATUS_EN_PROCESO,
    PaymentInterface::STATUS_EN_REVISION,
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LockBackendInterface $lock,
    private readonly RequestNumberGenerator $numberGenerator,
    private readonly UuidInterface $uuid,
    private readonly Connection $database,
  ) {}

  /**
   * Creates a payment and payment_items for the given service requests.
   *
   * @param array<int, \Drupal\rtm_core\Entity\ServiceRequestInterface> $requests
   *   The service request entities to pay.
   * @param string $channel
   *   Payment channel (refacil, manual, orden_pago).
   * @param \Drupal\Core\Session\AccountInterface $actor
   *   The user initiating the payment.
   * @param string|null $gatewayReference
   *   Optional external idempotency key (defaults to a fresh UUID <=36 chars).
   */
  public function createForRequests(
    array $requests,
    string $channel,
    AccountInterface $actor,
    ?string $gatewayReference = NULL,
  ): PaymentInterface {
    if ($requests === []) {
      throw new \InvalidArgumentException('Debes seleccionar al menos una solicitud para crear un pago.');
    }

    if (!array_key_exists($channel, PaymentInterface::CHANNELS)) {
      throw new \InvalidArgumentException(sprintf('Canal de pago inválido "%s".', $channel));
    }

    $uniqueRequests = [];
    foreach ($requests as $request) {
      $id = (int) $request->id();
      if ($id <= 0) {
        throw new \InvalidArgumentException('La solicitud debe estar guardada antes de generar un pago.');
      }
      $uniqueRequests[$id] = $request;
    }

    $requestStorage = $this->entityTypeManager->getStorage('service_request');
    $modeStorage = $this->entityTypeManager->getStorage('payment_mode');
    $requestIds = array_keys($uniqueRequests);
    sort($requestIds);

    $acquiredLocks = [];
    try {
      foreach ($requestIds as $requestId) {
        $lockName = 'rtm_core_pay_request_' . $requestId;
        if (!$this->lock->acquire($lockName, 30.0)) {
          throw new \RuntimeException(sprintf(
            'La solicitud #%d ya tiene un proceso de pago simultáneo en curso.',
            $requestId,
          ));
        }
        $acquiredLocks[] = $lockName;
      }

      // Reload entities cleanly inside locks and validate invariants.
      $requestStorage->resetCache($requestIds);
      $cdaId = NULL;
      $totalAmount = 0.0;
      $lockedRequests = [];

      foreach ($requestIds as $requestId) {
        $fresh = $requestStorage->load($requestId);
        if (!$fresh instanceof ServiceRequestInterface) {
          throw new \RuntimeException(sprintf('No se encontró la solicitud #%d.', $requestId));
        }

        $reqCdaId = $fresh->getCdaId();
        if ($reqCdaId === NULL) {
          throw new \DomainException(sprintf('La solicitud %s no tiene organización CDA asociada.', $fresh->getRequestNumber()));
        }
        if ($cdaId === NULL) {
          $cdaId = $reqCdaId;
        }
        elseif ($cdaId !== $reqCdaId) {
          throw new \DomainException('Todas las solicitudes de un pago por bloque deben pertenecer a la misma organización CDA.');
        }

        $balance = (float) $fresh->getBalance();
        if ($balance <= 0) {
          throw new \DomainException(sprintf('La solicitud %s no tiene saldo pendiente por pagar.', $fresh->getRequestNumber()));
        }

        $forbiddenStatuses = [
          ServiceRequestInterface::STATUS_ANULADA,
          ServiceRequestInterface::STATUS_FINALIZADA,
        ];
        if (in_array($fresh->getStatus(), $forbiddenStatuses, TRUE)) {
          throw new \DomainException(sprintf('La solicitud %s no puede pagarse en su estado actual (%s).', $fresh->getRequestNumber(), $fresh->getStatus()));
        }

        $mode = $modeStorage->load($fresh->getPaymentModeId());
        if ($mode instanceof PaymentModeInterface && count($requestIds) > 1 && !$mode->allowsBatch()) {
          throw new \DomainException(sprintf('El modo de pago "%s" de la solicitud %s no permite pago por bloque.', $mode->label(), $fresh->getRequestNumber()));
        }

        if ($this->hasInflightPayment($requestId)) {
          throw new \RuntimeException(sprintf(
            'La solicitud %s ya tiene un pago pendiente, en proceso o en revisión.',
            $fresh->getRequestNumber() ?: '#' . $requestId,
          ));
        }

        $totalAmount += (float) $fresh->getAmount();
        $lockedRequests[] = $fresh;
      }

      $transaction = $this->database->startTransaction();
      try {
        $paymentStorage = $this->entityTypeManager->getStorage('payment');
        $itemStorage = $this->entityTypeManager->getStorage('payment_item');

        /** @var \Drupal\rtm_core\Entity\PaymentInterface $payment */
        $payment = $paymentStorage->create([
          'payment_number' => $this->numberGenerator->generate('PAG'),
          'uid' => (int) $actor->id(),
          'cda_id' => $cdaId,
          'channel' => $channel,
          'status' => PaymentInterface::STATUS_PENDIENTE,
          'total_amount' => number_format($totalAmount, 2, '.', ''),
          'currency' => 'COP',
          'gateway_reference' => $gatewayReference ?? $this->uuid->generate(),
        ]);
        $payment->save();

        foreach ($lockedRequests as $lockedRequest) {
          /** @var \Drupal\rtm_core\Entity\PaymentItemInterface $item */
          $item = $itemStorage->create([
            'payment_id' => $payment->id(),
            'service_request_id' => $lockedRequest->id(),
            'amount' => $lockedRequest->getAmount(),
          ]);
          $item->save();
        }

        return $payment;
      }
      catch (\Throwable $e) {
        $transaction->rollBack();
        throw $e;
      }
    }
    finally {
      foreach ($acquiredLocks as $lockName) {
        $this->lock->release($lockName);
      }
    }
  }

  /**
   * Returns all service_request entities linked to a payment via payment_item.
   *
   * @return array<int, \Drupal\rtm_core\Entity\ServiceRequestInterface>
   *   Associated service requests keyed by request ID.
   */
  public function loadPaymentRequests(int $paymentId): array {
    $itemStorage = $this->entityTypeManager->getStorage('payment_item');
    $itemIds = $itemStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('payment_id', $paymentId)
      ->execute();

    if ($itemIds === []) {
      return [];
    }

    $requestIds = [];
    foreach ($itemStorage->loadMultiple($itemIds) as $item) {
      if ($item instanceof PaymentItemInterface && $item->getServiceRequestId() !== NULL) {
        $requestIds[] = $item->getServiceRequestId();
      }
    }
    if ($requestIds === []) {
      return [];
    }

    $requestStorage = $this->entityTypeManager->getStorage('service_request');
    $result = [];
    foreach ($requestStorage->loadMultiple($requestIds) as $request) {
      if ($request instanceof ServiceRequestInterface) {
        $result[(int) $request->id()] = $request;
      }
    }

    return $result;
  }

  /**
   * Returns all payment entities associated with a service_request.
   *
   * @return array<int, \Drupal\rtm_core\Entity\PaymentInterface>
   *   Associated payments ordered newest first.
   */
  public function loadRequestPayments(int $serviceRequestId): array {
    $itemStorage = $this->entityTypeManager->getStorage('payment_item');
    $itemIds = $itemStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('service_request_id', $serviceRequestId)
      ->execute();

    if ($itemIds === []) {
      return [];
    }

    $paymentIds = [];
    foreach ($itemStorage->loadMultiple($itemIds) as $item) {
      if ($item instanceof PaymentItemInterface && $item->getPaymentId() !== NULL) {
        $paymentIds[] = $item->getPaymentId();
      }
    }
    if ($paymentIds === []) {
      return [];
    }

    $paymentStorage = $this->entityTypeManager->getStorage('payment');
    $payments = $paymentStorage->loadMultiple($paymentIds);
    $result = [];
    foreach ($payments as $payment) {
      if ($payment instanceof PaymentInterface) {
        $result[(int) $payment->id()] = $payment;
      }
    }
    krsort($result);

    return $result;
  }

  /**
   * Checks if a service_request currently has an in-flight payment.
   */
  private function hasInflightPayment(int $serviceRequestId): bool {
    $itemStorage = $this->entityTypeManager->getStorage('payment_item');
    $itemIds = $itemStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('service_request_id', $serviceRequestId)
      ->execute();

    if ($itemIds === []) {
      return FALSE;
    }

    $paymentIds = [];
    foreach ($itemStorage->loadMultiple($itemIds) as $item) {
      if ($item instanceof PaymentItemInterface && $item->getPaymentId() !== NULL) {
        $paymentIds[] = $item->getPaymentId();
      }
    }
    if ($paymentIds === []) {
      return FALSE;
    }

    $paymentStorage = $this->entityTypeManager->getStorage('payment');
    $paymentStorage->resetCache($paymentIds);
    $inflightCount = $paymentStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('id', $paymentIds, 'IN')
      ->condition('status', self::ACTIVE_INFLIGHT_STATUSES, 'IN')
      ->count()
      ->execute();

    return (int) $inflightCount > 0;
  }

}
