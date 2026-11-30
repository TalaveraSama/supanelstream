<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Known installable modules. The generic Modules registry stays open for
 * custom keys; this catalog powers one-click install and descriptions.
 */
final class ModuleCatalog
{
    public const VERSION = '1.0.0';

    /**
     * @return array<string, array{name: string, version: string, description: string}>
     */
    public static function all(): array
    {
        return [
            'astra' => [
                'name' => 'Astra (Cesbo)',
                'version' => self::VERSION,
                'description' => 'Administer Cesbo Astra streamers over their HTTP API: status, channels, restart/toggle.',
            ],
            'flussonic' => [
                'name' => 'Flussonic',
                'version' => self::VERSION,
                'description' => 'Full Flussonic admin: server status, stream list, restart, config reload and sessions.',
            ],
            'xui-migration' => [
                'name' => 'XUI One migration',
                'version' => self::VERSION,
                'description' => 'Import lines, streams, categories and bouquets from an XUI.one MySQL database.',
            ],
            'drm' => [
                'name' => 'DRM (Widevine + AES-128)',
                'version' => self::VERSION,
                'description' => 'CENC/Widevine key management and MP4 packaging for VOD, plus AES-128 HLS key delivery for live.',
            ],
        ];
    }
}
