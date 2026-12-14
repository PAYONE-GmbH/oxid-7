<?php

namespace Fatchip\PayOne\Tests\Unit\Lib;

use Fatchip\PayOne\Lib\FcPoUpdateCheck;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;

class FcPoUpdateCheckTest extends FcBaseUnitTestCase
{
    private string $sCacheDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sCacheDir = sys_get_temp_dir() . '/fcpo_update_check_' . uniqid() . '/';
    }

    protected function tearDown(): void
    {
        @unlink($this->sCacheDir . FcPoUpdateCheck::CACHE_FILENAME);
        @rmdir($this->sCacheDir);
        parent::tearDown();
    }

    /**
     * @param array<string, array|null> $aResponses responses by url
     */
    private function getCheck(string $sInstalled, array $aResponses, ?int &$iCalls = 0): FcPoUpdateCheck
    {
        $iCalls = 0;
        $oCheck = $this->getMockBuilder(FcPoUpdateCheck::class)
            ->setConstructorArgs([$this->sCacheDir, $sInstalled])
            ->onlyMethods(['_fcpoRequestJson'])
            ->getMock();
        $oCheck->method('_fcpoRequestJson')->willReturnCallback(
            function (string $sUrl) use ($aResponses, &$iCalls) {
                $iCalls++;
                return $aResponses[$sUrl] ?? null;
            }
        );

        return $oCheck;
    }

    public function testNormalizeVersion(): void
    {
        $this->assertSame('1.6.0', FcPoUpdateCheck::fcpoNormalizeVersion('v1.6.0'));
        $this->assertSame('1.0.0', FcPoUpdateCheck::fcpoNormalizeVersion('1.0.0'));
        $this->assertNull(FcPoUpdateCheck::fcpoNormalizeVersion('1.6.0-beta'));
        $this->assertNull(FcPoUpdateCheck::fcpoNormalizeVersion('<script>'));
        $this->assertNull(FcPoUpdateCheck::fcpoNormalizeVersion(null));
        $this->assertNull(FcPoUpdateCheck::fcpoNormalizeVersion(['1.6.0']));
    }

    public function testNewerReleaseIsReported(): void
    {
        $oCheck = $this->getCheck('1.6.0', [FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v1.7.0']]);
        $this->assertSame('1.7.0', $oCheck->fcpoGetAvailableUpdate());
    }

    public function testSameOrOlderReleaseIsNotReported(): void
    {
        $oCheck = $this->getCheck('1.6.0', [FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v1.6.0']]);
        $this->assertSame('', $oCheck->fcpoGetAvailableUpdate());
    }

    public function testPrereleaseIsIgnoredAndTagsAreUsed(): void
    {
        $oCheck = $this->getCheck('1.6.0', [
            FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v2.0.0', 'prerelease' => true],
            FcPoUpdateCheck::TAGS_API_URL => [['name' => 'v1.6.0'], ['name' => '1.10.0'], ['name' => 'v1.6.1']],
        ]);
        $this->assertSame('1.10.0', $oCheck->fcpoGetAvailableUpdate());
    }

    public function testFailedRequestShowsNothing(): void
    {
        $oCheck = $this->getCheck('1.6.0', []);
        $this->assertSame('', $oCheck->fcpoGetAvailableUpdate());
    }

    public function testResultIsCached(): void
    {
        $iCalls = 0;
        $oCheck = $this->getCheck('1.6.0', [FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v1.7.0']], $iCalls);
        $oCheck->fcpoGetAvailableUpdate();
        $oCheck->fcpoGetAvailableUpdate();
        $this->assertSame(1, $iCalls);
    }

    public function testFailedRequestIsCachedToo(): void
    {
        $iCalls = 0;
        $oCheck = $this->getCheck('1.6.0', [], $iCalls);
        $oCheck->fcpoGetAvailableUpdate();
        $oCheck->fcpoGetAvailableUpdate();
        $this->assertSame(2, $iCalls); // release + tags once, then cache
    }

    public function testExpiredCacheIsRefreshed(): void
    {
        $iCalls = 0;
        $oCheck = $this->getCheck('1.6.0', [FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v1.7.0']], $iCalls);
        $oCheck->fcpoGetAvailableUpdate();
        touch($this->sCacheDir . FcPoUpdateCheck::CACHE_FILENAME, time() - FcPoUpdateCheck::CACHE_LIFETIME - 10);
        clearstatcache();
        $oCheck->fcpoGetAvailableUpdate();
        $this->assertSame(2, $iCalls);
    }
}
