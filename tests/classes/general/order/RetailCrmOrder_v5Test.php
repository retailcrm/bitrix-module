<?php


/**
 * Class RetailCrmOrder_v5Test
 */
class RetailCrmOrder_v5Test extends BitrixTestCase {

    /**
     * setUp method
     */
    public function setUp(): void
    {
        parent::setUp();

        COption::SetOptionString('intaro.retailcrm', 'api_version', 'v5');
        CModule::IncludeModule('intaro.retailcrm');
    }

    /**
     * @param array  $arFields
     * @param array  $arParams
     * @param string $methodApi
     * @param array  $expected
     *
     * @throws \Bitrix\Main\ArgumentException
     * @throws \Bitrix\Main\ObjectPropertyException
     * @throws \Bitrix\Main\SystemException
     * @dataProvider orderSendProvider
     */
    public function testOrderSend($arFields, $arParams, $methodApi, $expected)
    {
        RetailcrmConfigProvider::setIntegrationPaymentTypes([]);
        RetailcrmConfigProvider::setCustomFieldsStatus('Y');
        RetailcrmConfigProvider::setSyncIntegrationPayment('N');

        self::assertEquals($expected, RetailCrmOrder::orderSend(
            $arFields,
            new stdClass(),
            $arParams,
            false,
            null,
            $methodApi
        ));
    }

    /**
     * @dataProvider orderSendProvider
     */
    public function testOrderSendWithIntegrationPayment(
        array $arFields,
        array $arParams,
        string $methodApi,
        array $expected
    ): void {
        RetailcrmConfigProvider::setIntegrationPaymentTypes(['testPayment']);
        RetailcrmConfigProvider::setSyncIntegrationPayment('N');

        $orderSend = RetailCrmOrder::orderSend(
            $arFields,
            new stdClass(),
            $arParams,
            false,
            null,
            $methodApi
        );

        unset($expected['payments'][0]['paidAt'], $expected['payments'][0]['status']);
        static::assertEquals($expected['payments'][0], $orderSend['payments'][0]);
    }

    /**
     * @dataProvider orderSendProvider
     */
    public function testOrderSendIntegrationPaymentWithEnableOption(
        array $arFields,
        array $arParams,
        string $methodApi,
        array $expected
    ): void {
        RetailcrmConfigProvider::setIntegrationPaymentTypes(['testPayment']);
        RetailcrmConfigProvider::setSyncIntegrationPayment('Y');

        $orderSend = RetailCrmOrder::orderSend(
            $arFields,
            new stdClass(),
            $arParams,
            false,
            null,
            $methodApi
        );

        self::assertEquals($expected['payments'][0]['paidAt'], $orderSend['payments'][0]['paidAt']);
        self::assertEquals($expected['payments'][0]['status'], $orderSend['payments'][0]['status']);
        self::assertEquals($expected['payments'][0]['type'] . '-not-integration', $orderSend['payments'][0]['type']);

        RetailcrmConfigProvider::setSyncIntegrationPayment('N');
    }

    public function testFieldExists(): void
    {
        $order = \Bitrix\Sale\Order::create('s1', 1, 'RUB');
        $order->setPersonTypeId('bitrixType');
        $flag = true;

        try {
            $order->setField('REASON_CANCELED', 'тестовый заказ');
        } catch(\Exception $e) {
            $flag = false;
        }

        $this->assertTrue($flag, 'Переменной не существует');
    }

    /**
     * @dataProvider emptyCustomFieldValueProvider
     */
    public function testOrderSendSkipsEmptyArrayInCustomField(array $value): void
    {
        $arFields = $this->getArFields();
        $arFields['PROPS']['properties'][] = [
            'ID' => 3,
            'CODE' => 'EMPTY_DATE',
            'VALUE' => $value,
            'TYPE' => 'DATE',
        ];

        $this->initSystemData();
        RetailcrmConfigProvider::setCustomFieldsStatus('Y');
        RetailcrmConfigProvider::setSyncIntegrationPayment('N');

        $order = RetailCrmOrder::orderSend(
            $arFields,
            new stdClass(),
            [
                'optionsOrderTypes' => RetailcrmConfigProvider::getOrderTypes(),
                'optionsPayStatuses' => RetailcrmConfigProvider::getPaymentStatuses(),
                'optionsContragentType' => RetailcrmConfigProvider::getContragentTypesBySite(),
                'optionsDelivTypes' => RetailcrmConfigProvider::getDeliveryTypes(),
                'optionsPayTypes' => RetailcrmConfigProvider::getPaymentTypes(),
                'optionsOrderProps' => ['bitrixType' => ['fio' => 'FIO']],
                'optionsPayment' => ['Y' => 'paid'],
                'customOrderProps' => ['3#EMPTY_DATE' => 'data_rezerva'],
            ],
            false,
            null,
            'ordersCreate'
        );

        self::assertArrayNotHasKey('data_rezerva', $order['customFields'] ?? []);
    }

