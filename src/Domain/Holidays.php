<?php
declare(strict_types=1);

namespace Meridian\Domain;

/**
 * Gesetzliche Feiertage (Deutschland bundesweit + je Bundesland, Österreich, Schweiz bundesweit).
 * Ohne Gewähr; regionale Sonderfälle (z. B. Augsburger Friedensfest) fehlen.
 */
final class Holidays
{
    /** @return array<string,string> Datum (Y-m-d) => Name */
    public static function forYear(int $year, string $country = 'DE', ?string $region = null): array
    {
        $easter = self::easterSunday($year);
        $e = fn(int $offset) => $easter->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d');
        $d = fn(int $m, int $day) => sprintf('%04d-%02d-%02d', $year, $m, $day);
        $h = [];

        if ($country === 'DE') {
            $h[$d(1, 1)] = 'Neujahr';
            $h[$e(-2)] = 'Karfreitag';
            $h[$e(1)] = 'Ostermontag';
            $h[$d(5, 1)] = 'Tag der Arbeit';
            $h[$e(39)] = 'Christi Himmelfahrt';
            $h[$e(50)] = 'Pfingstmontag';
            $h[$d(10, 3)] = 'Tag der Deutschen Einheit';
            $h[$d(12, 25)] = '1. Weihnachtstag';
            $h[$d(12, 26)] = '2. Weihnachtstag';
            $in = fn(array $regions) => $region !== null && in_array($region, $regions, true);
            if ($in(['BW', 'BY', 'ST'])) $h[$d(1, 6)] = 'Heilige Drei Könige';
            if ($in(['BE', 'MV'])) $h[$d(3, 8)] = 'Internationaler Frauentag';
            if ($in(['BW', 'BY', 'HE', 'NW', 'RP', 'SL'])) $h[$e(60)] = 'Fronleichnam';
            if ($in(['SL'])) $h[$d(8, 15)] = 'Mariä Himmelfahrt';
            if ($in(['TH'])) $h[$d(9, 20)] = 'Weltkindertag';
            if ($in(['BB', 'HB', 'HH', 'MV', 'NI', 'SN', 'ST', 'SH', 'TH'])) $h[$d(10, 31)] = 'Reformationstag';
            if ($in(['BW', 'BY', 'NW', 'RP', 'SL'])) $h[$d(11, 1)] = 'Allerheiligen';
            if ($in(['SN'])) {
                // Mittwoch vor dem 23. November
                $bb = new \DateTimeImmutable($d(11, 23));
                $h[$bb->modify('last wednesday')->format('Y-m-d')] = 'Buß- und Bettag';
            }
            if ($in(['BB'])) {
                $h[$e(0)] = 'Ostersonntag';
                $h[$e(49)] = 'Pfingstsonntag';
            }
        } elseif ($country === 'AT') {
            foreach ([[1, 1, 'Neujahr'], [1, 6, 'Heilige Drei Könige'], [5, 1, 'Staatsfeiertag'], [8, 15, 'Mariä Himmelfahrt'],
                      [10, 26, 'Nationalfeiertag'], [11, 1, 'Allerheiligen'], [12, 8, 'Mariä Empfängnis'],
                      [12, 25, 'Christtag'], [12, 26, 'Stefanitag']] as [$m, $day, $n]) {
                $h[$d($m, $day)] = $n;
            }
            $h[$e(1)] = 'Ostermontag';
            $h[$e(39)] = 'Christi Himmelfahrt';
            $h[$e(50)] = 'Pfingstmontag';
            $h[$e(60)] = 'Fronleichnam';
        } elseif ($country === 'CH') {
            $h[$d(1, 1)] = 'Neujahr';
            $h[$e(39)] = 'Auffahrt';
            $h[$d(8, 1)] = 'Bundesfeier';
            $h[$d(12, 25)] = 'Weihnachten';
        }
        ksort($h);
        return $h;
    }

    public static function isHoliday(string $date, string $country = 'DE', ?string $region = null): bool
    {
        return isset(self::forYear((int)substr($date, 0, 4), $country, $region)[$date]);
    }

    /** Ostersonntag nach der Gaußschen Osterformel (gregorianisch, ohne ext-calendar). */
    public static function easterSunday(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }
}
