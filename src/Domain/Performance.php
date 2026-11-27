<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Crypto;
use Meridian\Core\Db;

/**
 * Mitarbeitergespräche, Ziele, 1:1s, Kudos.
 * Grundsätze: Gespräche gehören der Person und ihrer Führungskraft. Jede Seite bereitet sich vor und
 * gibt ihre Antworten bewusst frei; vorher sieht die andere Seite nichts. Keine Scores, keine Rankings.
 */
final class Performance
{
    public const KUDOS_TAGS = ['teamwork', 'customer', 'initiative', 'quality', 'helpful'];

    /** Rolle des Benutzers im Gespräch: 'employee', 'manager', 'hr' oder null. */
    public static function reviewRole(array $review, array $user): ?string
    {
        if ((int)$review['company_id'] !== (int)$user['company_id']) {
            return null;
        }
        $emp = (int)($user['employee_id'] ?? 0);
        if ($emp && $emp === (int)$review['employee_id']) {
            return 'employee';
        }
        if ($emp && $emp === (int)$review['manager_id']) {
            return 'manager';
        }
        // HR sieht abgeschlossene Gespräche (Protokoll), aber keine Vorbereitungen
        if (Permissions::can($user['role'], 'employees.view_all') && in_array($review['status'], ['completed', 'acknowledged'], true)) {
            return 'hr';
        }
        return null;
    }

