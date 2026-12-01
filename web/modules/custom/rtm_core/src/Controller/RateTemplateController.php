<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\rtm_core\Service\RateImporterService;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Streams Excel rate import templates.
 */
final class RateTemplateController extends ControllerBase {

  public function __construct(
    private readonly RateImporterService $rateImporter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.rate_importer'),
    );
  }

  /**
   * Downloads an .xlsx template for 'service_rate' or 'soat_rate'.
   */
  public function downloadTemplate(string $tipo): StreamedResponse {
    if (!in_array($tipo, ['service_rate', 'soat_rate'], TRUE)) {
      throw new NotFoundHttpException();
    }

    $spreadsheet = $this->rateImporter->buildTemplateSpreadsheet($tipo);
    $filename = $tipo === 'soat_rate'
      ? 'plantilla-tarifario-soat.xlsx'
      : 'plantilla-tarifario-vehiculos.xlsx';

    $response = new StreamedResponse(static function () use ($spreadsheet): void {
      $writer = new Xlsx($spreadsheet);
      $writer->save('php://output');
    });
    $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
    $response->headers->set('Cache-Control', 'max-age=0');

    return $response;
  }

}
