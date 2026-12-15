<?php

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

if (!check_bitrix_sessid()) {
    echo json_encode(['success' => false, 'message' => 'Некорректная сессия']);
    return;
}

if (!CModule::IncludeModule('sale')) {
    echo json_encode(['success' => false, 'message' => 'Модуль sale не подключен']);
    return;
}

use Bitrix\Main\Context;
use Bitrix\Sale\Basket;
use Bitrix\Sale\Fuser;
use Intaro\RetailCrm\Component\ServiceLocator;
use Intaro\RetailCrm\Service\TrackerCartService;

global $USER;

$basketItems = [];
$isCartEvent = ($_POST['event'] ?? null) === 'cart';

if ($isCartEvent) {
    $trackerCartService = class_exists(ServiceLocator::class)
        ? ServiceLocator::get(TrackerCartService::class)
        : null;

    if (!$trackerCartService instanceof TrackerCartService) {
        echo json_encode(['success' => false, 'message' => 'Сервис трекера корзины недоступен']);
        return;
    }

    $siteId = Context::getCurrent()->getSite();
    $cartId = $trackerCartService->getCartId($siteId);
    $basket = Basket::loadItemsForFUser(Fuser::getId(), $siteId);

    foreach ($basket as $item) {
        $basketItems[] = [
            'offer_id' => $item->getProductId(),
            'quantity' => $item->getQuantity(),
            'price' => $item->getPrice(),
        ];
    }

    $xmlIds = [];
    if ($basketItems && CModule::IncludeModule('iblock')) {
        $elements = CIBlockElement::GetList(
            [],
            ['=ID' => array_unique(array_column($basketItems, 'offer_id'))],
            false,
            false,
            ['ID', 'XML_ID']
        );

        while ($element = $elements->Fetch()) {
            $xmlIds[$element['ID']] = $element['XML_ID'];
        }
    }

    foreach ($basketItems as $index => $item) {
        $basketItems[$index]['xml_id'] = (string) ($xmlIds[$item['offer_id']] ?? '');
    }

    if ($basketItems !== [] && $cartId === null) {
        $cartId = $trackerCartService->createCartId($siteId);
    } elseif ($basketItems === [] && $cartId !== null) {
        $trackerCartService->deleteCartId($siteId);
    }
}

$response = [
    'success' => true,
    'items' => $basketItems,
    'email' => $USER->GetEmail(),
    'userId' => $USER->GetID()
];

if ($isCartEvent) {
    $response['cart_id'] = $cartId;
}

echo json_encode($response);
