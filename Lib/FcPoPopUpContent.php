<?php
/**
 * PAYONE OXID Connector is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * PAYONE OXID Connector is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with PAYONE OXID Connector.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @link          http://www.payone.de
 * @copyright (C) Payone GmbH
 * @version       OXID eShop CE
 */

namespace Fatchip\PayOne\Lib;

use Exception;
use Fatchip\PayOne\Application\Helper\Payment;
use OxidEsales\Eshop\Core\Model\BaseModel;

/**
 * Helper script for displaying
 *
 * @author andre
 */
class FcPoPopUpContent extends BaseModel
{

    const UNZER_CREDIT_INFO_URL_RESOURCE = 'UnzerStandardCreditInformation';
    const UNZER_SEPA_AGREEMENT_RESOURCE = 'UnzerSepaAgreement';

    /**
     * Helper object
     *
     * @var FcPoHelper
     */
    protected FcPoHelper $_oFcPoHelper;

    /**
     * url to be fetched
     *
     * @var string
     */
    protected string $_sUrl;

    /**
     * Flag that indicates, that login should be used
     *
     * @var bool
     */
    protected bool $_blUseLogin;

    /**
     * Flag if fetched content should be returned with pdf header
     *
     * @var bool
     */
    protected bool $_blPdfHeader;

    /**
     * Duration for installment
     *
     * @var string
     */
    protected string $_sDuration;

    /**
     * Initialization
     *
     * @param string $sResource
     * @param string $sUrl
     * @param string $sDuration
     * @param bool $blPdfHeader
     * @param bool $blUseLogin
     */
    public function __construct(string $sResource, string $sUrl, string $sDuration, bool $blPdfHeader = true, bool $blUseLogin = false)
    {
        parent::__construct();
        $this->_oFcPoHelper = new FcPoHelper();
        $this->_sUrl = $this->_fcpoParseRequest($sResource, $sUrl);
        $this->_blUseLogin = $blUseLogin;
        $this->_blPdfHeader = $blPdfHeader;
        $this->_sDuration = (string)(int)$sDuration;
    }

    /**
     * Fetch and return content
     *
     * @return string
     */
    public function fcpo_fetch_content(): string
    {
        if (empty($this->_sUrl)) {
            return $this->_fcpoReturnErrorMessage('Document loading failed : Invalid URL.');
        }

        $resCurl = curl_init();
        $sUrl = $this->_sUrl
            . (!empty($this->_sDuration) ? "&duration=".$this->_sDuration : '');

        curl_setopt($resCurl, CURLOPT_URL, $sUrl);
        curl_setopt($resCurl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($resCurl, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($resCurl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($resCurl, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);

        if ($this->_blUseLogin) {
            $aCredentials = $this->_fcpoGetPayolutionCredentials();
            curl_setopt($resCurl, CURLOPT_USERPWD, $aCredentials['user'] . ':' . $aCredentials['pass']);
        }

        $blCurlError = false;
        try {
            $sContent = curl_exec($resCurl);
            $mInfo = curl_getinfo($resCurl);
            if ($mInfo['http_code'] == '401') {
                $blCurlError = true;
                $sContent = $this->_fcpoReturnErrorMessage('Authentication failure! Please check your credentials in Unzer settings.');
            }

        } catch (Exception $oEx) {
            $blCurlError = true;
            $sContent = $this->_fcpoReturnErrorMessage($oEx->getMessage());
        }
        curl_close($resCurl);

        if ($this->_blPdfHeader && !$blCurlError) {
            header('Content-Type: application/pdf');
        }

        return $sContent;
    }

    /**
     * Returns configured credentials
     *
     * @return array
     */
    protected function _fcpoGetPayolutionCredentials(): array
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $aCredentials = [];
        $aCredentials['user'] = (string)$oConfig->getConfigParam('sFCPOPayolutionAuthUser');
        $aCredentials['pass'] = (string)$oConfig->getConfigParam('sFCPOPayolutionAuthSecret');

        return $aCredentials;
    }

    /**
     * Formats error message to be displayed in a error box
     *
     * @param string $sMessage
     * @return string
     */
    protected function _fcpoReturnErrorMessage(string $sMessage): string
    {
        $sMessage = utf8_encode($sMessage);
        $sReturn = '<p class="payolution_message_error">';
        $sReturn .= $sMessage;

        return $sReturn . '</p>';
    }

    /**
     * @param string $sRequestedResource
     * @return array
     */
    protected function _fcpoGetRequestMeta(string $sRequestedResource)
    {
        /** @var Payment $oFcpoHelper */
        $oFcpoHelper = new Payment();

        $aRequestMeta = [
            self::UNZER_CREDIT_INFO_URL_RESOURCE => [
                'type' => 'regexp',
                'meta' => '/^https:\/\/(test-)?payment\.paylater\.unzer\.com\/payolution-payment\/rest\/query\/customerinfo\/pdf\?trxId=.+$/'
            ],
            self::UNZER_SEPA_AGREEMENT_RESOURCE => [
                'type' => 'url',
                'meta' => $oFcpoHelper->getUnzerSepaAgreement()
            ],
        ];

        return isset($aRequestMeta[$sRequestedResource]) ? $aRequestMeta[$sRequestedResource] : [];
    }

    /**
     * @param string $sResource
     * @param string $sUrl
     * @return string
     */
    protected function _fcpoParseRequest(string $sResource, string $sUrl)
    {
        if (empty($sResource) || empty($sUrl)) {
            return '';
        }

        $aMetaRequest = $this->_fcpoGetRequestMeta($sResource);

        if (empty($aMetaRequest)) {
            return '';
        }

        switch ($aMetaRequest['type']) {
            case 'regexp':
                if (!preg_match($aMetaRequest['meta'], $sUrl)) {
                    return '';
                }
                return $this->_fcpoIsCreditInformationUrlOfSession($sUrl) ? $sUrl : '';
            case 'url':
                return ($aMetaRequest['meta'] == $sUrl) ? $sUrl : '';
        }

        return '';
    }

    /**
     * Checks if the url was delivered to the current session by the installment calculation
     *
     * @param string $sUrl
     * @return bool
     */
    protected function _fcpoIsCreditInformationUrlOfSession(string $sUrl): bool
    {
        $aUrls = $this->_oFcPoHelper->fcpoGetSessionVariable('fcpoUnzerCreditInfoUrls');

        return is_array($aUrls) && in_array($sUrl, $aUrls, true);
    }

}
