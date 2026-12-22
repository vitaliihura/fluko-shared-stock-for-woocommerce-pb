<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

defined('ABSPATH') || exit;

/**
 * Marks a module that keeps working in safe mode: settings, diagnostics and
 * health reporting. Everything else stays off until the owner resets it.
 */
interface RunsInSafeMode extends Module {}
