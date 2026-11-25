<?php

namespace Fatchip\PayOne\Tests\Unit\Application\Model;

use Fatchip\PayOne\Application\Helper\Redirect as FcPayoneRedirectHelper;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Core\Config;
use OxidEsales\Eshop\Core\Session;
use OxidEsales\Eshop\Core\UtilsObject;

class FcpoRedirectHelperTest extends FcBaseUnitTestCase
{
    public function testGetErrorUrl()
    {
        $sExpected = 'abortTest';

        $oFcPayoneRedirectHelper = new FcPayoneRedirectHelper();
        $sResult = $oFcPayoneRedirectHelper->getErrorUrl($sExpected);

        $this->assertStringContainsString($sExpected, $sResult);
        $this->assertStringContainsString('type=error', $sResult);
    }

    public function testGetSuccessUrl()
    {
        $oMockSession = $this->getMockBuilder(Session::class)
            ->setMethods(['sid'])
            ->disableOriginalConstructor()->getMock();
        $oMockSession->method('sid')->willReturn('sid12345');

        $oMockConfig = $this->getMockBuilder(Config::class)
            ->setMethods(['getCurrentShopUrl'])
            ->disableOriginalConstructor()->getMock();
        $oMockConfig->method('getCurrentShopUrl')->willReturn('shopURL');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetRequestParameter')->willReturn('testValue');
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oMockConfig);
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oMockSession);

        UtilsObject::setClassInstance(fcpohelper::class, $oFcPoHelper);

        $oFcPayoneRedirectHelper = new FcPayoneRedirectHelper();
        $sResult = $oFcPayoneRedirectHelper->getSuccessUrl('testRefNr');

        $this->assertStringContainsString('sid12345', $sResult);
        $this->assertStringContainsString('testValue', $sResult);
        $this->assertStringContainsString('testRefNr', $sResult);
        $this->assertStringContainsString('shopURL', $sResult);

        UtilsObject::resetClassInstances();
    }

    public function testGetSuccessUrl_TokenInsteadOfDeliveryAddress()
    {
        $sDeliveryMD5 = md5('someDeliveryAddress');

        $oMockSession = $this->getMockBuilder(Session::class)
            ->setMethods(['sid'])
            ->disableOriginalConstructor()->getMock();
        $oMockSession->method('sid')->willReturn('');

        $aSession = [];
        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetRequestParameter')->willReturn(null);
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oMockSession);
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturnCallback(function ($sName) use (&$aSession) {
            return $aSession[$sName] ?? null;
        });
        $oFcPoHelper->method('fcpoSetSessionVariable')->willReturnCallback(function ($sName, $mValue) use (&$aSession) {
            $aSession[$sName] = $mValue;
        });

        $oFcPayoneRedirectHelper = new FcPayoneRedirectHelper();
        $this->invokeSetAttribute($oFcPayoneRedirectHelper, '_oHelper', $oFcPoHelper);

        $sResult = $oFcPayoneRedirectHelper->getSuccessUrl('testRefNr', false, 'someStoken', $sDeliveryMD5);

        $this->assertStringNotContainsString('sDeliveryAddressMD5', $sResult);
        $this->assertEquals($sDeliveryMD5, $aSession['fcpoDeliveryAddressMD5']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $aSession['fcpoSuccessToken']);
        $this->assertStringContainsString('&fcpotoken=' . $aSession['fcpoSuccessToken'], $sResult);

        // the token stays the same within the session
        $sToken = $aSession['fcpoSuccessToken'];
        $oFcPayoneRedirectHelper->getSuccessUrl('testRefNr', false, 'someStoken', $sDeliveryMD5);
        $this->assertEquals($sToken, $aSession['fcpoSuccessToken']);
    }

    /**
     * @doesNotPerformAssertions
     */
    public function testDestroyInstance()
    {
        FcPayoneRedirectHelper::destroyInstance();
    }
}
