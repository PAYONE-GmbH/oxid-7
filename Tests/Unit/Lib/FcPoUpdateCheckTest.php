<?php

namespace Fatchip\PayOne\Tests\Unit\Lib;

use Fatchip\PayOne\Lib\FcPoUpdateCheck;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;

/**
 * Test double: no network, cache in memory, controllable time
 */
class FcPoUpdateCheckDouble extends FcPoUpdateCheck
{
    public int $iRequests = 0;
    public ?array $aStored = null;
    public int $iTime = 1800000000;

    public function __construct(string $sInstalledVersion, public array $aResponses = [])
    {
        parent::__construct($sInstalledVersion);
    }

    protected function _fcpoRequestJson(string $sUrl): ?array
    {
        $this->iRequests++;
        return $this->aResponses[$sUrl] ?? null;
    }

    protected function _fcpoReadCache(): ?array
    {
        if ($this->aStored === null || $this->aStored['checked'] < $this->iTime - self::CACHE_LIFETIME) {
            return null;
        }
        return ['version' => $this->aStored['version']];
    }

    protected function _fcpoWriteCache(?string $sVersion): void
    {
        $this->aStored = ['version' => $sVersion, 'checked' => $this->iTime];
    }
}

class FcPoUpdateCheckTest extends FcBaseUnitTestCase
{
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
        $oCheck = new FcPoUpdateCheckDouble('1.6.0', [FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v1.7.0']]);
        $this->assertSame('1.7.0', $oCheck->fcpoGetAvailableUpdate());
    }

    public function testSameReleaseIsNotReported(): void
    {
        $oCheck = new FcPoUpdateCheckDouble('1.6.0', [FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v1.6.0']]);
        $this->assertSame('', $oCheck->fcpoGetAvailableUpdate());
    }

    public function testPrereleaseIsIgnoredAndTagsAreUsed(): void
    {
        $oCheck = new FcPoUpdateCheckDouble('1.6.0', [
            FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v2.0.0', 'prerelease' => true],
            FcPoUpdateCheck::TAGS_API_URL => [['name' => 'v1.6.0'], ['name' => '1.10.0'], ['name' => 'v1.6.1']],
        ]);
        $this->assertSame('1.10.0', $oCheck->fcpoGetAvailableUpdate());
    }

    public function testFailedRequestShowsNothingAndIsCached(): void
    {
        $oCheck = new FcPoUpdateCheckDouble('1.6.0');
        $this->assertSame('', $oCheck->fcpoGetAvailableUpdate());
        $this->assertSame('', $oCheck->fcpoGetAvailableUpdate());
        $this->assertSame(2, $oCheck->iRequests); // release + tags once, then cache
    }

    public function testResultIsCachedForOneDay(): void
    {
        $oCheck = new FcPoUpdateCheckDouble('1.6.0', [FcPoUpdateCheck::RELEASE_API_URL => ['tag_name' => 'v1.7.0']]);
        $oCheck->fcpoGetAvailableUpdate();
        $oCheck->fcpoGetAvailableUpdate();
        $this->assertSame(1, $oCheck->iRequests);

        $oCheck->iTime += FcPoUpdateCheck::CACHE_LIFETIME + 1;
        $oCheck->fcpoGetAvailableUpdate();
        $this->assertSame(2, $oCheck->iRequests);
    }

    public function testOnlyFixedUrlsAreRequested(): void
    {
        $oCheck = new FcPoUpdateCheck('1.6.0');
        $this->assertNull($this->invokeMethod($oCheck, '_fcpoRequestJson', ['https://example.com/']));
    }
}
