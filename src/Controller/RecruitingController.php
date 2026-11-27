<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Files;
use Meridian\Domain\Recruiting;

final class RecruitingController
{
    use Concerns;

    private function guard(): void
    {
        if (!can('recruiting.manage') && !can('recruiting.participate') && !can('jobs.request') && !can('jobs.approve')) {
            require_cap('recruiting.manage');
        }
    }

    public function index(): void
    {
        $this->guard();
        $u = $this->user();
        $jobs = Recruiting::visibleJobs($u);
        $recent = [];
        if (can('recruiting.manage')) {
            $recent = Db::all("SELECT a.id, a.stage, a.created_at, a.job_id, c.first_name, c.last_name, j.title FROM hr_applications a
                                 JOIN hr_candidates c ON c.id = a.candidate_id LEFT JOIN hr_jobs j ON j.id = a.job_id
                                WHERE a.company_id = ? AND a.stage = 'new' ORDER BY a.created_at DESC LIMIT 8", [$u['company_id']]);
        }
        $upcoming = Db::all("SELECT i.*, c.first_name, c.last_name, j.title, j.hiring_manager_id FROM hr_interviews i JOIN hr_applications a ON a.id = i.application_id
                              JOIN hr_candidates c ON c.id = a.candidate_id LEFT JOIN hr_jobs j ON j.id = a.job_id
                             WHERE a.company_id = ? AND i.status = 'planned' AND i.starts_at >= ? ORDER BY i.starts_at LIMIT 8", [$u['company_id'], now()]);
        $upcoming = array_values(array_filter($upcoming, fn($i) => Recruiting::canSeeApplication($u, (int)$i['application_id'])));
        View::render('recruiting/index', ['title' => t('nav.recruiting'), 'jobs' => $jobs, 'recent' => $recent, 'upcoming' => $upcoming,
            'initiative' => can('recruiting.manage') ? (int)Db::value("SELECT COUNT(*) FROM hr_applications WHERE company_id = ? AND job_id IS NULL AND stage NOT IN ('rejected','withdrawn','hired')", [$u['company_id']]) : 0,
            'pool' => can('recruiting.manage') ? (int)Db::value('SELECT COUNT(*) FROM hr_candidates WHERE company_id = ? AND talent_pool_until >= ?', [$u['company_id'], gmdate('Y-m-d')]) : 0]);
    }

    public function newJob(): void
    {
        require_cap('jobs.request');
        $this->jobForm(null);
    }

    public function editJob(int $id): void
    {
        $job = $this->job($id);
        if (!in_array($job['status'], ['draft', 'rejected', 'open', 'paused'], true) || (!can('recruiting.manage') && !in_array($job['status'], ['draft', 'rejected'], true))) {
            require_cap('recruiting.manage');
        }
        $this->jobForm($job);
    }

    private function jobForm(?array $job): void
    {
        $u = $this->user();
        View::render('recruiting/job_form', [
            'title' => $job ? t('job.edit') : t('job.new'), 'job' => $job ?? [],
            'criteria' => $job ? Db::all('SELECT * FROM hr_job_criteria WHERE job_id = ? ORDER BY id', [$job['id']]) : [],
            'locked' => $job && Db::value('SELECT COUNT(*) FROM hr_application_ratings r JOIN hr_job_criteria c ON c.id = r.criterion_id WHERE c.job_id = ?', [$job['id']]),
            'departments' => Db::all('SELECT id, name FROM hr_departments WHERE company_id = ? ORDER BY name', [$u['company_id']]),
            'locations' => Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? AND active = 1 ORDER BY name', [$u['company_id']]),
            'managers' => Db::all("SELECT e.id, e.first_name, e.last_name FROM hr_employees e JOIN hr_users u ON u.employee_id = e.id
                                    WHERE e.company_id = ? AND u.role IN ('lead','hr','hr_lead','management') AND e.status <> 'left' ORDER BY e.last_name", [$u['company_id']]),
        ]);
    }

    public function saveJob(int $id = 0): void
    {
        $u = $this->user();
        if ($id) {
            $this->job($id);
        } else {
            require_cap('jobs.request');
        }
        if (input('title') === '') {
            flash(t('job.title_required'), 'error');
            $this->back('/recruiting');
        }
        $ref = fn(string $k, string $table) => ($v = (int)input($k)) && (int)Db::value("SELECT company_id FROM $table WHERE id = ?", [$v]) === (int)$u['company_id'] ? $v : null;
        $num = fn(string $k) => is_numeric(input($k)) ? max(0, (int)input($k)) : null;
        $data = [
            'title' => mb_substr(input('title'), 0, 190), 'department_id' => $ref('department_id', 'hr_departments'),
            'location_id' => $ref('location_id', 'hr_locations'), 'hiring_manager_id' => $ref('hiring_manager_id', 'hr_employees'),
            'employment_type' => in_array(input('employment_type'), ['fulltime', 'parttime', 'working_student', 'internship', 'minijob'], true) ? input('employment_type') : 'fulltime',
            'remote_ok' => input('remote_ok') === '1' ? 1 : 0, 'description' => mb_substr(input('description'), 0, 10000) ?: null,
            'requirements' => mb_substr(input('requirements'), 0, 10000) ?: null, 'offer' => mb_substr(input('offer'), 0, 10000) ?: null,
            'salary_min' => $num('salary_min'), 'salary_max' => $num('salary_max'), 'show_salary' => input('show_salary') === '1' ? 1 : 0,
            'headcount' => max(1, min(50, (int)input('headcount', '1'))), 'budget_note' => mb_substr(input('budget_note'), 0, 255) ?: null,
        ];
        if (!$data['hiring_manager_id'] && !$id && $u['employee_id'] && $u['role'] === 'lead') {
            $data['hiring_manager_id'] = (int)$u['employee_id'];
        }
        $criteria = [];
        foreach ((array)($_POST['criteria'] ?? []) as $i => $name) {
            if (is_string($name) && trim($name) !== '') {
                $criteria[] = [trim($name), (int)($_POST['weights'][$i] ?? 1)];
            }
        }
        $jobId = Recruiting::saveJob($id ?: null, $data, $criteria, $u);
        if (input('submit') === '1') {
            try {
                Recruiting::transitionJob($jobId, 'submit', $u);
                flash(t('job.submitted'));
            } catch (\DomainException $e) {
                $this->domainError($e);
            }
        } else {
            flash(t('job.saved'));
        }
        redirect('/recruiting/jobs/' . $jobId);
    }

    public function jobAction(int $id): void
    {
        $this->job($id);
        try {
            $status = Recruiting::transitionJob($id, input('action'), $this->user());
            flash(t('job.status_now', ['s' => t('job.status.' . $status)]));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/recruiting/jobs/' . $id);
    }

    public function showJob(int $id): void
    {
        $job = $this->job($id);
        $u = $this->user();
        $apps = can('recruiting.manage') || (can('recruiting.participate') && (int)$job['hiring_manager_id'] === (int)$u['employee_id'])
            ? Db::all('SELECT a.*, c.first_name, c.last_name, c.city FROM hr_applications a JOIN hr_candidates c ON c.id = a.candidate_id WHERE a.job_id = ? ORDER BY a.created_at', [$id])
            : [];
        foreach ($apps as &$a) {
            $a['score'] = Recruiting::score((int)$a['id']);
            $a['files'] = (int)Db::value("SELECT COUNT(*) FROM hr_files WHERE owner_type = 'application' AND owner_id = ?", [$a['id']]);
        }
        unset($a);
        $full = Db::one('SELECT j.*, d.name AS department, l.name AS location, m.first_name AS manager_first, m.last_name AS manager_last
                           FROM hr_jobs j LEFT JOIN hr_departments d ON d.id = j.department_id LEFT JOIN hr_locations l ON l.id = j.location_id
                           LEFT JOIN hr_employees m ON m.id = j.hiring_manager_id WHERE j.id = ?', [$id]);
        View::render('recruiting/job', ['title' => $job['title'], 'wide' => true, 'job' => $full, 'apps' => $apps,
            'criteria' => Db::all('SELECT * FROM hr_job_criteria WHERE job_id = ? ORDER BY id', [$id])]);
    }

    public function showApplication(int $id): void
    {
        $u = $this->user();
        if (!Recruiting::canSeeApplication($u, $id)) {
            $this->notFound();
        }
        $a = Db::one('SELECT a.*, c.first_name, c.last_name, c.email, c.phone, c.city, c.country, c.profile_url, c.talent_pool_until, j.title, j.hiring_manager_id
                        FROM hr_applications a JOIN hr_candidates c ON c.id = a.candidate_id LEFT JOIN hr_jobs j ON j.id = a.job_id WHERE a.id = ?', [$id]);
        Audit::log('application.viewed', 'application', $id);
        $criteria = $a['job_id'] ? Db::all('SELECT * FROM hr_job_criteria WHERE job_id = ? ORDER BY id', [$a['job_id']]) : [];
        $mine = [];
        foreach (Db::all('SELECT criterion_id, score FROM hr_application_ratings WHERE application_id = ? AND user_id = ?', [$id, $u['id']]) as $r) {
            $mine[(int)$r['criterion_id']] = (int)$r['score'];
        }
        $perCriterion = [];
        foreach (Db::all('SELECT criterion_id, AVG(score) AS avg, COUNT(*) AS n FROM hr_application_ratings WHERE application_id = ? GROUP BY criterion_id', [$id]) as $r) {
            $perCriterion[(int)$r['criterion_id']] = ['avg' => round((float)$r['avg'], 1), 'n' => (int)$r['n']];
        }
        View::render('recruiting/application', [
            'title' => $a['first_name'] . ' ' . $a['last_name'], 'a' => $a, 'criteria' => $criteria, 'mine' => $mine, 'perCriterion' => $perCriterion,
            'score' => Recruiting::score($id),
            'notes' => Db::all('SELECT n.*, u.email FROM hr_application_notes n JOIN hr_users u ON u.id = n.user_id WHERE n.application_id = ? ORDER BY n.created_at', [$id]),
            'interviews' => Db::all('SELECT * FROM hr_interviews WHERE application_id = ? ORDER BY starts_at', [$id]),
            'files' => Files::forOwner('application', $id),
            'history' => Db::all("SELECT a.action, a.details, a.created_at, u.email FROM hr_audit_log a LEFT JOIN hr_users u ON u.id = a.user_id
                                   WHERE a.entity = 'application' AND a.entity_id = ? AND a.action <> 'application.viewed' ORDER BY a.id DESC LIMIT 15", [$id]),
            'buddies' => Db::all("SELECT id, first_name, last_name FROM hr_employees WHERE company_id = ? AND status = 'active' ORDER BY last_name", [$u['company_id']]),
        ]);
    }

    public function stage(int $id): void
    {
        try {
            Recruiting::moveStage($id, input('stage'), $this->user(), input('reason'), input('notify') === '1');
            flash(t('application.moved', ['s' => t('stage.' . input('stage'))]));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/recruiting/applications/' . $id);
    }

    public function rate(int $id): void
    {
        $scores = [];
        foreach ((array)($_POST['score'] ?? []) as $cid => $v) {
            $scores[(int)$cid] = (int)$v;
        }
        try {
            Recruiting::rate($id, $scores, $this->user());
            flash(t('application.rated'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/recruiting/applications/' . $id);
    }

    public function note(int $id): void
    {
        if (!Recruiting::canSeeApplication($this->user(), $id) || input('body') === '') {
            $this->notFound();
        }
        Db::insert('hr_application_notes', ['application_id' => $id, 'user_id' => $this->user()['id'], 'body' => mb_substr(input('body'), 0, 3000), 'created_at' => now()]);
        redirect('/recruiting/applications/' . $id . '#notes');
    }

    public function interview(int $id): void
    {
        $u = $this->user();
        if (!Recruiting::canSeeApplication($u, $id)) {
            $this->notFound();
        }
        $iid = (int)input('interview_id');
        if ($iid) {
            $status = in_array(input('status'), ['done', 'cancelled'], true) ? input('status') : 'planned';
            Db::update('hr_interviews', ['status' => $status], ['id' => $iid, 'application_id' => $id]);
        } else {
            $date = input_date('date');
            if (!$date || !preg_match('/^\d{2}:\d{2}$/', input('time'))) {
                flash(t('interview.invalid'), 'error');
                redirect('/recruiting/applications/' . $id);
            }
            $start = (new \DateTimeImmutable($date . ' ' . input('time'), new \DateTimeZone(user_tz())))->setTimezone(new \DateTimeZone('UTC'));
            Db::insert('hr_interviews', ['application_id' => $id, 'starts_at' => $start->format('Y-m-d H:i:s'),
                'duration_min' => max(15, min(480, (int)input('duration', '60'))), 'place' => mb_substr(input('place'), 0, 255) ?: null,
                'interviewers' => mb_substr(input('interviewers'), 0, 255) ?: null, 'status' => 'planned', 'created_by' => $u['id'], 'created_at' => now()]);
            if (Db::value('SELECT stage FROM hr_applications WHERE id = ?', [$id]) !== 'interview') {
                try {
                    Recruiting::moveStage($id, 'interview', $u);
                } catch (\DomainException) {
                }
            }
            Audit::log('application.interview', 'application', $id);
            if (input('invite') === '1') {
                $c = Db::one('SELECT c.first_name, c.last_name, c.email, a.status_token, j.title FROM hr_applications a JOIN hr_candidates c ON c.id = a.candidate_id
                                LEFT JOIN hr_jobs j ON j.id = a.job_id WHERE a.id = ?', [$id]);
                \Meridian\Domain\Notify::external((int)$u['company_id'], $c['email'], $c['first_name'] . ' ' . $c['last_name'], \Meridian\Core\I18n::locale(), 'interview_invite',
                    ['name' => $c['first_name'], 'job' => $c['title'] ?? t('career.initiative'), 'date' => local_time($start->format('Y-m-d H:i:s'), user_tz(), 'd.m.Y H:i'),
                     'place' => input('place') ?: '–'], '/bewerbung/status?token=' . $c['status_token']);
            }
            flash(t('interview.planned'));
        }
        redirect('/recruiting/applications/' . $id . '#interviews');
    }

    /** iCal-Datei für ein Interview (für Outlook/Google importierbar). */
    public function ics(int $id): void
    {
        $i = Db::one('SELECT i.*, a.id AS app_id, c.first_name, c.last_name, j.title FROM hr_interviews i JOIN hr_applications a ON a.id = i.application_id
                        JOIN hr_candidates c ON c.id = a.candidate_id LEFT JOIN hr_jobs j ON j.id = a.job_id WHERE i.id = ?', [$id]);
        if (!$i || !Recruiting::canSeeApplication($this->user(), (int)$i['app_id'])) {
            $this->notFound();
        }
        $fmt = fn(string $utc) => gmdate('Ymd\THis\Z', strtotime($utc));
        $esc = fn(string $s) => addcslashes(str_replace(["\r", "\n"], ' ', $s), ',;\\');
        $end = gmdate('Y-m-d H:i:s', strtotime($i['starts_at']) + $i['duration_min'] * 60);
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="interview-' . $id . '.ics"');
        echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Meridian HR//DE\r\nBEGIN:VEVENT\r\nUID:interview-$id@meridian-hr\r\nDTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n"
            . 'DTSTART:' . $fmt($i['starts_at']) . "\r\nDTEND:" . $fmt($end) . "\r\n"
            . 'SUMMARY:' . $esc('Interview ' . $i['first_name'] . ' ' . $i['last_name'] . ($i['title'] ? ' – ' . $i['title'] : '')) . "\r\n"
            . ($i['place'] ? 'LOCATION:' . $esc($i['place']) . "\r\n" : '') . "END:VEVENT\r\nEND:VCALENDAR\r\n";
    }

    public function hire(int $id): void
    {
        try {
            $empId = Recruiting::hire($id, ['start_date' => input_date('start_date'), 'weekly_hours' => input('weekly_hours', '40'),
                'vacation_days' => input('vacation_days', '30'), 'salary' => can('employees.sensitive') ? input('salary') : '', 'buddy_id' => input('buddy_id')], $this->user());
            flash(t('application.hired_done'));
            redirect('/employees/' . $empId);
        } catch (\DomainException $e) {
            $this->domainError($e);
            redirect('/recruiting/applications/' . $id);
        }
    }

    public function destroy(int $id): void
    {
        require_cap('recruiting.manage');
        if (!Recruiting::canSeeApplication($this->user(), $id)) {
            $this->notFound();
        }
        Recruiting::deleteApplication($id);
        Audit::log('application.deleted', 'application', $id);
        flash(t('application.deleted'));
        redirect('/recruiting');
    }

    /** Initiativbewerbungen und Talentpool. */
    public function pool(): void
    {
        require_cap('recruiting.manage');
        $u = $this->user();
        View::render('recruiting/pool', [
            'title' => t('recruiting.pool'),
            'initiative' => Db::all("SELECT a.*, c.first_name, c.last_name, c.city FROM hr_applications a JOIN hr_candidates c ON c.id = a.candidate_id
                                      WHERE a.company_id = ? AND a.job_id IS NULL ORDER BY a.created_at DESC", [$u['company_id']]),
            'pool' => Db::all('SELECT c.*, (SELECT MAX(a.id) FROM hr_applications a WHERE a.candidate_id = c.id) AS last_app,
                                      (SELECT j.title FROM hr_applications a JOIN hr_jobs j ON j.id = a.job_id WHERE a.candidate_id = c.id ORDER BY a.id DESC LIMIT 1) AS last_job
                                 FROM hr_candidates c WHERE c.company_id = ? AND c.talent_pool_until >= ? ORDER BY c.created_at DESC', [$u['company_id'], gmdate('Y-m-d')]),
            'jobs' => Recruiting::visibleJobs($u, ['open']),
        ]);
    }

    /** Bewerbung manuell erfassen (z. B. per E-Mail eingegangen) oder Talentpool-Kontakt einer Stelle zuordnen. */
    public function manual(): void
    {
        require_cap('recruiting.manage');
        $u = $this->user();
        $jobId = (int)input('job_id') ?: null;
        try {
            $candidateId = (int)input('candidate_id');
            if ($candidateId) {
                $c = Db::one('SELECT * FROM hr_candidates WHERE id = ? AND company_id = ?', [$candidateId, $u['company_id']]);
                if (!$c) {
                    $this->notFound();
                }
                $appId = Db::insert('hr_applications', ['company_id' => $u['company_id'], 'job_id' => $jobId, 'candidate_id' => $candidateId, 'stage' => 'new',
                    'source' => 'other', 'status_token' => bin2hex(random_bytes(24)), 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $upload = $_FILES['file'] ?? null;
                [$appId] = Recruiting::apply((int)$u['company_id'], $jobId, $_POST, $upload, input('talent_pool') === '1', input('source', 'other'));
            }
            Audit::log('application.manual', 'application', $appId);
            redirect('/recruiting/applications/' . $appId);
        } catch (\DomainException $e) {
            $this->domainError($e);
            $this->back('/recruiting/pool');
        }
    }

    private function job(int $id): array
    {
        $job = Db::one('SELECT * FROM hr_jobs WHERE id = ?', [$id]);
        if (!$job || !Recruiting::canSeeJob($this->user(), $job)) {
            $this->notFound();
        }
        return $job;
    }
}
