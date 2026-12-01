<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controller for CDA organization user management.
 */
final class OrganizationUserController extends ControllerBase {

  public function __construct(
    private readonly OrganizationContextInterface $organizationContext,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.organization_context'),
    );
  }

  /**
   * Access check for /organizacion/usuarios and /organizacion/usuarios/nuevo.
   */
  public function accessOrganizationManagement(AccountInterface $account): AccessResultInterface {
    if (!$account->hasPermission('manage own organization users')) {
      return AccessResult::forbidden()->cachePerPermissions();
    }

    $cda = $this->organizationContext->getUserCda($account);
    if ($cda === NULL || !$cda->isActive()) {
      return AccessResult::forbidden('El usuario no pertenece a una organización CDA activa.')
        ->cachePerUser()
        ->cachePerPermissions();
    }

    return AccessResult::allowed()
      ->cachePerUser()
      ->cachePerPermissions()
      ->addCacheableDependency($cda);
  }

  /**
   * Access check for /organizacion/usuarios/{user}/edit.
   */
  public function accessEditOrganizationUser(AccountInterface $account, UserInterface $user): AccessResultInterface {
    $baseAccess = $this->accessOrganizationManagement($account);
    if (!$baseAccess->isAllowed()) {
      return $baseAccess;
    }

    $adminCdaId = $this->organizationContext->getUserCdaId($account);
    $targetCdaId = $this->organizationContext->getUserCdaId($user);

    if ($adminCdaId === NULL || $targetCdaId !== $adminCdaId) {
      return AccessResult::forbidden('No tienes acceso a usuarios de otra organización.')
        ->cachePerUser()
        ->addCacheableDependency($user);
    }

    if ($user->hasRole('administrator') || $user->hasRole('distribuidor')) {
      return AccessResult::forbidden('No puedes editar usuarios con roles globales.')
        ->cachePerUser()
        ->addCacheableDependency($user);
    }

    return AccessResult::allowed()
      ->cachePerUser()
      ->addCacheableDependency($user);
  }

  /**
   * Lists users belonging to the current administrator's CDA organization.
   *
   * @return array<string, mixed>
   *   A render array for the organization users page.
   */
  public function listUsers(): array {
    $cda = $this->organizationContext->getCurrentCda();
    if ($cda === NULL) {
      return [
        '#markup' => $this->t('No tienes una organización CDA asignada.'),
      ];
    }

    $cdaId = (int) $cda->id();
    $maxUsers = $cda->getMaxUsers();
    $activeCount = $this->organizationContext->countActiveUsers($cdaId);
    $limitReached = $activeCount >= $maxUsers;

    $build = [];
    $build['summary'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rtm-org-users-summary']],
      'title' => [
        '#markup' => '<p><strong>' . $this->t('Organización:') . '</strong> ' . htmlspecialchars($cda->getName(), ENT_QUOTES, 'UTF-8') . '</p>',
      ],
      'counter' => [
        '#markup' => '<p><strong>' . $this->t('Cupo de usuarios activos:') . '</strong> ' . $this->t('@count de @max usuarios', [
          '@count' => $activeCount,
          '@max' => $maxUsers,
        ]) . '</p>',
      ],
    ];

    if ($limitReached) {
      $build['limit_warning'] = [
        '#type' => 'markup',
        '#markup' => '<div class="messages messages--warning">' . $this->t('Se alcanzó el límite máximo de usuarios activos (@max). Bloquea una cuenta existente o solicita ampliación al Distribuidor para crear nuevos usuarios.', ['@max' => $maxUsers]) . '</div>',
      ];
      $build['add_action'] = [
        '#type' => 'markup',
        '#markup' => '<p><button type="button" class="button" disabled="disabled">' . $this->t('Nuevo usuario') . '</button></p>',
      ];
    }
    else {
      $build['add_action'] = [
        '#type' => 'link',
        '#title' => $this->t('Nuevo usuario'),
        '#url' => Url::fromRoute('rtm_core.organization_user_add'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ];
    }

    $userStorage = $this->entityTypeManager()->getStorage('user');
    $uids = $userStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('cda_id', $cdaId)
      ->sort('status', 'DESC')
      ->sort('name', 'ASC')
      ->execute();

    $rows = [];
    /** @var \Drupal\user\UserInterface[] $users */
    $users = $userStorage->loadMultiple($uids);
    foreach ($users as $account) {
      $roles = array_filter(
        $account->getRoles(TRUE),
        static fn(string $r): bool => in_array($r, ['cda_admin', 'cda_colaborador'], TRUE),
      );
      $roleLabels = [];
      foreach ($roles as $roleId) {
        $roleLabels[] = $roleId === 'cda_admin' ? (string) $this->t('Administrador') : (string) $this->t('Colaborador');
      }

      $operations = [
        '#type' => 'operations',
        '#links' => [
          'edit' => [
            'title' => $this->t('Editar'),
            'url' => Url::fromRoute('rtm_core.organization_user_edit', ['user' => $account->id()]),
          ],
        ],
      ];

      $rows[] = [
        'name' => $account->getAccountName(),
        'mail' => $account->getEmail() ?: '-',
        'roles' => $roleLabels !== [] ? implode(', ', $roleLabels) : '-',
        'status' => $account->isActive() ? $this->t('Activo') : $this->t('Bloqueado'),
        'operations' => ['data' => $operations],
      ];
    }

    $build['table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Usuario'),
        $this->t('Correo electrónico'),
        $this->t('Rol'),
        $this->t('Estado'),
        $this->t('Operaciones'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No hay usuarios registrados en esta organización.'),
    ];

    $build['#cache'] = [
      'contexts' => ['user'],
      'tags' => array_merge(['user_list'], $cda->getCacheTags()),
    ];

    return $build;
  }

}
