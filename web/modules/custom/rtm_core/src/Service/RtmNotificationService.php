<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Render\RendererInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\user\UserInterface;
use Psr\Log\LoggerInterface;

/**
 * Enqueues and delivers branded RTM transactional email notifications.
 */
final class RtmNotificationService {

  public const QUEUE_NAME = 'rtm_core_notification_queue';
  private const MAX_ATTEMPTS = 3;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueFactory $queueFactory,
    private readonly MailManagerInterface $mailManager,
    private readonly RendererInterface $renderer,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Enqueues notifications for a list of recipient email addresses.
   *
   * @param string $templateKey
   *   Notification template identifier.
   * @param array<int, string> $recipients
   *   Recipient email addresses.
   * @param string $subject
   *   Email subject.
   * @param array<string, mixed> $context
   *   Template variables.
   */
  public function enqueue(string $templateKey, array $recipients, string $subject, array $context): void {
    $unique = [];
    foreach ($recipients as $email) {
      $clean = trim($email);
      if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL) !== FALSE) {
        $unique[$clean] = $clean;
      }
    }

    if ($unique === []) {
      return;
    }

    $queue = $this->queueFactory->get(self::QUEUE_NAME);
    foreach ($unique as $to) {
      $queue->createItem([
        'to' => $to,
        'template_key' => $templateKey,
        'subject' => $subject,
        'context' => $context,
        'attempt' => 1,
      ]);
    }
  }

  /**
   * Notifies creator and organization cda_admin when a request is created.
   */
  public function notifyRequestCreated(ServiceRequestInterface $request): void {
    $recipients = $this->getOrganizationRecipients((int) $request->getOwnerId(), $request->getCdaId());
    $this->enqueue(
      'request_created',
      $recipients,
      sprintf('Solicitud creada: %s', $request->getRequestNumber()),
      [
        'headline' => 'Nueva solicitud registrada',
        'request_number' => $request->getRequestNumber(),
        'vehicle_plate' => $request->getVehiclePlate(),
        'amount' => '$' . number_format((float) $request->getAmount(), 0, ',', '.') . ' COP',
        'status' => ServiceRequestInterface::STATUS_LABELS[$request->getStatus()] ?? $request->getStatus(),
        'due_date' => $request->getDueDate() ?? 'N/A',
      ],
    );
  }

  /**
   * Returns active emails of request creator and cda_admin users for a CDA.
   *
   * @return array<int, string>
   *   Recipient emails.
   */
  public function getOrganizationRecipients(?int $ownerUid, ?int $cdaId): array {
    $userStorage = $this->entityTypeManager->getStorage('user');
    $emails = [];

    if ($ownerUid !== NULL && $ownerUid > 0) {
      $owner = $userStorage->load($ownerUid);
      if ($owner instanceof UserInterface && $owner->isActive() && $owner->getEmail() !== NULL) {
        $emails[] = (string) $owner->getEmail();
      }
    }

    if ($cdaId !== NULL && $cdaId > 0) {
      $adminIds = $userStorage->getQuery()
        ->accessCheck(FALSE)
        ->condition('status', 1)
        ->condition('roles', 'cda_admin')
        ->condition('cda_id', $cdaId)
        ->execute();
      if ($adminIds !== []) {
        foreach ($userStorage->loadMultiple($adminIds) as $admin) {
          if ($admin->getEmail() !== NULL) {
            $emails[] = (string) $admin->getEmail();
          }
        }
      }
    }

    return array_values(array_unique($emails));
  }

  /**
   * Returns active emails of users with the distribuidor role.
   *
   * @return array<int, string>
   *   Recipient emails.
   */
  public function getDistributorRecipients(): array {
    $userStorage = $this->entityTypeManager->getStorage('user');
    $ids = $userStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->condition('roles', 'distribuidor')
      ->execute();

    $emails = [];
    if ($ids !== []) {
      foreach ($userStorage->loadMultiple($ids) as $user) {
        if ($user->getEmail() !== NULL) {
          $emails[] = (string) $user->getEmail();
        }
      }
    }

    return array_values(array_unique($emails));
  }

  /**
   * Delivers one queued email item, re-queuing on failure up to MAX_ATTEMPTS.
   *
   * @param array<string, mixed> $item
   *   Queued notification payload.
   */
  public function processQueueItem(array $item): void {
    $to = (string) ($item['to'] ?? '');
    $templateKey = (string) ($item['template_key'] ?? 'generic');
    $subject = (string) ($item['subject'] ?? 'Notificación PRODEPEM RTM');
    $context = is_array($item['context'] ?? NULL) ? $item['context'] : [];
    $attempt = (int) ($item['attempt'] ?? 1);

    if ($to === '') {
      return;
    }

    $renderable = [
      '#theme' => 'rtm_core_email',
      '#template_key' => $templateKey,
      '#subject' => $subject,
      '#context' => $context,
    ];
    $bodyMarkup = (string) $this->renderer->renderInIsolation($renderable);

    $result = $this->mailManager->mail('rtm_core', $templateKey, $to, 'es', [
      'subject' => $subject,
      'body' => $bodyMarkup,
      'context' => $context,
    ], NULL, TRUE);

    if (empty($result['result'])) {
      if ($attempt < self::MAX_ATTEMPTS) {
        $item['attempt'] = $attempt + 1;
        $this->queueFactory->get(self::QUEUE_NAME)->createItem($item);
        $this->logger->warning('Fallo enviando notificación @key (intento @att); reencolada.', [
          '@key' => $templateKey,
          '@att' => $attempt,
        ]);
      }
      else {
        $this->logger->error('Notificación @key descartada tras @max intentos fallidos.', [
          '@key' => $templateKey,
          '@max' => self::MAX_ATTEMPTS,
        ]);
      }
    }
  }

}
