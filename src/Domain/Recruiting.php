<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Settings;

/**
 * Bewerbermanagement. Grundsätze: gleiche dokumentierte Kriterien für alle (AGG),
 * keine automatische Auswahl, Löschung nach Frist, Talentpool nur mit Einwilligung.
 */
final class Recruiting
{
    public const STAGES = ['new', 'screening', 'interview', 'offer', 'hired', 'rejected', 'withdrawn'];
    public const PIPELINE = ['new', 'screening', 'interview', 'offer', 'hired'];
    public const CLOSED = ['hired', 'rejected', 'withdrawn'];
    public const SOURCES = ['career_page', 'referral', 'job_board', 'linkedin', 'agency', 'event', 'other'];

    /** Stellen, die der Benutzer sehen darf (HR: alle; Führungskraft: eigene/angefragte). */
    public static function visibleJobs(array $user, ?array $statuses = null): array
    {
        $where = 'j.company_id = ?';
        $params = [(int)$user['company_id']];
        if (!Permissions::can($user['role'], 'recruiting.manage') && !Permissions::can($user['role'], 'jobs.approve')) {
            $where .= ' AND (j.hiring_manager_id = ? OR j.requested_by = ?)';
            array_push($params, (int)($user['employee_id'] ?? 0), (int)$user['id']);
        }
        if ($statuses) {
            $where .= ' AND j.status IN (' . Db::in($statuses) . ')';
            $params = array_merge($params, $statuses);
        }
        return Db::all(
            "SELECT j.*, d.name AS department, l.name AS location, l.city,
                    (SELECT COUNT(*) FROM hr_applications a WHERE a.job_id = j.id AND a.stage NOT IN ('rejected','withdrawn')) AS active_apps,
                    (SELECT COUNT(*) FROM hr_applications a WHERE a.job_id = j.id) AS total_apps,
                    m.first_name AS manager_first, m.last_name AS manager_last
               FROM hr_jobs j LEFT JOIN hr_departments d ON d.id = j.department_id LEFT JOIN hr_locations l ON l.id = j.location_id
               LEFT JOIN hr_employees m ON m.id = j.hiring_manager_id
              WHERE $where ORDER BY CASE j.status WHEN 'pending' THEN 0 WHEN 'open' THEN 1 WHEN 'draft' THEN 2 WHEN 'paused' THEN 3 ELSE 4 END, j.created_at DESC",
            $params);
    }

    public static function canSeeJob(array $user, array $job): bool
    {
        if ((int)$job['company_id'] !== (int)$user['company_id']) {
            return false;
        }
        if (Permissions::can($user['role'], 'recruiting.manage') || Permissions::can($user['role'], 'jobs.approve')) {
            return true;
        }
        return ($user['employee_id'] && (int)$job['hiring_manager_id'] === (int)$user['employee_id'])
            || (int)$job['requested_by'] === (int)$user['id'];
    }

    /** Bewerbungsdaten sehen: HR oder zuständige Führungskraft (nicht Geschäftsführung pauschal). */
    public static function canSeeApplication(array $user, int $applicationId): bool
    {
        $a = Db::one('SELECT a.company_id, j.hiring_manager_id FROM hr_applications a LEFT JOIN hr_jobs j ON j.id = a.job_id WHERE a.id = ?', [$applicationId]);
        if (!$a || (int)$a['company_id'] !== (int)$user['company_id']) {
            return false;
        }
        if (Permissions::can($user['role'], 'recruiting.manage')) {
            return true;
        }
        return Permissions::can($user['role'], 'recruiting.participate') && $user['employee_id']
            && (int)$a['hiring_manager_id'] === (int)$user['employee_id'];
    }

