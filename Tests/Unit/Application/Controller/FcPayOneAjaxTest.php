<?php

namespace Fatchip\PayOne\Tests\Unit\Application\Controller;

use Fatchip\PayOne\Application\Controller\FcPayOneAjax;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\Config;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Language;
use OxidEsales\Eshop\Core\Session;
use OxidEsales\Eshop\Core\ViewConfig;

class FcPayOneAjaxTest extends FcBaseUnitTestCase
{
    public function testFcpoIsSessionTokenValid()
    {
        $oMockSession = $this->getMockBuilder(Session::class)
            ->setMethods(['checkSessionChallenge'])
            ->disableOriginalConstructor()->getMock();
        $oMockSession->method('checkSessionChallenge')->willReturnOnConsecutiveCalls(true, false);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oMockSession);

        $oFcPayOneAjax = $this->_fcpoGetAjax($oFcPoHelper);

        $this->assertTrue($oFcPayOneAjax->fcpoIsSessionTokenValid());
        $this->assertFalse($oFcPayOneAjax->fcpoIsSessionTokenValid());
    }

    /**
     * Data provider for testFcpoIsValidAplValidationUrl
     *
     * @return array
     */
    public function provideAplValidationUrls()
    {
        return [
            'apple' => ['https://apple-pay-gateway.apple.com/paymentservices/startSession', true],
            'apple cn' => ['https://cn-apple-pay-gateway.apple.com/paymentservices/paymentSession', true],
            'apple sandbox' => ['https://apple-pay-gateway-cert.apple.com/paymentservices/startSession', true],
            'http' => ['http://apple-pay-gateway.apple.com/paymentservices/startSession', false],
            'other host' => ['https://example.com/paymentservices/startSession', false],
            'apple as subdomain' => ['https://apple.com.example.com/', false],
            'apple as suffix' => ['https://notapple.com/', false],
            'credentials' => ['https://user:pass@apple-pay-gateway.apple.com/', false],
            'port' => ['https://apple-pay-gateway.apple.com:8443/', false],
            'file' => ['file:///etc/passwd', false],
            'empty' => ['', false],
            'array' => [['https://apple-pay-gateway.apple.com/'], false],
        ];
    }

    /**
     * @dataProvider provideAplValidationUrls
     */
    public function testFcpoIsValidAplValidationUrl($mUrl, $blExpected)
    {
        $oFcPayOneAjax = $this->_fcpoGetAjax($this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock());

        $this->assertSame($blExpected, $this->invokeMethod($oFcPayOneAjax, '_fcpoIsValidAplValidationUrl', [$mUrl]));
    }

    public function testFcpoAplCreateSession_InvalidValidationUrl()
    {
        $oFcPayOneAjax = $this->_fcpoGetAjaxForAplSession('merchant_id.pem', 'merchant_id.key');

        $aResult = json_decode($oFcPayOneAjax->fcpoAplCreateSession(json_encode(['validationUrl' => 'https://example.com/'])), true);

        $this->assertEquals(['status' => 'ERROR', 'message' => 'someTranslation'], $aResult);
        $this->assertStringContainsString('invalid validation url', $this->exceptionLogHelper->getExceptionLogFileContent());
        $this->exceptionLogHelper->clearExceptionLogFile();
    }

    public function testFcpoAplCreateSession_InvalidFilename()
    {
        $oFcPayOneAjax = $this->_fcpoGetAjaxForAplSession('../../../source/config.inc.php', 'merchant_id.key');

        $sParams = json_encode(['validationUrl' => 'https://apple-pay-gateway.apple.com/paymentservices/startSession']);
        $aResult = json_decode($oFcPayOneAjax->fcpoAplCreateSession($sParams), true);

        $this->assertEquals(['status' => 'ERROR', 'message' => 'someTranslation'], $aResult);
        $this->assertStringContainsString('invalid certificate or key filename', $this->exceptionLogHelper->getExceptionLogFileContent());
        $this->exceptionLogHelper->clearExceptionLogFile();
    }

    public function testFcpoParseCalculation2Html_DownloadUrl()
    {
        $sCreditInfoUrl = 'https://payment.paylater.unzer.com/payolution-payment/rest/query/customerinfo/pdf?trxId=someTrxId&foo=bar';

        $oMockLang = $this->getMockBuilder(Language::class)
            ->setMethods(['translateString'])
            ->disableOriginalConstructor()->getMock();
        $oMockLang->method('translateString')->willReturn('someTranslation');

        $oMockConfig = $this->getMockBuilder(Config::class)
            ->setMethods(['getShopUrl'])
            ->disableOriginalConstructor()->getMock();
        $oMockConfig->method('getShopUrl')->willReturn('https://someshop.example/');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetLang')->willReturn($oMockLang);
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oMockConfig);

        $oFcPayOneAjax = $this->_fcpoGetAjax($oFcPoHelper);

        $aCalculation = [
            '1' => [
                'Amount' => '10.00',
                'Duration' => '6',
                'EffectiveInterestRate' => '1.0',
                'InterestRate' => '1.0',
                'TotalAmount' => '60.00',
                'Currency' => 'EUR',
                'StandardCreditInformationUrl' => $sCreditInfoUrl,
                'Months' => [],
            ],
        ];

        $sHtml = $oFcPayOneAjax->fcpoParseCalculation2Html($aCalculation);

        $this->assertStringContainsString('&loadurl=' . urlencode($sCreditInfoUrl), $sHtml);
        $this->assertStringNotContainsString('login=1', $sHtml);
    }

    public function testFcpoUpdateUser_MissingValues()
    {
        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['save'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->expects($this->once())->method('save');
        $oMockUser->oxuser__oxfon = new Field('someFon');

        $oFcPayOneAjax = $this->_fcpoGetAjaxWithBasketUser($oMockUser);
        $oFcPayOneAjax->_fcpoUpdateUser(json_encode(['birthday' => '1980-01-01']));

        $this->assertEquals('1980-01-01', $oMockUser->oxuser__oxbirthdate->value);
        $this->assertEquals('someFon', $oMockUser->oxuser__oxfon->value);
    }

    /**
     * @doesNotPerformAssertions
     */
    public function testFcpoUpdateUser_NoUser()
    {
        $oFcPayOneAjax = $this->_fcpoGetAjaxWithBasketUser(false);
        $oFcPayOneAjax->_fcpoUpdateUser(json_encode(['birthday' => '1980-01-01']));
    }

    /**
     * @doesNotPerformAssertions
     */
    public function testFcpoUpdateUser_NoArray()
    {
        $oFcPayOneAjax = $this->_fcpoGetAjaxWithBasketUser(false);
        $oFcPayOneAjax->_fcpoUpdateUser('"someString"');
    }

    /**
     * Returns the ajax controller without running the constructor which handles the request
     *
     * @param FcPoHelper $oFcPoHelper
     * @return FcPayOneAjax
     */
    protected function _fcpoGetAjax($oFcPoHelper)
    {
        $oFcPayOneAjax = $this->getMockBuilder(FcPayOneAjax::class)
            ->setMethods(['fcpoPoPopup'])
            ->disableOriginalConstructor()->getMock();
        $this->invokeSetAttribute($oFcPayOneAjax, '_oFcPoHelper', $oFcPoHelper);

        return $oFcPayOneAjax;
    }

    /**
     * Returns the ajax controller prepared for the creation of an Apple Pay session
     *
     * @param string $sCertificate
     * @param string $sKey
     * @return FcPayOneAjax
     */
    protected function _fcpoGetAjaxForAplSession($sCertificate, $sKey)
    {
        $oMockLang = $this->getMockBuilder(Language::class)
            ->setMethods(['translateString'])
            ->disableOriginalConstructor()->getMock();
        $oMockLang->method('translateString')->willReturn('someTranslation');

        $oMockConfig = $this->getMockBuilder(Config::class)
            ->setMethods(['getConfigParam'])
            ->disableOriginalConstructor()->getMock();
        $aConfig = ['sFCPOAplCertificate' => $sCertificate, 'sFCPOAplKey' => $sKey];
        $oMockConfig->method('getConfigParam')->willReturnCallback(function ($sName) use ($aConfig) {
            return $aConfig[$sName] ?? null;
        });

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetLang')->willReturn($oMockLang);
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oMockConfig);
        $oFcPoHelper->method('fcpoGetViewConfig')->willReturn(oxNew(ViewConfig::class));

        return $this->_fcpoGetAjax($oFcPoHelper);
    }

    /**
     * Returns the ajax controller with the given user in the session basket
     *
     * @param User|false $oUser
     * @return FcPayOneAjax
     */
    protected function _fcpoGetAjaxWithBasketUser($oUser)
    {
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

        return $this->_fcpoGetAjax($oFcPoHelper);
    }
}
