<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Drupal\user\AccountForm;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form handler for creating/editing CDA users by an organization admin.
 */
final class OrganizationUserForm extends AccountForm {

  private const ALLOWED_ORG_ROLES = ['cda_colaborador', 'cda_admin'];

  public function __construct(
    EntityRepositoryInterface $entity_repository,
    LanguageManagerInterface $language_manager,
    EntityTypeBundleInfoInterface $entity_type_bundle_info,
    TimeInterface $time,
    protected OrganizationContextInterface $organizationContext,
  ) {
    parent::__construct($entity_repository, $language_manager, $entity_type_bundle_info, $time);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity.repository'),
      $container->get('language_manager'),
      $container->get('entity_type.bundle.info'),
      $container->get('datetime.time'),
      $container->get('rtm_core.organization_context'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function form(array $form, FormStateInterface $form_state): array {
    /** @var \Drupal\user\UserInterface $account */
    $account = $this->entity;
    $cda = $this->organizationContext->getCurrentCda();
    $cdaId = $cda !== NULL ? (int) $cda->id() : NULL;

    if ($account->isNew()) {
      $account->activate();
      if ($cdaId !== NULL) {
        $account->set('cda_id', $cdaId);
      }
    }

    $form = parent::form($form, $form_state);

    $form['account']['mail']['#access'] = TRUE;
    $form['account']['name']['#access'] = TRUE;

    if (isset($form['account']['pass'])) {
      $form['account']['pass']['#access'] = TRUE;
      if ($account->isNew()) {
        $form['account']['pass']['#required'] = TRUE;
      }
    }

    // Hide standard core sections not relevant for org user creation.
    if (isset($form['language'])) {
      $form['language']['#access'] = FALSE;
    }
    if (isset($form['timezone'])) {
      $form['timezone']['#access'] = FALSE;
    }
    if (isset($form['contact'])) {
      $form['contact']['#access'] = FALSE;
    }
    if (isset($form['account']['notify'])) {
      $form['account']['notify']['#access'] = FALSE;
    }
    if (isset($form['cda_id'])) {
      $form['cda_id']['#access'] = FALSE;
    }

    $form['account']['cda_display'] = [
      '#type' => 'item',
      '#title' => $this->t('Organización CDA'),
      '#markup' => $cda !== NULL ? htmlspecialchars($cda->getName(), ENT_QUOTES, 'UTF-8') : '-',
      '#weight' => -20,
    ];

    $defaultOrgRoles = $account->isNew()
      ? ['cda_colaborador']
      : array_values(array_intersect($account->getRoles(TRUE), self::ALLOWED_ORG_ROLES));

    $form['account']['roles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Rol en la organización'),
      '#options' => [
        'cda_colaborador' => $this->t('Colaborador de organización'),
        'cda_admin' => $this->t('Administrador de organización'),
      ],
      '#default_value' => $defaultOrgRoles,
      '#required' => TRUE,
      '#access' => TRUE,
    ];

    // Prevent self-blocking; allow blocking/unblocking other org users.
    $isSelf = !$account->isNew() && (int) $account->id() === (int) $this->currentUser()->id();
    $form['account']['status'] = [
      '#type' => 'radios',
      '#title' => $this->t('Estado'),
      '#default_value' => $account->isNew() ? 1 : (int) $account->isActive(),
      '#options' => [
        0 => $this->t('Bloqueado'),
        1 => $this->t('Activo'),
      ],
      '#access' => !$account->isNew() && !$isSelf,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The actions element.
   */
  protected function actions(array $form, FormStateInterface $form_state): array {
    $actions = parent::actions($form, $form_state);
    if (isset($actions['delete'])) {
      $actions['delete']['#access'] = FALSE;
    }
    $actions['submit']['#value'] = $this->entity->isNew()
      ? $this->t('Crear usuario')
      : $this->t('Guardar cambios');
    return $actions;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): ContentEntityInterface {
    $cdaId = $this->organizationContext->getCurrentCdaId();
    if ($cdaId === NULL) {
      $form_state->setErrorByName('', $this->t('Tu cuenta no tiene una organización CDA activa asociada.'));
      /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
      $entity = $this->entity;
      return $entity;
    }

    // Enforce allowed roles strictly.
    $rawRoles = $form_state->getValue('roles', []);
    $selectedRoles = is_array($rawRoles) ? array_keys(array_filter($rawRoles)) : [];
    $invalidRoles = array_diff($selectedRoles, self::ALLOWED_ORG_ROLES);
    if ($invalidRoles !== []) {
      $form_state->setErrorByName('roles', $this->t('Solo puedes asignar los roles Administrador o Colaborador de organización.'));
    }

    $validRoles = array_values(array_intersect($selectedRoles, self::ALLOWED_ORG_ROLES));
    if ($validRoles === []) {
      $form_state->setErrorByName('roles', $this->t('Debes seleccionar al menos un rol dentro de la organización.'));
    }

    // Lock organization field to current admin's CDA before entity validation.
    $form_state->setValue('cda_id', [['target_id' => $cdaId]]);
    /** @var \Drupal\user\UserInterface $account */
    $account = $this->entity;
    $account->set('cda_id', $cdaId);

    // Enforce self-protection and last active admin invariant.
    if (!$account->isNew()) {
      $targetUid = (int) $account->id();
      $isSelf = $targetUid === (int) $this->currentUser()->id();
      $submittedStatus = $isSelf ? 1 : (int) $form_state->getValue('status', (int) $account->isActive());

      if ($isSelf && !in_array('cda_admin', $validRoles, TRUE)) {
        $form_state->setErrorByName('roles', $this->t('No puedes quitarte a ti mismo el rol de Administrador de organización.'));
      }

      $willBeActiveAdmin = ($submittedStatus === 1) && in_array('cda_admin', $validRoles, TRUE);
      if (!$willBeActiveAdmin && $account->hasRole('cda_admin') && $account->isActive()) {
        $otherActiveAdmins = $this->organizationContext->countActiveAdmins($cdaId, $targetUid);
        if ($otherActiveAdmins < 1) {
          $form_state->setErrorByName('status', $this->t('La organización debe conservar al menos un Administrador de organización activo.'));
        }
      }
    }

    return parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $cdaId = $this->organizationContext->getCurrentCdaId();
    $rawRoles = $form_state->getValue('roles', []);
    $selectedRoles = is_array($rawRoles) ? array_keys(array_filter($rawRoles)) : [];
    $validRoles = array_values(array_intersect($selectedRoles, self::ALLOWED_ORG_ROLES));

    $form_state->setValue('roles', array_combine($validRoles, $validRoles));
    if ($cdaId !== NULL) {
      $form_state->setValue('cda_id', [['target_id' => $cdaId]]);
    }

    if ($this->entity->isNew()) {
      $form_state->setValue('status', 1);
      if ($form_state->hasValue('mail')) {
        $form_state->setValue('init', $form_state->getValue('mail'));
      }
    }
    elseif ((int) $this->entity->id() === (int) $this->currentUser()->id()) {
      $form_state->setValue('status', 1);
    }

    parent::submitForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\user\UserInterface $account */
    $account = $this->entity;
    $isNew = $account->isNew();
    $cdaId = $this->organizationContext->getCurrentCdaId();
    if ($cdaId !== NULL) {
      $account->set('cda_id', $cdaId);
    }

    $result = parent::save($form, $form_state);
    $this->messenger()->addStatus($isNew
      ? $this->t('Usuario %name creado en la organización.', ['%name' => $account->getAccountName()])
      : $this->t('Usuario %name actualizado correctamente.', ['%name' => $account->getAccountName()]));

    $form_state->setRedirect('rtm_core.organization_users');
    return $result;
  }

}
