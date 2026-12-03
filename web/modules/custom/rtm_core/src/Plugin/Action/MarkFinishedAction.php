<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\RequestStateManager;
use Drupal\views_bulk_operations\Action\ViewsBulkOperationsActionBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * VBO action to mark in-progress service requests as finished.
 *
 * @Action(
 *   id = "rtm_core_mark_finished",
 *   label = @Translation("Marcar finalizada"),
 *   type = "service_request",
 *   confirm = FALSE,
 * )
 */
final class MarkFinishedAction extends ViewsBulkOperationsActionBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a MarkFinishedAction plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected RequestStateManager $requestStateManager,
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
      $container->get('rtm_core.request_state_manager'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function execute(mixed $entity = NULL): void {
    if (!$entity instanceof ServiceRequestInterface) {
      return;
    }
    try {
      $this->requestStateManager->transition(
        $entity,
        ServiceRequestInterface::STATUS_FINALIZADA,
        $this->currentUser,
        'Marcada finalizada por acción en lote.',
      );
    }
    catch (\Throwable $e) {
      $this->messenger()->addError(new TranslatableMarkup('@num: @msg', [
        '@num' => $entity->getRequestNumber(),
        '@msg' => $e->getMessage(),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function access(mixed $object, ?AccountInterface $account = NULL, mixed $return_as_object = FALSE): bool|AccessResultInterface {
    $acc = $account ?? $this->currentUser;
    $allowed = AccessResult::allowedIfHasPermission($acc, 'update service_request progress');
    if ($object instanceof ServiceRequestInterface && $object->getStatus() !== ServiceRequestInterface::STATUS_EN_PROCESO) {
      $allowed = AccessResult::forbidden('Solo solicitudes en proceso pasan a finalizada.');
    }
    return $return_as_object ? $allowed : $allowed->isAllowed();
  }

}
