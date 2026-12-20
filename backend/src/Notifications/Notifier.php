<?php

declare(strict_types=1);

namespace Leviair\Notifications;

use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Mail\MailQueue;

/**
 * Crea notificaciones en la aplicación y encola el correo equivalente.
 *
 * Se llama dentro de la transacción del cambio que las provoca: si el cambio se
 * deshace, las notificaciones y los correos también. Nunca se notifica a quien
 * hace el cambio ni a cuentas desactivadas.
 */
final readonly class Notifier
{
    public function __construct(
        private NotificationRepository $notifications,
        private MailQueue $mail,
        private Clock $clock,
        private Settings $settings,
    ) {}

    /**
     * @param list<int|null> $userIds
     */
    public function notify(array $userIds, ?int $exceptUserId, ?int $ticketId, string $type, string $title, ?string $body = null): int
    {
        $userIds = array_values(array_unique(array_filter($userIds, static fn(?int $id): bool => $id !== null && $id !== $exceptUserId)));
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $link = $ticketId !== null ? sprintf('%s/tickets/%d', $this->settings->appUrl, $ticketId) : $this->settings->appUrl;

        $sent = 0;
        foreach ($this->notifications->activeRecipients($userIds) as $recipient) {
            $this->notifications->insert($recipient['id'], $ticketId, $type, $title, $body, $now);
            $this->mail->queue($recipient['email'], 'LEVIAIR · ' . $title, implode("\n", array_filter([
                'Hola:',
                '',
                $title . '.',
                $body !== null ? "\n" . $body : null,
                '',
                'Ábrelo en LEVIAIR: ' . $link,
                '',
                'Recibes este correo porque participas en el ticket o perteneces a su grupo de soporte.',
            ], static fn(?string $line): bool => $line !== null)));
            ++$sent;
        }

        return $sent;
    }
}
