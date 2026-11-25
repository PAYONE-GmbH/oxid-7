<?php

namespace Fatchip\PayOne\Tests\Unit\Application\Controller;

use Fatchip\PayOne\Core\FcPoMandateDownload;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Application\Model\User;

class FcPoMandateDownloadTest extends FcBaseUnitTestCase
{
    public function testFcpoGetMandateQuery_User()
    {
        $oQuery = $this->_fcpoGetMandateQuery(true, 'someOrderId', '');

        $this->assertNotNull($oQuery);
        $this->assertEquals(['sOxid' => 'someOrderId', 'sUserId' => 'someUserId'], $oQuery->getParameters());
    }

    public function testFcpoGetMandateQuery_UserLatestOrder()
    {
        $oQuery = $this->_fcpoGetMandateQuery(true, '', '');

        $this->assertNotNull($oQuery);
        $this->assertEquals(['sUserId' => 'someUserId'], $oQuery->getParameters());
    }

    public function testFcpoGetMandateQuery_GuestWithoutSessionOrder()
    {
        $this->assertNull($this->_fcpoGetMandateQuery(false, 'someOrderId', ''));
    }

    public function testFcpoGetMandateQuery_GuestOtherOrder()
    {
        $this->assertNull($this->_fcpoGetMandateQuery(false, 'otherOrderId', 'someOrderId'));
    }

    public function testFcpoGetMandateQuery_GuestSessionOrder()
    {
        $oQuery = $this->_fcpoGetMandateQuery(false, 'someOrderId', 'someOrderId');

        $this->assertNotNull($oQuery);
        $this->assertEquals(['sOxid' => 'someOrderId'], $oQuery->getParameters());
    }

    public function testFcpoGetMandateQuery_GuestNoRequestedOrder()
    {
        $oQuery = $this->_fcpoGetMandateQuery(false, '', 'someOrderId');

        $this->assertNotNull($oQuery);
        $this->assertEquals(['sOxid' => 'someOrderId'], $oQuery->getParameters());
    }

    /**
     * Calls _fcpoGetMandateQuery for a logged in user or a guest
     *
     * @param bool $blLoggedIn
     * @param string $sRequestedOrderId
     * @param string $sSessionOrderId
     * @return mixed
     */
    protected function _fcpoGetMandateQuery($blLoggedIn, $sRequestedOrderId, $sSessionOrderId)
    {
        $oMockUser = false;
        if ($blLoggedIn) {
            $oMockUser = $this->getMockBuilder(User::class)
                ->setMethods(['getId'])
                ->disableOriginalConstructor()->getMock();
            $oMockUser->method('getId')->willReturn('someUserId');
        }

        $oFcPoMandateDownload = $this->getMockBuilder(FcPoMandateDownload::class)
            ->setMethods(['getUser'])
            ->disableOriginalConstructor()->getMock();
        $oFcPoMandateDownload->method('getUser')->willReturn($oMockUser);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetPdoDb')->willReturn(oxNew(FcPoHelper::class)->fcpoGetPdoDb());
        $oFcPoHelper->method('fcpoGetRequestParameter')->willReturn($sRequestedOrderId);
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturn($sSessionOrderId);
        $this->invokeSetAttribute($oFcPoMandateDownload, '_oFcPoHelper', $oFcPoHelper);

        return $this->invokeMethod($oFcPoMandateDownload, '_fcpoGetMandateQuery');
    }
}
