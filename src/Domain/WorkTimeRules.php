<?php
declare(strict_types=1);

namespace Meridian\Domain;

/**
 * Prüfungen nach dem Arbeitszeitgesetz (vereinfachte Regeln, Stand des Wissens, keine Rechtsberatung):
 *  - § 3: werktägliche Arbeitszeit höchstens 10 Stunden
 *  - § 4: über 6 h mind. 30 min Pause, über 9 h mind. 45 min
 *  - § 5: mindestens 11 h Ruhezeit zwischen zwei Arbeitstagen
 * Es wird nur gewarnt, nie automatisch korrigiert.
 */
final class WorkTimeRules
{
    public const MAX_DAILY_MIN = 600;
    public const MIN_REST_MIN = 660;

    /**
     * @param array<int,array{start:int,end:int,breaks:int}> $segments Arbeitsblöcke eines Tages
     *        (Unix-Zeit, Pausen in Minuten innerhalb des Blocks)
     * @param int|null $previousEnd Ende des letzten Arbeitsblocks am Vortag (Unix-Zeit)
     * @return array{work:int,breaks:int,warnings:array<int,array{code:string,vars:array}>}
     */
    public static function evaluateDay(array $segments, ?int $previousEnd = null): array
    {
        usort($segments, fn($a, $b) => $a['start'] <=> $b['start']);
        $work = 0;
        $breaks = 0;
        $lastEnd = null;
        foreach ($segments as $s) {
            $s = array_map('intval', $s);
            $span = max(0, intdiv($s['end'] - $s['start'], 60));
            $work += max(0, $span - $s['breaks']);
            $breaks += $s['breaks'];
            if ($lastEnd !== null && $s['start'] > $lastEnd) {
                // Lücken zwischen zwei Blöcken zählen als Pause
                $breaks += intdiv($s['start'] - $lastEnd, 60);
            }
            $lastEnd = max($lastEnd ?? 0, $s['end']);
        }

        $warnings = [];
        if ($work > self::MAX_DAILY_MIN) {
            $warnings[] = ['code' => 'arbzg.max_daily', 'vars' => ['h' => fmt_minutes($work)]];
        }
        $required = $work > 540 ? 45 : ($work > 360 ? 30 : 0);
        if ($breaks < $required) {
            $warnings[] = ['code' => 'arbzg.break', 'vars' => ['need' => $required, 'have' => $breaks]];
        }
        if ($previousEnd !== null && $segments) {
            $rest = intdiv((int)$segments[0]['start'] - $previousEnd, 60);
            if ($rest >= 0 && $rest < self::MIN_REST_MIN) {
                $warnings[] = ['code' => 'arbzg.rest', 'vars' => ['h' => fmt_minutes($rest)]];
            }
        }
        return ['work' => $work, 'breaks' => $breaks, 'warnings' => $warnings];
    }
}
