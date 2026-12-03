<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\views\EntityViewsData;

/**
 * Provides Views data integration for payment entities.
 */
final class PaymentViewsData extends EntityViewsData {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Views data array.
   */
  public function getViewsData(): array {
    $data = parent::getViewsData();

    $data['payment']['associated_requests'] = [
      'title' => $this->t('Solicitudes asociadas'),
      'help' => $this->t('Lista agregada de solicitudes asociadas con cantidad.'),
      'field' => [
        'id' => 'rtm_associated_requests',
      ],
    ];

    $data['payment']['request_number_filter'] = [
      'title' => $this->t('N.º de solicitud asociada'),
      'help' => $this->t('Filtra por número de solicitud asociada vía payment_item.'),
      'filter' => [
        'id' => 'rtm_payment_request_number',
      ],
    ];

    $data['payment']['vehicle_plate_filter'] = [
      'title' => $this->t('Placa asociada'),
      'help' => $this->t('Filtra por placa del vehículo en solicitudes asociadas.'),
      'filter' => [
        'id' => 'rtm_payment_vehicle_plate',
      ],
    ];

    $data['payment']['status_badge'] = [
      'title' => $this->t('Estado (etiqueta)'),
      'help' => $this->t('Etiqueta de estado con color.'),
      'field' => [
        'id' => 'rtm_status_badge',
      ],
    ];

    $data['payment']['rtm_operations'] = [
      'title' => $this->t('Acciones RTM'),
      'help' => $this->t('Enlaces de acción para pagos según permisos y estado.'),
      'field' => [
        'id' => 'rtm_payment_operations',
      ],
    ];

    return $data;
  }

}
