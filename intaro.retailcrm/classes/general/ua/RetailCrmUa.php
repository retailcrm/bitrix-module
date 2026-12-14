<?php

/**
 * @category RetailCRM
 * @package  RetailCRM\Ua
 * @author   RetailCRM <integration@retailcrm.ru>
 * @license  MIT
 * @link     http://retailcrm.ru
 * @see      http://retailcrm.ru/docs
 */

/**
 * Class RetailCrmUa
 *
 * @category RetailCRM
 * @package RetailCRM\Ua
 */
class RetailCrmUa
{
    public static $MODULE_ID = 'intaro.retailcrm';
    public static $CRM_UA = 'ua';
    public static $CRM_UA_KEYS = 'ua_keys';
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
    
    public static function add()
    {
        $ua = COption::GetOptionString(self::$MODULE_ID, self::$CRM_UA, 0);
        $uaKeys = unserialize(
            COption::GetOptionString(self::$MODULE_ID, self::$CRM_UA_KEYS, 0),
            ['allowed_classes' => false]
        );
        $request = \Bitrix\Main\Context::getCurrent()->getRequest();

        if ($ua === 'Y' && !empty($uaKeys[SITE_ID]['ID']) && !empty($uaKeys[SITE_ID]['INDEX']) && $request->isAdminSection() !== true) {
            global $APPLICATION;
            $trackerId = json_encode((string) $uaKeys[SITE_ID]['ID'], self::JSON_FLAGS);
            $dimensionIndex = preg_replace('/\D+/', '', (string) $uaKeys[SITE_ID]['INDEX']);

            if ($dimensionIndex === '') {
                return;
            }

            $ua = "
            <script type=\"text/javascript\">
                (function(i,s,o,g,r,a,m){i['GoogleAnalyticsObject']=r;i[r]=i[r]||function(){
                (i[r].q=i[r].q||[]).push(arguments)},i[r].l=1*new Date();a=s.createElement(o),
                m=s.getElementsByTagName(o)[0];a.async=1;a.src=g;m.parentNode.insertBefore(a,m)
                })(window,document,'script','//www.google-analytics.com/analytics.js','ga');
                ga('create', " . $trackerId . ", 'auto');
                function getRetailCRMCookie(name) {
                      var matches = document.cookie.match(new RegExp(
                          '(?:^|; )' + name + '=([^;]*)'
                      ));
                      return matches ? decodeURIComponent(matches[1]) : '';
                }
                ga('set', 'dimension" . $dimensionIndex . "', getRetailCRMCookie('_ga'));
                ga('send', 'pageview');
            </script>";

            $APPLICATION->AddHeadString($ua);
        }
    }
}
