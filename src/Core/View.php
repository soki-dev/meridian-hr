<?php
declare(strict_types=1);

namespace Meridian\Core;

final class View
{
    public static function render(string $template, array $data = [], string $layout = 'layout'): void
    {
        $content = self::fetch($template, $data);
        $html = $layout === '' ? $content : self::fetch($layout, $data + ['content' => $content]);
        echo self::withBase($html);
    }

    /** href="/…", src="/…", action="/…" bei Installation im Unterordner anpassen. */
    public static function withBase(string $html): string
    {
        $base = base_path();
        if ($base === '') {
            return $html;
        }
        return (string)preg_replace('#\b(href|src|action|formaction)="/(?!/)#', '$1="' . $base . '/', $html);
    }

    public static function fetch(string $template, array $data = []): string
    {
        $file = dirname(__DIR__, 2) . '/templates/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template fehlt: $template");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string)ob_get_clean();
    }

    public static function error(int $code): void
    {
        http_response_code($code);
        self::render('error', ['code' => $code, 'title' => (string)$code], Auth::user() ? 'layout' : '');
    }

    public static function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
