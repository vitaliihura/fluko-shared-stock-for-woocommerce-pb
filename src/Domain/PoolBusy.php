<?php

declare(strict_types=1);

namespace Fluko\Stock\Domain;

defined('ABSPATH') || exit;

/**
 * The pool could not be locked in time. Nothing was written.
 */
final class PoolBusy extends \RuntimeException {}