    public static function saveJob(?int $id, array $data, array $criteria, array $user): int
    {
        return Db::tx(function () use ($id, $data, $criteria, $user) {
            $data['updated_at'] = now();
            if ($id) {
                Db::update('hr_jobs', $data, ['id' => $id, 'company_id' => $user['company_id']]);
                Audit::log('job.updated', 'job', $id, [], $user);
            } else {
                $id = Db::insert('hr_jobs', $data + ['company_id' => (int)$user['company_id'], 'status' => 'draft',
                    'requested_by' => (int)$user['id'], 'created_at' => now()]);
                Audit::log('job.created', 'job', $id, [], $user);
            }
            // Kriterien nur ändern, solange noch niemand bewertet wurde (gleiche Maßstäbe für alle)
            $rated = (int)Db::value('SELECT COUNT(*) FROM hr_application_ratings r JOIN hr_job_criteria c ON c.id = r.criterion_id WHERE c.job_id = ?', [$id]);
            if (!$rated && $criteria) {
                Db::run('DELETE FROM hr_job_criteria WHERE job_id = ?', [$id]);
                foreach ($criteria as [$name, $weight]) {
                    Db::insert('hr_job_criteria', ['job_id' => $id, 'name' => mb_substr($name, 0, 190), 'weight' => max(1, min(5, $weight))]);
                }
            }
            return $id;
        });
    }

    /** Statuswechsel der Stelle: einreichen, freigeben, ablehnen, veröffentlichen, pausieren, schließen. */
    public static function transitionJob(int $id, string $action, array $user): string
    {
        $job = Db::one('SELECT * FROM hr_jobs WHERE id = ? AND company_id = ?', [$id, $user['company_id']]);
        if (!$job) {
            throw new \DomainException('error.not_found');
        }
        $manage = Permissions::can($user['role'], 'recruiting.manage');
        $approve = Permissions::can($user['role'], 'jobs.approve');
        $map = [
            'submit'  => [['draft', 'rejected'], 'pending', self::canSeeJob($user, $job)],
            'approve' => [['pending'], 'open', $approve],
            'reject'  => [['pending'], 'rejected', $approve],
            'pause'   => [['open'], 'paused', $manage],
            'resume'  => [['paused'], 'open', $manage],
            'close'   => [['open', 'paused', 'draft'], 'closed', $manage],
        ];
        if (!isset($map[$action])) {
            throw new \DomainException('error.forbidden');
        }
        [$from, $to, $allowed] = $map[$action];
        if (!$allowed || !in_array($job['status'], $from, true)) {
            throw new \DomainException('job.invalid_transition');
        }
        if ($action === 'approve' && (int)$job['requested_by'] === (int)$user['id'] && $user['role'] !== 'management') {
            // Vier-Augen-Prinzip: eigene Anfrage nicht selbst freigeben (außer Geschäftsführung)
            throw new \DomainException('job.no_self_approval');
        }
        $upd = ['status' => $to, 'updated_at' => now()];
        if ($action === 'approve') {
            $upd += ['approved_by' => (int)$user['id'], 'approved_at' => now(), 'published_at' => now()];
        }
        if ($action === 'close') {
            $upd['closed_at'] = now();
        }
        Db::update('hr_jobs', $upd, ['id' => $id]);
        Audit::log('job.' . $action, 'job', $id, [], $user);
        if ($action === 'submit') {
            Notify::withCap((int)$job['company_id'], 'jobs.approve', 'job_pending', ['title' => $job['title']], '/inbox', (int)$user['id']);
        } elseif (in_array($action, ['approve', 'reject'], true) && $job['requested_by']) {
            Notify::user((int)$job['requested_by'], 'job_' . $action, ['title' => $job['title']], '/recruiting/jobs/' . $id);
        }
        return $to;
    }

