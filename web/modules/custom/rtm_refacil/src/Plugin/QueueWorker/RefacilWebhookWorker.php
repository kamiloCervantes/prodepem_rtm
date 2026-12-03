<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_refacil\Service\RefacilWebhookProcessor;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Processes queued Refácil webhook payloads.
 */
#[QueueWorker(
  id: 'rtm_refacil_webhook',
  title: new TranslatableMarkup('Procesador de webhooks Refácil'),
  cron: ['time' => 30],
)]
final class RefacilWebhookWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a RefacilWebhookWorker plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    private readonly RefacilWebhookProcessor $webhookProcessor,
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
      $container->get('rtm_refacil.webhook_processor'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem(mixed $data): void {
    if (!is_array($data)) {
      return;
    }
    $this->webhookProcessor->processPayload($data);
  }

}
