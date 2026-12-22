<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * Lets only known safe context keys into the log. Anything else becomes
 * [redacted], so a new field never leaks a key or a customer address just
 * because nobody remembered to block it.
 */
final class Redactor
{
    public const BASE_KEYS = [
        'amount', 'attempt', 'count', 'currency', 'deleted', 'duration_ms',
        'error_code', 'event', 'exception', 'from_version', 'hook', 'http_status',
        'method', 'module', 'order_id', 'payment_id', 'provider', 'provider_status',
        'reason', 'request', 'signature_valid', 'status', 'step', 'to_version',
        'transaction_id', 'url', 'user_id', 'version',
    ];

    private const MAX_STRING = 1000;
    private const MAX_TRACE = 4000;

    /** @var array<string, true> */
    private array $allowed;

    /**
     * @param list<string> $extraKeys Keys a plugin adds for its own events.
     */
    public function __construct(array $extraKeys = [])
    {
        $this->allowed = array_fill_keys(array_merge(self::BASE_KEYS, $extraKeys), true);
    }

    /**
     * @param array<array-key, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function redact(array $context, bool $withTrace = false): array
    {
        $clean = [];

        foreach ($context as $key => $value) {
            $key = (string) $key;

            if (! isset($this->allowed[$key])) {
                $clean[$key] = '[redacted]';
                continue;
            }

            $clean[$key] = match (true) {
                $value instanceof \Throwable => $this->exception($value, $withTrace),
                $key === 'url' && is_string($value) => $this->url($value),
                default => $this->value($value),
            };
        }

        return $clean;
    }

    public static function line(string $text, int $limit = self::MAX_STRING): string
    {
        // A newline from outside input could forge a record of its own.
        $text = str_replace(["\r\n", "\r", "\n"], '\n', $text);

        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit) . '...' : $text;
    }

    private function value(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::line($value);
        }

        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            return $value;
        }

        if (is_array($value) && array_is_list($value)) {
            return array_map(fn(mixed $item): mixed => $this->value($item), $value);
        }

        if (is_array($value)) {
            return $this->redact($value);
        }

        // Objects carry whole orders or users; only their type is safe to keep.
        return '[' . get_debug_type($value) . ']';
    }

    private function url(string $url): string
    {
        // Query strings carry keys and signatures.
        $base = strtok($url, '?#');

        return self::line($base === false ? '' : $base);
    }

    /**
     * @return array<string, string>
     */
    private function exception(\Throwable $error, bool $withTrace): array
    {
        $data = [
            'class' => $error::class,
            'message' => self::line($error->getMessage()),
            'at' => basename($error->getFile()) . ':' . $error->getLine(),
        ];

        if ($withTrace) {
            $data['trace'] = self::line($error->getTraceAsString(), self::MAX_TRACE);
        }

        return $data;
    }
}
