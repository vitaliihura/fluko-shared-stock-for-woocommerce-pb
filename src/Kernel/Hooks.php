<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

defined('ABSPATH') || exit;

/**
 * add_action and add_filter that never let an exception reach WordPress.
 *
 * Both return the registered closure: it is the only handle that can remove
 * the callback again.
 */
final class Hooks
{
    public function __construct(private readonly ErrorGuard $guard) {}

    public function action(string $hook, callable $callback, int $priority = 10, int $args = 1): \Closure
    {
        $guarded = function (mixed ...$params) use ($hook, $callback): void {
            $this->guard->run($hook, static fn() => $callback(...$params));
        };

        add_action($hook, $guarded, $priority, $args);

        return $guarded;
    }

    public function filter(string $hook, callable $callback, int $priority = 10, int $args = 1): \Closure
    {
        // A failed filter hands back the value it received, as if it never ran.
        $guarded = fn(mixed ...$params): mixed => $this->guard->run(
            $hook,
            static fn() => $callback(...$params),
            $params[0] ?? null,
        );

        add_filter($hook, $guarded, $priority, $args);

        return $guarded;
    }
}
