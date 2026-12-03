<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Event;

use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event dispatched whenever a payment entity changes status.
 */
final class PaymentStatusChangedEvent extends Event {

  public const EVENT_NAME = 'rtm_core.payment_status_changed';

  public function __construct(
    public readonly PaymentInterface $payment,
    public readonly string $fromStatus,
    public readonly string $toStatus,
    public readonly string $reason,
    public readonly ?AccountInterface $actor = NULL,
  ) {}

}
