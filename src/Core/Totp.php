<?php
declare(strict_types=1);

namespace Meridian\Core;

/** Zeitbasierte Einmal-Codes (RFC 6238) für Authenticator-Apps – ohne Bibliotheken. */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function code(string $secret, ?int $timestamp = null): string
    {
        $counter = intdiv($timestamp ?? time(), 30);
        $hash = hash_hmac('sha1', pack('N2', 0, $counter), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
        return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Prüft mit ±1 Zeitfenster (Uhrabweichung). Gibt den Zeitschritt zurück (für Wiederholungsschutz) oder null. */
    public static function verify(string $secret, string $code, ?int $timestamp = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return null;
        }
        $now = $timestamp ?? time();
        foreach ([0, -1, 1] as $w) {
            $t = $now + $w * 30;
            if (hash_equals(self::code($secret, $t), $code)) {
                return intdiv($t, 30);
            }
        }
        return null;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    /** 10 Wiederherstellungscodes (Klartext für die einmalige Anzeige, Hashes zum Speichern). */
    public static function recoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 10; $i++) {
            $plain[] = strtolower(substr(self::base32Encode(random_bytes(5)), 0, 4) . '-' . substr(self::base32Encode(random_bytes(5)), 0, 4));
        }
        return [$plain, array_map(fn($c) => password_hash($c, PASSWORD_DEFAULT), $plain)];
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32));
        $bits = '';
        foreach (str_split($b32) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
