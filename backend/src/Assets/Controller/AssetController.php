<?php

declare(strict_types=1);

namespace Leviair\Assets\Controller;

use Leviair\Assets\Domain\AssetStatus;
use Leviair\Assets\Domain\AssetType;
use Leviair\Assets\Service\AssetService;
use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Shared\Http\Pagination;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class AssetController
{
    private const array SORTS = ['code', 'updated', 'warranty'];

    public function __construct(private AssetService $assets) {}

    /** GET /assets?search=&status=&type=&categoryId=&locationId=&assigneeId=&sort=&page=&perPage= */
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

        $result = $this->assets->search([
            'search' => $search !== null ? mb_substr($search, 0, 100) : null,
            'status' => $oneOf('status', [...AssetStatus::codes(), 'in_service']),
            'type' => $oneOf('type', AssetType::codes()),
            'categoryId' => $id('categoryId'),
            'locationId' => $id('locationId'),
            'assigneeId' => $id('assigneeId'),
            'sort' => $oneOf('sort', self::SORTS),
        ], $pagination);

        return JsonResponder::send($response, ['data' => $result['items'], 'meta' => $pagination->meta($result['total'])]);
    }

    /** GET /assets/catalog */
    public function catalog(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->assets->catalog()]);
    }

    /** GET /assets/mine: equipos asignados al usuario de la sesión. */
    public function mine(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->assets->mine(CurrentUser::from($request))]);
    }

    /** GET /assets/assignable-users?search= */
    public function assignableUsers(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $search = $request->getQueryParams()['search'] ?? '';
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';

        return JsonResponder::send($response, ['data' => $this->assets->assignableUsers($search)]);
    }

    /**
     * GET /assets/{id}
     *
     * @param array{id: string} $args
     */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->assets->get(CurrentUser::from($request), (int) $args['id'])]);
    }

    /** POST /assets */
    public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $asset = $this->assets->create(CurrentUser::from($request), Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $asset], 201);
    }

    /**
     * PATCH /assets/{id}
     *
     * @param array{id: string} $args
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $asset = $this->assets->update(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $asset]);
    }

    /**
     * POST /assets/{id}/assign
     *
     * @param array{id: string} $args
     */
    public function assign(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $asset = $this->assets->assign(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $asset]);
    }

    /**
     * POST /assets/{id}/return
     *
     * @param array{id: string} $args
     */
    public function return(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $asset = $this->assets->returnAsset(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $asset]);
    }

    /**
     * POST /assets/{id}/status
     *
     * @param array{id: string} $args
     */
    public function changeStatus(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $asset = $this->assets->changeStatus(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $asset]);
    }
}
