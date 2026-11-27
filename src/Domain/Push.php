<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Crypto;
use Meridian\Core\Db;
use Meridian\Core\Settings;

/**
 * Push-Nachrichten an die Android-App über Firebase Cloud Messaging (HTTP v1).
 *
 * Einrichtung in der Verwaltung → App & Push:
 *  - Dienstkonto-Schlüssel (JSON) aus der Firebase-Konsole – wird verschlüsselt gespeichert, verlässt den Server nie.
 *  - Öffentliche App-Konfiguration (API-Key, App-ID, Projekt-ID, Sender-ID) – die App holt sie sich beim Start,
 *    so funktioniert dieselbe APK mit jedem Meridian-Server.
 *
 * Inhalt: nur Betreff und kurzer Hinweistext wie in den Mails, nie sensible Daten.
 */
final class Push
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** Für Tests: fn(string $method, string $url, array $headers, string $body): array{0:int,1:string} */
    public static $transport = null;
    /** Für Tests: gesendete Nachrichten mitschneiden statt zu senden */
    public static ?array $capture = null;
    private static bool $flushScheduled = false;
    private static array $accessToken = [];

    public static function enabled(int $companyId): bool
    {
        return Settings::get($companyId, 'push.service_account') !== '' && self::clientConfig($companyId) !== null;
    }

    /** Öffentliche Firebase-Konfiguration für die App oder null. */
    public static function clientConfig(int $companyId): ?array
    {
        $c = json_decode(Settings::get($companyId, 'push.client'), true);
        return is_array($c) && ($c['api_key'] ?? '') !== '' && ($c['app_id'] ?? '') !== '' && ($c['project_id'] ?? '') !== '' && ($c['sender_id'] ?? '') !== '' ? $c : null;
    }

    /** Dienstkonto prüfen und verschlüsselt speichern. */
    public static function saveServiceAccount(int $companyId, string $json): void
    {
        $sa = json_decode($json, true);
        if (!is_array($sa) || ($sa['type'] ?? '') !== 'service_account' || empty($sa['client_email']) || empty($sa['private_key']) || empty($sa['project_id'])) {
            throw new \DomainException('push.invalid_service_account');
        }
        if (!openssl_pkey_get_private($sa['private_key'])) {
            throw new \DomainException('push.invalid_service_account');
        }
        $keep = ['type', 'project_id', 'private_key_id', 'private_key', 'client_email', 'token_uri'];
        Settings::set($companyId, 'push.service_account', Crypto::encrypt(json_encode(array_intersect_key($sa, array_flip($keep)))));
        Settings::set($companyId, 'push.access_token', '');
    }

    public static function serviceAccountEmail(int $companyId): ?string
    {
        $sa = self::serviceAccount($companyId);
        return $sa['client_email'] ?? null;
    }

    public static function queueForUser(int $companyId, int $userId, string $title, string $body, string $link): void
    {
        if (!self::enabled($companyId)) {
            return;
        }
        $tokens = Db::all('SELECT id FROM hr_api_tokens WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ? AND push_token IS NOT NULL', [$userId, now()]);
        foreach ($tokens as $t) {
            Db::insert('hr_push_queue', ['company_id' => $companyId, 'token_id' => (int)$t['id'], 'title' => mb_substr($title, 0, 255),
                'body' => mb_substr(self::shorten($body), 0, 255), 'link' => mb_substr($link, 0, 255), 'created_at' => now()]);
        }
        if ($tokens && self::$capture === null && !self::$flushScheduled && PHP_SAPI !== 'cli') {
            self::$flushScheduled = true;
            register_shutdown_function(static function () {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                try {
                    self::flush(20);
                } catch (\Throwable) {
                }
            });
        }
    }

    /** Offene Nachrichten senden (nach der Antwort bzw. per Cron). @return int gesendet */
    public static function flush(int $limit = 100): int
    {
        $sent = 0;
        $rows = Db::all('SELECT q.*, t.push_token FROM hr_push_queue q JOIN hr_api_tokens t ON t.id = q.token_id
                          WHERE q.sent_at IS NULL AND q.attempts < 5 AND t.revoked_at IS NULL AND t.push_token IS NOT NULL ORDER BY q.id LIMIT ' . max(1, $limit));
        foreach ($rows as $r) {
            try {
                self::send((int)$r['company_id'], (string)$r['push_token'], $r['title'], (string)$r['body'], (string)$r['link']);
                Db::update('hr_push_queue', ['sent_at' => now(), 'attempts' => (int)$r['attempts'] + 1, 'last_error' => null], ['id' => $r['id']]);
                $sent++;
            } catch (\RuntimeException $e) {
                $gone = $e->getCode() === 404;
                if ($gone) {
                    // App deinstalliert oder Token abgelaufen: nicht mehr versuchen
                    Db::update('hr_api_tokens', ['push_token' => null], ['id' => $r['token_id']]);
                }
                Db::update('hr_push_queue', ['attempts' => $gone ? 5 : (int)$r['attempts'] + 1, 'last_error' => mb_substr($e->getMessage(), 0, 255)], ['id' => $r['id']]);
            }
        }
        Db::run('DELETE FROM hr_push_queue WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400 * 14)]);
        return $sent;
    }

    /** Eine Nachricht an ein Gerät senden. Wirft RuntimeException (Code 404 = Gerät unbekannt). */
    public static function send(int $companyId, string $deviceToken, string $title, string $body, string $link): void
    {
        $message = ['message' => [
            'token' => $deviceToken,
            'notification' => ['title' => $title, 'body' => $body],
            'data' => ['link' => $link],
            'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'meridian']],
        ]];
        if (self::$capture !== null) {
            self::$capture[] = $message['message'];
            return;
        }
        $sa = self::serviceAccount($companyId) ?? throw new \RuntimeException('Push ist nicht eingerichtet.');
        [$status, $resp] = self::http('POST', 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($sa['project_id']) . '/messages:send',
            ['Authorization: Bearer ' . self::accessToken($companyId, $sa), 'Content-Type: application/json'], json_encode($message));
        if ($status === 200) {
            return;
        }
        $err = json_decode($resp, true);
        $code = (string)($err['error']['details'][0]['errorCode'] ?? $err['error']['status'] ?? '');
        $msg = 'FCM ' . $status . ': ' . ($err['error']['message'] ?? mb_substr($resp, 0, 120));
        throw new \RuntimeException($msg, in_array($code, ['UNREGISTERED', 'NOT_FOUND'], true) || $status === 404 ? 404 : $status);
    }

    /** Testnachricht an alle Geräte eines Benutzers. @return int Anzahl Geräte */
    public static function test(array $user): int
    {
        $n = 0;
        foreach (Db::all('SELECT push_token FROM hr_api_tokens WHERE user_id = ? AND revoked_at IS NULL AND push_token IS NOT NULL', [$user['id']]) as $t) {
            self::send((int)$user['company_id'], $t['push_token'], 'Meridian HR', t('push.test_body'), '/');
            $n++;
        }
        return $n;
    }

    private static function serviceAccount(int $companyId): ?array
    {
        $enc = Settings::get($companyId, 'push.service_account');
        if ($enc === '') {
            return null;
        }
        $sa = json_decode((string)Crypto::decrypt($enc), true);
        return is_array($sa) ? $sa : null;
    }

    /** OAuth-Zugriffstoken per signiertem JWT (RS256), ca. 1 Stunde zwischengespeichert. */
    private static function accessToken(int $companyId, array $sa): string
    {
        $cached = self::$accessToken[$companyId] ?? json_decode((string)Crypto::decrypt(Settings::get($companyId, 'push.access_token') ?: ''), true);
        if (is_array($cached) && ($cached['exp'] ?? 0) > time() + 60) {
            return $cached['token'];
        }
        $tokenUri = $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $now = time();
        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.'
            . $b64(json_encode(['iss' => $sa['client_email'], 'scope' => self::SCOPE, 'aud' => $tokenUri, 'iat' => $now, 'exp' => $now + 3600]));
        if (!openssl_sign($unsigned, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Dienstkonto-Schlüssel ungültig.');
        }
        [$status, $resp] = self::http('POST', $tokenUri, ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned . '.' . $b64($sig)]));
        $data = json_decode($resp, true);
        if ($status !== 200 || empty($data['access_token'])) {
            throw new \RuntimeException('Google-Anmeldung fehlgeschlagen (' . $status . '): ' . ($data['error_description'] ?? $data['error'] ?? 'unbekannt'));
        }
        $cached = ['token' => $data['access_token'], 'exp' => $now + (int)($data['expires_in'] ?? 3600)];
        self::$accessToken[$companyId] = $cached;
        Settings::set($companyId, 'push.access_token', Crypto::encrypt(json_encode($cached)));
        return $cached['token'];
    }

    /** @return array{0:int,1:string} */
    private static function http(string $method, string $url, array $headers, string $body): array
    {
        if (self::$transport) {
            return (self::$transport)($method, $url, $headers, $body);
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8]);
            $resp = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($resp === false) {
                throw new \RuntimeException('Verbindung zu Google fehlgeschlagen: ' . $err);
            }
            return [$status, (string)$resp];
        }
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 15, 'ignore_errors' => true]]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) {
            throw new \RuntimeException('Verbindung zu Google fehlgeschlagen.');
        }
        $status = preg_match('#HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $m) ? (int)$m[1] : 0;
        return [$status, $resp];
    }

    /** Mail-Text ohne Anrede („Hallo Toni,“) – für App und Push. */
    public static function withoutGreeting(string $text): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $text))), fn($l) => $l !== ''));
        if (count($lines) > 1 && str_ends_with($lines[0], ',')) {
            array_shift($lines);
        }
        return implode("\n", $lines);
    }

    private static function shorten(string $text): string
    {
        $line = explode("\n", self::withoutGreeting($text))[0];
        return mb_strlen($line) > 160 ? mb_substr($line, 0, 157) . '…' : $line;
    }
}
