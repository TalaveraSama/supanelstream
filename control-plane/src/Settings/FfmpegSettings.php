<?php

declare(strict_types=1);

namespace App\Settings;

use App\Entity\Setting;
use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;

/**
 * FFmpeg global settings per tenant.
 */
final class FfmpegSettings
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function get(Tenant $tenant): array
    {
        $binary = $this->getValue($tenant, 'ffmpeg_binary', '/usr/bin/ffmpeg');
        $probe = $this->getValue($tenant, 'ffprobe_binary', '/usr/bin/ffprobe');
        $hwaccel = $this->getValue($tenant, 'ffmpeg_hwaccel', 'none');
        $threads = $this->getValue($tenant, 'ffmpeg_threads', '0');
        $tmpDir = $this->getValue($tenant, 'ffmpeg_tmp_dir', '/tmp');

        return [
            'binary' => $binary,
            'probe' => $probe,
            'hwaccel' => $hwaccel,
            'threads' => (int) $threads,
            'tmp_dir' => $tmpDir,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function set(Tenant $tenant, array $data): void
    {
        $map = [
            'ffmpeg_binary' => 'binary',
            'ffprobe_binary' => 'probe',
            'ffmpeg_hwaccel' => 'hwaccel',
            'ffmpeg_threads' => 'threads',
            'ffmpeg_tmp_dir' => 'tmp_dir',
        ];

        foreach ($map as $settingKey => $dataKey) {
            if (isset($data[$dataKey])) {
                $this->save($tenant, $settingKey, (string) $data[$dataKey]);
            }
        }
    }

    private function getValue(Tenant $tenant, string $key, string $default): string
    {
        $setting = $this->em->getRepository(Setting::class)->findOneBy(['tenant' => $tenant, 'key' => $key]);

        return $setting?->value() ?? $default;
    }

    private function save(Tenant $tenant, string $key, string $value): void
    {
        $setting = $this->em->getRepository(Setting::class)->findOneBy(['tenant' => $tenant, 'key' => $key]);
        if ($setting === null) {
            $setting = new Setting($tenant, $key, $value);
            $this->em->persist($setting);
        } else {
            $setting->setValue($value);
        }
    }
}