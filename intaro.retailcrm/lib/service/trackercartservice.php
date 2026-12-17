<?php

namespace Intaro\RetailCrm\Service;

use Bitrix\Main\Context;
use Bitrix\Main\Event;
use Bitrix\Sale\Fuser;
use Bitrix\Sale\Order;

final class TrackerCartService
{
    private const COOKIE_PREFIX = 'RETAILCRM_TRACKER_CART_ID_';
    private const COOKIE_TTL_SECONDS = 7 * 86400;
    private const CART_ID_BYTES = 12;

    public function getCartId(string $siteId): ?string
    {
        $cartId = $_COOKIE[$this->getCookieName($siteId)] ?? null;

        if (!is_string($cartId) || !preg_match('/\A[0-9a-f]{24}\z/', $cartId)) {
            return null;
        }

        return $cartId;
    }

    public function createCartId(string $siteId): ?string
    {
        if (headers_sent()) {
            return null;
        }

        $cartId = bin2hex(random_bytes(self::CART_ID_BYTES));
        $options = $this->getCookieOptions(time() + self::COOKIE_TTL_SECONDS);

        return setcookie($this->getCookieName($siteId), $cartId, $options) ? $cartId : null;
    }

    public function deleteCartId(string $siteId): void
    {
        if (headers_sent()) {
            return;
        }

        $name = $this->getCookieName($siteId);
        $options = $this->getCookieOptions(time() - 3600);

        if (setcookie($name, '', $options)) {
            unset($_COOKIE[$name]);
        }
    }

    public function onOrderSaved(Event $event): void
    {
        if ($event->getParameter('IS_NEW') !== true
            || PHP_SAPI === 'cli'
            || (defined('BX_CRONTAB') && BX_CRONTAB)
            || !isset($GLOBALS['USER'])
            || !empty($GLOBALS['RETAIL_CRM_HISTORY'])
        ) {
            return;
        }

        $context = Context::getCurrent();
        $siteId = $context->getSite();
        $order = $event->getParameter('ENTITY');
        if ($context->getRequest()->isAdminSection()
            || !$order instanceof Order
            || $order->getId() <= 0
            || $order->isExternal()
            || !$siteId
            || $order->getSiteId() !== $siteId
            || $this->getCartId($siteId) === null
        ) {
            return;
        }

        $fuserId = (int) Fuser::getId(true);
        $basket = $order->getBasket();
        if ($fuserId <= 0 || !$basket || count($basket) === 0) {
            return;
        }

        foreach ($basket as $item) {
            if ((int) $item->getField('FUSER_ID') !== $fuserId) {
                return;
            }
        }

        $this->deleteCartId($siteId);
    }

    private function getCookieName(string $siteId): string
    {
        return self::COOKIE_PREFIX . $siteId;
    }

    private function getCookieOptions(int $expires): array
    {
        return [
            'expires' => $expires,
            'path' => '/',
            'secure' => Context::getCurrent()->getRequest()->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}
