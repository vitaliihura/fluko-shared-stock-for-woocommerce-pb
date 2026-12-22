<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * Ties together every record written during one request, cron run or
 * WP-CLI command. The container keeps one instance per request.
 */
final class RequestId
{
    private ?string $id = null;

    public function full(): string
    {
        return $this->id ??= wp_generate_uuid4();
    }

    public function short(): string
    {
        return substr(str_replace('-', '', $this->full()), 0, 8);
    }
}
