<?php
declare(strict_types=1);

namespace Meridian\Core;

/** Revisionssicheres Änderungsprotokoll (nur anhängen, nie ändern). */
final class Audit
{
    public static function log(string $action, string $entity, ?int $entityId = null, array $details = [], ?array $user = null): void
    {
        $user ??= Auth::user();
        Db::insert('hr_audit_log', [
            'company_id' => (int)($user['company_id'] ?? 0),
            'user_id' => $user['id'] ?? null,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(),
        ]);
    }

    /** Zugriff auf geschützte Bereiche einer Personalakte protokollieren. */
    public static function access(int $employeeId, string $area): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }
        Db::insert('hr_access_log', [
            'company_id' => (int)$user['company_id'],
            'user_id' => (int)$user['id'],
            'employee_id' => $employeeId,
            'area' => mb_substr($area, 0, 255),
            'created_at' => now(),
        ]);
    }
}
