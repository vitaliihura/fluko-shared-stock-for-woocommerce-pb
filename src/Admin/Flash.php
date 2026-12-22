<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

defined('ABSPATH') || exit;

/**
 * What the plugin page shows once after an admin-post action: messages and
 * the values of a form that could not be saved.
 */
final class Flash
{
    private const MESSAGES = 'fluko_stock_flash_';
    private const FORM = 'fluko_stock_form_';

    /**
     * @param 'success'|'warning'|'error' $type
     */
    public static function add(string $type, string $text): void
    {
        $messages = self::messages();
        $messages[] = ['type' => $type, 'text' => $text];
        set_transient(self::MESSAGES . get_current_user_id(), $messages, 5 * MINUTE_IN_SECONDS);
    }

    public static function render(): void
    {
        $messages = self::messages();

        if ($messages === []) {
            return;
        }

        delete_transient(self::MESSAGES . get_current_user_id());

        foreach ($messages as $message) {
            printf(
                '<div class="fluko-admin__message fluko-admin__message--%s" role="status"><p>%s</p></div>',
                esc_attr($message['type']),
                esc_html($message['text']),
            );
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function keepForm(array $values): void
    {
        set_transient(self::FORM . get_current_user_id(), $values, 5 * MINUTE_IN_SECONDS);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function takeForm(): ?array
    {
        $values = get_transient(self::FORM . get_current_user_id());

        if (! is_array($values)) {
            return null;
        }

        delete_transient(self::FORM . get_current_user_id());

        return $values;
    }

    /**
     * @return list<array{type: string, text: string}>
     */
    private static function messages(): array
    {
        $stored = get_transient(self::MESSAGES . get_current_user_id());
        $messages = [];

        foreach (is_array($stored) ? $stored : [] as $message) {
            if (is_array($message) && isset($message['type'], $message['text'])) {
                $messages[] = ['type' => (string) $message['type'], 'text' => (string) $message['text']];
            }
        }

        return $messages;
    }
}
