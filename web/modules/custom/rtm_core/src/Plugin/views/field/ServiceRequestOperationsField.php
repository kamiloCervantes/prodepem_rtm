<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\field;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders contextual operation links for service_request rows.
 */
#[ViewsField('rtm_service_request_operations')]
final class ServiceRequestOperationsField extends FieldPluginBase {

  /**
   * Constructs a ServiceRequestOperationsField plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected AccountInterface $currentUser,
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
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // No extra SQL column needed.
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>|string
   *   Render array or empty string.
   */
  public function render(ResultRow $values): array|string {
    $entity = $this->getEntity($values);
    if (!$entity instanceof ServiceRequestInterface) {
      return '';
    }

    $links = [
      'view' => [
        'title' => $this->t('Ver'),
        'url' => Url::fromRoute('entity.service_request.canonical', ['service_request' => $entity->id()]),
      ],
    ];

    $status = $entity->getStatus();
    if ($entity->getPaymentModeId() === 'sin_metodo' && $status === ServiceRequestInterface::STATUS_ORDEN_GENERADA) {
      $links['order_pdf'] = [
        'title' => $this->t('Orden PDF'),
        'url' => Url::fromRoute('rtm_core.service_request_order_pdf', ['service_request' => $entity->id()]),
      ];
    }

    if ($this->currentUser->hasPermission('update service_request progress')) {
      if ($status === ServiceRequestInterface::STATUS_PAGADA) {
        $links['in_progress'] = [
          'title' => $this->t('En proceso'),
          'url' => Url::fromRoute('rtm_core.service_request_transition', [
            'service_request' => $entity->id(),
            'target_status' => ServiceRequestInterface::STATUS_EN_PROCESO,
          ]),
        ];
      }
      elseif ($status === ServiceRequestInterface::STATUS_EN_PROCESO) {
        $links['finish'] = [
          'title' => $this->t('Finalizar'),
          'url' => Url::fromRoute('rtm_core.service_request_transition', [
            'service_request' => $entity->id(),
            'target_status' => ServiceRequestInterface::STATUS_FINALIZADA,
          ]),
        ];
      }
    }

    if ($this->currentUser->hasPermission('cancel service_request')
      && in_array($status, [
        ServiceRequestInterface::STATUS_PENDIENTE_PAGO,
        ServiceRequestInterface::STATUS_POR_PAGAR,
        ServiceRequestInterface::STATUS_ORDEN_GENERADA,
        ServiceRequestInterface::STATUS_VENCIDA,
      ], TRUE)) {
      $links['cancel'] = [
        'title' => $this->t('Anular'),
        'url' => Url::fromRoute('rtm_core.service_request_transition', [
          'service_request' => $entity->id(),
          'target_status' => ServiceRequestInterface::STATUS_ANULADA,
        ]),
      ];
    }

    return [
      '#type' => 'operations',
      '#links' => $links,
    ];
  }

}
