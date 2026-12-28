<?php

namespace App\Support;

/**
 * The target rules from the prototype's data.js, ported to PHP so the server
 * works targets out exactly like the browser does.
 *
 * Indicators are plain arrays here, in the same shape the browser uses:
 * ['id', 'no', 'name', 'type', 'baseline', 'target', 'parentId', 'computed', 'targetFrom', ...]
 */
class Targets
{
    /**
     * Rounds like JavaScript's Math.round(): halves go up (2.5 -> 3, -2.5 -> -2).
     */
    public static function jsRound(float $value): float
    {
        $floor = floor($value);

        return ($value - $floor) >= 0.5 ? $floor + 1 : $floor;
    }

    /**
     * Counts and amounts add up month by month.
     *
     * @param  array{type: string}  $indicator
     */
    public static function isSumType(array $indicator): bool
    {
        return in_array($indicator['type'], ['count', 'amount'], true);
    }

    /**
     * Recalculates every target that comes from other targets, the way the Excel formulas did:
     *   targetFrom {of, factor}    target of `of` x factor                 (E4  = E5 x 0.75)
     *   targetFrom {of, factorOf}  target of `of` x target of `factorOf`   (E15 = E4 x E14)
     *   automatic total (sum)      the sub-indicators' targets added up    (E20 = SUM(E21:E23))
     *   automatic ratio            target of A / target of B               (E18 = E19 / E20)
     * Changes the list in place and returns what changed: [{id, name, from, to}].
     *
     * @param  array<int, array<string, mixed>>  $indicators
     * @return array<int, array{id: string, name: string, from: float|null, to: float|null}>
     */
    public static function resolve(array &$indicators): array
    {
        $num = static fn ($v): ?float => ($v === null || $v === '') ? null : (float) $v;
        $round = static function (array $ind, ?float $v): ?float {
            if ($v === null || ! is_finite($v)) {
                return null;
            }

            return match ($ind['type']) {
                'percent' => self::jsRound($v * 10000) / 10000,
                'level' => self::jsRound($v * 10) / 10,
                'amount' => self::jsRound($v * 100) / 100,
                default => self::jsRound($v), // counts and running totals are whole numbers
            };
        };

        $indexById = [];
        foreach ($indicators as $k => $ind) {
            $indexById[$ind['id']] = $k;
        }
        $before = [];
        foreach ($indicators as $ind) {
            $before[$ind['id']] = $num($ind['target'] ?? null);
        }

        $passes = count($indicators) + 1;
        for ($pass = 0; $pass < $passes; $pass++) {
            $moved = false;
            foreach ($indicators as $k => $ind) {
                $computed = $ind['computed'] ?? null;
                $from = $ind['targetFrom'] ?? null;
                if ($computed && ($computed['kind'] ?? null) === 'sum') {
                    $values = [];
                    foreach ($indicators as $child) {
                        if (($child['parentId'] ?? null) === $ind['id']) {
                            $values[] = $num($child['target'] ?? null);
                        }
                    }
                    if (! $values) {
                        continue;
                    }
                    $next = in_array(null, $values, true) ? null : array_sum($values);
                    $next = $next === null ? null : self::jsRound($next * 100) / 100;
                } elseif ($computed && ($computed['kind'] ?? null) === 'ratio') {
                    $a = $indexById[$computed['num'] ?? ''] ?? null;
                    $b = $indexById[$computed['den'] ?? ''] ?? null;
                    if ($a === null || $b === null) {
                        continue;
                    }
                    $top = $num($indicators[$a]['target'] ?? null);
                    $bottom = $num($indicators[$b]['target'] ?? null);
                    $next = $top !== null && $bottom ? $round($ind, $top / $bottom) : null;
                } elseif ($from && isset($indexById[$from['of'] ?? ''])) {
                    $source = $num($indicators[$indexById[$from['of']]]['target'] ?? null);
                    if (! empty($from['factorOf'])) {
                        $factorIndex = $indexById[$from['factorOf']] ?? null;
                        $factor = $factorIndex === null ? null : $num($indicators[$factorIndex]['target'] ?? null);
                    } else {
                        $factor = $num($from['factor'] ?? null);
                    }
                    $next = $source === null || $factor === null ? null : $round($ind, $source * $factor);
                } else {
                    continue;
                }
                if ($next !== $num($ind['target'] ?? null)) {
                    $indicators[$k]['target'] = $next;
                    $moved = true;
                }
            }
            if (! $moved) {
                break;
            }
        }

        $changes = [];
        foreach ($indicators as $ind) {
            $now = $num($ind['target'] ?? null);
            if ($now !== $before[$ind['id']]) {
                $changes[] = ['id' => $ind['id'], 'name' => $ind['name'], 'from' => $before[$ind['id']], 'to' => $now];
            }
        }

        return $changes;
    }

