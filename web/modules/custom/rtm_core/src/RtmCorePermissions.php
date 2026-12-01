<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides dynamic permissions for service request types and payment modes.
 */
final class RtmCorePermissions implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * Returns dynamic permissions for request types and payment modes.
   *
   * @return array<string, array<string, mixed>>
   *   Permission definitions keyed by permission machine name.
   */
  public function permissions(): array {
    $permissions = [];

    if ($this->entityTypeManager->hasDefinition('service_request_type')) {
      $requestTypes = $this->entityTypeManager
        ->getStorage('service_request_type')
        ->loadMultiple();

      foreach ($requestTypes as $requestType) {
        $typeId = (string) $requestType->id();
        $permissions['create service_request ' . $typeId] = [
          'title' => $this->t('Crear solicitudes de tipo %type', ['%type' => $requestType->label()]),
          'description' => $this->t('Permite crear nuevas solicitudes de servicio de tipo %type.', ['%type' => $requestType->label()]),
          'provider' => 'rtm_core',
          'dependencies' => [
            'config' => [$requestType->getConfigDependencyName()],
          ],
        ];
      }
    }

    if ($this->entityTypeManager->hasDefinition('payment_mode')) {
      $paymentModes = $this->entityTypeManager
        ->getStorage('payment_mode')
        ->loadMultiple();

      foreach ($paymentModes as $paymentMode) {
        $modeId = (string) $paymentMode->id();
        $permissions['use payment mode ' . $modeId] = [
          'title' => $this->t('Usar modo de pago %mode', ['%mode' => $paymentMode->label()]),
          'description' => $this->t('Permite crear solicitudes seleccionando el modo de pago %mode.', ['%mode' => $paymentMode->label()]),
          'provider' => 'rtm_core',
          'dependencies' => [
            'config' => [$paymentMode->getConfigDependencyName()],
          ],
        ];
      }
    }

    return $permissions;
  }

}
