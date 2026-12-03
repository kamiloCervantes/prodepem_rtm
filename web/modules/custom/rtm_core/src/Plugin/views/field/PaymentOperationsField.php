<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\field;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders contextual operation links for payment rows.
 */
#[ViewsField('rtm_payment_operations')]
final class PaymentOperationsField extends FieldPluginBase {

  /**
   * Constructs a PaymentOperationsField plugin.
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
    if (!$entity instanceof PaymentInterface) {
      return '';
    }

    $links = [
      'view' => [
        'title' => $this->t('Ver'),
        'url' => Url::fromRoute('entity.payment.canonical', ['payment' => $entity->id()]),
      ],
    ];

    $status = $entity->getStatus();
    if ($status === PaymentInterface::STATUS_APROBADO) {
      $links['receipt'] = [
        'title' => $this->t('Comprobante PDF'),
        'url' => Url::fromRoute('rtm_core.payment_receipt_pdf', ['payment' => $entity->id()]),
      ];
    }

    if ($this->currentUser->hasPermission('void payment')) {
      if ($status === PaymentInterface::STATUS_EN_REVISION) {
        $links['resolve'] = [
          'title' => $this->t('Resolver'),
          'url' => Url::fromRoute('rtm_core.payment_resolve', ['payment' => $entity->id()]),
        ];
      }
      if (in_array($status, [PaymentInterface::STATUS_APROBADO, PaymentInterface::STATUS_EN_REVISION], TRUE)) {
        $links['void'] = [
          'title' => $this->t('Anular'),
          'url' => Url::fromRoute('rtm_core.payment_void', ['payment' => $entity->id()]),
        ];
      }
    }

    return [
      '#type' => 'operations',
      '#links' => $links,
    ];
  }

}