    public function emptyCustomFieldValueProvider(): array
    {
        return [
            'empty value list' => [[]],
            'nested empty array' => [[[]]],
        ];
    }

    /**
     * @dataProvider stringCustomFieldProvider
     */
    public function testOrderSendStringCustomFieldLength(string $value, bool $isSent): void
    {
        $order = $this->sendOrderWithStringCustomField($value);

        if ($isSent) {
            self::assertSame($value, $order['customFields']['measurements']);
        } else {
            self::assertArrayNotHasKey('measurements', $order['customFields'] ?? []);
        }
    }

    public function stringCustomFieldProvider(): array
    {
        return [
            'cyrillic string shorter than the limit' => [str_repeat('я', 454), true],
            'exactly 500 characters' => [str_repeat('я', 500), true],
            '501 characters is not sent' => [str_repeat('я', 501), false],
        ];
    }

    public function testOrderSendDoesNotLogEmptyStringCustomField(): void
    {
        $lastLogId = $this->getLastEventLogId();

        $this->sendOrderWithStringCustomField('');

        self::assertSame('', $this->getLengthExceededLogDescription($lastLogId));
    }

    public function testOrderSendLogsTooLongCustomField(): void
    {
        $lastLogId = $this->getLastEventLogId();

        $this->sendOrderWithStringCustomField(str_repeat('я', 501));

        $description = $this->getLengthExceededLogDescription($lastLogId);

        self::assertStringContainsString('Bitrix -> RetailCRM', $description);
        self::assertStringContainsString('order 1', $description);
        self::assertStringContainsString('MEASUREMENTS', $description);
        self::assertStringContainsString('measurements', $description);
        self::assertStringContainsString('length: 501', $description);
        self::assertStringContainsString('limit: 500', $description);
        self::assertStringNotContainsString('яя', $description);
    }

    private function getLastEventLogId(): int
    {
        global $DB;

        $row = $DB->Query('SELECT MAX(ID) AS ID FROM b_event_log')->Fetch();

        return (int) ($row['ID'] ?? 0);
    }

    private function getLengthExceededLogDescription(int $afterId): string
    {
        global $DB;

        $row = $DB->Query(
            'SELECT DESCRIPTION FROM b_event_log WHERE ID > ' . $afterId
            . " AND ITEM_ID = 'CustomFieldLengthExceeded' ORDER BY ID DESC LIMIT 1"
        )->Fetch();

        return (string) ($row['DESCRIPTION'] ?? '');
    }

    private function sendOrderWithStringCustomField(string $value): array
    {
        $arFields = $this->getArFields();
        $arFields['PROPS']['properties'][] = [
            'ID' => 3,
            'CODE' => 'MEASUREMENTS',
            'VALUE' => [$value],
            'TYPE' => 'STRING',
        ];

        $this->initSystemData();
        RetailcrmConfigProvider::setCustomFieldsStatus('Y');
        RetailcrmConfigProvider::setSyncIntegrationPayment('N');

        return RetailCrmOrder::orderSend(
            $arFields,
            new stdClass(),
            [
                'optionsOrderTypes' => RetailcrmConfigProvider::getOrderTypes(),
                'optionsPayStatuses' => RetailcrmConfigProvider::getPaymentStatuses(),
                'optionsContragentType' => RetailcrmConfigProvider::getContragentTypesBySite(),
                'optionsDelivTypes' => RetailcrmConfigProvider::getDeliveryTypes(),
                'optionsPayTypes' => RetailcrmConfigProvider::getPaymentTypes(),
                'optionsOrderProps' => ['bitrixType' => ['fio' => 'FIO']],
                'optionsPayment' => ['Y' => 'paid'],
                'customOrderProps' => ['3#MEASUREMENTS' => 'measurements'],
            ],
            false,
            null,
            'ordersCreate'
        );
    }

