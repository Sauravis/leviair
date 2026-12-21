<?php

declare(strict_types=1);

namespace Leviair\Tickets\Controller;

use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Shared\Http\Pagination;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Domain\TicketType;
use Leviair\Tickets\Service\AttachmentService;
use Leviair\Tickets\Service\TicketAssetService;
use Leviair\Tickets\Service\TicketService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Slim\Psr7\Stream;

final readonly class TicketController
{
    private const array SORTS = ['updated', 'created', 'priority', 'due'];

    public function __construct(
        private TicketService $tickets,
        private AttachmentService $attachments,
        private TicketAssetService $ticketAssets,
    ) {}

    /** GET /tickets?search=&status=&priority=&type=&categoryId=&groupId=&assignee=&requester=&groups=&sla=&sort=&page=&perPage= */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $pagination = Pagination::fromRequest($request);
        $text = static fn(string $key): ?string => is_string($query[$key] ?? null) && trim($query[$key]) !== '' ? trim($query[$key]) : null;
        $oneOf = static fn(string $key, array $allowed): ?string => in_array($text($key), $allowed, true) ? $text($key) : null;
        $id = static function (string $key) use ($query): ?int {
            $value = filter_var($query[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            return $value === false ? null : $value;
        };
        $search = $text('search');

        $result = $this->tickets->search($this->actor($request), [
            'search' => $search !== null ? mb_substr($search, 0, 100) : null,
            'status' => $oneOf('status', [...TicketStatus::codes(), 'open']),
            'priority' => preg_match('/^P[1-9]$/', (string) $text('priority')) === 1 ? $text('priority') : null,
            'type' => $oneOf('type', TicketType::codes()),
            'categoryId' => $id('categoryId'),
            'groupId' => $id('groupId'),
            'assignee' => $oneOf('assignee', ['me', 'none']),
            'requester' => $oneOf('requester', ['me']),
            'groups' => $oneOf('groups', ['mine']),
            'sla' => $oneOf('sla', ['at_risk', 'breached']),
            'sort' => $oneOf('sort', self::SORTS),
        ], $pagination);

        return JsonResponder::send($response, ['data' => $result['items'], 'meta' => $pagination->meta($result['total'])]);
    }

    /**
     * GET /tickets/{id}
     *
     * @param array{id: string} $args
     */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->tickets->get($this->actor($request), (int) $args['id'])]);
    }

    /** POST /tickets */
    public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $ticket = $this->tickets->create($this->actor($request), Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $ticket], 201);
    }

    /**
     * PATCH /tickets/{id}
     *
     * @param array{id: string} $args
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $ticket = $this->tickets->update($this->actor($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $ticket]);
    }

    /**
     * POST /tickets/{id}/status
     *
     * @param array{id: string} $args
     */
    public function changeStatus(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $ticket = $this->tickets->changeStatus($this->actor($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $ticket]);
    }

    /**
     * POST /tickets/{id}/comments
     *
     * @param array{id: string} $args
     */
    public function comment(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $ticket = $this->tickets->comment($this->actor($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $ticket], 201);
    }

    /**
     * POST /tickets/{id}/attachments (multipart/form-data, campo "file")
     *
     * @param array{id: string} $args
     */
    public function upload(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $ticket = $this->attachments->upload(
            $this->actor($request),
            (int) $args['id'],
            $request->getUploadedFiles()['file'] ?? null,
            ClientContext::fromRequest($request),
        );

        return JsonResponder::send($response, ['data' => $ticket], 201);
    }

    /**
     * GET /tickets/{id}/attachments/{attachmentId}
     *
     * @param array{id: string, attachmentId: string} $args
     */
    public function download(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $file = $this->attachments->download($this->actor($request), (int) $args['id'], (int) $args['attachmentId']);
        $handle = fopen($file['path'], 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo abrir el adjunto.');
        }

        // Nombre ASCII de respaldo y nombre UTF-8 (RFC 6266 / RFC 5987).
        $fallback = (string) preg_replace('/[^A-Za-z0-9._ -]/u', '_', $file['name']);

        return $response
            ->withHeader('Content-Type', $file['mime'])
            ->withHeader('Content-Length', (string) $file['size'])
            ->withHeader('Content-Disposition', sprintf('attachment; filename="%s"; filename*=UTF-8\'\'%s', $fallback, rawurlencode($file['name'])))
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withBody(new Stream($handle));
    }

    /**
     * POST /tickets/{id}/assets
     *
     * @param array{id: string} $args
     */
    public function linkAsset(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $ticket = $this->ticketAssets->link($this->actor($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $ticket], 201);
    }

    /**
     * DELETE /tickets/{id}/assets/{assetId}
     *
     * @param array{id: string, assetId: string} $args
     */
    public function unlinkAsset(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $ticket = $this->ticketAssets->unlink($this->actor($request), (int) $args['id'], (int) $args['assetId'], ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $ticket]);
    }

    /** GET /tickets/workload: tickets abiertos por responsable (supervisión). */
    public function workload(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->tickets->workload($this->actor($request))]);
    }

    /** GET /tickets/queues: bandejas del personal de soporte con su número de tickets. */
    public function queues(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->tickets->queues($this->actor($request))]);
    }

    /** GET /tickets/catalog */
    public function catalog(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->tickets->catalog($this->actor($request))]);
    }

    /** GET /tickets/assignees?groupId= */
    public function assignees(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $groupId = filter_var($request->getQueryParams()['groupId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return JsonResponder::send($response, ['data' => $this->tickets->assignees($this->actor($request), $groupId === false ? null : $groupId)]);
    }

    /** GET /tickets/requesters?search= */
    public function requesters(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $search = $request->getQueryParams()['search'] ?? '';
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';

        return JsonResponder::send($response, ['data' => $this->tickets->requesters($search)]);
    }

    private function actor(ServerRequestInterface $request): \Leviair\Tickets\Domain\TicketActor
    {
        return $this->tickets->actor(CurrentUser::from($request));
    }
}
