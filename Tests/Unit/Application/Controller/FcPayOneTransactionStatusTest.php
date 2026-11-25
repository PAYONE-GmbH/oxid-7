<?php

namespace Fatchip\PayOne\Tests\Unit\Application\Controller;

use Exception;
use Fatchip\PayOne\Application\Controller\FcPayOneTransactionStatusBase;
use Fatchip\PayOne\Application\Controller\FcPayOneTransactionStatusForwarder;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Core\ViewConfig;

class FcPayOneTransactionStatusTest extends FcBaseUnitTestCase
{
    public function testIsKeyValid_RemembersShopsOfKey()
    {
        $oStatusBase = $this->_fcpoGetStatusBase(FcPayOneTransactionStatusBase::class, md5('keyOfShop1'));

        $this->invokeMethod($oStatusBase, '_isKeyValid');

        $this->assertEquals(['1', '3'], $this->_fcpoGetAttribute($oStatusBase, '_aKeyShopIds'));
    }

    public function testIsKeyValid_InvalidKey()
    {
        $oStatusBase = $this->_fcpoGetStatusBase(FcPayOneTransactionStatusBase::class, md5('otherKey'));

        $this->wrapExpectException(Exception::class);
        $this->invokeMethod($oStatusBase, '_isKeyValid');
    }

    public function testIsKeyValid_MissingKey()
    {
        $oStatusBase = $this->_fcpoGetStatusBase(FcPayOneTransactionStatusBase::class, '');

        $this->wrapExpectException(Exception::class);
        $this->invokeMethod($oStatusBase, '_isKeyValid');
    }

    public function testForwarderIsKeyValid_Token()
    {
        $sToken = oxNew(ViewConfig::class)->fcpoGetForwardToken('someStatusmessageId');
        $oForwarder = $this->_fcpoGetForwarder('someStatusmessageId', $sToken, '');

        $this->invokeMethod($oForwarder, '_isKeyValid');

        $this->assertEquals([], $this->_fcpoGetAttribute($oForwarder, '_aKeyShopIds'));
    }

    public function testForwarderIsKeyValid_TokenOfOtherMessage()
    {
        $sToken = oxNew(ViewConfig::class)->fcpoGetForwardToken('otherStatusmessageId');
        $oForwarder = $this->_fcpoGetForwarder('someStatusmessageId', $sToken, '');

        $this->wrapExpectException(Exception::class);
        $this->invokeMethod($oForwarder, '_isKeyValid');
    }

    public function testForwarderIsKeyValid_KeyForSingleMessage()
    {
        $oForwarder = $this->_fcpoGetForwarder('someStatusmessageId', '', md5('keyOfShop1'));

        $this->wrapExpectException(Exception::class);
        $this->invokeMethod($oForwarder, '_isKeyValid');
    }

    public function testForwarderIsKeyValid_KeyForQueue()
    {
        $oForwarder = $this->_fcpoGetForwarder('', '', md5('keyOfShop1'));

        $this->invokeMethod($oForwarder, '_isKeyValid');

        $this->assertEquals(['1', '3'], $this->_fcpoGetAttribute($oForwarder, '_aKeyShopIds'));
    }

    public function testForwarderIsKeyValid_QueueWithoutKey()
    {
        $oForwarder = $this->_fcpoGetForwarder('', '', '');

        $this->wrapExpectException(Exception::class);
        $this->invokeMethod($oForwarder, '_isKeyValid');
    }

    public function testForwarderGetProcessFilePath()
    {
        $oForwarder = $this->_fcpoGetForwarder('', '', '');

        $sExpected = oxNew(ViewConfig::class)->fcpoGetDataDirPath() . 'forwardprocess.txt';
        $this->assertEquals($sExpected, $this->invokeMethod($oForwarder, '_getProcessFilePath'));
    }

    /**
     * Returns a status object with three shops, shop 1 and 3 use the same key
     *
     * @param string $sClass
     * @param string $sPostedKey
     * @param array $aAddMethods
     * @return object
     */
    protected function _fcpoGetStatusBase($sClass, $sPostedKey, $aAddMethods = [])
    {
        $oStatus = $this->getMockBuilder($sClass)
            ->setMethods(array_merge(['_getPostedKey', '_getConfigParams', '_isCommandLineCall'], $aAddMethods))
            ->disableOriginalConstructor()->getMock();
        $oStatus->method('_isCommandLineCall')->willReturn(false);
        $oStatus->method('_getPostedKey')->willReturn($sPostedKey);
        $oStatus->method('_getConfigParams')->willReturnCallback(function ($sParam) {
            if ($sParam === 'sFCPOPortalKey') {
                return [1 => 'keyOfShop1', 2 => 'keyOfShop2', 3 => 'keyOfShop1'];
            }
            return [];
        });

        return $oStatus;
    }

    /**
     * Returns a forwarder with the given request values
     *
     * @param string $sStatusmessageId
     * @param string $sToken
     * @param string $sKey
     * @return FcPayOneTransactionStatusForwarder
     */
    protected function _fcpoGetForwarder($sStatusmessageId, $sToken, $sKey)
    {
        $oForwarder = $this->_fcpoGetStatusBase(
            FcPayOneTransactionStatusForwarder::class,
            $sKey,
            ['_getPostedStatusmessageId', '_getPostedToken']
        );
        $oForwarder->method('_getPostedStatusmessageId')->willReturn($sStatusmessageId);
        $oForwarder->method('_getPostedToken')->willReturn($sToken);

        return $oForwarder;
    }

    /**
     * Returns the value of a protected property
     *
     * @param object $oObject
     * @param string $sName
     * @return mixed
     */
    protected function _fcpoGetAttribute($oObject, $sName)
    {
        $oProperty = new \ReflectionProperty(get_class($oObject), $sName);
        $oProperty->setAccessible(true);

        return $oProperty->getValue($oObject);
    }
}
