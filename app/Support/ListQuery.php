<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ListQuery
{
    public static function perPage(Request $request, int $default = 20): int
    {
        return min(100, max(1, (int) $request->query('per_page', $default)));
    }

    /**
     * Multi-value filter: `status=open,in_progress` or `status[]=open&status[]=in_progress`.
     *
     * @param  list<string>  $allowed
     * @return list<string>
     */
    public static function multi(Request $request, string $key, array $allowed): array
    {
        $values = self::rawMulti($request, $key);
        foreach ($values as $value) {
            if (! in_array($value, $allowed, true)) {
                throw ValidationException::withMessages([
                    $key => ["Invalid {$key} value [{$value}]. Allowed: ".implode(', ', $allowed).'.'],
                ]);
            }
        }

        return $values;
    }

    /**
     * @return list<string>
     */
    public static function rawMulti(Request $request, string $key): array
    {
        $raw = $request->query($key);
        if ($raw === null || $raw === '') {
            return [];
        }

        $parts = is_array($raw)
            ? $raw
            : (preg_split('/\s*,\s*/', (string) $raw) ?: []);

        return array_values(array_unique(array_values(array_filter(
            array_map(static fn ($value) => trim((string) $value), $parts),
            static fn (string $value) => $value !== '',
        ))));
    }

    /**
     * Apply whitelist sort. Values use optional leading `-` for DESC (e.g. `-created_at`).
     *
     * @param  list<string>  $allowedColumns
     */
    public static function applySort(Builder $query, Request $request, array $allowedColumns, string $default): void
    {
        $sort = (string) $request->query('sort', $default);
        $descending = str_starts_with($sort, '-');
        $column = ltrim($sort, '-');

        if ($column === '' || ! in_array($column, $allowedColumns, true)) {
            throw ValidationException::withMessages([
                'sort' => ['Invalid sort. Allowed: '.implode(', ', self::sortOptions($allowedColumns)).'.'],
            ]);
        }

        $query->orderBy($column, $descending ? 'desc' : 'asc');
    }

    /**
     * @param  list<string>  $allowedColumns
     * @return list<string>
     */
    public static function sortOptions(array $allowedColumns): array
    {
        $options = [];
        foreach ($allowedColumns as $column) {
            $options[] = $column;
            $options[] = '-'.$column;
        }

        return $options;
    }
}