    /**
     * Ids an indicator's target is worked out from (directly).
     *
     * @param  array<string, mixed>  $indicator
     * @param  array<int, array<string, mixed>>  $indicators
     * @return array<int, string>
     */
    public static function sources(array $indicator, array $indicators): array
    {
        $computed = $indicator['computed'] ?? null;
        if ($computed && ($computed['kind'] ?? null) === 'sum') {
            return array_values(array_map(
                fn (array $child) => $child['id'],
                array_filter($indicators, fn (array $child) => ($child['parentId'] ?? null) === $indicator['id']),
            ));
        }
        if ($computed && ($computed['kind'] ?? null) === 'ratio') {
            return [$computed['num'], $computed['den']];
        }
        if (! empty($indicator['targetFrom'])) {
            return array_values(array_filter([$indicator['targetFrom']['of'] ?? null, $indicator['targetFrom']['factorOf'] ?? null]));
        }

        return [];
    }

    /**
     * Splits a total into equal parts that still add up exactly.
     *
     * @return array<int, float>
     */
    public static function splitNumber(float $total, int $parts, int $decimals = 0): array
    {
        $factor = 10 ** $decimals;
        $units = (int) self::jsRound($total * $factor);
        $base = intdiv($units, $parts);
        if ($units < 0 && $units % $parts !== 0) {
            $base--; // Math.floor for negative totals
        }
        $rest = $units - $base * $parts;
        $out = [];
        for ($i = 0; $i < $parts; $i++) {
            $out[] = ($base + ($i < $rest ? 1 : 0)) / $factor;
        }

        return $out;
    }

    /**
     * Default allocation of an indicator's annual target to a set of staff.
     *
     * @param  array<string, mixed>  $indicator
     * @param  array<int, string>  $userIds
     * @return array<string, array<int, float>> userId => 12 monthly targets
     */
    public static function splitTarget(array $indicator, array $userIds): array
    {
        $out = [];
        if (! $userIds) {
            return $out;
        }
        $decimals = $indicator['type'] === 'amount' ? 2 : 0;
        $target = (float) ($indicator['target'] ?? 0);
        if (self::isSumType($indicator)) {
            $shares = self::splitNumber($target, count($userIds), $decimals);
            foreach ($userIds as $i => $userId) {
                $out[$userId] = self::splitNumber($shares[$i], 12, $decimals);
            }
        } elseif ($indicator['type'] === 'stock') {
            $shares = self::splitNumber($target, count($userIds), 0);
            foreach ($userIds as $i => $userId) {
                $out[$userId] = array_fill(0, 12, $shares[$i]);
            }
        } else {
            foreach ($userIds as $userId) {
                $out[$userId] = array_fill(0, 12, $target);
            }
        }

        return $out;
    }

    /**
     * Splits quarterly targets into months and between staff.
     *
     * @param  array<int, string>  $userIds
     * @param  array<int, float|int>  $quarters
     * @return array<string, array<int, float>>
     */
    public static function quarterTargets(array $userIds, array $quarters): array
    {
        $out = [];
        foreach ($userIds as $userId) {
            $out[$userId] = array_fill(0, 12, 0);
        }
        foreach ($quarters as $q => $quarterTotal) {
            foreach (self::splitNumber((float) $quarterTotal, 3) as $k => $monthTotal) {
                foreach (self::splitNumber($monthTotal, count($userIds)) as $u => $value) {
                    $out[$userIds[$u]][$q * 3 + $k] = $value;
                }
            }
        }

        return $out;
    }
}
