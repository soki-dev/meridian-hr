<?php
declare(strict_types=1);

namespace Meridian\Core;

/**
 * E-Mail-Versand über SMTP (z. B. smtp.strato.de, Port 465 SSL oder 587 STARTTLS) ohne Bibliotheken.
 * Mails landen zuerst in hr_mail_queue und werden am Ende der Anfrage bzw. per Cron verschickt.
 */
final class Mailer
{
    private static array $cfg = [];
    private static bool $flushScheduled = false;
    /** Für Tests: statt zu senden hier sammeln. */
    public static ?array $capture = null;

    public static function configure(array $mail): void
    {
        self::$cfg = $mail + ['enabled' => false, 'host' => '', 'port' => 465, 'encryption' => 'ssl', 'user' => '', 'pass' => '',
            'from_email' => '', 'from_name' => 'Meridian HR'];
    }

    public static function enabled(): bool
    {
        return !empty(self::$cfg['enabled']) && self::$cfg['host'] !== '' && self::$cfg['from_email'] !== '';
    }

    public static function queue(int $companyId, string $to, ?string $name, string $subject, string $text, ?string $html = null): ?int
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || (!self::enabled() && self::$capture === null)) {
            return null;
        }
        if (self::$capture !== null) {
            self::$capture[] = ['to' => $to, 'subject' => $subject, 'text' => $text, 'html' => $html];
            return 0;
        }
        $id = Db::insert('hr_mail_queue', ['company_id' => $companyId, 'to_email' => $to, 'to_name' => $name, 'subject' => mb_substr($subject, 0, 255),
            'body_text' => $text, 'body_html' => $html, 'attempts' => 0, 'created_at' => now()]);
        if (!self::$flushScheduled && PHP_SAPI !== 'cli') {
            self::$flushScheduled = true;
            register_shutdown_function(static function () {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request(); // Antwort ist schon beim Browser, Versand blockiert nicht
                }
                try {
                    self::flush(10);
                } catch (\Throwable) {
                }
            });
        }
        return $id;
    }

    /** Offene Mails versenden (max. $limit). Gibt Anzahl gesendeter Mails zurück. */
    public static function flush(int $limit = 50): int
    {
        $rows = Db::all('SELECT * FROM hr_mail_queue WHERE sent_at IS NULL AND attempts < 5 ORDER BY id LIMIT ' . max(1, $limit));
        $sent = 0;
        foreach ($rows as $m) {
            try {
                self::send($m['to_email'], $m['to_name'], $m['subject'], $m['body_text'], $m['body_html']);
                Db::update('hr_mail_queue', ['sent_at' => now(), 'attempts' => $m['attempts'] + 1, 'last_error' => null], ['id' => $m['id']]);
                $sent++;
            } catch (\Throwable $e) {
                Db::update('hr_mail_queue', ['attempts' => $m['attempts'] + 1, 'last_error' => mb_substr($e->getMessage(), 0, 255)], ['id' => $m['id']]);
            }
        }
        return $sent;
    }

    public static function send(string $to, ?string $toName, string $subject, string $text, ?string $html = null): void
    {
        if (self::$capture !== null) {
            self::$capture[] = compact('to', 'subject', 'text', 'html');
            return;
        }
        $c = self::$cfg;
        $boundary = 'mhr' . bin2hex(random_bytes(8));
        $from = self::address($c['from_email'], $c['from_name']);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $from,
            'To: ' . self::address($to, $toName),
            'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'Q'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (substr(strrchr($c['from_email'], '@'), 1) ?: 'meridian-hr') . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        if ($html) {
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
                . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
                . "--$boundary--\r\n";
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($text));
        }
        self::smtp($to, implode("\r\n", $headers) . "\r\n\r\n" . $body);
    }

    /** Verbindung testen (Installer/Verwaltung). Wirft bei Fehlern eine Exception mit verständlicher Meldung. */
    public static function test(array $cfg, string $to): void
    {
        $old = self::$cfg;
        self::configure($cfg + ['enabled' => true]);
        try {
            self::send($to, null, 'Meridian HR – Testmail', "Hallo!\r\n\r\nWenn du diese Nachricht liest, funktioniert der E-Mail-Versand von Meridian HR.\r\n");
        } finally {
            self::$cfg = $old;
        }
    }

    private static function smtp(string $to, string $data): void
    {
        $c = self::$cfg;
        $enc = $c['encryption'];
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . (int)$c['port'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("SMTP-Verbindung zu {$c['host']}:{$c['port']} fehlgeschlagen: $errstr");
        }
        stream_set_timeout($fp, 15);
        $read = function () use ($fp): string {
            $out = '';
            while (($line = fgets($fp, 1024)) !== false) {
                $out .= $line;
                if (strlen($line) < 4 || $line[3] === ' ') {
                    break;
                }
            }
            return $out;
        };
        $cmd = function (string $line, array $ok) use ($fp, $read): string {
            if ($line !== '') {
                fwrite($fp, $line . "\r\n");
            }
            $resp = $read();
            if (!in_array((int)substr($resp, 0, 3), $ok, true)) {
                $shown = str_starts_with($line, 'AUTH') || strlen($line) > 60 ? substr($line, 0, 10) . '…' : $line;
                throw new \RuntimeException('SMTP-Fehler bei „' . $shown . '“: ' . trim($resp));
            }
            return $resp;
        };
        $host = parse_url((string)($GLOBALS['config']['base_url'] ?? ''), PHP_URL_HOST) ?: 'localhost';
        $cmd('', [220]);
        $cmd('EHLO ' . $host, [250]);
        if ($enc === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('STARTTLS fehlgeschlagen.');
            }
            $cmd('EHLO ' . $host, [250]);
        }
        if ($c['user'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($c['user']), [334]);
            try {
                $cmd(base64_encode($c['pass']), [235]);
            } catch (\RuntimeException) {
                throw new \RuntimeException('SMTP-Anmeldung abgelehnt – Benutzername oder Passwort prüfen.');
            }
        }
        $cmd('MAIL FROM:<' . $c['from_email'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        fwrite($fp, preg_replace('/^\./m', '..', $data) . "\r\n.\r\n");
        $cmd('', [250]);
        fwrite($fp, "QUIT\r\n");
        fclose($fp);
    }

    private static function address(string $email, ?string $name): string
    {
        return $name ? mb_encode_mimeheader($name, 'UTF-8', 'Q') . ' <' . $email . '>' : $email;
    }
}
