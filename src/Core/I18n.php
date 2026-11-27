<?php
declare(strict_types=1);

namespace Meridian\Core;

final class I18n
{
    public const LOCALES = ['de', 'en'];
    private static string $locale = 'de';
    private static array $strings = [];

    public static function setLocale(string $locale): void
    {
        self::$locale = in_array($locale, self::LOCALES, true) ? $locale : 'de';
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    /** Text in einer anderen Sprache erzeugen (z. B. Mails in der Sprache der Empfänger). */
    public static function with(string $locale, callable $fn): mixed
    {
        $old = self::$locale;
        self::setLocale($locale);
        try {
            return $fn();
        } finally {
            self::$locale = $old;
        }
    }

    public static function t(string $key, array $vars = []): string
    {
        foreach ([self::$locale, 'de'] as $loc) {
            self::$strings[$loc] ??= require dirname(__DIR__, 2) . "/lang/$loc.php";
        }
        $s = self::$strings[self::$locale][$key] ?? self::$strings['de'][$key] ?? $key;
        foreach ($vars as $k => $v) {
            $s = str_replace('{' . $k . '}', (string)$v, $s);
        }
        return $s;
    }
}
