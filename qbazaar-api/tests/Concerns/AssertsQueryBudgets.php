<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Query budgets for the busiest API endpoints, the N+1 guard.
 *
 * Each budget is measured against a page of rows large enough that one
 * extra query per row overshoots it by far, so the number stays fixed as the
 * data grows. The listener sees every connection, not only the default one.
 * A failure lists the statements grouped and most repeated first, so the
 * statement that runs once per row is the first line of the CI log.
 */
trait AssertsQueryBudgets
{
    /**
     * @template TResult
     * @param Closure(): TResult $request
     * @return TResult
     */
    protected function assertQueryBudget(int $budget, Closure $request): mixed
    {
        $statements = [];
        $recording = true;

        DB::listen(static function (QueryExecuted $query) use (&$statements, &$recording): void {
            if ($recording) {
                $statements[] = $query->sql;
            }
        });

        try {
            $result = $request();
        } finally {
            $recording = false;
        }

        file_put_contents('php://stderr', '[query-budget] ' . $this->name() . ' ' . self::describeStatements($budget, $statements) . "\n[/query-budget]\n");
        static::assertLessThanOrEqual($budget, count($statements), self::describeStatements($budget, $statements));

        return $result;
    }

    /**
     * @param list<string> $statements
     */
    private static function describeStatements(int $budget, array $statements): string
    {
        $repeats = array_count_values($statements);
        arsort($repeats);

        $lines = array_map(
            static fn (string $sql, int $times): string => sprintf('%3d x %s', $times, $sql),
            array_keys($repeats),
            array_values($repeats),
        );

        return sprintf("%d queries against a budget of %d:\n%s", count($statements), $budget, implode("\n", $lines));
    }
}
