<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Provides an interface defining a Payment entity.
 */
interface PaymentInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {

  public const CHANNEL_REFACIL = 'refacil';
  public const CHANNEL_MANUAL = 'manual';
  public const CHANNEL_ORDEN_PAGO = 'orden_pago';

  public const CHANNELS = [
    self::CHANNEL_REFACIL => 'Refácil (en línea)',
    self::CHANNEL_MANUAL => 'Pago manual',
    self::CHANNEL_ORDEN_PAGO => 'Orden de pago',
  ];

  public const STATUS_PENDIENTE = 'pendiente';
  public const STATUS_EN_PROCESO = 'en_proceso';
  public const STATUS_APROBADO = 'aprobado';
  public const STATUS_RECHAZADO = 'rechazado';
  public const STATUS_EXPIRADO = 'expirado';
  public const STATUS_EN_REVISION = 'en_revision';
  public const STATUS_ANULADO = 'anulado';

  public const STATUS_LABELS = [
    self::STATUS_PENDIENTE => 'Pendiente',
    self::STATUS_EN_PROCESO => 'En proceso',
    self::STATUS_APROBADO => 'Aprobado',
    self::STATUS_RECHAZADO => 'Rechazado',
    self::STATUS_EXPIRADO => 'Expirado',
    self::STATUS_EN_REVISION => 'En revisión',
    self::STATUS_ANULADO => 'Anulado',
  ];

  /**
   * Returns the unique payment number (e.g. PAG-2026-000001).
   */
  public function getPaymentNumber(): string;

  /**
   * Returns the owning CDA organization ID, or NULL.
   */
  public function getCdaId(): ?int;

  /**
   * Returns the payment channel key (refacil, manual, orden_pago).
   */
  public function getChannel(): string;

  /**
   * Returns the payment status key.
   */
  public function getStatus(): string;

  /**
   * Sets the payment status key.
   */
  public function setStatus(string $status): self;

  /**
   * Returns total payment amount formatted as decimal string.
   */
  public function getTotalAmount(): string;

  /**
   * Returns ISO currency code (e.g. COP).
   */
  public function getCurrency(): string;

  /**
   * Returns the gateway idempotency reference (UUID <= 36 chars).
   */
  public function getGatewayReference(): string;

  /**
   * Returns the gateway transaction ID returned by provider.
   */
  public function getGatewayTransactionId(): string;

  /**
   * Returns the payment checkout URL if applicable.
   */
  public function getPaymentUrl(): string;

  /**
   * Returns approval timestamp (ISO datetime string) or NULL.
   */
  public function getPaidAt(): ?string;

  /**
   * Returns the mandatory reason when status is anulado.
   */
  public function getVoidReason(): string;

  /**
   * Returns gateway fee cost in COP.
   */
  public function getGatewayCost(): string;

  /**
   * Returns net received amount in COP.
   */
  public function getNetAmount(): string;

}
