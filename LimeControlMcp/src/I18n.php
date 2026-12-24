<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors

/** Panel strings for Polish, English and German. Other languages fall back to English. */
final class LcmcpI18n
{
    const LANGUAGES = ['pl', 'en', 'de'];
    private static $tables = [];

    public static function code($language)
    {
        $code = strtolower(substr((string)$language, 0, 2));
        return in_array($code, self::LANGUAGES, true) ? $code : 'en';
    }

    public static function table($language)
    {
        $code = self::code($language);
        if (!isset(self::$tables[$code])) {
            self::$tables[$code] = require __DIR__ . '/../i18n/' . $code . '.php';
        }
        return self::$tables[$code];
    }

    public static function t($key, array $params = [], $language = null)
    {
        $language = $language ?? App()->language;
        $text = self::table($language)[$key] ?? self::table('en')[$key] ?? $key;
        foreach ($params as $name => $value) {
            $text = str_replace('{' . $name . '}', (string)$value, $text);
        }
        return $text;
    }
}
