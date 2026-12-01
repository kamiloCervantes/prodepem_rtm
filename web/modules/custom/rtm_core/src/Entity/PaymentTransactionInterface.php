<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Provides an interface defining a Payment Transaction log entity.
 */
interface PaymentTransactionInterface extends ContentEntityInterface {

  public const OP_CREATE = 'create';
  public const OP_WEBHOOK = 'webhook';
  public const OP_QUERY = 'query';
  public const OP_VOID = 'void';

  public const OPERATIONS = [
    self::OP_CREATE => 'Creación',
    self::OP_WEBHOOK => 'Webhook',
    self::OP_QUERY => 'Consulta',
    self::OP_VOID => 'Anulación',
  ];

  /**
   * Returns the parent payment ID, or NULL.
   */
  public function getPaymentId(): ?int;

  /**
   * Returns the transaction operation key.
   */
  public function getOperation(): string;

  /**
   * Returns the gateway status string.
   */
  public function getGatewayStatus(): string;

  /**
   * Returns the HTTP status code recorded.
   */
  public function getHttpCode(): int;

}
