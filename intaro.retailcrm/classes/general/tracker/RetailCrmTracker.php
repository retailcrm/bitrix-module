<?php

use Bitrix\Main\EventManager;
use Bitrix\Main\Page\Asset;
use Intaro\RetailCrm\Component\ServiceLocator;
use Intaro\RetailCrm\Service\TrackerCartService;

/**
 * Class RetailCrmTracker
 *
 * @category RetailCRM
 * @package RetailCRM\Tracker
 */
class RetailCrmTracker
{
    public static function add()
    {
        $trackerEnabled = RetailcrmConfigProvider::isEventTrackerEnabled();
        if (!$trackerEnabled
            && !RetailcrmConfigProvider::isOnlineConsultantEnabled()
            && RetailcrmConfigProvider::getOnlineConsultantScript() === ''
        ) {
            return;
        }

        CJSCore::RegisterExt('tracker', ['js' => '/local/js/tracker.js', 'rel' => []]);

        $events = [];

        if (RetailcrmConfigProvider::isEventTrackerCartEnabled()) {
            $events[] = 'cart';

            $service = ServiceLocator::get(TrackerCartService::class);
            if ($trackerEnabled && $service instanceof TrackerCartService) {
                // Сбросить cookie до вызова RetailCrmEvent::orderSave().
                EventManager::getInstance()->addEventHandler(
                    'sale',
                    'OnSaleOrderSaved',
                    [$service, 'onOrderSaved'],
                    false,
                    90
                );
            }
        }

        if (RetailcrmConfigProvider::isEventTrackerOpenCartEnabled()) {
            $events[] = 'open_cart';
        }

        if ($events === []) {
            return;
        }

        AddEventHandler('main', 'OnEpilog', function() use ($events) {
            CJSCore::Init(['tracker']);

            Asset::getInstance()->addString(
                '<script>
                    BX.ready(function() {
                        if (typeof window.startTrack === "function") {
                            startTrack(...' . json_encode($events) . ');
                        }
                    });
                </script>'
            );
        });
    }
}
