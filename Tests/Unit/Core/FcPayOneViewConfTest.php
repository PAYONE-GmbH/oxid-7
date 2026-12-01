<?php

namespace Fatchip\PayOne\Tests\Unit\Application\Controller;

use Fatchip\PayOne\Application\Helper\Payment as FcPayonePaymentHelper;
use Fatchip\PayOne\Application\Helper\PayPal as FcPayonePayPalHelper;
use Fatchip\PayOne\Application\Helper\Redirect as FcPayoneRedirectHelper;
use Fatchip\PayOne\Application\Model\FcPoErrorMapping;
use Fatchip\PayOne\Core\FcPayOneViewConf;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Application\Model\Address;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Language;
use OxidEsales\Eshop\Core\Session;
use OxidEsales\Eshop\Core\Theme;
use OxidEsales\Eshop\Core\UtilsObject;

class FcPayOneViewConfTest extends FcBaseUnitTestCase
{
    public function testFcpoGetModulePath()
    {
        $oFcPayOneViewConf = $this->getMockBuilder(FcPayOneViewConf::class)
            ->setMethods(['getModulePath'])
            ->disableOriginalConstructor()->getMock();

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('payone-gmbh/oxid-7', $oFcPayOneViewConf->fcpoGetModulePath());
    }

    public function testFcpoGetModuleUrl()
    {
        $oFcPayOneViewConf = $this->getMockBuilder(FcPayOneViewConf::class)
            ->setMethods(['getModuleUrl'])
            ->disableOriginalConstructor()->getMock();

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('payone-gmbh/oxid-7', $oFcPayOneViewConf->fcpoGetModuleUrl());
    }

    public function testFcpoGetHostedPayoneJs()
    {
        $oFcPayOneViewConf = new FcPayOneViewConf();
        $this->assertEquals('https://secure.pay1.de/client-api/js/v1/payone_hosted_min.js', $oFcPayOneViewConf->fcpoGetHostedPayoneJs());
    }

