<?php
declare(strict_types=1);

namespace Meridian\Core;

/** Einfache Begrenzung für öffentliche Formulare (z. B. Bewerbungen). */
final class RateLimit
{
    public static function hit(string $bucket, int $max, int $windowSeconds, ?string $key = null): bool
    {
        $key ??= $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $hash = hash('sha256', $bucket . '|' . $key . '|meridian');
        $since = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        $count = (int)Db::value('SELECT COUNT(*) FROM hr_rate_limits WHERE bucket = ? AND key_hash = ? AND created_at > ?', [$bucket, $hash, $since]);
        if ($count >= $max) {
            return false;
        }
        Db::insert('hr_rate_limits', ['bucket' => $bucket, 'key_hash' => $hash, 'created_at' => now()]);
        return true;
    }
}
