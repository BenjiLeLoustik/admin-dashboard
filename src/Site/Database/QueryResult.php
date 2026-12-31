<?php

declare(strict_types=1);

namespace App\Site\Database;

final readonly class QueryResult
{
    /**
     * @param list<string>        $columns empty for a query that returns no rows (UPDATE...)
     * @param list<list<?string>> $rows
     */
    public function __construct(
        public array $columns,
        public array $rows,
        /** Other rows exist after these ones. */
        public bool $more,
        public int $affected,
    ) {
    }
}
