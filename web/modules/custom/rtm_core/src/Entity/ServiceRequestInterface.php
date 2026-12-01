<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Defines an interface for Service Request revisionable entities.
 */
interface ServiceRequestInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface, RevisionLogInterface {

  public const STATUS_PENDIENTE_PAGO = 'pendiente_pago';
  public const STATUS_POR_PAGAR = 'por_pagar';
  public const STATUS_ORDEN_GENERADA = 'orden_generada';
  public const STATUS_VENCIDA = 'vencida';
  public const STATUS_PAGADA = 'pagada';
  public const STATUS_EN_PROCESO = 'en_proceso';
  public const STATUS_FINALIZADA = 'finalizada';
  public const STATUS_ANULADA = 'anulada';

  public const STATUS_LABELS = [
    self::STATUS_PENDIENTE_PAGO => 'Pendiente de pago',
    self::STATUS_POR_PAGAR => 'Por pagar',
    self::STATUS_ORDEN_GENERADA => 'Orden generada',
    self::STATUS_VENCIDA => 'Vencida',
    self::STATUS_PAGADA => 'Pagada',
    self::STATUS_EN_PROCESO => 'En proceso',
    self::STATUS_FINALIZADA => 'Finalizada',
    self::STATUS_ANULADA => 'Anulada',
  ];

  public const DOC_TYPES = [
    'CC' => 'Cédula de ciudadanía',
    'CE' => 'Cédula de extranjería',
    'NIT' => 'NIT',
    'PP' => 'Pasaporte',
    'TI' => 'Tarjeta de identidad',
  ];

  /**
   * Returns the unique sequential request number (e.g. RTM-2026-000001).
   */
  public function getRequestNumber(): string;

  /**
   * Returns the owning CDA organization ID, or NULL.
   */
  public function getCdaId(): ?int;

  /**
   * Returns the selected payment_mode config entity ID.
   */
  public function getPaymentModeId(): string;

  /**
   * Returns the business status key.
   */
  public function getStatus(): string;

  /**
   * Sets the business status key.
   */
  public function setStatus(string $status): self;

  /**
   * Returns the frozen total amount in COP.
   */
  public function getAmount(): string;

  /**
   * Returns the total paid amount from approved payments in COP.
   */
  public function getPaidAmount(): string;

  /**
   * Returns the computed remaining balance in COP.
   */
  public function getBalance(): string;

  /**
   * Returns the rate calculator plugin ID used.
   */
  public function getRateSource(): string;

  /**
   * Returns the rate reference identifier.
   */
  public function getRateReference(): string;

  /**
   * Returns the decoded rate details JSON array.
   *
   * @return array<string, mixed>
   *   Decoded rate breakdown details.
   */
  public function getRateDetails(): array;

  /**
   * Returns the optional due date (YYYY-MM-DD), or NULL.
   */
  public function getDueDate(): ?string;

  /**
   * Returns the uppercase vehicle license plate.
   */
  public function getVehiclePlate(): string;

  /**
   * Returns the referenced vehicle_type taxonomy term ID, or NULL.
   */
  public function getVehicleClassId(): ?int;

  /**
   * Returns the holder name.
   */
  public function getHolderName(): string;

  /**
   * Returns the holder email address.
   */
  public function getHolderEmail(): string;

  /**
   * Returns the holder phone number.
   */
  public function getHolderPhone(): string;

}
