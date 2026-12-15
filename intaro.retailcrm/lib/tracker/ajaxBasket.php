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

global $USER;

$basketItems = [];

if ($_POST['event'] === 'cart') {
    $basket = Basket::loadItemsForFUser(Fuser::getId(), Context::getCurrent()->getSite());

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
}

echo json_encode([
    'success' => true,
    'items' => $basketItems,
    'email' => $USER->GetEmail(),
    'userId' => $USER->GetID()
]);
