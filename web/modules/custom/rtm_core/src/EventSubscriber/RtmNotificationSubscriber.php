<?php

declare(strict_types=1);

namespace Drupal\rtm_core\EventSubscriber;

use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Event\PaymentReminderEvent;
use Drupal\rtm_core\Event\PaymentStatusChangedEvent;
use Drupal\rtm_core\Event\RequestStatusChangedEvent;
use Drupal\rtm_core\Service\RtmNotificationService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Subscribes to RTM domain events and enqueues transactional email notices.
 */
final class RtmNotificationSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly RtmNotificationService $notificationService,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, string>
   *   Event mapping.
   */
  public static function getSubscribedEvents(): array {
    return [
      RequestStatusChangedEvent::EVENT_NAME => 'onRequestStatusChanged',
      PaymentStatusChangedEvent::EVENT_NAME => 'onPaymentStatusChanged',
      PaymentReminderEvent::EVENT_NAME => 'onPaymentReminder',
    ];
  }

  /**
   * Handles service_request status transitions.
   */
  public function onRequestStatusChanged(RequestStatusChangedEvent $event): void {
    $request = $event->serviceRequest;
    $to = $event->toStatus;

    $templateMap = [
      ServiceRequestInterface::STATUS_VENCIDA => ['request_overdue', 'Solicitud vencida'],
      ServiceRequestInterface::STATUS_EN_PROCESO => ['request_in_progress', 'Solicitud en proceso'],
      ServiceRequestInterface::STATUS_FINALIZADA => ['request_finished', 'Solicitud finalizada'],
    ];

    if (!isset($templateMap[$to])) {
      return;
    }

    [$templateKey, $headline] = $templateMap[$to];
    $recipients = $this->notificationService->getOrganizationRecipients(
      (int) $request->getOwnerId(),
      $request->getCdaId(),
    );

    $this->notificationService->enqueue(
      $templateKey,
      $recipients,
      sprintf('%s: %s', $headline, $request->getRequestNumber()),
      [
        'headline' => $headline,
        'request_number' => $request->getRequestNumber(),
        'vehicle_plate' => $request->getVehiclePlate(),
        'amount' => '$' . number_format((float) $request->getAmount(), 0, ',', '.') . ' COP',
        'status' => ServiceRequestInterface::STATUS_LABELS[$to],
        'due_date' => $request->getDueDate() ?? 'N/A',
        'note' => $event->note,
      ],
    );
  }

  /**
   * Handles payment status transitions and en_revision alerts.
   */
  public function onPaymentStatusChanged(PaymentStatusChangedEvent $event): void {
    $payment = $event->payment;
    $to = $event->toStatus;

    if ($to === PaymentInterface::STATUS_EN_REVISION) {
      $distributors = $this->notificationService->getDistributorRecipients();
      $this->notificationService->enqueue(
        'payment_in_revision',
        $distributors,
        sprintf('Alerta: pago en revisión %s', $payment->getPaymentNumber()),
        [
          'headline' => 'Alerta: pago en revisión por diferencia de monto',
          'payment_number' => $payment->getPaymentNumber(),
          'amount' => '$' . number_format((float) $payment->getTotalAmount(), 0, ',', '.') . ' COP',
          'status' => PaymentInterface::STATUS_LABELS[PaymentInterface::STATUS_EN_REVISION],
          'note' => $event->reason,
        ],
      );
      return;
    }

    $templateMap = [
      PaymentInterface::STATUS_APROBADO => ['payment_approved', 'Pago aprobado'],
      PaymentInterface::STATUS_RECHAZADO => ['payment_rejected', 'Pago rechazado'],
      PaymentInterface::STATUS_EXPIRADO => ['payment_expired', 'Pago expirado'],
    ];

    if (!isset($templateMap[$to])) {
      return;
    }

    [$templateKey, $headline] = $templateMap[$to];
    $recipients = $this->notificationService->getOrganizationRecipients(
      (int) $payment->getOwnerId(),
      $payment->getCdaId(),
    );

    $this->notificationService->enqueue(
      $templateKey,
      $recipients,
      sprintf('%s: %s', $headline, $payment->getPaymentNumber()),
      [
        'headline' => $headline,
        'payment_number' => $payment->getPaymentNumber(),
        'amount' => '$' . number_format((float) $payment->getTotalAmount(), 0, ',', '.') . ' COP',
        'status' => PaymentInterface::STATUS_LABELS[$to],
        'note' => $event->reason,
      ],
    );
  }

  /**
   * Handles 2-day and same-day 7-day credit reminders.
   */
  public function onPaymentReminder(PaymentReminderEvent $event): void {
    $request = $event->serviceRequest;
    $isToday = $event->reminderType === PaymentReminderEvent::TYPE_DUE_TODAY;
    $templateKey = $isToday ? 'reminder_today' : 'reminder_2d';
    $headline = $isToday
      ? 'Recordatorio: tu solicitud vence hoy'
      : 'Recordatorio: tu solicitud vence en 2 días';

    $recipients = $this->notificationService->getOrganizationRecipients(
      (int) $request->getOwnerId(),
      $request->getCdaId(),
    );

    $this->notificationService->enqueue(
      $templateKey,
      $recipients,
      sprintf('%s (%s)', $headline, $request->getRequestNumber()),
      [
        'headline' => $headline,
        'request_number' => $request->getRequestNumber(),
        'vehicle_plate' => $request->getVehiclePlate(),
        'amount' => '$' . number_format((float) $request->getBalance(), 0, ',', '.') . ' COP',
        'due_date' => $event->dueDate,
      ],
    );
  }

}
