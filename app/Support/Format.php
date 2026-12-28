<?php

namespace App\Support;

use DateTimeInterface;

/**
 * Number formatting that matches the browser's fmtNum() and fmtValue(),
 * used when the server writes values into History details.
 */
class Format
{
    /**
     * Like Number.toLocaleString('en-US', { maximumFractionDigits }): commas, no trailing zeros.
     */
    public static function number(float|int|null $value, int $maxDecimals = 0): string
    {
        if ($value === null || is_nan((float) $value)) {
            return '—';
        }
        $text = number_format((float) $value, $maxDecimals, '.', ',');
        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text === '-0' ? '0' : $text;
    }

    /**
     * Formats a value the way its indicator is measured.
     */
    public static function value(string $type, float|int|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($type) {
            'percent' => self::number($value * 100, 1).'%',
            'amount' => '₱'.self::number($value, 2).'M',
            'level' => 'Level '.self::number($value, 1),
            default => self::number($value, 2),
        };
    }

    /**
     * A date as the browser's toISOString() writes it: UTC with milliseconds, e.g. 2027-05-03T01:12:00.000Z.
     */
    public static function iso(?DateTimeInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return \DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\\TH:i:s.v\\Z');
    }
}
