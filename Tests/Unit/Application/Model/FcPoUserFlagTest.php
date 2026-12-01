<?php

namespace Fatchip\PayOne\Tests\Unit;

use Doctrine\DBAL\Connection;
use Fatchip\PayOne\Application\Model\FcPoUserFlag;

class FcPoUserFlagTest extends FcBaseUnitTestCase
{
    public function testFcpoGetMessageFromDb_NoMessageFound()
    {
        $oFcPoUserFlag = $this->getMockBuilder(FcPoUserFlag::class)
            ->setMethods(['getLanguage'])
            ->disableOriginalConstructor()->getMock();

        $oMockDb = $this->getMockBuilder(Connection::class)
            ->disableOriginalConstructor()->getMock();
        $oMockDb->method('fetchOne')->willReturn(false);

        $this->invokeSetAttribute($oFcPoUserFlag, '_oFcPoDb', $oMockDb);
        $this->invokeSetAttribute($oFcPoUserFlag, '_sAssignId', 'someAssignId');

        $this->assertSame('', $this->invokeMethod($oFcPoUserFlag, '_fcpoGetMessageFromDb'));
    }

    public function testFcpoGetMessageFromDb_MessageFound()
    {
        $oFcPoUserFlag = $this->getMockBuilder(FcPoUserFlag::class)
            ->setMethods(['getLanguage'])
            ->disableOriginalConstructor()->getMock();

        $oMockDb = $this->getMockBuilder(Connection::class)
            ->disableOriginalConstructor()->getMock();
        $oMockDb->method('fetchOne')->willReturn('someMessage');

        $this->invokeSetAttribute($oFcPoUserFlag, '_oFcPoDb', $oMockDb);
        $this->invokeSetAttribute($oFcPoUserFlag, '_sAssignId', 'someAssignId');

        $this->assertSame('someMessage', $this->invokeMethod($oFcPoUserFlag, '_fcpoGetMessageFromDb'));
    }
}
