<?php

namespace Fatchip\PayOne\Tests\Unit\Lib;

use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Lib\FcPoParamsParser;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Session;

class FcPoParamsParserTest extends FcBaseUnitTestCase
{
    public function testFcpoGetKlarnaWidgetJS_ValidParams()
    {
        $sParams = json_encode(['payment_container_id' => 'some_container-1', 'payment_category' => 'pay_later']);

        $sResult = $this->_fcpoGetKlarnaWidgetJS($sParams, ['given_name' => 'Some']);

        $this->assertEquals('someToken|some_container-1|pay_later|{"given_name":"Some"}', $sResult);
    }

    public function testFcpoGetKlarnaWidgetJS_InvalidParams()
    {
        $sParams = json_encode(['payment_container_id' => "x');alert(1);('", 'payment_category' => "pay_later'+alert(1)+'"]);

        $sResult = $this->_fcpoGetKlarnaWidgetJS($sParams, ['given_name' => 'Some']);

        $this->assertEquals('someToken|klarna_widget_combined_container||{"given_name":"Some"}', $sResult);
    }

    public function testFcpoGetKlarnaWidgetJS_MissingParams()
    {
        $sResult = $this->_fcpoGetKlarnaWidgetJS('{}', ['given_name' => 'Some']);

        $this->assertEquals('someToken|klarna_widget_combined_container||{"given_name":"Some"}', $sResult);
    }

    public function testFcpoGetKlarnaWidgetJS_EscapedCustomerData()
    {
        $sParams = json_encode(['payment_container_id' => 'container', 'payment_category' => 'pay_now']);

        $sResult = $this->_fcpoGetKlarnaWidgetJS($sParams, ['given_name' => "O'Neil</script>&\"Ö"]);

        $this->assertStringNotContainsString("'", $sResult);
        $this->assertStringNotContainsString('</script>', $sResult);
        $this->assertStringContainsString('O\u0027Neil\u003C\/script\u003E\u0026\u0022Ö', $sResult);
    }

    /**
     * Calls fcpoGetKlarnaWidgetJS with a simple widget template
     *
     * @param string $sParamsJson
     * @param array $aCustomer
     * @return string
     */
    protected function _fcpoGetKlarnaWidgetJS($sParamsJson, $aCustomer)
    {
        $sTemplate = tempnam(sys_get_temp_dir(), 'fcpo_klarna');
        file_put_contents($sTemplate, '%%TOKEN%%|%%PAYMENT_CONTAINER_ID%%|%%PAYMENT_CATEGORY%%|%%KLARNA_CUSTOMER%%');

        $oUser = oxNew(User::class);
        $oUser->oxuser__oxcompany = new Field('');

        $oMockBasket = $this->getMockBuilder(Basket::class)
            ->setMethods(['getUser'])
            ->disableOriginalConstructor()->getMock();
        $oMockBasket->method('getUser')->willReturn($oUser);

        $oMockSession = $this->getMockBuilder(Session::class)
            ->setMethods(['getBasket'])
            ->disableOriginalConstructor()->getMock();
        $oMockSession->method('getBasket')->willReturn($oMockBasket);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oMockSession);

        $oFcPoParamsParser = $this->getMockBuilder(FcPoParamsParser::class)
            ->setMethods([
                '_fcpoGetKlarnaCustomerParams',
                '_fcpoGetKlarnaBillingParams',
                '_fcpoGetKlarnaShippingParams',
                '_fcpoGetKlarnaPurchaseParams',
                '_fcpoGetKlarnaOrderlinesParams',
                '_fcpoGetKlarnaOrderParams',
                '_fcpoGetKlarnaWidgetPath',
            ])
            ->disableOriginalConstructor()->getMock();
        $oFcPoParamsParser->method('_fcpoGetKlarnaCustomerParams')->willReturn($aCustomer);
        $oFcPoParamsParser->method('_fcpoGetKlarnaBillingParams')->willReturn([]);
        $oFcPoParamsParser->method('_fcpoGetKlarnaShippingParams')->willReturn([]);
        $oFcPoParamsParser->method('_fcpoGetKlarnaPurchaseParams')->willReturn([]);
        $oFcPoParamsParser->method('_fcpoGetKlarnaOrderlinesParams')->willReturn([]);
        $oFcPoParamsParser->method('_fcpoGetKlarnaOrderParams')->willReturn([]);
        $oFcPoParamsParser->method('_fcpoGetKlarnaWidgetPath')->willReturn($sTemplate);
        $this->invokeSetAttribute($oFcPoParamsParser, '_oFcPoHelper', $oFcPoHelper);

        $sResult = $oFcPoParamsParser->fcpoGetKlarnaWidgetJS('someToken', $sParamsJson);
        unlink($sTemplate);

        return $sResult;
    }
}
