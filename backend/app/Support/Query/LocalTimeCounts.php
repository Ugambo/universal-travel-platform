<?php

namespace App\Support\Query;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Counts rows per local day, week or month without loading them: the database groups
 * by 15-minute UTC slot (every real time-zone offset is a multiple of 15 minutes, so a
 * slot never straddles a local midnight), and only those slot totals, at most 96 a day,
 * are moved into local time here. Memory stays flat however many rows match.
 */
final class LocalTimeCounts
{
    private const SLOT_SECONDS = 900;

    /**
     * @param  callable(CarbonImmutable): string  $key  bucket key of a local time
     * @return array<string, int> bucket key => rows
     */
    public static function count(Builder|EloquentBuilder $query, string $column, string $timezone, callable $key): array
    {
        // toBase() applies global scopes, so tenant scoping still holds.
        $base = $query instanceof EloquentBuilder ? (clone $query)->toBase() : clone $query;
        $column = $base->getGrammar()->wrap($column);
        $slots = $base
            ->reorder()
            // Stored times are UTC (app timezone); TIMESTAMPDIFF is plain arithmetic, unaffected
            // by the connection's time zone (UNIX_TIMESTAMP would not be).
            ->selectRaw("FLOOR(TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', {$column}) / ".self::SLOT_SECONDS.') AS slot, COUNT(*) AS n')
            ->groupBy('slot')
            ->pluck('n', 'slot');

        $counts = [];
        foreach ($slots as $slot => $n) {
            $bucket = $key(CarbonImmutable::createFromTimestampUTC((int) $slot * self::SLOT_SECONDS)->setTimezone($timezone));
            $counts[$bucket] = ($counts[$bucket] ?? 0) + (int) $n;
        }

        return $counts;
    }
}
