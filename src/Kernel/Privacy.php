<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

use Fluko\Stock\Extension\PublicHooks;
use Fluko\Stock\Kernel\Log\LogCleanup;

defined('ABSPATH') || exit;

/**
 * Suggested text for the site privacy policy about the plugin log. The
 * retention and the roles that can read the log come from the site itself,
 * so the text stays true when the store changes them; WordPress tells the
 * owner when the suggested text changes.
 */
final class Privacy implements RunsInSafeMode
{
    /**
     * @param (\Closure(): list<string>)|null $more Paragraphs about data the plugin keeps besides the log.
     */
    public function __construct(
        private readonly PluginInfo $info,
        private readonly ?\Closure $more = null,
    ) {}

    public function register(): void
    {
        add_action('admin_init', [$this, 'addPolicyText']);
    }

    public function addPolicyText(): void
    {
        wp_add_privacy_policy_content($this->info->name, wp_kses_post($this->text()));
    }

    /**
     * The suggested text as HTML paragraphs.
     */
    public function text(): string
    {
        $days = $this->logDays();
        $paragraphs = [
            sprintf(
                /* translators: %d: number of days. */
                _n(
                    'The plugin keeps a technical log of errors and warnings so the store staff can fix problems. The log holds order and payment IDs, statuses and error codes. It does not hold names, email addresses, phone numbers, postal addresses, card numbers or API keys. Log entries are deleted after %d day.',
                    'The plugin keeps a technical log of errors and warnings so the store staff can fix problems. The log holds order and payment IDs, statuses and error codes. It does not hold names, email addresses, phone numbers, postal addresses, card numbers or API keys. Log entries are deleted after %d days.',
                    $days,
                    'fluko-shared-stock-for-woocommerce',
                ),
                $days,
            ),
            ...($this->more !== null ? ($this->more)() : []),
        ];
        $readers = $this->readers();

        if ($readers !== []) {
            $paragraphs[] = sprintf(
                /* translators: %s: list of user roles. */
                __('Only users with these roles can read the logs: %s.', 'fluko-shared-stock-for-woocommerce'),
                implode(', ', $readers),
            );
        }

        return implode('', array_map(static fn(string $paragraph): string => '<p>' . esc_html($paragraph) . '</p>', $paragraphs));
    }

    private function logDays(): int
    {
        // A WooCommerce plugin writes to the WooCommerce log, which has its own retention setting.
        if ($this->info->woo && class_exists(\Automattic\WooCommerce\Utilities\LoggingUtil::class)) {
            return \Automattic\WooCommerce\Utilities\LoggingUtil::get_retention_period();
        }

        return max(1, PublicHooks::int(PublicHooks::LOG_RETENTION_DAYS, LogCleanup::RETENTION_DAYS));
    }

    /**
     * @return list<string> Names of the roles that have the capability of the plugin screens.
     */
    private function readers(): array
    {
        $names = [];

        // The capability may be a meta one: a role reads it when it has
        // every capability WordPress maps it to.
        $needed = map_meta_cap($this->info->capability, 0);

        foreach (wp_roles()->roles as $role) {
            $has = array_filter($needed, static fn(string $cap): bool => ! empty($role['capabilities'][$cap]));

            if ($needed !== [] && count($has) === count($needed)) {
                $names[] = translate_user_role($role['name']);
            }
        }

        return $names;
    }
}
