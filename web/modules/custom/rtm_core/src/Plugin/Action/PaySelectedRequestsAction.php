<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\PaymentCheckoutService;
use Drupal\views_bulk_operations\Action\ViewsBulkOperationsActionBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * VBO action to pay multiple selected service_request entities in one batch.
 *
 * @Action(
 *   id = "rtm_core_pay_selected_requests",
 *   label = @Translation("Pagar seleccionadas"),
 *   type = "service_request",
 *   confirm = FALSE,
 * )
 */
final class PaySelectedRequestsAction extends ViewsBulkOperationsActionBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a PaySelectedRequestsAction plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected PaymentCheckoutService $paymentCheckout,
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
      $container->get('rtm_core.payment_checkout'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @param array<int, \Drupal\rtm_core\Entity\ServiceRequestInterface> $objects
   *   Selected service_request entities.
   *
   * @return array<int, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Action results.
   */
  public function executeMultiple(array $objects): array {
    $requests = array_values($objects);
    if ($requests === []) {
      return [];
    }

    try {
      $payment = $this->paymentCheckout->startGatewayPayment($requests, $this->currentUser);
      return [
        new TranslatableMarkup('Pago por bloque @num generado por $@amount COP.', [
          '@num' => $payment->getPaymentNumber(),
          '@amount' => number_format((float) $payment->getTotalAmount(), 0, ',', '.'),
        ]),
      ];
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($e->getMessage());
      return [];
    }
  }

  /**
   * {@inheritdoc}
   */
  public function execute(mixed $entity = NULL): void {
    if ($entity instanceof ServiceRequestInterface) {
      $this->executeMultiple([$entity]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    $account ??= $this->currentUser;
    if (!$object instanceof ServiceRequestInterface) {
      $result = AccessResult::forbidden();
      return $return_as_object ? $result : FALSE;
    }

    $allowed = $account->hasPermission('pay service_request')
      && $object->access('view', $account)
      && (float) $object->getBalance() > 0;
    $result = AccessResult::allowedIf($allowed)
      ->cachePerUser()
      ->cachePerPermissions()
      ->addCacheableDependency($object);

    return $return_as_object ? $result : $result->isAllowed();
  }

}
