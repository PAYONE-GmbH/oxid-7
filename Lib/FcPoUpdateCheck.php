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

use Throwable;

/**
 * Checks on GitHub whether a newer version of the module has been released.
 *
 * The request target is fixed, only HTTPS is used and redirects are not followed,
 * so no data of the request or the shop can change where the request goes.
 * The result is cached for one day, failed requests are cached as well,
 * so the admin area never waits for GitHub more than once a day.
 */
class FcPoUpdateCheck
{
    public const RELEASE_API_URL = 'https://api.github.com/repos/PAYONE-GmbH/oxid-7/releases/latest';
    public const TAGS_API_URL = 'https://api.github.com/repos/PAYONE-GmbH/oxid-7/tags?per_page=100';
    public const RELEASES_PAGE_URL = 'https://github.com/PAYONE-GmbH/oxid-7/releases';
    public const CACHE_FILENAME = 'latest_version.json';
    public const CACHE_LIFETIME = 86400;
    public const REQUEST_TIMEOUT = 3;
    public const MAX_RESPONSE_SIZE = 1048576;

    /**
     * @param string $sCacheDir         directory for the cache file, with trailing slash
     * @param string $sInstalledVersion version of the installed module
     */
    public function __construct(
        protected string $sCacheDir,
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
     * Returns the latest released version, from the cache if it is recent enough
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
     * Performs a GET request to one of the fixed GitHub API urls and decodes the JSON response
     *
     * @param string $sUrl
     * @return array|null
     */
    protected function _fcpoRequestJson(string $sUrl): ?array
    {
        if (!in_array($sUrl, [self::RELEASE_API_URL, self::TAGS_API_URL], true) || !function_exists('curl_init')) {
            return null;
        }

        $oCurl = curl_init($sUrl);
        curl_setopt_array($oCurl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => self::REQUEST_TIMEOUT,
            CURLOPT_TIMEOUT => self::REQUEST_TIMEOUT,
            CURLOPT_MAXFILESIZE => self::MAX_RESPONSE_SIZE,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'User-Agent: payone-oxid-7-update-check',
            ],
        ]);
        $mBody = curl_exec($oCurl);
        $iCode = (int)curl_getinfo($oCurl, CURLINFO_HTTP_CODE);
        curl_close($oCurl);

        if ($iCode !== 200 || !is_string($mBody) || strlen($mBody) > self::MAX_RESPONSE_SIZE) {
            return null;
        }

        $mData = json_decode($mBody, true);

        return is_array($mData) ? $mData : null;
    }

    /**
     * Returns the cached result if it is not older than the cache lifetime
     *
     * @return array{version: string|null}|null
     */
    protected function _fcpoReadCache(): ?array
    {
        $sFile = $this->sCacheDir . self::CACHE_FILENAME;
        if (!is_file($sFile) || filemtime($sFile) < time() - self::CACHE_LIFETIME) {
            return null;
        }

        $mData = json_decode((string)file_get_contents($sFile), true);
        if (!is_array($mData) || !array_key_exists('version', $mData)) {
            return null;
        }

        return ['version' => self::fcpoNormalizeVersion($mData['version'])];
    }

    /**
     * Stores the result, errors while writing are ignored
     *
     * @param string|null $sVersion
     * @return void
     */
    protected function _fcpoWriteCache(?string $sVersion): void
    {
        if (!is_dir($this->sCacheDir)) {
            @mkdir($this->sCacheDir, 0700, true);
        }

        @file_put_contents(
            $this->sCacheDir . self::CACHE_FILENAME,
            json_encode(['version' => $sVersion, 'checked' => time()])
        );
    }
}