    public static function questions(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) as $i => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $out[] = str_starts_with($line, '# ') ? ['section' => substr($line, 2)] : ['q' => $line, 'key' => 'q' . $i];
        }
        return $out;
    }

    public static function createReview(int $employeeId, ?int $templateId, string $title, ?string $scheduledAt, array $user): int
    {
        $emp = Db::one('SELECT * FROM hr_employees WHERE id = ? AND company_id = ?', [$employeeId, $user['company_id']]);
        if (!$emp || !$user['employee_id'] || (int)$user['employee_id'] === $employeeId) {
            throw new \DomainException('error.forbidden');
        }
        $isManager = in_array($employeeId, Team::reports((int)$user['employee_id']), true);
        if (!$isManager && !Permissions::can($user['role'], 'employees.view_all')) {
            throw new \DomainException('error.forbidden');
        }
        // Gesprächspartner ist die direkte Führungskraft; HR kann für sie anlegen
        $managerId = $isManager ? (int)$user['employee_id'] : (int)($emp['manager_id'] ?: $user['employee_id']);
        $tpl = $templateId ? Db::one('SELECT * FROM hr_review_templates WHERE id = ? AND company_id = ?', [$templateId, $user['company_id']]) : null;
        $id = Db::insert('hr_reviews', [
            'company_id' => (int)$user['company_id'], 'employee_id' => $employeeId, 'manager_id' => $managerId, 'template_id' => $tpl['id'] ?? null,
            'title' => mb_substr($title ?: ($tpl['name'] ?? 'Mitarbeitergespräch'), 0, 190), 'scheduled_at' => $scheduledAt,
            'status' => 'preparation', 'questions' => $tpl['questions'] ?? "# Rückblick\nWas lief gut?\nWas war schwierig?\n# Ausblick\nWas möchtest du dir vornehmen?\nWelche Unterstützung brauchst du?",
            'created_by' => (int)$user['id'], 'created_at' => now(),
        ]);
        Audit::log('review.created', 'review', $id, ['employee_id' => $employeeId], $user);
        Notify::employee($employeeId, 'review_scheduled', ['title' => $title ?: ($tpl['name'] ?? ''), 'date' => $scheduledAt ? local_time($scheduledAt, 'Europe/Berlin', 'd.m.Y H:i') : '–'], '/reviews/' . $id);
        return $id;
    }

    /** Antworten speichern; mit $share werden sie für die andere Seite freigegeben (danach nicht mehr änderbar). */
    public static function saveAnswers(int $reviewId, array $answers, bool $share, array $user): void
    {
        $r = Db::one('SELECT * FROM hr_reviews WHERE id = ?', [$reviewId]);
        $role = $r ? self::reviewRole($r, $user) : null;
        if (!in_array($role, ['employee', 'manager'], true) || in_array($r['status'], ['completed', 'acknowledged'], true)) {
            throw new \DomainException('error.forbidden');
        }
        $col = $role === 'employee' ? 'self' : 'manager';
        if ($r[$col . '_shared_at']) {
            throw new \DomainException('review.already_shared');
        }
        $keys = array_column(array_filter(self::questions($r['questions']), fn($q) => isset($q['key'])), 'key');
        $clean = [];
        foreach ($keys as $k) {
            $clean[$k] = mb_substr(trim((string)($answers[$k] ?? '')), 0, 5000);
        }
        $upd = [$col . '_answers' => json_encode($clean, JSON_UNESCAPED_UNICODE)];
        if ($share) {
            $upd[$col . '_shared_at'] = now();
            $other = $role === 'employee' ? (int)$r['manager_id'] : (int)$r['employee_id'];
            Notify::employee($other, 'review_shared', ['title' => $r['title']], '/reviews/' . $reviewId);
            if (($role === 'employee' && $r['manager_shared_at']) || ($role === 'manager' && $r['self_shared_at'])) {
                $upd['status'] = 'meeting';
            }
        }
        Db::update('hr_reviews', $upd, ['id' => $reviewId]);
    }

    public static function complete(int $reviewId, string $agreements, array $user): void
    {
        $r = Db::one('SELECT * FROM hr_reviews WHERE id = ?', [$reviewId]);
        if (!$r || self::reviewRole($r, $user) !== 'manager' || in_array($r['status'], ['completed', 'acknowledged'], true)) {
            throw new \DomainException('error.forbidden');
        }
        Db::update('hr_reviews', ['agreements' => mb_substr(trim($agreements), 0, 10000), 'status' => 'completed', 'completed_at' => now(),
            'self_shared_at' => $r['self_shared_at'] ?? now(), 'manager_shared_at' => $r['manager_shared_at'] ?? now()], ['id' => $reviewId]);
        Audit::log('review.completed', 'review', $reviewId, [], $user);
        Notify::employee((int)$r['employee_id'], 'review_completed', ['title' => $r['title']], '/reviews/' . $reviewId);
    }

    public static function acknowledge(int $reviewId, string $comment, array $user): void
    {
        $r = Db::one('SELECT * FROM hr_reviews WHERE id = ?', [$reviewId]);
        if (!$r || self::reviewRole($r, $user) !== 'employee' || $r['status'] !== 'completed') {
            throw new \DomainException('error.forbidden');
        }
        Db::update('hr_reviews', ['status' => 'acknowledged', 'acknowledged_at' => now(), 'employee_comment' => mb_substr(trim($comment), 0, 3000) ?: null], ['id' => $reviewId]);
        Audit::log('review.acknowledged', 'review', $reviewId, [], $user);
    }

    // ----- Ziele -----

    public static function canEditGoals(array $user, int $employeeId): bool
    {
        $emp = (int)($user['employee_id'] ?? 0);
        return $emp === $employeeId || ($emp && in_array($employeeId, Team::reports($emp), true));
    }

    public static function canSeeGoals(array $user, int $employeeId): bool
    {
        return self::canEditGoals($user, $employeeId) || (Permissions::can($user['role'], 'employees.view_all') && Team::canSee($user, $employeeId));
    }

    /** Fortschritt aus den Schlüsselergebnissen (Durchschnitt), sonst manueller Wert. */
    public static function recalcGoal(int $goalId): int
    {
        $krs = Db::all('SELECT target, current_value FROM hr_key_results WHERE goal_id = ?', [$goalId]);
        if (!$krs) {
            return (int)Db::value('SELECT progress FROM hr_goals WHERE id = ?', [$goalId]);
        }
        $p = (int)round(array_sum(array_map(fn($k) => (float)$k['target'] > 0 ? min(1, max(0, (float)$k['current_value'] / (float)$k['target'])) : 0, $krs)) / count($krs) * 100);
        Db::update('hr_goals', ['progress' => $p, 'updated_at' => now()], ['id' => $goalId]);
        return $p;
    }

    public static function currentPeriod(): string
    {
        return gmdate('Y') . '-H' . ((int)gmdate('n') <= 6 ? 1 : 2);
    }

    // ----- 1:1 -----

    /** 1:1-Paare: Person mit ihrer direkten Führungskraft. */
    public static function canOneOnOne(array $user, int $employeeId, int $managerId): bool
    {
        $emp = (int)($user['employee_id'] ?? 0);
        return $emp && ($emp === $employeeId || $emp === $managerId)
            && (int)Db::value('SELECT manager_id FROM hr_employees WHERE id = ?', [$employeeId]) === $managerId;
    }

    /** Private Notizen: je Person getrennt und verschlüsselt ({"<employee_id>": "<cipher>"}). */
    public static function privateNote(array $row, array $user): string
    {
        $map = json_decode((string)$row['private_notes'], true) ?: [];
        $c = $map[(string)(int)$user['employee_id']] ?? null;
        return $c ? (string)Crypto::decrypt($c) : '';
    }

    public static function withPrivateNote(?string $json, array $user, string $note): string
    {
        $map = json_decode((string)$json, true) ?: [];
        $key = (string)(int)$user['employee_id'];
        if (trim($note) === '') {
            unset($map[$key]);
        } else {
            $map[$key] = Crypto::encrypt(mb_substr($note, 0, 5000));
        }
        return json_encode($map);
    }
}