    public function testFcpoGetIframeMappings()
    {
        $aMockMappings = ['some', 'mapping'];

        $oMockErrorMapping = $this->getMockBuilder(FcPoErrorMapping::class)
            ->setMethods(['fcpoGetExistingMappings'])
            ->disableOriginalConstructor()->getMock();
        $oMockErrorMapping->method('fcpoGetExistingMappings')->willReturn($aMockMappings);

        $oFcPayOneViewConf = new FcPayOneViewConf();

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockErrorMapping);
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals($aMockMappings, $oFcPayOneViewConf->fcpoGetIframeMappings());
    }

    public function testFcpoGetLangAbbrById()
    {
        $oMockLang = $this->getMockBuilder(Language::class)
            ->setMethods(['getLanguageAbbr'])
            ->disableOriginalConstructor()->getMock();
        $oMockLang->method('getLanguageAbbr')->willReturn('someAbbr');

        $oFcPayOneViewConf = new FcPayOneViewConf();

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetLang')->willReturn($oMockLang);
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('someAbbr', $oFcPayOneViewConf->fcpoGetLangAbbrById('someId'));
    }

    public function testFcpoGetActiveThemePath()
    {
        $oFcPayOneViewConf = new FcPayOneViewConf();

        $oMockTheme = $this->getMockBuilder(Theme::class)
            ->setMethods(['getActiveThemeId', 'getInfo'])
            ->disableOriginalConstructor()->getMock();
        $oMockTheme->method('getActiveThemeId')->willReturn('someInheritedThemeId');
        $oMockTheme->method('getInfo')->willReturn('apex');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockTheme);
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('apex', $oFcPayOneViewConf->fcpoGetActiveThemePath());
    }

    public function testFcpoUserHasSalutation()
    {
        $oFcPayOneViewConf = new FcPayOneViewConf();

        $oMockAddress = $this->getMockBuilder(Address::class)
            ->setMethods(['load'])
            ->disableOriginalConstructor()->getMock();
        $oMockAddress->oxaddress__oxsal = new Field('MR');

        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['getSelectedAddress'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->method('getSelectedAddress')->willReturn($oMockAddress);
        $oMockUser->oxuser__oxsal = new Field('MR');

        $oMockBasket = $this->getMockBuilder(Basket::class)
            ->setMethods(['getBasketUser'])
            ->disableOriginalConstructor()->getMock();
        $oMockBasket->method('getBasketUser')->willReturn($oMockUser);

        $oMockSession = $this->getMockBuilder(Session::class)
            ->setMethods(['getBasket'])
            ->disableOriginalConstructor()->getMock();
        $oMockSession->method('getBasket')->willReturn($oMockBasket);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oMockSession);
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals(true, $oFcPayOneViewConf->fcpoUserHasSalutation());
    }

    public function testFcpoCanDisplayPayPalExpressV2Button()
    {
        FcPayonePaymentHelper::destroyInstance();

        $oFcPayonePaymentHelper = $this->getMockBuilder(FcPayonePaymentHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPayonePaymentHelper->method('isPaymentMethodActive')->willReturn(true);

        UtilsObject::setClassInstance(FcPayonePaymentHelper::class, $oFcPayonePaymentHelper);

        $oFcPayOneViewConf = new FcPayOneViewConf();
        $result = $oFcPayOneViewConf->fcpoCanDisplayPayPalExpressV2Button();

        $this->assertTrue($result);

        UtilsObject::resetClassInstances();
        FcPayonePaymentHelper::destroyInstance();
    }

    public function testFcpoGetPayPalExpressV2GetButtonId()
    {
        FcPayonePayPalHelper::destroyInstance();

        $expected = "fcpoPayPalExpressV2Posi";

        $oPayPalHelper = $this->getMockBuilder(FcPayonePayPalHelper::class)->disableOriginalConstructor()->getMock();
        $oPayPalHelper->method('showBNPLButton')->willReturn(true);

        UtilsObject::setClassInstance(FcPayonePayPalHelper::class, $oPayPalHelper);

        $oFcPayOneViewConf = new FcPayOneViewConf();
        $result = $oFcPayOneViewConf->fcpoGetPayPalExpressV2GetButtonId("Posi");

        $this->assertEquals($expected, $result);

        UtilsObject::resetClassInstances();
        FcPayonePayPalHelper::destroyInstance();
    }

    public function testFcpoGetPayPalExpressV2Values()
    {
        FcPayonePayPalHelper::destroyInstance();

        $expected = "stringValue";

        $oFcPayonePayPalHelper = $this->getMockBuilder(FcPayonePayPalHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPayonePayPalHelper->method('getJavascriptUrl')->willReturn($expected);
        $oFcPayonePayPalHelper->method('getButtonColor')->willReturn($expected);
        $oFcPayonePayPalHelper->method('getButtonShape')->willReturn($expected);

        UtilsObject::setClassInstance(FcPayonePayPalHelper::class, $oFcPayonePayPalHelper);

        $oFcPayOneViewConf = new FcPayOneViewConf();

        $result = $oFcPayOneViewConf->fcpoGetPayPalExpressV2JavascriptUrl();
        $this->assertEquals($expected, $result);

        $result = $oFcPayOneViewConf->fcpoGetPayPalExpressButtonColor();
        $this->assertEquals($expected, $result);

        $result = $oFcPayOneViewConf->fcpoGetPayPalExpressButtonShape();
        $this->assertEquals($expected, $result);

        $result = $oFcPayOneViewConf->fcpoGetPayPalExpressV2JavascriptUrl();
        $this->assertEquals($expected, $result);

        UtilsObject::resetClassInstances();
        FcPayonePayPalHelper::destroyInstance();
    }

    public function testFcpoGetPayPalExpressSuccessUrl()
    {
        FcPayoneRedirectHelper::destroyInstance();

        $expected = "successUrl";

        $oFcPayoneRedirectHelper = $this->getMockBuilder(FcPayoneRedirectHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPayoneRedirectHelper->expects($this->once())
            ->method('getSuccessUrl')
            ->with(false, 'fcpoHandlePayPalExpressV2', false, false, '')
            ->willReturn($expected);

        UtilsObject::setClassInstance(FcPayoneRedirectHelper::class, $oFcPayoneRedirectHelper);

        $oFcPayOneViewConf = new FcPayOneViewConf();
        $result = $oFcPayOneViewConf->fcpoGetPayPalExpressSuccessUrl();
        $this->assertEquals($expected, $result);

        UtilsObject::resetClassInstances();
        FcPayoneRedirectHelper::destroyInstance();
    }

    public function testFcpoGetPayoneSecureEnvironment()
    {
        FcPayonePaymentHelper::destroyInstance();

        $expected = 'p';

        $oPaymentHelper = $this->getMockBuilder(FcPayonePaymentHelper::class)->disableOriginalConstructor()->getMock();
        $oPaymentHelper->method('isLiveMode')->willReturn(true);

        UtilsObject::setClassInstance(FcPayonePaymentHelper::class, $oPaymentHelper);

        $oFcPayOneViewConf = new FcPayOneViewConf();
        $result = $oFcPayOneViewConf->fcpoGetPayoneSecureEnvironment('test');

        $this->assertEquals($expected, $result);

        UtilsObject::resetClassInstances();
        FcPayonePaymentHelper::destroyInstance();
    }

    /**
     * Data provider for testFcpoIsValidAplFilename
     *
     * @return array
     */
    public function provideAplFilenames()
    {
        return [
            'certificate pem' => ['merchant_id.pem', true],
            'certificate crt' => ['merchant-id.crt', true],
            'certificate cer' => ['MerchantId.CER', true],
            'key' => ['merchant_id.key', true],
            'key with password' => ['merchant_id.key.pw', true],
            'multiple dots' => ['merchant.id.2024.key', true],
            'pw without key' => ['merchant_id.pw', false],
            'pw after other extension' => ['merchant_id.php.pw', false],
            'other extension' => ['merchant_id.php', false],
            'extension appended' => ['merchant_id.key.php', false],
            'without extension' => ['merchant_id', false],
            'sub directory' => ['sub/merchant_id.key', false],
            'parent directory' => ['../merchant_id.key', false],
            'leading dot' => ['.merchant_id.key', false],
            'space' => ['merchant id.key', false],
            'empty' => ['', false],
            'null' => [null, false],
        ];
    }

    /**
     * @dataProvider provideAplFilenames
     */
    public function testFcpoIsValidAplFilename($mFilename, $blExpected)
    {
        $oFcPayOneViewConf = oxNew(FcPayOneViewConf::class);

        $this->assertSame($blExpected, $oFcPayOneViewConf->fcpoIsValidAplFilename($mFilename));
    }

    public function testFcpoCertificateExists_InvalidFilename()
    {
        $oMockConfig = $this->getMockBuilder(\OxidEsales\Eshop\Core\Config::class)
            ->setMethods(['getConfigParam'])
            ->disableOriginalConstructor()->getMock();
        $oMockConfig->method('getConfigParam')->willReturn('../../../source/config.inc.php');

        $oFcPayOneViewConf = $this->getMockBuilder(FcPayOneViewConf::class)
            ->setMethods(['fcpoGetDataFilePath'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneViewConf->expects($this->never())->method('fcpoGetDataFilePath');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oMockConfig);
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertFalse($oFcPayOneViewConf->fcpoCertificateExists());
    }

    public function testFcpoGetDataDirPath()
    {
        $oFcPayOneViewConf = oxNew(FcPayOneViewConf::class);
        $oFacts = new \OxidEsales\Facts\Facts();

        $this->assertEquals($oFacts->getShopRootPath() . '/var/fcpayone/', $oFcPayOneViewConf->fcpoGetDataDirPath());
        $this->assertEquals($oFacts->getShopRootPath() . '/var/fcpayone/cert/', $oFcPayOneViewConf->fcpoGetCertDirPath());
    }

    public function testFcpoGetDataFilePath_MovesOldFile()
    {
        $sTmpDir = $this->_fcpoGetTmpDir();
        mkdir($sTmpDir . 'module/mandates', 0700, true);
        file_put_contents($sTmpDir . 'module/mandates/someMandate.pdf', 'someContent');

        $oFcPayOneViewConf = $this->_fcpoGetViewConfWithDirs($sTmpDir);
        $sPath = $oFcPayOneViewConf->fcpoGetDataFilePath('mandates', 'someMandate.pdf');

        $this->assertEquals($sTmpDir . 'data/mandates/someMandate.pdf', $sPath);
        $this->assertFileExists($sPath);
        $this->assertFileDoesNotExist($sTmpDir . 'module/mandates/someMandate.pdf');
        $this->assertEquals('0600', substr(sprintf('%o', fileperms($sPath)), -4));
        $this->assertEquals('0700', substr(sprintf('%o', fileperms($sTmpDir . 'data/mandates')), -4));

        $this->_fcpoRemoveDir($sTmpDir);
    }

    public function testFcpoGetDataFilePath_NoOldFile()
    {
        $sTmpDir = $this->_fcpoGetTmpDir();

        $oFcPayOneViewConf = $this->_fcpoGetViewConfWithDirs($sTmpDir);
        $sPath = $oFcPayOneViewConf->fcpoGetDataFilePath('cert', 'merchant_id.pem');

        $this->assertEquals($sTmpDir . 'data/cert/merchant_id.pem', $sPath);
        $this->assertDirectoryDoesNotExist($sTmpDir . 'data/cert');

        $this->_fcpoRemoveDir($sTmpDir);
    }

    public function testFcpoGetSecret()
    {
        $sTmpDir = $this->_fcpoGetTmpDir();

        $oFcPayOneViewConf = $this->_fcpoGetViewConfWithDirs($sTmpDir);
        $sSecret = $oFcPayOneViewConf->fcpoGetSecret();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $sSecret);
        $this->assertEquals('0600', substr(sprintf('%o', fileperms($sTmpDir . 'data/secret')), -4));
        $this->assertEquals($sSecret, $oFcPayOneViewConf->fcpoGetSecret());
        $this->assertEquals([], glob($sTmpDir . 'data/secret.*'));

        $this->_fcpoRemoveDir($sTmpDir);
    }

    public function testFcpoGetSecret_KeepsExistingSecret()
    {
        $sTmpDir = $this->_fcpoGetTmpDir();
        mkdir($sTmpDir . 'data', 0700);
        file_put_contents($sTmpDir . 'data/secret', "someExistingSecret\n");

        $oFcPayOneViewConf = $this->_fcpoGetViewConfWithDirs($sTmpDir);

        $this->assertEquals('someExistingSecret', $oFcPayOneViewConf->fcpoGetSecret());

        $this->_fcpoRemoveDir($sTmpDir);
    }

    public function testFcpoGetSecret_DirectoryNotWritable()
    {
        $sTmpDir = $this->_fcpoGetTmpDir();
        mkdir($sTmpDir . 'data', 0500);

        $oFcPayOneViewConf = $this->_fcpoGetViewConfWithDirs($sTmpDir);

        $sMessage = '';
        try {
            $oFcPayOneViewConf->fcpoGetSecret();
        } catch (\Exception $oEx) {
            $sMessage = $oEx->getMessage();
        }

        chmod($sTmpDir . 'data', 0700);
        $this->_fcpoRemoveDir($sTmpDir);

        $this->wrapAssertStringContainsString('Could not create the file', $sMessage);
    }

    public function testFcpoGetBNPLDeviceToken_GeneratesIdOncePerSession()
    {
        $oFcPayOneViewConf = new FcPayOneViewConf();

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSessionVariable')->with('fcpoBNPLDeviceId')->willReturn(null);
        $oFcPoHelper->method('fcpoGenerateUUIDv4')->willReturn('someUUID');
        $oFcPoHelper->expects($this->once())->method('fcpoSetSessionVariable')->with('fcpoBNPLDeviceId', 'someUUID');
        $oFcPoHelper->expects($this->never())->method('fcpoGetSession');
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('somePartner_someMerchant_someUUID', $oFcPayOneViewConf->fcpoGetBNPLDeviceToken('somePartner', 'someMerchant'));
    }

    public function testFcpoGetBNPLDeviceToken_UsesIdFromSession()
    {
        $oFcPayOneViewConf = new FcPayOneViewConf();

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSessionVariable')->with('fcpoBNPLDeviceId')->willReturn('storedUUID');
        $oFcPoHelper->expects($this->never())->method('fcpoGenerateUUIDv4');
        $oFcPoHelper->expects($this->never())->method('fcpoSetSessionVariable');
        $this->invokeSetAttribute($oFcPayOneViewConf, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('somePartner_someMerchant_storedUUID', $oFcPayOneViewConf->fcpoGetBNPLDeviceToken('somePartner', 'someMerchant'));
    }

    public function testFcpoGetForwardToken()
    {
        $oFcPayOneViewConf = $this->getMockBuilder(FcPayOneViewConf::class)
            ->setMethods(['fcpoGetSecret'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneViewConf->method('fcpoGetSecret')->willReturn('someSecret');

        $sExpected = hash_hmac('sha256', 'statusforward:someStatusmessageId', 'someSecret');
        $this->assertEquals($sExpected, $oFcPayOneViewConf->fcpoGetForwardToken('someStatusmessageId'));
        $this->assertNotEquals($sExpected, $oFcPayOneViewConf->fcpoGetForwardToken('otherStatusmessageId'));
    }

    /**
     * Returns a view config which uses directories below the given temp directory
     *
     * @param string $sTmpDir
     * @return FcPayOneViewConf
     */
    protected function _fcpoGetViewConfWithDirs($sTmpDir)
    {
        $oFcPayOneViewConf = $this->getMockBuilder(FcPayOneViewConf::class)
            ->setMethods(['fcpoGetDataDirPath', 'getModulePath'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneViewConf->method('fcpoGetDataDirPath')->willReturn($sTmpDir . 'data/');
        $oFcPayOneViewConf->method('getModulePath')->willReturn($sTmpDir . 'module/');

        return $oFcPayOneViewConf;
    }

    /**
     * @return string
     */
    protected function _fcpoGetTmpDir()
    {
        $sTmpDir = sys_get_temp_dir() . '/fcpo_test_' . bin2hex(random_bytes(8)) . '/';
        mkdir($sTmpDir, 0700);

        return $sTmpDir;
    }

    /**
     * @param string $sDir
     * @return void
     */
    protected function _fcpoRemoveDir($sDir)
    {
        $oFiles = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($oFiles as $oFile) {
            if ($oFile->isDir()) {
                rmdir($oFile->getPathname());
            } else {
                unlink($oFile->getPathname());
            }
        }
        rmdir($sDir);
    }
}
