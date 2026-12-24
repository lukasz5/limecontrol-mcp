<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors

/** What each response column may reveal. Pure functions; anything unknown counts as free text. */
final class LcmcpFields
{
    const TYPES = ['1' => 'array_dual_scale', '5' => 'five_point_choice', 'A' => 'array_five_point', 'B' => 'array_ten_point',
        'C' => 'array_yes_no_uncertain', 'D' => 'date', 'E' => 'array_increase_same_decrease', 'F' => 'array', 'G' => 'gender',
        'H' => 'array_by_column', 'I' => 'language_switch', 'K' => 'multiple_numerical', 'L' => 'list_radio', 'M' => 'multiple_choice',
        'N' => 'numerical', 'O' => 'list_with_comment', 'P' => 'multiple_choice_with_comments', 'Q' => 'multiple_short_text',
        'R' => 'ranking', 'S' => 'short_text', 'T' => 'long_text', 'U' => 'huge_text', 'X' => 'text_display', 'Y' => 'yes_no',
        '!' => 'list_dropdown', '|' => 'file_upload', '*' => 'equation', ':' => 'array_numbers', ';' => 'array_texts'];

    /** choice, number, date, text, file, encrypted or none */
    public static function kind(array $field)
    {
        $type = (string)($field['type'] ?? '');
        $aid = (string)($field['aid'] ?? '');
        if (($field['encrypted'] ?? '') === 'Y') {
            return 'encrypted';
        }
        if ($type === 'X') {
            return 'none';
        }
        if ($type === '|') {
            return 'file';
        }
        // Texts typed next to a choice. A subquestion whose own code ends like this is withheld too, which is the safe side.
        if (in_array($type, ['L', '!', 'O', 'M', 'P'], true) && ($aid === 'other' || substr($aid, -7) === 'comment')) {
            return 'text';
        }
        if (in_array($type, ['1', '5', 'A', 'B', 'C', 'E', 'F', 'G', 'H', 'I', 'L', '!', 'O', 'M', 'P', 'Y'], true)) {
            return 'choice';
        }
        if ($type === 'R') {
            // LimeSurvey 7 also lists the question itself, which is not a rank.
            return $aid === '' ? 'none' : 'choice';
        }
        if (in_array($type, ['N', 'K', ':'], true)) {
            return 'number';
        }
        return $type === 'D' ? 'date' : 'text';
    }

    /** Readable key of a column, the same on LimeSurvey 6 and 7: Q1, Q1[SQ001], Q1[other], Q1[SQ001][2]. */
    public static function key(array $field)
    {
        $aid = (string)($field['aid'] ?? '');
        return $field['title'] . ($aid === '' ? '' : '[' . $aid . ']') . (isset($field['scale_id']) ? '[' . ((int)$field['scale_id'] + 1) . ']' : '');
    }

    /**
     * Allowed codes and their labels.
     * @param array $answers answer options of the question by scale: [scale => [code => label]]
     * @param array $subquestions labels of the subquestions by code
     */
    public static function options(array $field, array $answers, array $subquestions, array $languages)
    {
        $range = static function ($to) {
            $codes = array_map('strval', range(1, $to));
            return array_combine($codes, $codes);
        };
        switch ((string)$field['type']) {
            case '5':
            case 'A':
                return $range(5);
            case 'B':
                return $range(10);
            case 'C':
                return ['Y' => 'Yes', 'U' => 'Uncertain', 'N' => 'No'];
            case 'E':
                return ['I' => 'Increase', 'S' => 'Same', 'D' => 'Decrease'];
            case 'G':
                return ['F' => 'Female', 'M' => 'Male'];
            case 'Y':
                return ['Y' => 'Yes', 'N' => 'No'];
            case 'M':
            case 'P':
                return ['Y' => 'Selected', 'N' => 'Not selected'];
            case 'I':
                return array_combine($languages, $languages);
            case 'R':
                // Ranked items are answer options in LimeSurvey 6 and subquestions in LimeSurvey 7.
                return ($answers[0] ?? []) ?: $subquestions;
            case 'L':
            case '!':
                return ($answers[0] ?? []) + ['-oth-' => 'Other'];
        }
        return $answers[(int)($field['scale_id'] ?? 0)] ?? [];
    }

    /** Code at one position (from 1) of a ranking stored as a JSON list; '' when fewer items were ranked. */
    public static function ranked($json, $position)
    {
        if ($json === null) {
            return null;
        }
        $code = json_decode((string)$json, true)[$position - 1] ?? '';
        return is_scalar($code) ? (string)$code : '';
    }

    /** Survey texts without markup, scripts and extra spaces. */
    public static function plain($html, $limit = 2000)
    {
        $text = preg_replace(['~<(script|style)\b.*?</\1\s*>~is', '~<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>~i'], ['', ' '], (string)$html) ?? '';
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? '');
        return self::cut($text, $limit);
    }

    public static function cut($text, $limit)
    {
        return mb_strlen($text, 'UTF-8') > $limit ? mb_substr($text, 0, $limit, 'UTF-8') . '…' : $text;
    }
}
