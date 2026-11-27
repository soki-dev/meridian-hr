<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\View;
use Meridian\Domain\Reports;

final class ReportController
{
    use Concerns;

    public function index(): void
    {
        require_cap('reports.view');
        $cid = (int)$this->user()['company_id'];
        View::render('reports/index', [
            'title' => t('nav.reports'),
            'byDept' => Reports::headcount($cid, 'department'),
            'byLoc' => Reports::headcount($cid, 'location'),
            'movement' => Reports::movement($cid),
            'sickness' => Reports::sickness($cid),
            'overtime' => Reports::overtime($cid),
            'vacation' => Reports::vacation($cid),
            'recruiting' => Reports::recruiting($cid),
            'minGroup' => Reports::minGroup($cid),
        ]);
    }

    public function export(): void
    {
        require_cap('reports.view');
        $cid = (int)$this->user()['company_id'];
        $key = input('table');
        [$head, $rows] = match ($key) {
            'department' => [['Abteilung', 'Beschäftigte', 'davon Onboarding', 'davon Teilzeit'], array_map(fn($r) => [$r['label'], $r['n'], $r['onboarding'], $r['parttime']], Reports::headcount($cid, 'department')['rows'])],
            'location' => [['Standort', 'Beschäftigte', 'davon Onboarding', 'davon Teilzeit'], array_map(fn($r) => [$r['label'], $r['n'], $r['onboarding'], $r['parttime']], Reports::headcount($cid, 'location')['rows'])],
            'movement' => [['Monat', 'Eintritte', 'Austritte'], array_map(fn($r) => [$r['month'], $r['entries'], $r['exits']], Reports::movement($cid)['months'])],
            'sickness' => [['Abteilung', 'Beschäftigte', 'Krankheitsquote 90 Tage (%)'], array_map(fn($r) => [$r['label'], $r['n'], $r['rate'] ?? 'zu klein'], Reports::sickness($cid))],
            'overtime' => [['Abteilung', 'Personen mit Zeiten', 'Ø Saldo 4 Wochen (min)', 'Personen > 48 h/Woche'], array_map(fn($r) => [$r['label'], $r['n'], $r['avg_balance'] ?? 'zu klein', $r['over_48h'] ?? ''], Reports::overtime($cid))],
            'vacation' => [['Abteilung', 'Beschäftigte', 'Ø Resturlaub', 'Personen mit ≥ 10 Tagen Rest'], array_map(fn($r) => [$r['label'], $r['n'], $r['avg_remaining'] ?? 'zu klein', $r['many_left'] ?? ''], Reports::vacation($cid))],
            default => [null, null],
        };
        if ($head === null) {
            $this->notFound();
        }
        Audit::log('report.exported', 'company', $cid, ['table' => $key]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="auswertung-' . $key . '-' . gmdate('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $head, ';');
        foreach ($rows as $r) {
            fputcsv($out, $r, ';');
        }
        fclose($out);
    }
}
