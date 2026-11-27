<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\DocumentTemplates;
use Meridian\Domain\Files;
use Meridian\Domain\Team;

/** Digitale Personalakte (Dateien), Postfach der Mitarbeitenden und Dokumentvorlagen. */
final class DocumentController
{
    use Concerns;

    /** Mein Postfach: für mich freigegebene Dokumente + eigene Uploads. */
    public function inbox(): void
    {
        $emp = $this->requireEmployee();
        $u = $this->user();
        View::render('documents/inbox', ['title' => t('nav.documents'),
            'files' => Db::all("SELECT * FROM hr_files WHERE owner_type = 'employee' AND owner_id = ? AND (visible_to_employee = 1 OR uploaded_by = ?) ORDER BY created_at DESC",
                [$emp['id'], $u['id']])]);
    }

    /** Upload in die Personalakte (HR) oder eigene Nachweise (Mitarbeitende). */
    public function upload(int $id): void
    {
        $u = $this->user();
        $own = (int)$u['employee_id'] === $id;
        $hr = can('documents.manage');
        if ((!$own && !$hr) || !Team::canSee($u, $id)) {
            $this->notFound();
        }
        $category = $hr ? input('category', 'other') : 'from_employee';
        if ($category === 'payslip' && !can('employees.sensitive') && !$hr) {
            $category = 'other';
        }
        try {
            $fid = Files::storeUpload($_FILES['file'] ?? [], [
                'company_id' => $u['company_id'], 'owner_type' => 'employee', 'owner_id' => $id, 'category' => $category,
                'title' => input('title'), 'visible_to_employee' => $own || input('visible') === '1', 'uploaded_by' => $u['id'],
                'delete_after' => $hr ? input_date('delete_after') : null,
            ]);
            Audit::log('file.uploaded', 'employee', $id, ['file' => $fid, 'category' => $category]);
            flash(t('file.uploaded'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back($own && !$hr ? '/documents' : '/employees/' . $id . '#documents');
    }

    public function download(int $id): void
    {
        $u = $this->user();
        $f = Db::one('SELECT * FROM hr_files WHERE id = ?', [$id]);
        if (!$f || !Files::canView($f, $u)) {
            $this->notFound();
        }
        $path = Files::dir() . '/' . basename($f['stored_name']);
        if (!is_file($path)) {
            $this->notFound();
        }
        if ($f['owner_type'] === 'employee' && (int)$f['owner_id'] === (int)$u['employee_id'] && !$f['read_at']) {
            Db::update('hr_files', ['read_at' => now()], ['id' => $id]); // Lesebestätigung Postfach
        }
        if ($f['owner_type'] !== 'employee' || (int)$f['owner_id'] !== (int)$u['employee_id']) {
            if ($f['owner_type'] === 'employee') {
                \Meridian\Core\Audit::access((int)$f['owner_id'], 'file:' . $f['category']);
            }
        }
        $inline = in_array($f['mime'], ['application/pdf', 'image/png', 'image/jpeg', 'text/html'], true) && input('dl') !== '1';
        header('Content-Type: ' . $f['mime'] . ($f['mime'] === 'text/html' ? '; charset=utf-8' : ''));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($f['original_name']) . '"');
        header('X-Content-Type-Options: nosniff');
        if ($f['mime'] === 'text/html') {
            // Erzeugte Dokumente: keine Skripte, nur eigenes Inline-CSS
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:");
        }
        readfile($path);
    }

    public function delete(int $id): void
    {
        $u = $this->user();
        $f = Db::one('SELECT * FROM hr_files WHERE id = ? AND company_id = ?', [$id, $u['company_id']]);
        $ownUpload = $f && (int)$f['uploaded_by'] === (int)$u['id'];
        if (!$f || (!can('documents.manage') && !$ownUpload)) {
            $this->notFound();
        }
        Files::delete($id);
        Audit::log('file.deleted', $f['owner_type'], (int)$f['owner_id'], ['title' => $f['title']]);
        flash(t('file.deleted'));
        $this->back('/documents');
    }

    public function templates(): void
    {
        require_cap('documents.manage');
        $u = $this->user();
        $edit = (int)input('edit');
        View::render('documents/templates', ['title' => t('documents.templates'),
            'templates' => Db::all('SELECT * FROM hr_document_templates WHERE company_id = ? ORDER BY category, name', [$u['company_id']]),
            'edit' => $edit ? Db::one('SELECT * FROM hr_document_templates WHERE id = ? AND company_id = ?', [$edit, $u['company_id']]) : null,
            'placeholders' => DocumentTemplates::PLACEHOLDERS]);
    }

    public function saveTemplate(): void
    {
        require_cap('documents.manage');
        $u = $this->user();
        if (input('name') === '' || input('body') === '') {
            flash(t('admin.invalid'), 'error');
            redirect('/documents/templates');
        }
        $data = ['name' => mb_substr(input('name'), 0, 190), 'category' => in_array(input('category'), ['letter', 'contract', 'certificate', 'reference', 'other'], true) ? input('category') : 'letter',
            'body' => mb_substr(input('body'), 0, 30000), 'updated_by' => $u['id'], 'updated_at' => now()];
        $id = (int)input('id');
        if ($id) {
            Db::update('hr_document_templates', $data, ['id' => $id, 'company_id' => $u['company_id']]);
        } else {
            $id = Db::insert('hr_document_templates', $data + ['company_id' => $u['company_id']]);
        }
        Audit::log('template.saved', 'document_template', $id);
        flash(t('admin.saved'));
        redirect('/documents/templates?edit=' . $id);
    }

    /** Dokument aus Vorlage für eine Person erzeugen: Vorschau, Drucken oder in der Akte ablegen. */
    public function generate(int $id): void
    {
        require_cap('documents.manage');
        $u = $this->user();
        if (!Team::canSee($u, $id)) {
            $this->notFound();
        }
        $tplId = (int)input('template');
        $tpl = Db::one('SELECT * FROM hr_document_templates WHERE id = ? AND company_id = ?', [$tplId, $u['company_id']]);
        if (!$tpl) {
            $this->notFound();
        }
        $body = input('body') !== '' && $_SERVER['REQUEST_METHOD'] === 'POST' ? input('body') : $tpl['body'];
        $html = DocumentTemplates::render($body, DocumentTemplates::values($id, $u));
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('save') === '1') {
            if (str_contains($html, '<mark>')) {
                flash(t('documents.missing_values'), 'error');
            } else {
                $emp = Db::one('SELECT first_name, last_name FROM hr_employees WHERE id = ?', [$id]);
                $name = $tpl['name'] . ' – ' . $emp['first_name'] . ' ' . $emp['last_name'];
                $fid = Files::storeContent(DocumentTemplates::standalone($name, $html), preg_replace('/\s+/', '-', $name) . '.html', [
                    'company_id' => $u['company_id'], 'owner_type' => 'employee', 'owner_id' => $id, 'category' => 'generated',
                    'title' => $name, 'visible_to_employee' => input('visible') === '1', 'uploaded_by' => $u['id']]);
                Audit::log('document.generated', 'employee', $id, ['template' => $tplId, 'file' => $fid]);
                flash(t('documents.saved'));
                redirect('/employees/' . $id . '#documents');
            }
        }
        View::render('documents/generate', ['title' => $tpl['name'], 'tpl' => $tpl, 'body' => $body, 'html' => $html, 'employeeId' => $id]);
    }
}
