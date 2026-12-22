<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

use Fluko\Stock\Extension\PublicHooks;

defined('ABSPATH') || exit;

/**
 * Location and names of the plugin log files in uploads.
 *
 * The keyed hash in each name is the real protection: nginx ignores
 * .htaccess, and a file nobody can guess cannot be downloaded.
 */
final class LogDirectory
{
    public function __construct(private readonly string $slug) {}

    public function path(): string
    {
        $uploads = wp_upload_dir(null, false);

        $path = PublicHooks::string(
            PublicHooks::LOG_DIRECTORY,
            $uploads['basedir'] . '/fluko-logs',
            static fn(string $path): bool => trim($path) !== '',
        );

        return untrailingslashit($path);
    }

    /**
     * Creates the directory with its guard files. Returns null when the
     * directory cannot be created.
     */
    public function ensure(): ?string
    {
        $path = $this->path();

        if (! is_dir($path) && ! wp_mkdir_p($path)) {
            return null;
        }

        $guards = [
            'index.php' => "<?php\n// Silence is golden.\n",
            '.htaccess' => "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n",
        ];

        foreach ($guards as $name => $content) {
            if (! file_exists($path . '/' . $name)) {
                file_put_contents($path . '/' . $name, $content, LOCK_EX);
            }
        }

        return $path;
    }

    public function file(string $date, int $part = 1): string
    {
        $suffix = $part > 1 ? '.' . $part : '';

        return sprintf('%s/%s%s-%s-%s.log', $this->path(), $this->slug, $suffix, $date, $this->hash($date));
    }

    /**
     * Log files of this plugin, grouped by day, newest day first.
     *
     * @return array<string, list<string>> Date => files in write order.
     */
    public function files(): array
    {
        $found = glob($this->path() . '/*.log');
        $pattern = '/^' . preg_quote($this->slug, '/') . '(?:\.(\d+))?-(\d{4}-\d{2}-\d{2})-[a-f0-9]{16}\.log$/';
        $days = [];

        foreach ($found === false ? [] : $found as $file) {
            // Other plugins share the directory; a matching prefix is not enough.
            if (preg_match($pattern, basename($file), $match) === 1) {
                $days[$match[2]][(int) ($match[1] ?: 1)] = $file;
            }
        }

        krsort($days);

        return array_map(static function (array $parts): array {
            ksort($parts);

            return array_values($parts);
        }, $days);
    }

    private function hash(string $date): string
    {
        return substr(hash_hmac('sha256', $this->slug . '|' . $date, wp_salt('auth')), 0, 16);
    }
}
