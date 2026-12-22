<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

use Fluko\Stock\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Version and dependencies written by the build next to each bundle.
 */
final class AssetFile
{
    /**
     * @return array{dependencies: list<non-empty-string>, version: string}
     */
    public static function read(PluginInfo $info, string $name): array
    {
        $file = $info->dir() . 'assets/dist/' . $name . '.asset.php';
        $asset = is_readable($file) ? require $file : [];

        return [
            'dependencies' => is_array($asset) && isset($asset['dependencies']) ? array_values(array_filter(array_map('strval', (array) $asset['dependencies']))) : [],
            'version' => is_array($asset) && isset($asset['version']) ? (string) $asset['version'] : $info->version,
        ];
    }
}
