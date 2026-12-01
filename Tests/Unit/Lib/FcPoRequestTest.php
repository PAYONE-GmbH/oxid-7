<?php

namespace Fatchip\PayOne\Tests\Unit\Lib;

use Doctrine\DBAL\Connection;
use Fatchip\PayOne\Application\Helper\PayPal;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Lib\FcPoPopUpContent;
use Fatchip\PayOne\Lib\FcPoRequest;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Application\Model\OrderArticleList;
use OxidEsales\Eshop\Core\Config;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Language;
use OxidEsales\Eshop\Core\Price;
use OxidEsales\Eshop\Core\Session;

class FcPoRequestTest extends FcBaseUnitTestCase
{
    public function testFcpoGetLoggableParameters()
    {
        $oFcPoRequest = $this->getMockBuilder(FcPoRequest::class)
            ->setMethods(['send'])
            ->disableOriginalConstructor()->getMock();

        $aParameters = [
            'request' => 'preauthorization',
            'key' => 'someHashedKey',
            'cardcvc2' => '123',
            'cardexpiredate' => '2912',
            'iban' => 'DE02120300000000202051',
            'bic' => 'BYLADEM1001',
            'bankaccount' => '0000202051',
            'bankcode' => '12030000',
            'pseudocardpan' => '9410010000041234567',
            'truncatedcardpan' => '411111XXXXXX1111',
            'cardpan' => '4111111111111111',
            'lastname' => 'Someone',
        ];

        $aExpected = [
            'request' => 'preauthorization',
            'key' => '***',
            'cardcvc2' => '***',
            'cardexpiredate' => '***',
            'iban' => '***2051',
            'bic' => '***1001',
            'bankaccount' => '***2051',
            'bankcode' => '***0000',
            'pseudocardpan' => '***4567',
            'truncatedcardpan' => '***1111',
            'cardpan' => '***1111',
            'lastname' => 'Someone',
        ];

        $this->assertEquals($aExpected, $this->invokeMethod($oFcPoRequest, '_fcpoGetLoggableParameters', [$aParameters]));
    }

    public function testFcpoGetModuleVersion_Repeated()
    {
        $aModule = [];
        include __DIR__ . '/../../../metadata.php';

        $oFcPoHelper = oxNew(FcPoHelper::class);

        $this->assertEquals($aModule['version'], $oFcPoHelper->fcpoGetModuleVersion());
        $this->assertEquals($aModule['version'], $oFcPoHelper->fcpoGetModuleVersion());
        $this->assertEquals($aModule['version'], oxNew(FcPoHelper::class)->fcpoGetModuleVersion());
    }

