<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;

/**
 * Provides an interface defining a SOAT Rate content entity.
 */
interface SoatRateInterface extends ContentEntityInterface, EntityChangedInterface {

  public const CATEGORIES = [
    'ciclomotor' => 'Ciclomotor',
    'motos' => 'Motos',
    'camperos_camionetas' => 'Camperos y camionetas',
    'carga_mixto' => 'Carga o mixto',
    'autos_familiares' => 'Autos familiares',
    'pasajeros_6_omas' => 'Vehículos de 6 o más pasajeros',
    'autos_negocios_taxis' => 'Autos de negocios y taxis',
    'publico_urbano' => 'Servicio público urbano',
    'publico_intermunicipal' => 'Servicio público intermunicipal',
    'oficiales_especiales' => 'Oficiales y especiales',
  ];

  public const SERVICE_TYPES = [
    'particular' => 'Particular',
    'publico' => 'Público',
  ];

  /**
   * Returns the official SOAT rate code.
   */
  public function getCode(): string;

  /**
   * Returns the SOAT vehicle category key.
   */
  public function getCategory(): string;

  /**
   * Returns the service type key (particular or publico).
   */
  public function getServiceType(): string;

  /**
   * Returns the minimum engine displacement in cc, or NULL if unbounded.
   */
  public function getCcMin(): ?int;

  /**
   * Returns the maximum engine displacement in cc, or NULL if unbounded.
   */
  public function getCcMax(): ?int;

  /**
   * Returns the minimum vehicle age in years, or NULL if unbounded.
   */
  public function getAgeMin(): ?int;

  /**
   * Returns the maximum vehicle age in years, or NULL if unbounded.
   */
  public function getAgeMax(): ?int;

  /**
   * Returns the minimum passenger capacity, or NULL if unbounded.
   */
  public function getPassengersMin(): ?int;

  /**
   * Returns the maximum passenger capacity, or NULL if unbounded.
   */
  public function getPassengersMax(): ?int;

  /**
   * Returns the minimum tonnage, or NULL if unbounded.
   */
  public function getTonsMin(): ?float;

  /**
   * Returns the maximum tonnage, or NULL if unbounded.
   */
  public function getTonsMax(): ?float;

  /**
   * Returns the insurance premium component in COP.
   */
  public function getPremium(): string;

  /**
   * Returns the ADRES contribution component in COP.
   */
  public function getAdresContribution(): string;

  /**
   * Returns the RUNT fee component in COP.
   */
  public function getRuntFee(): string;

  /**
   * Returns the total amount in COP.
   */
  public function getTotal(): string;

  /**
   * Returns whether this row uses a regulated special discount rate.
   */
  public function isSpecialRate(): bool;

  /**
   * Returns the start date (YYYY-MM-DD).
   */
  public function getValidFrom(): string;

  /**
   * Returns the optional end date (YYYY-MM-DD), or NULL.
   */
  public function getValidTo(): ?string;

}
