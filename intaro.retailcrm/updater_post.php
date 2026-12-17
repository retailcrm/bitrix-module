<?php

use Bitrix\Main\Loader;
use Intaro\RetailCrm\Component\Advanced\TrackerInstaller;
use Intaro\RetailCrm\Component\ConfigProvider;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    return;
}

try {
    if (Loader::includeModule('intaro.retailcrm') && ConfigProvider::isEventTrackerEnabled()) {
        // В этом запросе PHP уже мог загрузить Utils из предыдущей версии модуля.
        TrackerInstaller::copyEventTrackerFiles();
    }
} catch (Throwable $exception) {
    CEventLog::Add([
        'SEVERITY' => 'ERROR',
        'AUDIT_TYPE_ID' => 'UPDATE_MODULE',
        'MODULE_ID' => 'intaro.retailcrm',
        'DESCRIPTION' => 'Error in updater_post.php: ' . $exception->getMessage(),
    ]);
}
