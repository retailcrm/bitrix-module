<?php


/**
 * @category Integration
 * @package  Intaro\RetailCrm\Component
 * @author   RetailCRM <integration@retailcrm.ru>
 * @license  MIT
 * @link     http://retailcrm.ru
 * @see      http://retailcrm.ru/docs
 */

namespace Intaro\RetailCrm\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Entity\DataManager;
use Bitrix\Main\Loader;
use Bitrix\Main\Text\Encoding;
use Intaro\RetailCrm\Component\Constants;
use Intaro\RetailCrm\Model\Api\Response\AbstractApiResponseModel;
use Bitrix\Highloadblock as Highloadblock;
use Logger;

/**
 * Class Utils
 *
 * @package Intaro\RetailCrm\Service
 */
class Utils
{
    /**
     * Removes all empty fields from arrays, works for nested arrays
     *
     * @param array $arr
     *
     * @return array
     */
    public function clearArray(array $arr): array
    {
        if (count($arr) === 0) {
            return $arr;
        }

        $result = [];

        foreach ($arr as $index => $node) {
            $result[$index] = is_array($node) === true ? $this->clearArray($node) : trim($node);

            if (empty($result[$index])) {
                unset($result[$index]);
            }
        }

        return $result;
    }

    /**
     *
     * @param array|bool|\SplFixedArray|string $string in SITE_CHARSET
     *
     * @return array|bool|\SplFixedArray|string $str in utf-8
     */
    public function toUTF8($string)
    {
        if (!defined('SITE_CHARSET')) {
            throw new \RuntimeException('SITE_CHARSET must be defined.');
        }

        return $this->convertCharset($string, SITE_CHARSET, 'utf-8');
    }

    /**
     *
     * @param string|array|\SplFixedArray $string in utf-8
     *
     * @return array|bool|\SplFixedArray|string $str in SITE_CHARSET
     */
    public function fromUTF8($string)
    {
        if (!defined('SITE_CHARSET')) {
            throw new \RuntimeException('SITE_CHARSET must be defined.');
        }

        return $this->convertCharset($string, 'utf-8', SITE_CHARSET);
    }

    /**
     * Returns true if provided PERSON_TYPE_ID is corporate customer
     *
     * @param string $personTypeId
     * @param string|null $siteId
     *
     * @return bool
     */
    public function isPersonCorporate(string $personTypeId, ?string $siteId = null): bool
    {
        $contragentType = ConfigProvider::getContragentTypeForPersonType($personTypeId, $siteId);
        return $contragentType === Constants::CORPORATE_CONTRAGENT_TYPE;
    }

    /**
     * @return string
     */
    public function createPlaceholderEmail(): string
    {
        return uniqid('user_' . time(), false) . '@example.com';
    }

    /**
     * @return string
     */
    public function createPlaceholderPassword(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @param string $string
     * @param string $inCharset
     * @param string $outCharset
     *
     * @return array|bool|\SplFixedArray|string
     */
    protected function convertCharset(string $string, string $inCharset, string $outCharset)
    {
        $error = '';
        $result = Encoding::convertEncoding($string,  $inCharset, $outCharset, $error);

        if (!$result && !empty($error)) {
            throw new \RuntimeException($error);
        }

        return $result;
    }

    /**
     * @param \Intaro\RetailCrm\Model\Api\Response\AbstractApiResponseModel $response
     *
     * @return string
     */
    public static function getResponseErrors(AbstractApiResponseModel $response): string
    {
        $errorDetails= '';

        foreach ($response->errors as $error) {
            $errorDetails .= $error . ' ';
        }

        return $errorDetails;
    }

    /**
     * @param \Intaro\RetailCrm\Model\Api\Response\AbstractApiResponseModel|null $response
     * @return string|null
     */
    public static function getErrorMsg(?AbstractApiResponseModel $response): ?string
    {
        if ($response !== null
            && isset($response->errorMsg)
            && !empty($response->errorMsg)
        ) {
            $errorDetails = '';

            if (isset($response->errors) && is_array($response->errors)) {
                $errorDetails = self::getResponseErrors($response);
            }

            $msg = sprintf('%s (%s %s)', GetMessage('REGISTER_ERROR'), $response->errorMsg, $errorDetails);

            Logger::getInstance()->write($msg);

            return $msg;
        }

        return null;
    }

    /**
     * @param \Intaro\RetailCrm\Model\Api\Response\AbstractApiResponseModel|null $response
     * @param string                                                             $errorMsg
     */
    public static function handleApiErrors(?AbstractApiResponseModel $response, string $errorMsg = 'ERROR')
    {
        if (
            $response instanceof AbstractApiResponseModel
            && isset($response->errorMsg)
            && !empty($response->errorMsg)
        ) {
            $errorDetails = '';

            if (isset($response->errors) && is_array($response->errors)) {
                $errorDetails = self::getResponseErrors($response);
            }

            $msg = sprintf('%s (%s %s)', $errorMsg, $response->errorMsg, $errorDetails);

            Logger::getInstance()->write($msg, Constants::API_ERRORS_LOG);
        }
    }

    /**
     * Валидирует телефон
     *
     * @param string $phoneNumber
     * @return string|string[]|null
     */
    public static function filterPhone(string $phoneNumber)
    {
        return preg_replace('/\s|\+|-|\(|\)/', '', $phoneNumber);
    }

    /**
     * Получение DataManager класса управления HLBlock
     *
     * @param $HlBlockId
     * @return \Bitrix\Main\Entity\DataManager|null
     * @throws \Bitrix\Main\ArgumentException
     * @throws \Bitrix\Main\LoaderException
     * @throws \Bitrix\Main\ObjectPropertyException
     * @throws \Bitrix\Main\SystemException
     */
    public static function getHlClassById($HlBlockId): ?DataManager
    {
        Loader::includeModule('highloadblock');

        $hlblock = Highloadblock\HighloadBlockTable::getById($HlBlockId)->fetch();

        if (!$hlblock) {
            return null;
        }

        $entity = Highloadblock\HighloadBlockTable::compileEntity($hlblock);

        return $entity->getDataClass();
    }

    /**
     * Получение DataManager класса управления HLBlock
     *
     * @param $name
     * @return \Bitrix\Main\Entity\DataManager|string|null
     * @throws \Bitrix\Main\SystemException
     * @throws \Bitrix\Main\LoaderException
     */
    public static function getHlClassByName(string $name)
    {
        Loader::includeModule('highloadblock');

        $hlblock = Highloadblock\HighloadBlockTable::query()
            ->addSelect('*')
            ->addFilter('NAME', $name)
            ->exec()
            ->fetch();

        if (!$hlblock) {
            return null;
        }

        $entity = Highloadblock\HighloadBlockTable::compileEntity($hlblock);

        return $entity->getDataClass();
    }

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
