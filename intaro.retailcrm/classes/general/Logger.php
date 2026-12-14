<?php

use Bitrix\Main\Config\Option;

/**
 * @category RetailCRM
 * @package  RetailCRM
 * @author   RetailCRM <integration@retailcrm.ru>
 * @license  MIT
 * @link     http://retailcrm.ru
 * @see      http://retailcrm.ru/docs
 */

/**
 * Class Logger
 *
 * @category RetailCRM
 * @package RetailCRM
 */
class Logger
{
    public const DIRECTORY_OPTION = 'log_directory';

    /** @var self $instance */
    private static $instance;

    /** @var string|null $logPath */
    private $logPath;

    /** @var int $files */
    private $files;

    /**
     * Get logger instance or re-initialize it with new parameters
     *
     * @param string|null $logPath
     * @param int    $files
     *
     * @return \Logger
     */
    public static function getInstance($logPath = null, $files = 3)
    {
        if (empty(self::$instance)
            || (self::$instance instanceof self
                && (self::$instance->logPath !== $logPath || self::$instance->files !== $files))
        ) {
            self::$instance = new Logger($logPath, $files);
        }

        return self::$instance;
    }

    /**
     * Logger constructor.
     *
     * @param string|null $logPath
     * @param int    $files
     */
    public function __construct($logPath = null, $files = 3)
    {
        $this->logPath = $logPath;
        $this->files = $files;
    }

    public static function getDirectory(?string $path = null): ?string
    {
        try {
            $path = $path ?? Option::get('intaro.retailcrm', self::DIRECTORY_OPTION, '');
            if ($path === '' || !preg_match('~^(?:/|[A-Za-z]:[\\\\/])~', $path)) {
                return null;
            }

            $directory = @realpath($path);
            if ($directory === false || !@is_dir($directory)) {
                return null;
            }

            $roots = [$_SERVER['DOCUMENT_ROOT'] ?? ''];
            $by = 'sort';
            $order = 'asc';
            $sites = CSite::GetList($by, $order, []);
            while ($site = $sites->Fetch()) {
                $roots[] = $site['ABS_DOC_ROOT'] ?? '';
            }

            $directoryPrefix = self::directoryPrefix($directory);
            $foundRoot = false;
            foreach (array_unique(array_filter($roots)) as $root) {
                $root = @realpath($root);
                if ($root === false) {
                    return null;
                }

                $foundRoot = true;
                $rootPrefix = self::directoryPrefix($root);
                if (strpos($directoryPrefix, $rootPrefix) === 0 || strpos($rootPrefix, $directoryPrefix) === 0) {
                    return null;
                }
            }

            return $foundRoot ? $directory : null;
        } catch (\Throwable $exception) {
            return null;
        }
    }

    private static function directoryPrefix(string $directory): string
    {
        $path = rtrim(str_replace('\\', '/', $directory), '/') . '/';

        return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
    }

    public static function canWriteTo(string $directory): bool
    {
        try {
            $path = $directory . DIRECTORY_SEPARATOR . '.retailcrm-' . bin2hex(random_bytes(8));
            $stream = @fopen($path, 'xb');
            if ($stream === false) {
                return false;
            }

            try {
                $written = @fwrite($stream, '1');
            } finally {
                @fclose($stream);
                @unlink($path);
            }

            return $written === 1;
        } catch (\Throwable $exception) {
            return false;
        }
    }

    public static function getLogFiles(): array
    {
        $directory = self::getDirectory();
        if ($directory === null) {
            return [];
        }

        try {
            $names = @scandir($directory) ?: [];
        } catch (\Throwable $exception) {
            return [];
        }

        $files = [];
        foreach ($names as $name) {
            if (!preg_match('/\A[A-Za-z0-9_:-]+\.log\z/', $name)) {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $name;
            if (!is_link($path) && is_file($path) && is_readable($path)) {
                $files[$name] = $path;
            }
        }

        return $files;
    }

    public function write($dump, $file = 'info')
    {
        try {
            $directory = self::getDirectory($this->logPath);
            if ($directory === null || !preg_match('/\A[A-Za-z0-9_-]+\z/', $file)) {
                return;
            }

            $file = $directory . DIRECTORY_SEPARATOR . $file . '.log';
            if (is_link($file)) {
                return;
            }

            $data = ['TIME' => date('Y-m-d H:i:s'), 'DATA' => $dump];
            $message = $this->maskSensitiveData(print_r($data, true));
            $stream = @fopen($file, 'ab');
            if ($stream === false) {
                return;
            }

            try {
                if (!@flock($stream, LOCK_EX) || @fwrite($stream, $message) !== strlen($message) || !@fflush($stream)) {
                    return;
                }

                $status = @fstat($stream);
                if ($status !== false && $status['size'] > 5242880) {
                    $this->rotate($file, $stream);
                }
            } finally {
                @fclose($stream);
            }
        } catch (\Throwable $exception) {
            return;
        }
    }

    private function rotate($file, $stream)
    {
        $path = pathinfo($file);
        $rotate = implode('', array(
            $path['dirname'],
            '/',
            $path['filename'],
            '_',
            date('Y-m-d_H:i:s'),
            '.',
            $path['extension']
        ));

        if (file_exists($rotate) || is_link($rotate) || !@copy($file, $rotate) || !@ftruncate($stream, 0)) {
            return;
        }

        if (0 === $this->files) {
            return;
        }

        $pattern = '/\A' . preg_quote($path['filename'], '/') . '_\d{4}-\d{2}-\d{2}_\d{2}:\d{2}:\d{2}\.log\z/';
        $archives = [];
        foreach (@scandir($path['dirname'], SCANDIR_SORT_DESCENDING) ?: [] as $name) {
            $archive = $path['dirname'] . '/' . $name;
            if (preg_match($pattern, $name) && !is_link($archive) && is_file($archive)) {
                $archives[] = $archive;
            }
        }

        foreach (array_slice($archives, $this->files) as $archive) {
            if (is_writable($archive)) {
                @unlink($archive);
            }
        }
    }

    private function maskSensitiveData($data)
    {
        $sensitiveKeys = 'api[_-]?key|token|access[_-]?token|password|passwd|secret|authorization';

        $data = preg_replace(
            '/(\[(?:' . $sensitiveKeys . ')\]\s*=>\s*)[^\r\n]*/i',
            '$1[masked]',
            $data
        );

        return preg_replace(
            '/([?&](?:' . $sensitiveKeys . ')=)[^&\s"\']+/i',
            '$1[masked]',
            $data
        );
    }
}
