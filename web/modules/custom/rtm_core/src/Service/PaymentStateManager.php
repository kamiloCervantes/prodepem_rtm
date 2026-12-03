<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\PaymentItemInterface;
use Drupal\rtm_core\Entity\PaymentTransactionInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Event\PaymentStatusChangedEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Coordinates payment status changes and recalculates service request balances.
 */
final class PaymentStateManager {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RequestStateManager $requestStateManager,
    private readonly TimeInterface $time,
    private readonly ?EventDispatcherInterface $eventDispatcher = NULL,
  ) {}

  /**
   * Marks a payment approved and recalculates all linked service requests.
   *
   * @phpstan-param array<string, mixed> $gatewayData
   */
  public function approve(PaymentInterface $payment, AccountInterface $actor, array $gatewayData = [], string $note = ''): PaymentInterface {
    $current = $payment->getStatus();
    if ($current === PaymentInterface::STATUS_APROBADO) {
      return $payment;
    }

    if (!in_array($current, [
      PaymentInterface::STATUS_PENDIENTE,
      PaymentInterface::STATUS_EN_PROCESO,
      PaymentInterface::STATUS_EN_REVISION,
    ], TRUE)) {
      throw new \DomainException(sprintf('No se puede aprobar un pago en estado "%s".', $current));
    }

    $payment->setStatus(PaymentInterface::STATUS_APROBADO);
    $payment->set('paid_at', gmdate('Y-m-d\TH:i:s', $this->time->getRequestTime()));

    if (isset($gatewayData['transaction_id']) && is_string($gatewayData['transaction_id'])) {
      $payment->set('gateway_transaction_id', $gatewayData['transaction_id']);
    }
    if (isset($gatewayData['gateway_cost']) && is_numeric($gatewayData['gateway_cost'])) {
      $payment->set('gateway_cost', number_format((float) $gatewayData['gateway_cost'], 2, '.', ''));
    }
    if (isset($gatewayData['net_amount']) && is_numeric($gatewayData['net_amount'])) {
      $payment->set('net_amount', number_format((float) $gatewayData['net_amount'], 2, '.', ''));
    }
    elseif ((float) $payment->getNetAmount() === 0.0) {
      $net = max(0.0, (float) $payment->getTotalAmount() - (float) $payment->getGatewayCost());
      $payment->set('net_amount', number_format($net, 2, '.', ''));
    }

    $payment->save();

    $logNote = $note !== '' ? $note : 'Pago ' . $payment->getPaymentNumber() . ' aprobado.';
    $this->recalculateAssociatedRequests($payment, $actor, $logNote);

    $this->eventDispatcher?->dispatch(
      new PaymentStatusChangedEvent($payment, $current, PaymentInterface::STATUS_APROBADO, $logNote, $actor),
      PaymentStatusChangedEvent::EVENT_NAME,
    );

    return $payment;
  }

  /**
   * Marks a payment as in_proceso when checkout starts.
   */
  public function markInProgress(PaymentInterface $payment, string $transactionId = '', string $paymentUrl = ''): PaymentInterface {
    if ($payment->getStatus() !== PaymentInterface::STATUS_PENDIENTE) {
      return $payment;
    }
    $payment->setStatus(PaymentInterface::STATUS_EN_PROCESO);
    if ($transactionId !== '') {
      $payment->set('gateway_transaction_id', $transactionId);
    }
    if ($paymentUrl !== '') {
      $payment->set('payment_url', ['uri' => $paymentUrl]);
    }
    $payment->save();
    return $payment;
  }

  /**
   * Marks a payment as en_revision without releasing linked service requests.
   */
  public function markInRevision(PaymentInterface $payment, string $transactionId = ''): PaymentInterface {
    $from = $payment->getStatus();
    if (!in_array($from, [PaymentInterface::STATUS_PENDIENTE, PaymentInterface::STATUS_EN_PROCESO], TRUE)) {
      throw new \DomainException(sprintf('No se puede marcar en revisión un pago en estado "%s".', $payment->getStatus()));
    }
    $payment->setStatus(PaymentInterface::STATUS_EN_REVISION);
    if ($transactionId !== '') {
      $payment->set('gateway_transaction_id', $transactionId);
    }
    $payment->save();

    $this->eventDispatcher?->dispatch(
      new PaymentStatusChangedEvent($payment, $from, PaymentInterface::STATUS_EN_REVISION, 'Diferencia de monto reportada por pasarela.'),
      PaymentStatusChangedEvent::EVENT_NAME,
    );

    return $payment;
  }

  /**
   * Marks a pending/in_proceso/en_revision payment as rejected or expired.
   */
  public function markFailed(PaymentInterface $payment, string $targetStatus, string $reason = ''): PaymentInterface {
    if (!in_array($targetStatus, [PaymentInterface::STATUS_RECHAZADO, PaymentInterface::STATUS_EXPIRADO], TRUE)) {
      throw new \InvalidArgumentException('El estado de fallo debe ser rechazado o expirado.');
    }

    $from = $payment->getStatus();
    if (!in_array($from, [
      PaymentInterface::STATUS_PENDIENTE,
      PaymentInterface::STATUS_EN_PROCESO,
      PaymentInterface::STATUS_EN_REVISION,
    ], TRUE)) {
      throw new \DomainException(sprintf('No se puede marcar "%s" un pago en estado "%s".', $targetStatus, $payment->getStatus()));
    }

    $payment->setStatus($targetStatus);
    if (trim($reason) !== '') {
      $payment->set('void_reason', trim($reason));
    }
    $payment->save();

    $this->eventDispatcher?->dispatch(
      new PaymentStatusChangedEvent($payment, $from, $targetStatus, trim($reason)),
      PaymentStatusChangedEvent::EVENT_NAME,
    );

    return $payment;
  }

  /**
   * Voids an approved or in-revision payment and recalculates request balances.
   */
  public function void(PaymentInterface $payment, string $voidReason, AccountInterface $actor): PaymentInterface {
    $cleanReason = trim($voidReason);
    if ($cleanReason === '') {
      throw new \InvalidArgumentException('El motivo de anulación (void_reason) es obligatorio.');
    }

    if (!in_array($payment->getStatus(), [
      PaymentInterface::STATUS_APROBADO,
      PaymentInterface::STATUS_EN_REVISION,
    ], TRUE)) {
      throw new \DomainException(sprintf('Solo se pueden anular pagos aprobados o en revisión (actual: "%s").', $payment->getStatus()));
    }

    $wasApproved = $payment->getStatus() === PaymentInterface::STATUS_APROBADO;
    $payment->setStatus(PaymentInterface::STATUS_ANULADO);
    $payment->set('void_reason', $cleanReason);
    $payment->save();

    $this->entityTypeManager->getStorage('payment_transaction')->create([
      'payment_id' => $payment->id(),
      'operation' => PaymentTransactionInterface::OP_VOID,
      'request_payload' => json_encode([
        'actor_uid' => (int) $actor->id(),
        'reason' => $cleanReason,
      ], JSON_THROW_ON_ERROR),
      'gateway_status' => 'anulado',
      'http_code' => 200,
    ])->save();

    if ($wasApproved) {
      $this->recalculateAssociatedRequests(
        $payment,
        $actor,
        'Pago ' . $payment->getPaymentNumber() . ' anulado: ' . $cleanReason,
      );
    }

    return $payment;
  }

  /**
   * Recalculates paid_amount and business status for requests in a payment.
   */
  public function recalculateAssociatedRequests(PaymentInterface $payment, AccountInterface $actor, string $note = ''): void {
    $itemStorage = $this->entityTypeManager->getStorage('payment_item');
    $requestStorage = $this->entityTypeManager->getStorage('service_request');

    $itemIds = $itemStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('payment_id', $payment->id())
      ->execute();

    if ($itemIds === []) {
      return;
    }

    $requestIds = [];
    foreach ($itemStorage->loadMultiple($itemIds) as $item) {
      if ($item instanceof PaymentItemInterface && $item->getServiceRequestId() !== NULL) {
        $requestIds[(int) $item->getServiceRequestId()] = (int) $item->getServiceRequestId();
      }
    }

    $today = date('Y-m-d');
    foreach ($requestIds as $requestId) {
      $requestStorage->resetCache([$requestId]);
      $request = $requestStorage->load($requestId);
      if (!$request instanceof ServiceRequestInterface) {
        continue;
      }

      $approvedPaid = $this->sumApprovedPaymentsForRequest($requestId);
      $cappedPaid = min((float) $request->getAmount(), $approvedPaid);
      $request->set('paid_amount', number_format($cappedPaid, 2, '.', ''));

      $balance = round((float) $request->getAmount() - $cappedPaid, 2);
      if ($balance <= 0.0) {
        $targetStatus = ServiceRequestInterface::STATUS_PAGADA;
        if (!in_array($request->getStatus(), [
          ServiceRequestInterface::STATUS_PAGADA,
          ServiceRequestInterface::STATUS_EN_PROCESO,
          ServiceRequestInterface::STATUS_FINALIZADA,
        ], TRUE)) {
          $this->requestStateManager->transition($request, $targetStatus, $actor, $note);
        }
        else {
          $request->save();
        }
      }
      else {
        $targetStatus = $this->resolveUnpaidStatus($request, $today);
        if ($request->getStatus() !== $targetStatus) {
          $this->requestStateManager->transition($request, $targetStatus, $actor, $note);
        }
        else {
          $request->save();
        }
      }
    }
  }

  /**
   * Sums payment_item amounts from approved payments for one service request.
   */
  private function sumApprovedPaymentsForRequest(int $serviceRequestId): float {
    $itemStorage = $this->entityTypeManager->getStorage('payment_item');
    $paymentStorage = $this->entityTypeManager->getStorage('payment');

    $itemIds = $itemStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('service_request_id', $serviceRequestId)
      ->execute();

    if ($itemIds === []) {
      return 0.0;
    }

    $total = 0.0;
    foreach ($itemStorage->loadMultiple($itemIds) as $item) {
      if (!$item instanceof PaymentItemInterface || $item->getPaymentId() === NULL) {
        continue;
      }
      $paymentStorage->resetCache([$item->getPaymentId()]);
      $parent = $paymentStorage->load($item->getPaymentId());
      if ($parent instanceof PaymentInterface && $parent->getStatus() === PaymentInterface::STATUS_APROBADO) {
        $total += (float) $item->getAmount();
      }
    }

    return round($total, 2);
  }

  /**
   * Determines the unpaid fallback status after voiding/recalculating.
   */
  private function resolveUnpaidStatus(ServiceRequestInterface $request, string $today): string {
    $modeId = $request->getPaymentModeId();
    if ($modeId === 'sin_metodo') {
      return ServiceRequestInterface::STATUS_ORDEN_GENERADA;
    }
    if ($modeId === 'pago_7_dias') {
      $dueDate = $request->getDueDate();
      if ($dueDate !== NULL && $dueDate < $today) {
        return ServiceRequestInterface::STATUS_VENCIDA;
      }
      return ServiceRequestInterface::STATUS_POR_PAGAR;
    }
    return ServiceRequestInterface::STATUS_PENDIENTE_PAGO;
  }

}
