<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\RateLimit;
use Meridian\Core\Settings;
use Meridian\Core\View;
use Meridian\Domain\Recruiting;

/** Öffentliche Karriereseite und Statusseite für Bewerbende (ohne Login). */
final class CareerController
{
    private function company(): array
    {
        $id = (int)($GLOBALS['config']['public_company_id'] ?? 0) ?: (int)Db::value('SELECT MIN(id) FROM hr_companies');
        $c = Db::one('SELECT * FROM hr_companies WHERE id = ?', [$id]);
        if (!$c || Settings::get($id, 'recruiting.career_page') !== '1' || !\Meridian\Domain\Modules::on($id, 'career')) {
            View::error(404);
            exit;
        }
        return $c;
    }

    public function index(): void
    {
        $c = $this->company();
        $q = input('q');
        $loc = (int)input('location');
        $where = "j.company_id = ? AND j.status = 'open'";
        $params = [$c['id']];
        if ($q !== '') {
            $where .= ' AND (j.title LIKE ? OR j.description LIKE ?)';
            array_push($params, "%$q%", "%$q%");
        }
        if ($loc) {
            $where .= ' AND j.location_id = ?';
            $params[] = $loc;
        }
        View::render('career/index', [
            'company' => $c, 'q' => $q, 'loc' => $loc,
            'jobs' => Db::all("SELECT j.*, l.name AS location, l.city, d.name AS department FROM hr_jobs j
                                LEFT JOIN hr_locations l ON l.id = j.location_id LEFT JOIN hr_departments d ON d.id = j.department_id
                               WHERE $where ORDER BY j.published_at DESC", $params),
            'locations' => Db::all("SELECT DISTINCT l.id, l.name FROM hr_locations l JOIN hr_jobs j ON j.location_id = l.id WHERE j.company_id = ? AND j.status = 'open' ORDER BY l.name", [$c['id']]),
        ], 'layout_public');
    }

    public function show(int $id = 0): void
    {
        $c = $this->company();
        $job = $id ? Db::one("SELECT j.*, l.name AS location, l.city, d.name AS department FROM hr_jobs j LEFT JOIN hr_locations l ON l.id = j.location_id
                               LEFT JOIN hr_departments d ON d.id = j.department_id WHERE j.id = ? AND j.company_id = ? AND j.status = 'open'", [$id, $c['id']]) : null;
        if ($id && !$job) {
            View::error(404);
            return;
        }
        View::render('career/job', ['company' => $c, 'job' => $job, 'error' => null, 'old' => []], 'layout_public');
    }

    public function apply(int $id = 0): void
    {
        $c = $this->company();
        $job = $id ? Db::one("SELECT j.*, l.name AS location, l.city, d.name AS department FROM hr_jobs j LEFT JOIN hr_locations l ON l.id = j.location_id
                               LEFT JOIN hr_departments d ON d.id = j.department_id WHERE j.id = ? AND j.company_id = ?", [$id, $c['id']]) : null;
        $fail = function (string $key) use ($c, $job) {
            http_response_code(422);
            View::render('career/job', ['company' => $c, 'job' => $job, 'error' => t($key), 'old' => $_POST], 'layout_public');
            exit;
        };
        // Honeypot gegen Bots; Datenschutzhinweis muss bestätigt werden
        if (input('website') !== '') {
            redirect('/karriere');
        }
        if (input('privacy') !== '1') {
            $fail('career.privacy_required');
        }
        if (!RateLimit::hit('apply', 5, 3600)) {
            $fail('career.too_many');
        }
        try {
            [, $token] = Recruiting::apply((int)$c['id'], $job ? (int)$job['id'] : null, $_POST, $_FILES['file'] ?? null, input('talent_pool') === '1');
        } catch (\DomainException $e) {
            $fail($e->getMessage());
        }
        redirect('/bewerbung/status?token=' . $token . '&neu=1');
    }

    public function status(): void
    {
        $c = $this->company();
        $a = $this->byToken();
        View::render('career/status', ['company' => $c, 'a' => $a, 'fresh' => input('neu') === '1',
            'publicStatus' => Recruiting::publicStatus($a['stage']),
            'interviews' => Db::all("SELECT starts_at, duration_min, place FROM hr_interviews WHERE application_id = ? AND status = 'planned' AND starts_at >= ? ORDER BY starts_at", [$a['id'], now()]),
        ], 'layout_public');
    }

    /** Bewerbung zurückziehen und Daten sofort löschen (Art. 17 DSGVO). */
    public function withdraw(): void
    {
        $this->company();
        $a = $this->byToken();
        if (input('delete') === '1') {
            Recruiting::deleteApplication((int)$a['id']);
            Db::run('UPDATE hr_candidates SET talent_pool_until = NULL WHERE id = ?', [$a['candidate_id']]);
            Recruiting::purge((int)$a['company_id']);
            Audit::log('application.erased_by_candidate', 'application', (int)$a['id'], [], ['id' => null, 'company_id' => (int)$a['company_id']]);
            View::render('career/status', ['company' => $this->company(), 'a' => null, 'fresh' => false, 'publicStatus' => 'deleted', 'interviews' => []], 'layout_public');
            return;
        }
        if (!in_array($a['stage'], Recruiting::CLOSED, true)) {
            Db::update('hr_applications', ['stage' => 'withdrawn', 'decided_at' => now(), 'updated_at' => now(),
                'delete_after' => gmdate('Y-m-d', strtotime('+30 days'))], ['id' => $a['id']]);
            Audit::log('application.withdrawn', 'application', (int)$a['id'], [], ['id' => null, 'company_id' => (int)$a['company_id']]);
        }
        redirect('/bewerbung/status?token=' . urlencode(input('token')));
    }

    private function byToken(): array
    {
        $token = input('token');
        $a = preg_match('/^[a-f0-9]{48}$/', $token) ? Db::one('SELECT a.*, c.first_name, j.title FROM hr_applications a JOIN hr_candidates c ON c.id = a.candidate_id
                                                                LEFT JOIN hr_jobs j ON j.id = a.job_id WHERE a.status_token = ?', [$token]) : null;
        if (!$a) {
            View::error(404);
            exit;
        }
        return $a;
    }
}