    /** Öffentliche Bewerbung. Gibt [application_id, status_token] zurück. */
    public static function apply(int $companyId, ?int $jobId, array $c, ?array $upload, bool $talentPool, string $source = 'career_page'): array
    {
        if ($jobId && !Db::value("SELECT id FROM hr_jobs WHERE id = ? AND company_id = ? AND status = 'open'", [$jobId, $companyId])) {
            throw new \DomainException('career.job_closed');
        }
        if (!filter_var($c['email'] ?? '', FILTER_VALIDATE_EMAIL) || trim($c['first_name'] ?? '') === '' || trim($c['last_name'] ?? '') === '') {
            throw new \DomainException('career.invalid');
        }
        return Db::tx(function () use ($companyId, $jobId, $c, $upload, $talentPool, $source) {
            $candidateId = Db::insert('hr_candidates', [
                'company_id' => $companyId,
                'first_name' => mb_substr(trim($c['first_name']), 0, 120),
                'last_name' => mb_substr(trim($c['last_name']), 0, 120),
                'email' => mb_strtolower(trim($c['email'])),
                'phone' => mb_substr(trim($c['phone'] ?? ''), 0, 60) ?: null,
                'city' => mb_substr(trim($c['city'] ?? ''), 0, 120) ?: null,
                'country' => strtoupper(substr(trim($c['country'] ?? ''), 0, 2)) ?: null,
                'profile_url' => filter_var($c['profile_url'] ?? '', FILTER_VALIDATE_URL) && preg_match('#^https?://#', $c['profile_url']) ? mb_substr($c['profile_url'], 0, 255) : null,
                'talent_pool_until' => $talentPool ? gmdate('Y-m-d', strtotime('+2 years')) : null,
                'created_at' => now(),
            ]);
            $token = bin2hex(random_bytes(24));
            $appId = Db::insert('hr_applications', [
                'company_id' => $companyId, 'job_id' => $jobId, 'candidate_id' => $candidateId, 'stage' => 'new',
                'source' => in_array($source, self::SOURCES, true) ? $source : 'other',
                'message' => mb_substr(trim($c['message'] ?? ''), 0, 5000) ?: null,
                'salary_expectation' => is_numeric($c['salary_expectation'] ?? null) ? (int)$c['salary_expectation'] : null,
                'available_from' => self::date($c['available_from'] ?? ''),
                'status_token' => $token, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $meta = ['company_id' => $companyId, 'owner_type' => 'application', 'owner_id' => $appId, 'category' => 'application', 'title' => 'Unterlagen'];
                isset($upload['_path']) ? Files::storePath($upload['_path'], $upload['name'], $meta) : Files::storeUpload($upload, $meta);
            }
            Audit::log('application.received', 'application', $appId, ['job' => $jobId], ['id' => null, 'company_id' => $companyId]);
            $title = $jobId ? (string)Db::value('SELECT title FROM hr_jobs WHERE id = ?', [$jobId]) : null;
            $who = trim($c['first_name']) . ' ' . trim($c['last_name']);
            // Eingangsbestätigung mit Link zur Statusseite
            Notify::external($companyId, mb_strtolower(trim($c['email'])), $who, \Meridian\Core\I18n::locale(), 'application_received',
                ['name' => trim($c['first_name']), 'job' => $title ?? t('career.initiative')], '/bewerbung/status?token=' . $token);
            Notify::withCap($companyId, 'recruiting.manage', 'application_new', ['who' => $who, 'job' => $title ?? t('career.initiative')], '/recruiting/applications/' . $appId);
            $mgr = $jobId ? Db::value('SELECT hiring_manager_id FROM hr_jobs WHERE id = ?', [$jobId]) : null;
            if ($mgr) {
                Notify::employee((int)$mgr, 'application_new', ['who' => $who, 'job' => $title], '/recruiting/applications/' . $appId);
            }
            return [$appId, $token];
        });
    }

    public static function moveStage(int $appId, string $stage, array $user, string $reason = '', bool $notifyCandidate = false): void
    {
        if (!in_array($stage, self::STAGES, true) || $stage === 'hired') {
            throw new \DomainException('error.forbidden'); // „Eingestellt“ nur über hire()
        }
        if (!self::canSeeApplication($user, $appId)) {
            throw new \DomainException('error.forbidden');
        }
        $a = Db::one('SELECT * FROM hr_applications WHERE id = ?', [$appId]);
        if (in_array($a['stage'], ['hired'], true)) {
            throw new \DomainException('application.closed');
        }
        // Teamleitung darf vorschlagen und bewerten, Absagen verschickt HR
        if ($stage === 'rejected' && !Permissions::can($user['role'], 'recruiting.manage')) {
            throw new \DomainException('error.forbidden');
        }
        $upd = ['stage' => $stage, 'updated_at' => now()];
        if (in_array($stage, self::CLOSED, true)) {
            $upd['decided_at'] = now();
            $upd['delete_after'] = gmdate('Y-m-d', strtotime('+' . (int)Settings::get((int)$user['company_id'], 'retention.applications_days') . ' days'));
            $upd['rejection_reason'] = mb_substr($reason, 0, 255) ?: null;
        } else {
            $upd['delete_after'] = null;
        }
        Db::update('hr_applications', $upd, ['id' => $appId]);
        Audit::log('application.stage', 'application', $appId, ['from' => $a['stage'], 'to' => $stage], $user);
        if ($stage === 'rejected' && $notifyCandidate) {
            $c = Db::one('SELECT c.first_name, c.last_name, c.email, j.title FROM hr_candidates c JOIN hr_applications a ON a.candidate_id = c.id
                            LEFT JOIN hr_jobs j ON j.id = a.job_id WHERE a.id = ?', [$appId]);
            Notify::external((int)$user['company_id'], $c['email'], $c['first_name'] . ' ' . $c['last_name'], \Meridian\Core\I18n::locale(), 'application_rejected',
                ['name' => $c['first_name'], 'job' => $c['title'] ?? t('career.initiative')], '/bewerbung/status?token=' . $a['status_token']);
        }
    }

    /** @param array<int,int> $scores Kriterium-ID => 1..5 */
    public static function rate(int $appId, array $scores, array $user): void
    {
        if (!self::canSeeApplication($user, $appId)) {
            throw new \DomainException('error.forbidden');
        }
        $jobId = Db::value('SELECT job_id FROM hr_applications WHERE id = ?', [$appId]);
        $valid = array_map('intval', array_column(Db::all('SELECT id FROM hr_job_criteria WHERE job_id = ?', [$jobId ?? 0]), 'id'));
        Db::tx(function () use ($appId, $scores, $user, $valid) {
            Db::run('DELETE FROM hr_application_ratings WHERE application_id = ? AND user_id = ?', [$appId, $user['id']]);
            foreach ($scores as $cid => $score) {
                if (in_array((int)$cid, $valid, true) && $score >= 1 && $score <= 5) {
                    Db::insert('hr_application_ratings', ['application_id' => $appId, 'user_id' => $user['id'], 'criterion_id' => (int)$cid,
                        'score' => (int)$score, 'created_at' => now()]);
                }
            }
        });
        Audit::log('application.rated', 'application', $appId, [], $user);
    }

    /** Gewichteter Durchschnitt (1–5) über alle Bewertenden, plus Anzahl Bewertende. */
    public static function score(int $appId): ?array
    {
        $rows = Db::all('SELECT r.user_id, r.score, c.weight FROM hr_application_ratings r JOIN hr_job_criteria c ON c.id = r.criterion_id WHERE r.application_id = ?', [$appId]);
        if (!$rows) {
            return null;
        }
        $sum = 0;
        $w = 0;
        foreach ($rows as $r) {
            $sum += $r['score'] * $r['weight'];
            $w += $r['weight'];
        }
        return ['avg' => round($sum / $w, 1), 'raters' => count(array_unique(array_column($rows, 'user_id')))];
    }

    /** Zusage: Personalakte im Status Onboarding anlegen und Onboarding-Prozess starten. */
    public static function hire(int $appId, array $data, array $user): int
    {
        if (!Permissions::can($user['role'], 'recruiting.manage')) {
            throw new \DomainException('error.forbidden');
        }
        $a = Db::one('SELECT a.*, c.first_name, c.last_name, c.email, c.phone, j.title, j.department_id, j.location_id, j.hiring_manager_id, j.employment_type
                         FROM hr_applications a JOIN hr_candidates c ON c.id = a.candidate_id LEFT JOIN hr_jobs j ON j.id = a.job_id
                        WHERE a.id = ? AND a.company_id = ?', [$appId, $user['company_id']]);
        if (!$a || in_array($a['stage'], self::CLOSED, true)) {
            throw new \DomainException('application.closed');
        }
        $start = $data['start_date'] ?? $a['available_from'] ?? gmdate('Y-m-d', strtotime('+1 month'));
        return Db::tx(function () use ($a, $data, $user, $start, $appId) {
            $empId = Employees::save(null, [
                'first_name' => $a['first_name'], 'last_name' => $a['last_name'], 'email' => null, 'phone' => $a['phone'],
                'job_title' => $a['title'], 'department_id' => $a['department_id'], 'location_id' => $a['location_id'],
                'manager_id' => $a['hiring_manager_id'], 'entry_date' => $start, 'status' => 'onboarding',
            ], [], [
                'start_date' => $start,
                'probation_end' => (new \DateTimeImmutable($start))->modify('+6 months -1 day')->format('Y-m-d'),
                'weekly_hours' => (float)($data['weekly_hours'] ?? 40), 'vacation_days' => (float)($data['vacation_days'] ?? 30),
                'work_model' => $a['employment_type'] === 'parttime' ? 'parttime' : ($a['employment_type'] === 'working_student' ? 'working_student' : 'fulltime'),
            ], $user);
            if (!empty($data['salary'])) {
                Employees::setField($empId, 'salary_annual', (string)(int)$data['salary']);
            }
            Db::update('hr_applications', ['stage' => 'hired', 'hired_employee_id' => $empId, 'decided_at' => now(), 'updated_at' => now(),
                'delete_after' => gmdate('Y-m-d', strtotime('+' . (int)Settings::get((int)$user['company_id'], 'retention.applications_days') . ' days'))], ['id' => $appId]);
            // Bewerbungsunterlagen wandern nicht automatisch in die Personalakte (Zweckbindung)
            $tpl = Onboarding::matchingTemplate((int)$user['company_id'], 'onboarding', $a['department_id'] ? (int)$a['department_id'] : null, $a['location_id'] ? (int)$a['location_id'] : null);
            if ($tpl) {
                Onboarding::start($empId, 'onboarding', $tpl, $start, isset($data['buddy_id']) ? (int)$data['buddy_id'] ?: null : null, $user);
            }
            // Stelle schließen, wenn alle Plätze besetzt sind
            if ($a['job_id']) {
                $hired = (int)Db::value("SELECT COUNT(*) FROM hr_applications WHERE job_id = ? AND stage = 'hired'", [$a['job_id']]);
                $headcount = (int)Db::value('SELECT headcount FROM hr_jobs WHERE id = ?', [$a['job_id']]);
                if ($hired >= $headcount) {
                    Db::update('hr_jobs', ['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()], ['id' => $a['job_id']]);
                }
            }
            Audit::log('application.hired', 'application', $appId, ['employee_id' => $empId], $user);
            return $empId;
        });
    }

    /** Für die Statusseite der Bewerbenden: nur grobe Phasen. */
    public static function publicStatus(string $stage): string
    {
        return match ($stage) {
            'new' => 'received',
            'screening' => 'review',
            'interview' => 'interview',
            'offer' => 'offer',
            'hired' => 'hired',
            'withdrawn' => 'withdrawn',
            default => 'closed',
        };
    }

    /** Löschfristen: abgeschlossene Bewerbungen nach Ablauf entfernen (Talentpool nur mit Einwilligung). */
    public static function purge(int $companyId): int
    {
        $today = gmdate('Y-m-d');
        $apps = Db::all('SELECT a.id, a.candidate_id, c.talent_pool_until FROM hr_applications a JOIN hr_candidates c ON c.id = a.candidate_id
                          WHERE a.company_id = ? AND a.delete_after IS NOT NULL AND a.delete_after < ?', [$companyId, $today]);
        $n = 0;
        foreach ($apps as $a) {
            if ($a['talent_pool_until'] && $a['talent_pool_until'] >= $today) {
                continue;
            }
            self::deleteApplication((int)$a['id']);
            $n++;
        }
        // Talentpool abgelaufen und keine offene Bewerbung mehr
        foreach (Db::all('SELECT id FROM hr_candidates c WHERE company_id = ? AND (talent_pool_until IS NULL OR talent_pool_until < ?)
                           AND NOT EXISTS (SELECT 1 FROM hr_applications a WHERE a.candidate_id = c.id)', [$companyId, $today]) as $c) {
            Db::run('DELETE FROM hr_candidates WHERE id = ?', [$c['id']]);
        }
        return $n;
    }

    public static function deleteApplication(int $appId): void
    {
        $cand = Db::value('SELECT candidate_id FROM hr_applications WHERE id = ?', [$appId]);
        foreach (Files::forOwner('application', $appId) as $f) {
            Files::delete((int)$f['id']);
        }
        foreach (['hr_application_ratings', 'hr_application_notes', 'hr_interviews'] as $t) {
            Db::run("DELETE FROM $t WHERE application_id = ?", [$appId]);
        }
        Db::run('DELETE FROM hr_applications WHERE id = ?', [$appId]);
        if ($cand && !Db::value('SELECT COUNT(*) FROM hr_applications WHERE candidate_id = ?', [$cand])) {
            $pool = Db::value('SELECT talent_pool_until FROM hr_candidates WHERE id = ?', [$cand]);
            if (!$pool || $pool < gmdate('Y-m-d')) {
                Db::run('DELETE FROM hr_candidates WHERE id = ?', [$cand]);
            }
        }
    }

    private static function date(string $v): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }
}
