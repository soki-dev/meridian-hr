<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;

/**
 * Datei-Ablage außerhalb des Webroots (storage/uploads). Nur geprüfte Typen,
 * zufällige Dateinamen, Auslieferung ausschließlich über den Controller mit Rechteprüfung.
 */
final class Files
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const TYPES = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'text/html' => 'html',          // nur für intern erzeugte Dokumente
    ];
    public const CATEGORIES = ['contract', 'certificate', 'payslip', 'warning', 'application', 'generated', 'from_employee', 'other'];

    /** Für Tests: anderes Ablageverzeichnis. */
    public static ?string $dirOverride = null;

    public static function dir(): string
    {
        $dir = self::$dirOverride ?? MERIDIAN_ROOT . '/storage/uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        return $dir;
    }

    /**
     * Hochgeladene Datei ($_FILES-Eintrag) prüfen und speichern.
     * @throws \DomainException
     */
    public static function storeUpload(array $upload, array $meta): int
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            throw new \DomainException('file.upload_failed');
        }
        return self::storePath($upload['tmp_name'], (string)$upload['name'], $meta, true);
    }

    /** Datei aus einem Pfad übernehmen (auch für Tests und erzeugte Dokumente). */
    public static function storePath(string $path, string $originalName, array $meta, bool $isUpload = false): int
    {
        $size = filesize($path) ?: 0;
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new \DomainException('file.too_large');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        // Word-Dateien werden teils als ZIP erkannt
        if ($mime === 'application/zip' && str_ends_with(strtolower($originalName), '.docx')) {
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }
        if (!isset(self::TYPES[$mime]) || ($mime === 'text/html' && $isUpload)) {
            throw new \DomainException('file.type_not_allowed');
        }
        $stored = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        $target = self::dir() . '/' . $stored;
        $ok = $isUpload ? move_uploaded_file($path, $target) : copy($path, $target);
        if (!$ok) {
            throw new \DomainException('file.upload_failed');
        }
        $name = preg_replace('/[^\pL\pN ._()-]+/u', '_', basename($originalName)) ?: 'datei';
        return Db::insert('hr_files', [
            'company_id' => (int)$meta['company_id'],
            'owner_type' => $meta['owner_type'],
            'owner_id' => (int)$meta['owner_id'],
            'category' => in_array($meta['category'] ?? '', self::CATEGORIES, true) ? $meta['category'] : 'other',
            'title' => mb_substr((string)($meta['title'] ?? '') ?: $name, 0, 190),
            'stored_name' => $stored,
            'original_name' => mb_substr($name, 0, 190),
            'mime' => $mime,
            'size' => $size,
            'visible_to_employee' => !empty($meta['visible_to_employee']) ? 1 : 0,
            'uploaded_by' => $meta['uploaded_by'] ?? null,
            'delete_after' => $meta['delete_after'] ?? null,
            'created_at' => now(),
        ]);
    }

    public static function storeContent(string $content, string $originalName, array $meta): int
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mhr');
        file_put_contents($tmp, $content);
        try {
            return self::storePath($tmp, $originalName, $meta);
        } finally {
            @unlink($tmp);
        }
    }

    /** Darf der Benutzer die Datei sehen? */
    public static function canView(array $file, array $user): bool
    {
        if ((int)$file['company_id'] !== (int)$user['company_id']) {
            return false;
        }
        if ($file['owner_type'] === 'employee') {
            $own = (int)$user['employee_id'] === (int)$file['owner_id'];
            if ($own) {
                return (int)$file['visible_to_employee'] === 1 || (int)$file['uploaded_by'] === (int)$user['id'];
            }
            if ($file['category'] === 'payslip' || $file['category'] === 'warning') {
                return Permissions::can($user['role'], 'employees.sensitive') || Permissions::can($user['role'], 'documents.manage');
            }
            return Permissions::can($user['role'], 'documents.manage');
        }
        if ($file['owner_type'] === 'expense') {
            $r = Db::one('SELECT * FROM hr_expense_reports WHERE id = ?', [$file['owner_id']]);
            return $r && Expenses::canView($r, $user);
        }
        if ($file['owner_type'] === 'application') {
            return Recruiting::canSeeApplication($user, (int)$file['owner_id']);
        }
        return false;
    }

    public static function delete(int $id): void
    {
        $f = Db::one('SELECT stored_name FROM hr_files WHERE id = ?', [$id]);
        if ($f) {
            @unlink(self::dir() . '/' . basename($f['stored_name']));
            Db::run('DELETE FROM hr_files WHERE id = ?', [$id]);
        }
    }

    public static function forOwner(string $type, int $id): array
    {
        return Db::all('SELECT * FROM hr_files WHERE owner_type = ? AND owner_id = ? ORDER BY created_at DESC', [$type, $id]);
    }

    public static function humanSize(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
    }
}