    /**
     * Returns the request for sendRequestGenericPayment which keeps the token session variable of the success url
     *
     * @param array $aTokenSessionVariables
     * @return FcPoRequest
     */
    protected function getGenericPaymentTestObject(array &$aTokenSessionVariables): FcPoRequest
    {
        $oBasket = $this->getMockBuilder(Basket::class)
            ->setMethods(['getPrice'])
            ->disableOriginalConstructor()->getMock();
        $oBasket->method('getPrice')->willReturn(oxNew(Price::class));

        $oSession = $this->getMockBuilder(Session::class)
            ->setMethods(['getBasket'])
            ->disableOriginalConstructor()->getMock();
        $oSession->method('getBasket')->willReturn($oBasket);

        $oCurrency = new \stdClass();
        $oCurrency->name = 'EUR';
        $oConfig = $this->getMockBuilder(Config::class)
            ->setMethods(['getConfigParam', 'getActShopCurrencyObject'])
            ->disableOriginalConstructor()->getMock();
        $oConfig->method('getConfigParam')->willReturn('someValue');
        $oConfig->method('getActShopCurrencyObject')->willReturn($oCurrency);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oSession);
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oConfig);

        $oFcPoRequest = $this->getMockBuilder(FcPoRequest::class)
            ->setMethods(['send', 'getOperationMode', '_addRedirectUrls'])
            ->disableOriginalConstructor()->getMock();
        $oFcPoRequest->method('send')->willReturn([]);
        $oFcPoRequest->method('getOperationMode')->willReturn('test');
        $oFcPoRequest->method('_addRedirectUrls')->willReturnCallback(
            function ($sAbortClass, $sRefNr, $sRedirectFunction, $sToken, $sDeliveryMD5, $sTokenSessionVariable) use (&$aTokenSessionVariables) {
                $aTokenSessionVariables[] = $sTokenSessionVariable;
            }
        );
        $this->invokeSetAttribute($oFcPoRequest, '_oFcPoHelper', $oFcPoHelper);

        return $oFcPoRequest;
    }

    public function testSendRequestGenericPayment_PayPalExpressToken()
    {
        $aTokenSessionVariables = [];

        $this->getGenericPaymentTestObject($aTokenSessionVariables)->sendRequestGenericPayment(PayPal::PPE_EXPRESS);
        $this->getGenericPaymentTestObject($aTokenSessionVariables)->sendRequestGenericPayment(PayPal::PPE_EXPRESS, 'someWorkorderId');

        $this->assertEquals(['fcpoPayPalExpressToken', ''], $aTokenSessionVariables);
    }

    /**
     * Data provider for testFcpoParseRequest_CreditInformation
     *
     * @return array
     */
    public function provideCreditInformationUrls()
    {
        $sUrl = 'https://payment.paylater.unzer.com/payolution-payment/rest/query/customerinfo/pdf?trxId=someTrxId';

        return [
            'url of session' => [$sUrl, [$sUrl], $sUrl],
            'other url of provider' => [$sUrl . '2', [$sUrl], ''],
            'no urls in session' => [$sUrl, null, ''],
            'other host' => ['https://example.com/pdf?trxId=someTrxId', ['https://example.com/pdf?trxId=someTrxId'], ''],
        ];
    }

    /**
     * @dataProvider provideCreditInformationUrls
     */
    public function testFcpoParseRequest_CreditInformation($sUrl, $aSessionUrls, $sExpected)
    {
        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturnMap([['fcpoUnzerCreditInfoUrls', $aSessionUrls]]);

        $oFcPoPopUpContent = $this->getMockBuilder(FcPoPopUpContent::class)
            ->setMethods(['fcpo_fetch_content'])
            ->disableOriginalConstructor()->getMock();
        $this->invokeSetAttribute($oFcPoPopUpContent, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals(
            $sExpected,
            $this->invokeMethod($oFcPoPopUpContent, '_fcpoParseRequest', [FcPoPopUpContent::UNZER_CREDIT_INFO_URL_RESOURCE, $sUrl])
        );
    }

    public function testAddProductInfo_KeepsOrderDiscountCentPrecise()
    {
        list($oRequest, $oOrder) = $this->_fcpoGetProductInfoTestObjects(1.25, []);
        $oRequest->expects($this->once())
            ->method('addInvoicePosition')
            ->with(1, 'discount', -1.25, 'voucher', 1, 'FCPO_DISCOUNT', 0);

        $dAmount = $oRequest->addProductInfo($oOrder);

        $this->assertEquals(-1.25, $dAmount);
    }

    public function testAddProductInfo_IncludesBasketVoucherInReturnedAmount()
    {
        $aVouchers = [(object)['sVoucherNr' => 'voucher-code', 'dVoucherdiscount' => 3.50]];
        list($oRequest, $oOrder) = $this->_fcpoGetProductInfoTestObjects(0, $aVouchers);
        $oRequest->expects($this->once())
            ->method('addInvoicePosition')
            ->with(1, 'voucher-code', -3.50, 'voucher', 1, 'FCPO_VOUCHER', 0);

        $dAmount = $oRequest->addProductInfo($oOrder);

        $this->assertEquals(-3.50, $dAmount);
    }

    protected function _fcpoGetProductInfoTestObjects($dDiscount, array $aVouchers)
    {
        $oOrderArticles = $this->getMockBuilder(OrderArticleList::class)
            ->setMethods(['getArray'])
            ->disableOriginalConstructor()->getMock();
        $oOrderArticles->method('getArray')->willReturn([]);

        $oOrder = $this->getMockBuilder(Order::class)
            ->setMethods(['getOrderArticles', 'getId'])
            ->disableOriginalConstructor()->getMock();
        $oOrder->method('getOrderArticles')->willReturn($oOrderArticles);
        $oOrder->method('getId')->willReturn('order-id');
        $oOrder->oxorder__oxpaymenttype = new Field('payment');
        $oOrder->oxorder__oxdelcost = new Field(0);
        $oOrder->oxorder__oxdelvat = new Field(0);
        $oOrder->oxorder__oxpaycost = new Field(0);
        $oOrder->oxorder__oxpayvat = new Field(0);
        $oOrder->oxorder__oxwrapcost = new Field(0);
        $oOrder->oxorder__oxgiftcardcost = new Field(0);
        $oOrder->oxorder__oxgiftcardvat = new Field(0);
        $oOrder->oxorder__oxvoucherdiscount = new Field(0);
        $oOrder->oxorder__oxdiscount = new Field($dDiscount);

        $oBasket = $this->getMockBuilder(Basket::class)
            ->setMethods(['getVouchers'])
            ->disableOriginalConstructor()->getMock();
        $oBasket->method('getVouchers')->willReturn($aVouchers);

        $oSession = $this->getMockBuilder(Session::class)
            ->setMethods(['getBasket'])
            ->disableOriginalConstructor()->getMock();
        $oSession->method('getBasket')->willReturn($oBasket);

        $oLang = $this->getMockBuilder(Language::class)
            ->setMethods(['translateString'])
            ->disableOriginalConstructor()->getMock();
        $oLang->method('translateString')->willReturnCallback(function ($sString) {
            return $sString;
        });

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oSession);
        $oFcPoHelper->method('fcpoGetLang')->willReturn($oLang);

        $oFcPoDb = $this->getMockBuilder(Connection::class)->disableOriginalConstructor()->getMock();
        $oFcPoDb->method('fetchOne')->willReturn(0);

        $oRequest = $this->getMockBuilder(FcPoRequest::class)
            ->setMethods(['addInvoicePosition'])
            ->disableOriginalConstructor()->getMock();
        $this->invokeSetAttribute($oRequest, '_oFcPoHelper', $oFcPoHelper);
        $this->invokeSetAttribute($oRequest, '_oFcPoDb', $oFcPoDb);

        return [$oRequest, $oOrder];
    }
}
