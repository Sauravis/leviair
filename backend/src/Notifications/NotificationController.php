<?php

declare(strict_types=1);

namespace Leviair\Notifications;

use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Shared\Http\Pagination;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Notificaciones del usuario de la sesión. Solo las propias: la de otra persona
 * responde 404.
 */
final readonly class NotificationController
{
    public function __construct(
        private NotificationRepository $notifications,
        private Clock $clock,
    ) {}

    /** GET /notifications?unread=1&page=&perPage= */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $userId = CurrentUser::from($request)->id;
        $pagination = Pagination::fromRequest($request);
        $unreadOnly = ($request->getQueryParams()['unread'] ?? null) === '1';
        $result = $this->notifications->forUser($userId, $unreadOnly, $pagination);

        return JsonResponder::send($response, [
            'data' => $result['items'],
            'meta' => $pagination->meta($result['total']) + ['unread' => $this->notifications->unreadCount($userId)],
        ]);
    }

    /** GET /notifications/unread-count (consulta periódica de la SPA) */
    public function unreadCount(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => ['unread' => $this->notifications->unreadCount(CurrentUser::from($request)->id)]]);
    }

    /**
     * POST /notifications/{id}/read
     *
     * @param array{id: string} $args
     */
    public function markRead(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $userId = CurrentUser::from($request)->id;
        $id = (int) $args['id'];
        if (!$this->notifications->exists($userId, $id)) {
            throw ApiException::notFound('Notificación no encontrada.');
        }

        $this->notifications->markRead($userId, $id, $this->now());

        return JsonResponder::send($response, ['data' => ['unread' => $this->notifications->unreadCount($userId)]]);
    }

    /** POST /notifications/read-all */
    public function markAllRead(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $userId = CurrentUser::from($request)->id;
        $this->notifications->markAllRead($userId, $this->now());

        return JsonResponder::send($response, ['data' => ['unread' => 0]]);
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
