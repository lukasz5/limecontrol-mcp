<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors

/** Statistics of one column computed from its value counts. Pure functions. */
final class LcmcpStats
{
    /**
     * @param array $counts list of [value|null, count]
     * @param array $options allowed codes with labels, for choices only
     * @param int $minimum fewer answers than this are reported without any distribution
     */
    public static function summary($kind, array $counts, array $options, $minimum, $multiple = false)
    {
        $empty = 0;
        $hidden = 0;
        $values = [];
        foreach ($counts as [$value, $count]) {
            if ($value === null) {
                $hidden += (int)$count;
            } elseif ((string)$value === '') {
                $empty += (int)$count;
            } else {
                $values[] = [(string)$value, (int)$count];
            }
        }
        if ($multiple) {
            // An unticked box is stored as an empty string. It is an answer: the question was shown.
            $values[] = ['N', $empty];
            $empty = 0;
        }
        $answered = array_sum(array_column($values, 1));
        $out = ['answered' => $answered, 'empty' => $empty, 'not_shown' => $hidden];
        if ($kind !== 'choice' && $kind !== 'number') {
            return $out;
        }
        if ($answered < $minimum) {
            return ['answered' => null, 'suppressed' => 'fewer than ' . $minimum . ' answers'];
        }
        return $out + ($kind === 'choice' ? self::choices($values, $options, $answered) : self::numbers($values));
    }

    private static function choices(array $values, array $options, $answered)
    {
        $found = array_fill_keys(array_map('strval', array_keys($options)), 0);
        $other = 0;
        foreach ($values as [$value, $count]) {
            if (array_key_exists($value, $found)) {
                $found[$value] += $count;
            } else {
                $other += $count;
            }
        }
        $rows = [];
        foreach ($found as $code => $count) {
            $rows[] = ['code' => (string)$code, 'label' => $options[$code], 'count' => $count,
                'percent' => $answered ? round(100 * $count / $answered, 1) : 0.0];
        }
        // Never echo a stored value that is not a known option.
        return ['options' => $rows] + ($other ? ['unknown_codes' => $other] : []);
    }

    private static function numbers(array $values)
    {
        $numbers = [];
        $ignored = 0;
        foreach ($values as [$value, $count]) {
            if (is_numeric($value)) {
                $numbers[] = [(float)$value, $count];
            } else {
                $ignored += $count;
            }
        }
        $extra = $ignored ? ['not_numeric' => $ignored] : [];
        $n = array_sum(array_column($numbers, 1));
        if (!$n) {
            return $extra;
        }
        usort($numbers, static function ($a, $b) {
            return $a[0] <=> $b[0];
        });
        $sum = 0.0;
        foreach ($numbers as [$value, $count]) {
            $sum += $value * $count;
        }
        $mean = $sum / $n;
        $squares = 0.0;
        foreach ($numbers as [$value, $count]) {
            $squares += $count * ($value - $mean) ** 2;
        }
        return ['mean' => round($mean, 4), 'median' => (self::rank($numbers, intdiv($n + 1, 2)) + self::rank($numbers, intdiv($n, 2) + 1)) / 2,
            'standard_deviation' => $n > 1 ? round(sqrt($squares / ($n - 1)), 4) : null,
            'minimum' => $numbers[0][0], 'maximum' => $numbers[count($numbers) - 1][0]] + $extra;
    }

    private static function rank(array $sorted, $position)
    {
        foreach ($sorted as [$value, $count]) {
            $position -= $count;
            if ($position <= 0) {
                return $value;
            }
        }
        return 0.0;
    }
}
