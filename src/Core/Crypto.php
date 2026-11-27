<?php
declare(strict_types=1);

namespace Meridian\Core;

/** Feldverschlüsselung für besonders schützenswerte Personaldaten (libsodium secretbox). */
final class Crypto
{
    private static ?string $key = null;

    public static function setKey(string $base64Key): void
    {
        $key = base64_decode($base64Key, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('Ungültiger Verschlüsselungsschlüssel (32 Byte, Base64 erwartet).');
        }
        self::$key = $key;
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretbox_keygen());
    }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(string $cipher): ?string
    {
        if (!str_starts_with($cipher, 'v1:')) {
            return null;
        }
        $raw = base64_decode(substr($cipher, 3), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key());
        return $plain === false ? null : $plain;
    }

    private static function key(): string
    {
        if (self::$key === null) {
            throw new \RuntimeException('Kein Verschlüsselungsschlüssel gesetzt.');
        }
        return self::$key;
    }
}
