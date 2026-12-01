<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form controller for RTM CDA add/edit forms.
 */
class RtmCdaForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $entity = $this->getEntity();

    $this->messenger()->addStatus($result === SAVED_NEW
      ? $this->t('Organización CDA %label creada correctamente.', ['%label' => $entity->label()])
      : $this->t('Organización CDA %label actualizada correctamente.', ['%label' => $entity->label()]));

    $form_state->setRedirect('entity.rtm_cda.collection');
    return $result;
  }

}
