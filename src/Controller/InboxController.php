<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\View;
use Meridian\Domain\Absences;
use Meridian\Domain\Inbox;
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
        try {
            $status = TimeClock::decideCorrection($id, input('decision') === 'approve', $this->user());
            flash(t('inbox.correction_' . $status));
        } catch (\DomainException) {
            $this->notFound();
        }
        redirect('/inbox');
    }
}