    public function initSystemData(): void
    {
        RetailcrmConfigProvider::setOrderTypes(['bitrixType' => 'crmType']);
        RetailcrmConfigProvider::setContragentTypesBySite(['s1' => ['bitrixType' => 'individual']]);
        RetailcrmConfigProvider::setPaymentStatuses([1 => 'paymentStatus']);
        RetailcrmConfigProvider::setPaymentTypes([1 => 'testPayment']);
        RetailcrmConfigProvider::setDeliveryTypes(['test' => 'test']);
        RetailcrmConfigProvider::setSendPaymentAmount('N');
    }

    /**
     * @return array[]
     */
    public function orderSendProvider()
    {
        $arFields = $this->getArFields();
        $this->initSystemData();

        $contragentTypes = RetailcrmConfigProvider::getContragentTypesBySite();

        $arParams = [
            'optionsOrderTypes' => RetailcrmConfigProvider::getOrderTypes(),
            'optionsPayStatuses' => RetailcrmConfigProvider::getPaymentStatuses(),
            'optionsContragentType' => $contragentTypes,
            'optionsDelivTypes' => RetailcrmConfigProvider::getDeliveryTypes(),
            'optionsPayTypes' => RetailcrmConfigProvider::getPaymentTypes(),
            'optionsOrderProps' => ['bitrixType' => ['fio' => 'FIO']],
            'optionsPayment' => ['Y' => 'paid'],
            'customOrderProps' => ['1#TEST_PROP_1' => 'custom_first', '2#TEST_PROP_2' => 'custom_second']
        ];

        $contragentType = $contragentTypes['s1'][$arFields['PERSON_TYPE_ID']] ?? null;

        return [[
            'arFields' => $arFields,
            'arParams' => $arParams,
            'methodApi' => 'ordersCreate',
            'expected' => [
                'isFromCart'      => true,
                'number'          => $arFields['NUMBER'],
                'externalId'      => (string) $arFields['ID'],
                'createdAt'       => $arFields['DATE_INSERT'],
                'customer'        => ['externalId' => $arFields['USER_ID']],
                'orderType'       => $arParams['optionsOrderTypes'][$arFields['PERSON_TYPE_ID']],
                'status'          => $arParams['optionsPayStatuses'][$arFields['STATUS_ID']],
                'customerComment' => $arFields['USER_DESCRIPTION'],
                'managerComment'  => $arFields['COMMENTS'],
                'delivery' => [
                    'cost' => $arFields['PRICE_DELIVERY'],
                    'code' => $arFields['DELIVERYS'][0]['id'],
                    'service' => ['code' => $arFields['DELIVERYS'][0]['service']]
                ],
                'contragent' => [
                    'contragentType' => $contragentType
                ],
                'payments' => [[
                    'type' => $arParams['optionsPayTypes'][$arFields['PAYMENTS'][0]['PAY_SYSTEM_ID']],
                    'externalId' => RCrmActions::generatePaymentExternalId($arFields['PAYMENTS'][0]['ID']),
                    'status' => 'paid',
                    'paidAt' => $this->getDateTime()->format('Y-m-d H:i:s')
                ]],
                'privilegeType' => 'none',
                'statusComment' => $arFields['REASON_CANCELED'],
                'firstName' => 'FirstName',
                'lastName' => 'LastName',
                'customFields' => ['custom_first' => 'test 1', 'custom_second' => 'test 2']
            ],
        ]];
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testUploadOrders(): void
    {
        $dependencyLoader = Mockery::mock('alias:' . RetailcrmDependencyLoader::class);
        $dependencyLoader->shouldReceive('loadDependencies')->withAnyArgs()->andReturn(true);

        COption::SetOptionString('intaro.retailcrm', \Intaro\RetailCrm\Component\Constants::CRM_SITES_LIST, serialize([]));

        $rcrmActions = Mockery::mock('alias:' . RCrmActions::class);
        $rcrmActions->shouldReceive('apiMethod')->withAnyArgs()->andReturn(true);
        $rcrmActions->shouldReceive('fromJSON')->withAnyArgs()->andReturn('');

        $result = RetailCrmOrder::uploadOrders();

        self::assertTrue($result);
    }
}
