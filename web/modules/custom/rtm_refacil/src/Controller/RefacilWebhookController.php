<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Queue\QueueFactory;
use Drupal\rtm_refacil\Service\RefacilClient;
use Drupal\rtm_refacil\Service\RefacilSignatureVerifier;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Receives signed Refácil Pay API 2.0 webhook notifications.
 */
final class RefacilWebhookController extends ControllerBase {

  public function __construct(
    private readonly RefacilClient $refacilClient,
    private readonly RefacilSignatureVerifier $signatureVerifier,
    private readonly QueueFactory $queueFactory,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_refacil.client'),
      $container->get('rtm_refacil.signature_verifier'),
      $container->get('queue'),
      $container->get('logger.channel.rtm_refacil'),
    );
  }

  /**
   * Validates HMAC-SHA1 signature and enqueues the notification for processing.
   */
  public function handle(Request $request): JsonResponse {
    $raw = $request->getContent();
    try {
      $payload = json_decode($raw, TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      $this->logger->warning('Webhook Refácil rechazado: cuerpo JSON inválido.');
      return new JsonResponse(['error' => 'Invalid JSON payload'], 400);
    }

    if (!is_array($payload)) {
      return new JsonResponse(['error' => 'Invalid payload'], 400);
    }

    $hashKey = $this->refacilClient->getKeySecret('hash_key');
    if (!$this->signatureVerifier->verify($payload, $hashKey)) {
      $this->logger->warning('Webhook Refácil rechazado (403): firma HMAC-SHA1 inválida o HASH_KEY no configurado.');
      return new JsonResponse(['error' => 'Invalid signature'], 403);
    }

    $this->queueFactory->get('rtm_refacil_webhook')->createItem($payload);

    return new JsonResponse(['status' => 'accepted'], 200);
  }

}
