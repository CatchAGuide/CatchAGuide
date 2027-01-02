<?php

namespace App\Services\Checkout;

use Carbon\CarbonImmutable;

/**
 * Normalizes a guiding's blocked events (see Guiding::getBlockedEvents) into a sorted list of
 * non-overlapping [from, due] Y-m-d ranges. Merging keeps the checkout payload small — the raw
 * list holds one row per blocked day — and lets the client check a day with plain string
 * comparisons instead of expanding every range into single days.
 */
final class BlockedDateRanges
{
    /**
     * @param  iterable<array{from?: mixed, due?: mixed}>  $events
     * @return list<array{from: string, due: string}>
     */
    public static function merge(iterable $events): array
    {
        $ranges = [];
        foreach ($events as $event) {
            $from = self::date($event['from'] ?? null);
            $due = self::date($event['due'] ?? null);
            if ($from === null || $due === null) {
                continue;
            }

            $ranges[] = $from <= $due ? ['from' => $from, 'due' => $due] : ['from' => $due, 'due' => $from];
        }

        usort($ranges, fn (array $a, array $b) => [$a['from'], $a['due']] <=> [$b['from'], $b['due']]);

        $merged = [];
        foreach ($ranges as $range) {
            $last = array_key_last($merged);
            if ($last !== null && $range['from'] <= self::nextDay($merged[$last]['due'])) {
                if ($range['due'] > $merged[$last]['due']) {
                    $merged[$last]['due'] = $range['due'];
                }

                continue;
            }

            $merged[] = $range;
        }

        return $merged;
    }

    /**
     * Cuts single days out of blocked events, splitting a range where a day falls inside it.
     * Other keys of an event (e.g. its calendar_schedule id) stay on every piece.
     *
     * @param  list<array<string, mixed>>  $events  [from, due] Y-m-d
     * @param  list<string>  $dates  Y-m-d days to free
     * @return list<array<string, mixed>>
     */
    public static function withoutDates(array $events, array $dates): array
    {
        if ($dates === []) {
            return $events;
        }

        sort($dates);
        $out = [];
        foreach ($events as $event) {
            $from = self::date($event['from'] ?? null);
            $due = self::date($event['due'] ?? null);
            if ($from === null || $due === null) {
                $out[] = $event;

                continue;
            }

            $cursor = $from;
            foreach ($dates as $day) {
                if ($day < $cursor || $day > $due) {
                    continue;
                }
                if ($day > $cursor) {
                    $out[] = ['from' => $cursor, 'due' => self::previousDay($day)] + $event;
                }
                $cursor = self::nextDay($day);
            }
            if ($cursor <= $due) {
                $out[] = ['from' => $cursor, 'due' => $due] + $event;
            }
        }

        return $out;
    }

    private static function previousDay(string $date): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date)->subDay()->format('Y-m-d');
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return null;
        }

        return substr($value, 0, 10);
    }

    private static function nextDay(string $date): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date)->addDay()->format('Y-m-d');
    }
}
