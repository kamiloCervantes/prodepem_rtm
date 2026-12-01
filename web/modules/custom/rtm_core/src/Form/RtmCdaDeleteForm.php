<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Delete form for RTM CDA entities, blocking deletion if users are assigned.
 */
class RtmCdaDeleteForm extends ContentEntityDeleteForm {

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $entity = $this->getEntity();
    $userCount = (int) $this->entityTypeManager
      ->getStorage('user')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('cda_id', $entity->id())
      ->count()
      ->execute();

    if ($userCount > 0) {
      $this->messenger()->addError($this->t('No se puede eliminar la organización %label porque tiene @count usuario(s) asociado(s). Inactívala en su lugar.', [
        '%label' => $entity->label(),
        '@count' => $userCount,
      ]));
      $form['#markup'] = '<p>' . $this->t('Operación bloqueada para preservar la trazabilidad.') . '</p>';
      return $form;
    }

    return parent::buildForm($form, $form_state);
  }

}
