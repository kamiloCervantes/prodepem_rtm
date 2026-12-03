<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\UserSession;
use Drupal\Core\State\StateInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Event\PaymentReminderEvent;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Handles daily overdue transitions and due-date reminder dispatches.
 */
final class ServiceRequestMaintenanceService {

  private const STATE_REMINDER_LOG_PREFIX = 'rtm_core.reminders_sent.';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RequestStateManager $requestStateManager,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Marks overdue 7-day requests as vencida and dispatches due reminders.
   *
   * @return array{overdue: int, reminders_2d: int, reminders_today: int}
   *   Summary counters.
   */
  public function processOverdueAndReminders(?\DateTimeInterface $now = NULL): array {
    $tz = new \DateTimeZone('America/Bogota');
    $baseDate = $now !== NULL
      ? \DateTimeImmutable::createFromInterface($now)->setTimezone($tz)
      : (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($tz);

    $today = $baseDate->format('Y-m-d');
    $inTwoDays = $baseDate->modify('+2 days')->format('Y-m-d');

    $overdueCount = $this->markOverdueRequests($today);
    $reminders2d = $this->dispatchReminders($today, $inTwoDays, PaymentReminderEvent::TYPE_DUE_IN_2_DAYS, 2);
    $remindersToday = $this->dispatchReminders($today, $today, PaymentReminderEvent::TYPE_DUE_TODAY, 0);

    $this->logger->info('Mantenimiento diario RTM (@date): @overdue vencidas, @r2 recordatorios (2 días), @r0 recordatorios (hoy).', [
      '@date' => $today,
      '@overdue' => $overdueCount,
      '@r2' => $reminders2d,
      '@r0' => $remindersToday,
    ]);

    return [
      'overdue' => $overdueCount,
      'reminders_2d' => $reminders2d,
      'reminders_today' => $remindersToday,
    ];
  }

  /**
   * Transitions por_pagar requests with due_date < today to vencida.
   */
  private function markOverdueRequests(string $today): int {
    $storage = $this->entityTypeManager->getStorage('service_request');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', ServiceRequestInterface::STATUS_POR_PAGAR)
      ->condition('payment_mode', 'pago_7_dias')
      ->condition('due_date', $today, '<')
      ->execute();

    if ($ids === []) {
      return 0;
    }

    $actor = new UserSession(['uid' => 0, 'name' => 'rtm-cron']);
    $count = 0;
    foreach ($storage->loadMultiple($ids) as $request) {
      if (!$request instanceof ServiceRequestInterface) {
        continue;
      }
      if ($request->getStatus() !== ServiceRequestInterface::STATUS_POR_PAGAR) {
        continue;
      }
      $this->requestStateManager->transition(
        $request,
        ServiceRequestInterface::STATUS_VENCIDA,
        $actor,
        'Vencimiento automático por plazo de 7 días calendario.',
      );
      $count++;
    }

    return $count;
  }

  /**
   * Dispatches idempotent reminder events for a target due_date.
   */
  private function dispatchReminders(string $today, string $targetDueDate, string $reminderType, int $daysRemaining): int {
    $storage = $this->entityTypeManager->getStorage('service_request');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', ServiceRequestInterface::STATUS_POR_PAGAR)
      ->condition('payment_mode', 'pago_7_dias')
      ->condition('due_date', $targetDueDate)
      ->execute();

    if ($ids === []) {
      return 0;
    }

    $stateKey = self::STATE_REMINDER_LOG_PREFIX . $today;
    $sentMap = $this->state->get($stateKey, []);
    if (!is_array($sentMap)) {
      $sentMap = [];
    }

    $dispatched = 0;
    foreach ($storage->loadMultiple($ids) as $request) {
      if (!$request instanceof ServiceRequestInterface) {
        continue;
      }
      $marker = $request->id() . ':' . $reminderType;
      if (isset($sentMap[$marker])) {
        continue;
      }

      $this->eventDispatcher->dispatch(
        new PaymentReminderEvent($request, $reminderType, $targetDueDate, $daysRemaining),
        PaymentReminderEvent::EVENT_NAME,
      );
      $sentMap[$marker] = TRUE;
      $dispatched++;
    }

    if ($dispatched > 0) {
      $this->state->set($stateKey, $sentMap);
    }

    return $dispatched;
  }

}
