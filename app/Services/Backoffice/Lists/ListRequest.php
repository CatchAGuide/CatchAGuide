<?php

namespace App\Services\Backoffice\Lists;

use Illuminate\Http\Request;

/**
 * Filters shared by the backoffice list pages: search text, one status, page size.
 */
final class ListRequest
{
    public const PER_PAGE = 25;

    public const PER_PAGE_OPTIONS = [25, 50, 100];

    public function __construct(
        public readonly string $q,
        public readonly ?string $status,
        public readonly int $perPage,
        public readonly array $extra = [],
    ) {
    }

    /**
     * @param  list<string>  $statuses  allowed status values
     * @param  array<string, list<string>>  $extra  other select filters: name => allowed values
     */
    public static function from(Request $request, array $statuses, array $extra = []): self
    {
        $status = (string) $request->query('status', '');
        $perPage = (int) $request->query('per_page', self::PER_PAGE);
        $values = [];
        foreach ($extra as $name => $allowed) {
            $value = (string) $request->query($name, '');
            $values[$name] = in_array($value, $allowed, true) ? $value : null;
        }

        return new self(
            mb_substr(trim((string) $request->query('q', '')), 0, 100),
            in_array($status, $statuses, true) ? $status : null,
            in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : self::PER_PAGE,
            $values,
        );
    }

    public function get(string $name): ?string
    {
        return $this->extra[$name] ?? null;
    }

    public function hasFilter(): bool
    {
        return $this->q !== '' || $this->status !== null || array_filter($this->extra) !== [];
    }

    /** SQL LIKE pattern for the search text. */
    public function like(): string
    {
        return '%'.addcslashes($this->q, '%_\\').'%';
    }
}
