<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Placeholder controller for /panel and /reportes until Etapa 9.
 */
final class RtmPlaceholderController extends ControllerBase {

  /**
   * Renders /panel placeholder.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function dashboard(): array {
    return [
      '#markup' => '<div class="rtm-placeholder"><h2>' . $this->t('Tablero RTM / SOAT') . '</h2><p>' . $this->t('Los indicadores del tablero se habilitarán en la Etapa 9.') . '</p></div>',
    ];
  }

  /**
   * Renders /reportes placeholder.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function reports(): array {
    return [
      '#markup' => '<div class="rtm-placeholder"><h2>' . $this->t('Reportes RTM / SOAT') . '</h2><p>' . $this->t('Los reportes operativos se habilitarán en la Etapa 9.') . '</p></div>',
    ];
  }

}
