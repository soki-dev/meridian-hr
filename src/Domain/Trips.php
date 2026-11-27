<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;

/** Dienstreisen: Antrag, Freigabe, Anzeige auf dem Globus, Übersicht für die Fürsorgepflicht. */
final class Trips
{
    public const TRANSPORT = ['train', 'plane', 'car', 'other'];

    /**
     * Ziel auflösen: eigener Standort oder Stadt aus der Liste. Gibt [location_id|null, city, country, lat, lng] zurück.
     */
    public static function resolveDestination(int $companyId, ?int $locationId, string $city): array
    {
        if ($locationId) {
            $l = Db::one('SELECT id, city, country, lat, lng FROM hr_locations WHERE id = ? AND company_id = ?', [$locationId, $companyId]);
            if ($l) {
                return [(int)$l['id'], $l['city'], $l['country'], (float)$l['lat'], (float)$l['lng']];
            }
        }
        foreach (Cities::LIST as [$name, $country, $lat, $lng]) {
            if (mb_strtolower($name) === mb_strtolower(trim($city))) {
                return [null, $name, $country, $lat, $lng];
            }
        }
        throw new \DomainException('trip.unknown_destination');
    }

    public static function request(array $employee, array $d, array $user): int
    {
        if (!$d['start_date'] || !$d['end_date'] || $d['end_date'] < $d['start_date']) {
            throw new \DomainException('absence.invalid_range');
        }
        if (trim($d['purpose']) === '') {
            throw new \DomainException('trip.purpose_required');
        }
        [$locId, $city, $country, $lat, $lng] = self::resolveDestination((int)$employee['company_id'], $d['location_id'] ?? null, $d['city'] ?? '');
        $id = Db::insert('hr_trips', [
            'company_id' => (int)$employee['company_id'], 'employee_id' => (int)$employee['id'],
            'destination_location_id' => $locId, 'destination_city' => $city, 'destination_country' => $country, 'lat' => $lat, 'lng' => $lng,
            'start_date' => $d['start_date'], 'end_date' => $d['end_date'], 'purpose' => mb_substr(trim($d['purpose']), 0, 255),
            'transport' => in_array($d['transport'] ?? '', self::TRANSPORT, true) ? $d['transport'] : 'train',
            'estimated_cost' => is_numeric($d['estimated_cost'] ?? null) ? max(0, (int)$d['estimated_cost']) : null,
            'status' => 'pending', 'created_at' => now(),
        ]);
        Audit::log('trip.requested', 'trip', $id, ['city' => $city], $user);
        Notify::approvers((int)$employee['id'], 'trips', 'trip_requested', ['who' => $employee['first_name'] . ' ' . $employee['last_name'], 'city' => $city, 'date' => fmt_date($d['start_date'])]);
        return $id;
    }

    public static function decide(int $id, bool $approve, string $note, array $user): string
    {
        $t = Db::one("SELECT * FROM hr_trips WHERE id = ? AND status = 'pending'", [$id]);
        if (!$t || !Team::canApprove($user, (int)$t['employee_id'], 'trips')) {
            throw new \DomainException('error.forbidden');
        }
        $status = $approve ? 'approved' : 'rejected';
        Db::update('hr_trips', ['status' => $status, 'decided_by' => (int)$user['id'], 'decided_at' => now(), 'decision_note' => mb_substr($note, 0, 255) ?: null], ['id' => $id]);
        Audit::log('trip.' . $status, 'trip', $id, [], $user);
        Notify::employee((int)$t['employee_id'], 'trip_' . $status, ['city' => $t['destination_city'], 'date' => fmt_date($t['start_date']), 'note' => $note], '/trips');
        return $status;
    }

    public static function cancel(int $id, array $user): void
    {
        $t = Db::one('SELECT * FROM hr_trips WHERE id = ?', [$id]);
        if (!$t || (int)$t['employee_id'] !== (int)$user['employee_id'] || !in_array($t['status'], ['pending', 'approved'], true) || $t['end_date'] < gmdate('Y-m-d')) {
            throw new \DomainException('error.forbidden');
        }
        Db::update('hr_trips', ['status' => 'cancelled'], ['id' => $id]);
        Audit::log('trip.cancelled', 'trip', $id, [], $user);
    }

    /** Genehmigte Reise, die heute läuft (für das Einstempeln als „Dienstreise“). */
    public static function activeFor(int $employeeId, ?string $date = null): ?array
    {
        $date ??= gmdate('Y-m-d');
        return Db::one("SELECT * FROM hr_trips WHERE employee_id = ? AND status = 'approved' AND start_date <= ? AND end_date >= ? ORDER BY start_date DESC LIMIT 1",
            [$employeeId, $date, $date]);
    }

    /** Laufende und kommende genehmigte Reisen (Fürsorgepflicht). */
    public static function overview(int $companyId, int $daysAhead = 30): array
    {
        $today = gmdate('Y-m-d');
        return Db::all(
            "SELECT t.*, e.first_name, e.last_name, e.phone, e.email, l.name AS home_location, l.city AS home_city
               FROM hr_trips t JOIN hr_employees e ON e.id = t.employee_id LEFT JOIN hr_locations l ON l.id = e.location_id
              WHERE t.company_id = ? AND t.status = 'approved' AND t.end_date >= ? AND t.start_date <= ?
              ORDER BY t.start_date", [$companyId, $today, gmdate('Y-m-d', strtotime("+$daysAhead days"))]);
    }
}
