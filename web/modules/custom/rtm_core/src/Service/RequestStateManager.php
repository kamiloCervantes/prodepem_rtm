<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\PaymentModeInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Event\RequestStatusChangedEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Enforces allowed status transitions on service_request entities.
 */
final class RequestStateManager {

  /**
   * Standard transition map from status => allowed next statuses.
   *
   * @var array<string, array<int, string>>
   */
  private const TRANSITIONS = [
    ServiceRequestInterface::STATUS_PENDIENTE_PAGO => [
      ServiceRequestInterface::STATUS_PAGADA,
      ServiceRequestInterface::STATUS_ANULADA,
    ],
    ServiceRequestInterface::STATUS_POR_PAGAR => [
      ServiceRequestInterface::STATUS_VENCIDA,
      ServiceRequestInterface::STATUS_PAGADA,
      ServiceRequestInterface::STATUS_ANULADA,
    ],
    ServiceRequestInterface::STATUS_ORDEN_GENERADA => [
      ServiceRequestInterface::STATUS_PAGADA,
      ServiceRequestInterface::STATUS_ANULADA,
    ],
    ServiceRequestInterface::STATUS_VENCIDA => [
      ServiceRequestInterface::STATUS_PAGADA,
      ServiceRequestInterface::STATUS_ANULADA,
    ],
    ServiceRequestInterface::STATUS_PAGADA => [
      ServiceRequestInterface::STATUS_EN_PROCESO,
      ServiceRequestInterface::STATUS_PENDIENTE_PAGO,
      ServiceRequestInterface::STATUS_POR_PAGAR,
      ServiceRequestInterface::STATUS_VENCIDA,
      ServiceRequestInterface::STATUS_ORDEN_GENERADA,
    ],
    ServiceRequestInterface::STATUS_EN_PROCESO => [
      ServiceRequestInterface::STATUS_FINALIZADA,
      ServiceRequestInterface::STATUS_PAGADA,
    ],
    ServiceRequestInterface::STATUS_FINALIZADA => [
      ServiceRequestInterface::STATUS_EN_PROCESO,
    ],
    ServiceRequestInterface::STATUS_ANULADA => [],
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Resolves initial status and optional due date for a payment mode.
   *
   * @phpstan-return array{status: string, due_date: string|null}
   *
   * @return array
   *   Initial status and due_date.
   */
  public function resolveInitialState(string $paymentModeId, ?\DateTimeInterface $now = NULL): array {
    $mode = $this->entityTypeManager->getStorage('payment_mode')->load($paymentModeId);
    if (!$mode instanceof PaymentModeInterface) {
      throw new \InvalidArgumentException(sprintf('Modo de pago desconocido "%s".', $paymentModeId));
    }

    if (!$mode->isOnlineCharge()) {
      return [
        'status' => ServiceRequestInterface::STATUS_ORDEN_GENERADA,
        'due_date' => NULL,
      ];
    }

    $dueDays = $mode->getDueDays();
    if ($dueDays > 0) {
      $configuredDays = (int) ($this->configFactory->get('rtm_core.settings')->get('credit_due_days') ?? $dueDays);
      $effectiveDays = $configuredDays > 0 ? $configuredDays : $dueDays;
      $baseDate = $now instanceof \DateTimeImmutable
        ? $now
        : \DateTimeImmutable::createFromInterface($now ?? new \DateTimeImmutable('now'));
      $dueDate = $baseDate->modify('+' . $effectiveDays . ' days')->format('Y-m-d');

      return [
        'status' => ServiceRequestInterface::STATUS_POR_PAGAR,
        'due_date' => $dueDate,
      ];
    }

    return [
      'status' => ServiceRequestInterface::STATUS_PENDIENTE_PAGO,
      'due_date' => NULL,
    ];
  }

  /**
   * Checks whether transitioning a request to $toStatus is allowed.
   */
  public function canTransition(ServiceRequestInterface $request, string $toStatus, ?AccountInterface $actor = NULL): bool {
    $fromStatus = $request->getStatus();
    if ($fromStatus === $toStatus) {
      return FALSE;
    }

    $allowed = self::TRANSITIONS[$fromStatus] ?? [];
    if (!in_array($toStatus, $allowed, TRUE)) {
      return FALSE;
    }

    // Only administrators can revert a finalized request back to in-progress.
    if ($fromStatus === ServiceRequestInterface::STATUS_FINALIZADA && $toStatus === ServiceRequestInterface::STATUS_EN_PROCESO) {
      return $actor !== NULL && $actor->hasPermission('administer rtm settings');
    }

    // Cannot cancel a request that already has approved payments.
    if ($toStatus === ServiceRequestInterface::STATUS_ANULADA && (float) $request->getPaidAmount() > 0) {
      return FALSE;
    }

    return TRUE;
  }

  /**
   * Applies a validated state transition, saves revision and dispatches event.
   */
  public function transition(ServiceRequestInterface $request, string $toStatus, AccountInterface $actor, string $note = ''): ServiceRequestInterface {
    $fromStatus = $request->getStatus();
    if (!$this->canTransition($request, $toStatus, $actor)) {
      throw new \DomainException(sprintf(
        'Transición inválida para solicitud %s: "%s" -> "%s".',
        $request->getRequestNumber() ?: '#' . $request->id(),
        $fromStatus,
        $toStatus,
      ));
    }

    $request->setNewRevision(TRUE);
    $request->setStatus($toStatus);
    $request->setRevisionUserId((int) $actor->id());
    $request->setRevisionCreationTime($this->time->getRequestTime());
    $log = sprintf('Estado: %s -> %s', $fromStatus, $toStatus);
    if (trim($note) !== '') {
      $log .= ' | ' . trim($note);
    }
    $request->setRevisionLogMessage($log);
    $request->save();

    $event = new RequestStatusChangedEvent($request, $fromStatus, $toStatus, trim($note), $actor);
    $this->eventDispatcher->dispatch($event, RequestStatusChangedEvent::EVENT_NAME);

    return $request;
  }

}
