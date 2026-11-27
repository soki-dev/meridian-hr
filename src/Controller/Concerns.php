<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Auth;
use Meridian\Core\Db;
use Meridian\Core\View;

/** Gemeinsame Helfer der Controller. */
trait Concerns
{
    protected function user(): array
    {
        return Auth::user();
    }

    /** Personalakte des angemeldeten Benutzers oder null (z. B. reiner Admin-Zugang). */
    protected function employee(): ?array
    {
        $u = $this->user();
        return $u['employee_id'] ? Db::one('SELECT * FROM hr_employees WHERE id = ?', [$u['employee_id']]) : null;
    }

    protected function requireEmployee(): array
    {
        $emp = $this->employee();
        if (!$emp) {
            flash(t('error.no_employee'), 'warn');
            redirect('/');
        }
        return $emp;
    }

    protected function back(string $fallback = '/'): never
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $path = parse_url($ref, PHP_URL_PATH);
        $host = parse_url($ref, PHP_URL_HOST);
        if ($path && (!$host || $host === ($_SERVER['HTTP_HOST'] ?? '') || str_starts_with((string)($_SERVER['HTTP_HOST'] ?? ''), $host))) {
            $q = parse_url($ref, PHP_URL_QUERY);
            $base = base_path();
            if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
                $path = substr($path, strlen($base)) ?: '/'; // redirect() ergänzt den Unterordner
            }
            redirect($path . ($q ? '?' . $q : ''));
        }
        redirect($fallback);
    }

    protected function notFound(): never
    {
        View::error(404);
        exit;
    }

    protected function domainError(\DomainException $e): void
    {
        flash(t($e->getMessage()), 'error');
    }
}
