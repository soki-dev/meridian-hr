<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;
use Meridian\Core\Settings;

/**
 * Daten für den Live-Globus. Datensparsam:
 *  - nur eingestempelte Personen (hr_presence)
 *  - Namen/Aufgaben nur für Berechtigte (Teamleitung: eigenes Team, HR: alle)
 *  - alle anderen sehen nur Zahlen pro Standort
 */
final class Globe
{
    public static function payload(array $user): array
    {
        $cid = (int)$user['company_id'];
        $locations = Db::all('SELECT id, name, city, country, lat, lng, timezone, kind FROM hr_locations WHERE company_id = ? AND active = 1 ORDER BY name', [$cid]);
        $departments = Db::all('SELECT id, name, color FROM hr_departments WHERE company_id = ? ORDER BY name', [$cid]);

        $rows = Db::all(
            'SELECT p.*, e.first_name, e.last_name, e.job_title, e.department_id, e.languages
               FROM hr_presence p JOIN hr_employees e ON e.id = p.employee_id
              WHERE p.company_id = ?', [$cid]);

        $namedIds = self::namedIds($user);
        $byKey = [];
        $arcs = [];
        $me = null;
        foreach ($rows as $r) {
            $key = $r['city'] ? 'city:' . $r['city'] : 'loc:' . (int)$r['location_id'];
            if (!$r['city'] && !$r['location_id']) {
                continue; // ohne Ort nicht darstellbar
            }
            $byKey[$key] ??= ['key' => $key, 'location_id' => $r['city'] ? null : (int)$r['location_id'],
                'city' => $r['city'], 'lat' => $r['lat'] !== null ? (float)$r['lat'] : null,
                'lng' => $r['lng'] !== null ? (float)$r['lng'] : null, 'count' => 0, 'status' => [], 'people' => []];
            $g = &$byKey[$key];
            $g['count']++;
            $g['status'][$r['status']] = ($g['status'][$r['status']] ?? 0) + 1;
            $isMe = (int)$r['employee_id'] === (int)$user['employee_id'];
            $named = $namedIds === null || in_array((int)$r['employee_id'], $namedIds, true) || $isMe;
            if ($named) {
                $g['people'][] = [
                    'id' => (int)$r['employee_id'],
                    'name' => $r['first_name'] . ' ' . $r['last_name'],
                    'title' => $r['job_title'],
                    'department_id' => $r['department_id'] ? (int)$r['department_id'] : null,
                    'status' => $r['status'],
                    'task' => $r['task_label'],
                    'languages' => $r['languages'],
                    'since' => $r['updated_at'],
                    'profile' => Team::canSee($user, (int)$r['employee_id']),
                    'me' => $isMe,
                ];
            }
            unset($g);
            if ($r['status'] === 'travel' && $r['home_location_id'] && ($r['city'] || (int)$r['home_location_id'] !== (int)$r['location_id'])) {
                $arcKey = $r['home_location_id'] . '>' . $key;
                $arcs[$arcKey] ??= ['from' => (int)$r['home_location_id'], 'to' => $key, 'count' => 0];
                $arcs[$arcKey]['count']++;
            }
            if ($isMe) {
                $me = ['status' => $r['status'], 'location_id' => $r['location_id'] ? (int)$r['location_id'] : null, 'city' => $r['city'], 'task' => $r['task_label']];
            }
        }

        // Ebene „Offene Stellen“: Anzahl je Standort (öffentliche Information)
        $jobs = [];
        foreach (Db::all("SELECT location_id, COUNT(*) AS n, SUM(headcount) AS seats FROM hr_jobs WHERE company_id = ? AND status = 'open' AND location_id IS NOT NULL GROUP BY location_id", [$cid]) as $j) {
            $jobs[(int)$j['location_id']] = ['jobs' => (int)$j['n'], 'seats' => (int)$j['seats']];
        }
        // Ebene „Dienstreisen heute“: genehmigte Reisen, Namen nur für Berechtigte
        $trips = [];
        $today = gmdate('Y-m-d');
        foreach (Db::all("SELECT t.employee_id, t.destination_city, t.destination_location_id, t.lat, t.lng, t.end_date, e.location_id AS home, e.first_name, e.last_name
                            FROM hr_trips t JOIN hr_employees e ON e.id = t.employee_id
                           WHERE t.company_id = ? AND t.status = 'approved' AND t.start_date <= ? AND t.end_date >= ?", [$cid, $today, $today]) as $t) {
            if (!$t['home']) {
                continue;
            }
            $key = $t['home'] . '>' . $t['destination_city'];
            $trips[$key] ??= ['from' => (int)$t['home'], 'city' => $t['destination_city'], 'lat' => (float)$t['lat'], 'lng' => (float)$t['lng'], 'count' => 0, 'people' => []];
            $trips[$key]['count']++;
            if ($namedIds === null || in_array((int)$t['employee_id'], $namedIds, true) || (int)$t['employee_id'] === (int)$user['employee_id']) {
                $trips[$key]['people'][] = ['name' => $t['first_name'] . ' ' . $t['last_name'], 'until' => $t['end_date']];
            }
        }

        $team = null;
        if (Permissions::can($user['role'], 'globe.names_team') && $user['employee_id']) {
            $team = self::teamSummary(Team::reports((int)$user['employee_id']));
        }

        return [
            'locations' => array_map(fn($l) => ['id' => (int)$l['id'], 'lat' => (float)$l['lat'], 'lng' => (float)$l['lng']] + $l, $locations),
            'departments' => $departments,
            'groups' => array_values($byKey),
            'arcs' => array_values($arcs),
            'jobs' => $jobs,
            'trips' => array_values($trips),
            'me' => $me,
            'team' => $team,
            'names' => $namedIds === null ? 'all' : ($namedIds ? 'team' : 'none'),
            'generated_at' => gmdate('c'),
        ];
    }

    /** @return int[]|null null = alle Namen sichtbar */
    private static function namedIds(array $user): ?array
    {
        if (Permissions::can($user['role'], 'globe.names_all')) {
            return null;
        }
        if (Settings::get((int)$user['company_id'], 'globe.employees_see_names') === '1') {
            return null;
        }
        if (Permissions::can($user['role'], 'globe.names_team') && $user['employee_id']) {
            return Team::reports((int)$user['employee_id']);
        }
        return [];
    }

    /** Für Teamleitungen: Wer ist da, wer nicht – ohne Abwesenheitsgrund. */
    private static function teamSummary(array $ids): array
    {
        if (!$ids) {
            return ['total' => 0, 'present' => 0, 'absent' => 0, 'not_clocked_in' => 0];
        }
        $present = (int)Db::value('SELECT COUNT(*) FROM hr_presence WHERE employee_id IN (' . Db::in($ids) . ')', $ids);
        $today = gmdate('Y-m-d');
        $absent = (int)Db::value(
            "SELECT COUNT(DISTINCT employee_id) FROM hr_absences WHERE employee_id IN (" . Db::in($ids) . ")
               AND status IN ('approved','reported') AND start_date <= ? AND end_date >= ?",
            array_merge($ids, [$today, $today]));
        return ['total' => count($ids), 'present' => $present, 'absent' => $absent,
            'not_clocked_in' => max(0, count($ids) - $present - $absent)];
    }
}
