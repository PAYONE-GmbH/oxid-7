<?php

/**
 * PAYONE OXID Connector is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * PAYONE OXID Connector is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with PAYONE OXID Connector.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @link      http://www.payone.de
 * @copyright (C) Payone GmbH
 * @version   OXID eShop CE
 */

namespace Fatchip\PayOne\Lib;

use OxidEsales\Eshop\Core\Curl;
use OxidEsales\Eshop\Core\Registry;
use Throwable;

/**
 * Checks on GitHub whether a newer version of the module has been released.
 *
 * Uses the shop's own Curl class and stores the result in the shop configuration. The request target is fixed,
 * only HTTPS is used and redirects are not followed. The result is cached for one day,
 * failed requests are cached as well, so the admin area never waits for GitHub more than once a day.
 */
class FcPoUpdateCheck
{
    public const RELEASE_API_URL = 'https://api.github.com/repos/PAYONE-GmbH/oxid-7/releases/latest';
    public const TAGS_API_URL = 'https://api.github.com/repos/PAYONE-GmbH/oxid-7/tags?per_page=100';
    public const RELEASES_PAGE_URL = 'https://github.com/PAYONE-GmbH/oxid-7/releases';
    public const CACHE_CONFIG_VAR = 'aFCPOUpdateCheck';
    public const CACHE_LIFETIME = 86400;
    public const REQUEST_TIMEOUT = 3;
    public const MAX_RESPONSE_SIZE = 1048576;

    /**
     * @param string $sInstalledVersion version of the installed module
     */
    public function __construct(
        protected string $sInstalledVersion
    ) {
    }

    /**
     * Returns the newer version if one is available, otherwise an empty string
     *
     * @return string
     */
    public function fcpoGetAvailableUpdate(): string
    {
        $sInstalled = self::fcpoNormalizeVersion($this->sInstalledVersion);
        $sLatest = $this->fcpoGetLatestVersion();
        if ($sInstalled === null || $sLatest === null) {
            return '';
        }

        return version_compare($sLatest, $sInstalled, '>') ? $sLatest : '';
    }

    /**
     * Returns the latest released version, from the stored result if it is recent enough
     *
     * @return string|null
     */
    public function fcpoGetLatestVersion(): ?string
    {
        $aCache = $this->_fcpoReadCache();
        if ($aCache !== null) {
            return $aCache['version'];
        }

        try {
            $sVersion = $this->_fcpoFetchLatestVersion();
        } catch (Throwable) {
            $sVersion = null;
        }
        $this->_fcpoWriteCache($sVersion);

        return $sVersion;
    }

    /**
     * Turns a tag name like "v1.6.0" or "1.6.0" into "1.6.0", anything else into null
     *
     * @param mixed $mTag
     * @return string|null
     */
    public static function fcpoNormalizeVersion(mixed $mTag): ?string
    {
        if (!is_string($mTag)) {
            return null;
        }

        return preg_match('/^v?(\d{1,4}\.\d{1,4}\.\d{1,4})$/', trim($mTag), $aMatches) ? $aMatches[1] : null;
    }

    /**
     * Requests the latest release, falls back to the highest tag if no release is published
     *
     * @return string|null
     */
    protected function _fcpoFetchLatestVersion(): ?string
    {
        $aRelease = $this->_fcpoRequestJson(self::RELEASE_API_URL);
        if (is_array($aRelease) && empty($aRelease['draft']) && empty($aRelease['prerelease'])) {
            $sVersion = self::fcpoNormalizeVersion($aRelease['tag_name'] ?? null);
            if ($sVersion !== null) {
                return $sVersion;
            }
        }

        $aTags = $this->_fcpoRequestJson(self::TAGS_API_URL);
        if (!is_array($aTags)) {
            return null;
        }

        $sHighest = null;
        foreach ($aTags as $aTag) {
            $sVersion = self::fcpoNormalizeVersion(is_array($aTag) ? ($aTag['name'] ?? null) : null);
            if ($sVersion !== null && ($sHighest === null || version_compare($sVersion, $sHighest, '>'))) {
                $sHighest = $sVersion;
            }
        }

        return $sHighest;
    }

    /**
     * Performs a GET request with the shop's Curl class to one of the fixed GitHub API urls
     *
     * @param string $sUrl
     * @return array|null
     */
    protected function _fcpoRequestJson(string $sUrl): ?array
    {
        if (!in_array($sUrl, [self::RELEASE_API_URL, self::TAGS_API_URL], true)) {
            return null;
        }

        $oCurl = $this->_fcpoGetCurl();
        $oCurl->setMethod('GET');
        $oCurl->setUrl($sUrl);
        $oCurl->setHeader([
            'Accept: application/vnd.github+json',
            'User-Agent: payone-oxid-7-update-check',
        ]);
        $oCurl->setOption('CURLOPT_PROTOCOLS', CURLPROTO_HTTPS);
        $oCurl->setOption('CURLOPT_FOLLOWLOCATION', false);
        $oCurl->setOption('CURLOPT_SSL_VERIFYPEER', true);
        $oCurl->setOption('CURLOPT_SSL_VERIFYHOST', 2);
        $oCurl->setOption('CURLOPT_CONNECTTIMEOUT', self::REQUEST_TIMEOUT);
        $oCurl->setOption('CURLOPT_TIMEOUT', self::REQUEST_TIMEOUT);
        $oCurl->setOption('CURLOPT_MAXFILESIZE', self::MAX_RESPONSE_SIZE);

        // throws a StandardException on curl errors, handled by the caller
        $mBody = $oCurl->execute();

        if ((int)$oCurl->getStatusCode() !== 200 || !is_string($mBody) || strlen($mBody) > self::MAX_RESPONSE_SIZE) {
            return null;
        }

        $mData = json_decode($mBody, true);

        return is_array($mData) ? $mData : null;
    }

    /**
     * Returns a new instance of the shop's Curl class
     *
     * @return Curl
     */
    protected function _fcpoGetCurl(): Curl
    {
        return oxNew(Curl::class);
    }

    /**
     * Returns the stored result from the shop configuration, null if there is none or it is older than one day
     *
     * @return array{version: string|null}|null
     */
    protected function _fcpoReadCache(): ?array
    {
        $mData = Registry::getConfig()->getShopConfVar(self::CACHE_CONFIG_VAR);
        if (!is_array($mData) || !array_key_exists('version', $mData) || !isset($mData['checked'])) {
            return null;
        }
        if ((int)$mData['checked'] < $this->_fcpoGetTime() - self::CACHE_LIFETIME) {
            return null;
        }

        return ['version' => self::fcpoNormalizeVersion($mData['version'])];
    }

    /**
     * Stores the result in the shop configuration
     *
     * @param string|null $sVersion
     * @return void
     */
    protected function _fcpoWriteCache(?string $sVersion): void
    {
        try {
            Registry::getConfig()->saveShopConfVar(
                'arr',
                self::CACHE_CONFIG_VAR,
                ['version' => $sVersion, 'checked' => $this->_fcpoGetTime()]
            );
        } catch (Throwable) {
            // the check is repeated on the next call
        }
    }

    /**
     * Returns the current time of the shop
     *
     * @return int
     */
    protected function _fcpoGetTime(): int
    {
        return (int)Registry::getUtilsDate()->getTime();
    }
}
