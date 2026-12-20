<?php

declare(strict_types=1);

namespace Leviair\Shared\Http;

use Psr\Http\Message\ServerRequestInterface;

final readonly class Pagination
{
    public const int DEFAULT_PER_PAGE = 20;
    public const int MAX_PER_PAGE = 100;

    public function __construct(
        public int $page,
        public int $perPage,
    ) {}

    public static function fromRequest(ServerRequestInterface $request): self
    {
        $query = $request->getQueryParams();

        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $perPage = filter_var($query['perPage'] ?? self::DEFAULT_PER_PAGE, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => self::MAX_PER_PAGE],
        ]);

        return new self(
            $page === false ? 1 : $page,
            $perPage === false ? self::DEFAULT_PER_PAGE : $perPage,
        );
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /**
     * @return array{page: int, perPage: int, total: int, totalPages: int}
     */
    public function meta(int $total): array
    {
        return [
            'page' => $this->page,
            'perPage' => $this->perPage,
            'total' => $total,
            'totalPages' => max(1, (int) ceil($total / $this->perPage)),
        ];
    }
}
