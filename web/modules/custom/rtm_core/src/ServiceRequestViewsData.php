<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\views\EntityViewsData;

/**
 * Provides Views data integration for service_request entities.
 */
final class ServiceRequestViewsData extends EntityViewsData {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Views data array.
   */
  public function getViewsData(): array {
    $data = parent::getViewsData();

    $data['service_request']['balance'] = [
      'title' => $this->t('Saldo pendiente'),
      'help' => $this->t('Diferencia calculada entre valor y pagado.'),
      'field' => [
        'id' => 'rtm_service_request_balance',
      ],
    ];

    $data['service_request']['has_balance'] = [
      'title' => $this->t('Solo con saldo pendiente'),
      'help' => $this->t('Filtra solicitudes donde amount > paid_amount.'),
      'filter' => [
        'id' => 'rtm_service_request_has_balance',
      ],
    ];

    $data['service_request']['overdue_filter'] = [
      'title' => $this->t('Vencidas'),
      'help' => $this->t('Filtra solicitudes vencidas o por pagar con fecha límite superada.'),
      'filter' => [
        'id' => 'rtm_service_request_overdue',
      ],
    ];

    $data['service_request']['payment_number_filter'] = [
      'title' => $this->t('N.º de pago asociado'),
      'help' => $this->t('Filtra por número de pago asociado vía payment_item.'),
      'filter' => [
        'id' => 'rtm_service_request_payment_number',
      ],
    ];

    $data['service_request']['associated_payments'] = [
      'title' => $this->t('Pagos asociados'),
      'help' => $this->t('Lista agregada de pagos asociados sin duplicar filas.'),
      'field' => [
        'id' => 'rtm_associated_payments',
      ],
    ];

    $data['service_request']['status_badge'] = [
      'title' => $this->t('Estado (etiqueta)'),
      'help' => $this->t('Etiqueta de estado con color.'),
      'field' => [
        'id' => 'rtm_status_badge',
      ],
    ];

    $data['service_request']['rtm_operations'] = [
      'title' => $this->t('Acciones RTM'),
      'help' => $this->t('Enlaces de acción según permisos y estado.'),
      'field' => [
        'id' => 'rtm_service_request_operations',
      ],
    ];

    return $data;
  }

}
