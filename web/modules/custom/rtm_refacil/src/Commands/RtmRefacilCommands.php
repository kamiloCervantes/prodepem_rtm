<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\UserSession;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Service\PaymentCheckoutService;
use Drupal\rtm_refacil\Service\RefacilClient;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for Refácil Pay API 2.0 integration and support.
 */
final class RtmRefacilCommands extends DrushCommands {

  public function __construct(
    private readonly RefacilClient $refacilClient,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PaymentCheckoutService $paymentCheckout,
  ) {
    parent::__construct();
  }

  /**
   * Registers the fallback webhook URL via Refácil /user-webhooks.
   *
   * @param array<string, mixed> $options
   *   Command options.
   */
  #[CLI\Command(name: 'rtm-refacil:register-webhook', aliases: ['rtm-rw'])]
  #[CLI\Option(name: 'url', description: 'URL absoluta del webhook (por defecto usa la ruta rtm_refacil.webhook).')]
  #[CLI\Option(name: 'type', description: 'ID numérico del tipo de webhook (webhookTypeId, por defecto 1).')]
  #[CLI\Usage(name: 'drush rtm-refacil:register-webhook --url=https://ejemplo.com/api/refacil/webhook --type=1', description: 'Registra el webhook de respaldo en Refácil.')]
  public function registerWebhook(array $options = ['url' => NULL, 'type' => 1]): int {
    $webhookUrl = is_string($options['url'] ?? NULL) && trim($options['url']) !== ''
      ? trim($options['url'])
      : Url::fromRoute('rtm_refacil.webhook', [], ['absolute' => TRUE])->toString();
    $webhookTypeId = (int) ($options['type'] ?? 1);

    $response = $this->refacilClient->registerUserWebhook($webhookUrl, $webhookTypeId);
    $this->logger()?->success(dt('Webhook registrado en Refácil (@url) con código HTTP @code.', [
      '@url' => $webhookUrl,
      '@code' => $response['http_code'],
    ]));

    return self::EXIT_SUCCESS;
  }

  /**
   * Queries and synchronizes the status of a payment against Refácil.
   */
  #[CLI\Command(name: 'rtm-refacil:status', aliases: ['rtm-rs'])]
  #[CLI\Argument(name: 'payment', description: 'ID numérico o número de pago (ej. PAG-2026-000001).')]
  #[CLI\Usage(name: 'drush rtm-refacil:status PAG-2026-000001', description: 'Consulta el estado actual en Refácil y sincroniza el pago.')]
  public function status(string $payment): int {
    $storage = $this->entityTypeManager->getStorage('payment');
    $entity = NULL;

    if (ctype_digit($payment)) {
      $entity = $storage->load((int) $payment);
    }
    if (!$entity instanceof PaymentInterface) {
      $found = $storage->loadByProperties(['payment_number' => $payment]);
      $entity = $found !== [] ? reset($found) : NULL;
    }

    if (!$entity instanceof PaymentInterface) {
      $this->logger()?->error(dt('No se encontró el pago "@payment".', ['@payment' => $payment]));
      return self::EXIT_FAILURE;
    }

    $before = $entity->getStatus();
    $systemActor = new UserSession(['uid' => 0, 'name' => 'drush-rtm-refacil']);
    $updated = $this->paymentCheckout->syncPaymentStatus($entity, $systemActor);

    $this->output()->writeln(sprintf(
      'Pago: %s (ID %s) | Estado anterior: %s | Estado actual: %s | Ref. pasarela: %s',
      $updated->getPaymentNumber(),
      (string) $updated->id(),
      $before,
      $updated->getStatus(),
      $updated->getGatewayTransactionId() ?: 'N/A',
    ));

    return self::EXIT_SUCCESS;
  }

}
