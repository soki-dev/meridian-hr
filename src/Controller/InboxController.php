<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Absences;
use Meridian\Domain\Inbox;
use Meridian\Domain\Team;
use Meridian\Domain\TimeClock;

final class InboxController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $absences = Inbox::absences($u);
        foreach ($absences as &$a) {
            $a['conflicts'] = Absences::conflicts($a);
        }
        unset($a);
        View::render('inbox', [
            'title' => t('nav.inbox'),
            'absences' => $absences,
            'corrections' => Inbox::corrections($u),
            'trips' => Inbox::trips($u),
            'jobs' => Inbox::jobs($u),
            'expenses' => Inbox::expenses($u),
        ]);
    }

    public function absence(int $id): void
    {
        try {
            $status = Absences::decide($id, input('decision') === 'approve', input('note'), $this->user());
            flash(t('inbox.absence_' . $status));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/inbox');
    }

    public function trip(int $id): void
    {
        try {
            $status = \Meridian\Domain\Trips::decide($id, input('decision') === 'approve', input('note'), $this->user());
            flash(t('inbox.trip_' . $status));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/inbox');
    }

    public function job(int $id): void
    {
        try {
            $status = \Meridian\Domain\Recruiting::transitionJob($id, input('decision') === 'approve' ? 'approve' : 'reject', $this->user());
            flash(t('job.status_now', ['s' => t('job.status.' . $status)]));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/inbox');
    }

    public function correction(int $id): void
    {
        $u = $this->user();
        $c = Db::one("SELECT * FROM hr_time_corrections WHERE id = ? AND status = 'pending'", [$id]);
        if (!$c || !Team::canApprove($u, (int)$c['employee_id'], 'time')) {
            $this->notFound();
        }
        if (input('decision') === 'approve') {
            TimeClock::applyCorrection($c, $u);
            \Meridian\Domain\Notify::employee((int)$c['employee_id'], 'correction_approved', ['date' => local_time($c['requested_start'], user_tz(), 'd.m.Y')], '/time');
            flash(t('inbox.correction_approved'));
        } else {
            Db::update('hr_time_corrections', ['status' => 'rejected', 'decided_by' => $u['id'], 'decided_at' => now()], ['id' => $id]);
            Audit::log('time.correction_rejected', 'time_correction', $id);
            \Meridian\Domain\Notify::employee((int)$c['employee_id'], 'correction_rejected', ['date' => local_time($c['requested_start'], user_tz(), 'd.m.Y')], '/time');
            flash(t('inbox.correction_rejected'));
        }
        redirect('/inbox');
    }
}
