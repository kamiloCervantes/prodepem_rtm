<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Event;

use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event dispatched whenever a service request changes business status.
 */
final class RequestStatusChangedEvent extends Event {

  public const EVENT_NAME = 'rtm_core.request_status_changed';

  public function __construct(
    public readonly ServiceRequestInterface $serviceRequest,
    public readonly string $fromStatus,
    public readonly string $toStatus,
    public readonly string $note,
    public readonly AccountInterface $actor,
  ) {}

}
