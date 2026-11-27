<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Cities;
use Meridian\Domain\Trips;

final class TripController
{
    use Concerns;

    public function index(): void
    {
        $emp = $this->requireEmployee();
        View::render('trips/index', ['title' => t('nav.trips'),
            'trips' => Db::all('SELECT t.*, l.name AS location FROM hr_trips t LEFT JOIN hr_locations l ON l.id = t.destination_location_id WHERE t.employee_id = ? ORDER BY t.start_date DESC LIMIT 30', [$emp['id']]),
            'locations' => Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? AND active = 1 ORDER BY name', [$emp['company_id']]),
            'cities' => array_column(Cities::LIST, 0),
            'active' => Trips::activeFor((int)$emp['id'])]);
    }

    public function store(): void
    {
        $emp = $this->requireEmployee();
        try {
            Trips::request($emp, ['location_id' => (int)input('location_id') ?: null, 'city' => input('city'), 'start_date' => input_date('start_date'),
                'end_date' => input_date('end_date') ?? input_date('start_date'), 'purpose' => input('purpose'), 'transport' => input('transport'),
                'estimated_cost' => input('estimated_cost')], $this->user());
            flash(t('trip.requested'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/trips');
    }

    public function cancel(int $id): void
    {
        try {
            Trips::cancel($id, $this->user());
            flash(t('trip.cancelled'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/trips');
    }

    /** Fürsorgepflicht: Wer ist gerade wo auf Dienstreise und wie erreichbar? */
    public function overview(): void
    {
        require_cap('trips.duty_of_care');
        $u = $this->user();
        $rows = Trips::overview((int)$u['company_id']);
        Audit::log('trips.overview_viewed', 'company', (int)$u['company_id']);
        $today = gmdate('Y-m-d');
        View::render('trips/overview', ['title' => t('trips.duty_of_care'),
            'current' => array_values(array_filter($rows, fn($r) => $r['start_date'] <= $today)),
            'upcoming' => array_values(array_filter($rows, fn($r) => $r['start_date'] > $today)),
            'countries' => array_count_values(array_column(array_filter($rows, fn($r) => $r['start_date'] <= $today), 'destination_country'))]);
    }
}
