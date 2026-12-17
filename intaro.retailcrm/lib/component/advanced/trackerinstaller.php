<?php

namespace Intaro\RetailCrm\Component\Advanced;

use Bitrix\Main\Config\Option;
use Intaro\RetailCrm\Component\Constants;

final class TrackerInstaller
{
    // До 6.9.7 включительно модуль не сохранял SHA-256 установленных копий.
    // Для PHP учтены исходники UTF-8 и пакеты Windows-1251.
    private const LEGACY_TRACKER_HASHES = [
        'ajaxBasket.php' => [
            // 6.6.13
            'd40140df7527d5c0e415b30d74db767d5c9c527961c3923e1d85ce2fa020616a',
            '0bc1f9d0ea6450694e108468c26cac8ff93fb0f17addff0f2142a0badff4a4ff',
            // 6.6.20
            'c11f80c858c1442c601b9d79ab005bb44c4f0bc538c7c55a516a5125cefb49ea',
            '41a6dd5e07e49ef9d717218b089d84e7880c4ffe90787a02eca50c978b4e89bd',
        ],
        'tracker.js' => [
            '059eec850ed8e7c1e39950e2c8d32f656910466e5a3d8f5334319b46a80e50be', // 6.6.13
            '9ca910eff570789ea395c7209c195508ad1e82ce4e21bb4b32676e969092af30', // 6.6.20
            '0f207fff15f1c36c575ae30233a585ff8e3d4c5af767b129aa8d8761689f7b35', // 6.8.0
        ],
    ];

    public static function copyEventTrackerFiles(): void
    {
        $root = $_SERVER['DOCUMENT_ROOT'];
        $sourceDir = $root . '/bitrix/modules/' . Constants::MODULE_ID . '/lib/tracker/';
        $installed = json_decode(Option::get(Constants::MODULE_ID, 'event_tracker_hashes', ''), true);
        $hashes = [];
        $pending = [];

        // Проверяем всю пару до замены, чтобы не смешать штатный и доработанный файлы.
        foreach (['ajaxBasket.php' => 'ajax', 'tracker.js' => 'js'] as $name => $directory) {
            $target = $root . '/local/' . $directory . '/' . $name;
            $hashes[$name] = self::trackerFileHash($sourceDir . $name);

            if (is_link($target)) {
                throw new \UnexpectedValueException('Tracker file is a symbolic link: ' . $target);
            }
            if (file_exists($target)) {
                $current = self::trackerFileHash($target);
                if ($current === $hashes[$name]) {
                    continue;
                }
                if ($current !== ($installed[$name] ?? null)
                    && !in_array($current, self::LEGACY_TRACKER_HASHES[$name], true)
                ) {
                    throw new \UnexpectedValueException('Local tracker changes detected. Merge manually: ' . $target);
                }
            }

            $dir = dirname($target);
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException('Cannot create tracker directory: ' . $dir);
            }
            if (!is_writable(file_exists($target) ? $target : $dir)) {
                throw new \RuntimeException('Cannot write tracker file: ' . $target);
            }
            $pending[$name] = $target;
        }

        foreach ($pending as $name => $target) {
            if (!copy($sourceDir . $name, $target) || self::trackerFileHash($target) !== $hashes[$name]) {
                throw new \RuntimeException('Cannot copy tracker file: ' . $target);
            }
        }

        if ($installed !== $hashes) {
            Option::set(Constants::MODULE_ID, 'event_tracker_hashes', json_encode($hashes));
        }
    }

    private static function trackerFileHash(string $path): string
    {
        $contents = is_file($path) ? file_get_contents($path) : false;
        if ($contents === false || $contents === '') {
            throw new \RuntimeException('Cannot read tracker file: ' . $path);
        }

        return hash('sha256', str_replace("\r\n", "\n", $contents));
    }
}
