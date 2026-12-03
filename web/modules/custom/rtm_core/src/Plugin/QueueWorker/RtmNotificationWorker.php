<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Service\RtmNotificationService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Sends queued RTM transactional email notifications.
 */
#[QueueWorker(
  id: 'rtm_core_notification_queue',
  title: new TranslatableMarkup('Cola de notificaciones RTM'),
  cron: ['time' => 30],
)]
final class RtmNotificationWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs an RtmNotificationWorker plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected RtmNotificationService $notificationService,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('rtm_core.notification'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem(mixed $data): void {
    if (!is_array($data)) {
      return;
    }
    $this->notificationService->processQueueItem($data);
  }

}
