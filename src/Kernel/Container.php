<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

defined('ABSPATH') || exit;

/**
 * Explicit factories, created on first use and cached for the request.
 * No reflection and no compiled files, so nothing is written to disk.
 */
final class Container
{
    /** @var array<string, \Closure(self): object> */
    private array $factories = [];

    /** @var array<string, object> */
    private array $instances = [];

    /**
     * @template T of object
     *
     * @param class-string<T>        $id
     * @param \Closure(self): T $factory
     */
    public function set(string $id, \Closure $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function get(string $id): object
    {
        if (! isset($this->instances[$id])) {
            if (! isset($this->factories[$id])) {
                throw new \LogicException(esc_html(sprintf('No factory registered for %s.', $id)));
            }

            $this->instances[$id] = ($this->factories[$id])($this);
        }

        $instance = $this->instances[$id];

        if (! $instance instanceof $id) {
            throw new \LogicException(esc_html(sprintf('Factory for %s returned another type.', $id)));
        }

        return $instance;
    }
}
