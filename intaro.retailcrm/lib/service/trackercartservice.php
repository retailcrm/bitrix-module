<?php

namespace Intaro\RetailCrm\Service;

final class TrackerCartService
{
    private const COOKIE_PREFIX = 'RETAILCRM_TRACKER_CART_ID_';
    private const COOKIE_TTL_SECONDS = 7 * 86400;
    private const CART_ID_BYTES = 12;
}
