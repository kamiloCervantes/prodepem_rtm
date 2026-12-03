<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Event;

use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event dispatched for upcoming or due-today 7-day payment reminders.
 */
final class PaymentReminderEvent extends Event {

  public const EVENT_NAME = 'rtm_core.payment_reminder';
  public const TYPE_DUE_IN_2_DAYS = 'due_in_2_days';
  public const TYPE_DUE_TODAY = 'due_today';

  public function __construct(
    public readonly ServiceRequestInterface $serviceRequest,
    public readonly string $reminderType,
    public readonly string $dueDate,
    public readonly int $daysRemaining,
  ) {}

}
