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

namespace Fatchip\PayOne\Core;

use Exception;
use Fatchip\PayOne\Application\Helper\PayPal;
use Fatchip\PayOne\Application\Helper\Redirect;
use Fatchip\PayOne\Application\Model\FcPayOnePayment;
use Fatchip\PayOne\Application\Model\FcPoErrorMapping;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Lib\FcPoUpdateCheck;
use Fatchip\PayOne\Application\Helper\Payment as PaymentHelper;
use OxidEsales\Eshop\Application\Model\Address;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\Payment;
use OxidEsales\Eshop\Core\Exception\LanguageNotFoundException;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\Theme;
use OxidEsales\Facts\Facts;
use Throwable;

use function Fatchip\PayOne\getShopBasePath;

class FcPayOneViewConf extends FcPayOneViewConf_parent
{
    /**
     * Name of the module folder
     *
     * @var string
     */
    protected string $_sModuleFolder = "payone-gmbh/oxid-7";

    /**
     * Helper object for dealing with different shop versions
     *
     * @var FcPoHelper
     */
    protected FcPoHelper $_oFcPoHelper;

    /**
     * Hosted credit card js url
     *
     * @var string
     */
    protected string $_sFcPoHostedJsUrl = 'https://secure.pay1.de/client-api/js/v1/payone_hosted_min.js';

    /**
     * List of handled themes and their belonging paths
     *
     * @var array
     */
    protected array $_aSupportedThemes = [
        'apex' => 'apex',
        'twig' => 'twig'
    ];


    /**
     * Initializing needed things
     */
    public function __construct()
    {
        parent::__construct();
        $this->_oFcPoHelper = oxNew(FcPoHelper::class);
    }

    /**
     * Returns the url to module
     *
     * @return string
     */
    public function fcpoGetModuleUrl(): string
    {
        return $this->_oFcPoHelper->getVendorDir() . $this->_sModuleFolder;
    }

    /**
     * Returns the path to module
     *
     * @return string
     */
    public function fcpoGetModulePath(): string
    {
        return $this->_oFcPoHelper->getVendorDir() . $this->_sModuleFolder;
    }

    /**
     * Returns hosted js url
     *
     * @return string
     */
    public function fcpoGetHostedPayoneJs(): string
    {
        return $this->_sFcPoHostedJsUrl;
    }

    /**
     * Returns Iframe mappings
     *
     * @return array
     */
    public function fcpoGetIframeMappings(): array
    {
        $oErrorMapping = $this->_oFcPoHelper->getFactoryObject(FcPoErrorMapping::class);
        return $oErrorMapping->fcpoGetExistingMappings('iframe');
    }

    /**
     * Returns abbreviation by given id
     *
     * @param string $sLangId
     * @return string
     * @throws LanguageNotFoundException
     */
    public function fcpoGetLangAbbrById(string $sLangId): string
    {
        $oLang = $this->_oFcPoHelper->fcpoGetLang();
        return $oLang->getLanguageAbbr($sLangId);
    }

    /**
     * Returns if a complete set of salutations is available
     *
     * @return bool
     */
    public function fcpoUserHasSalutation(): bool
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();
        $oUser = $oBasket->getBasketUser();
        $oAddress = $oUser->getSelectedAddress();
        $sSalutation = $oUser->oxuser__oxsal->value;
        $sSalutationDelAddress = is_null($oAddress) ? $sSalutation : $oAddress->oxaddress__oxsal->value;

        return (
            $sSalutation &&
            $sSalutationDelAddress
        );
    }

    /**
     * Returns session variable
     *
     * @return string
     */
    public function fcpoGetClientToken(): string
    {
        return $this->_oFcPoHelper->fcpoGetSessionVariable('klarna_client_token');
    }

    /**
     * Returns session variable
     *
     * @return string
     */
    public function fcpoGetKlarnaAuthToken(): string
    {
        return $this->_oFcPoHelper->fcpoGetSessionVariable('klarna_authorization_token');
    }

    /**
     * Returns cancel url for klarna payments
     *
     * @return string
     */
    public function fcpoGetKlarnaCancelUrl(): string
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sShopURL = $oConfig->getCurrentShopUrl();
        $oLang = $this->_oFcPoHelper->fcpoGetLang();
        $sPaymentErrorTextParam = "&payerrortext=" . urlencode($oLang->translateString('FCPO_PAY_ERROR_REDIRECT', null, false));
        $sPaymentErrorParam = '&payerror=-20';
        return $sShopURL . 'index.php?type=error&cl=payment' . $sPaymentErrorParam . $sPaymentErrorTextParam;
    }

    /**
     * Checks if selected payment method is pay now
     *
     * @return bool
     */
    public function fcpoIsKlarnaPaynow(): bool
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        /** @var Basket $oBasket */
        $oBasket = $oSession->getBasket();
        return ($oBasket->getPaymentId() === 'fcpoklarna_directdebit');
    }

    /**
     * Returns if paypal is active and therefor button can be displayed
     *
     * @return bool
     */
    public function fcpoCanDisplayPayPalExpressV2Button()
    {
        return PaymentHelper::getInstance()->isPaymentMethodActive(PayPal::PPE_V2_EXPRESS);
    }

    /**
     * Returns PayPal V2 Express Button ID
     *
     * @return string
     */
    public function fcpoGetPayPalExpressV2GetButtonId($sPosition)
    {
        $sButtonId = "fcpoPayPalExpressV2";
        #if (PayPal::getInstance()->showBNPLButton() === true) {
        #    $sButtonId .= "PayLater";
        #}
        return $sButtonId.$sPosition;
    }

    /**
     * Returns PayPal V2 Express Button Javascript URL
     *
     * @return string
     */
    public function fcpoGetPayPalExpressV2JavascriptUrl()
    {
        return PayPal::getInstance()->getJavascriptUrl();
    }

    /**
     * Returns PayPal V2 Express Button color
     *
     * @return string
     */
    public function fcpoGetPayPalExpressButtonColor()
    {
        return PayPal::getInstance()->getButtonColor();
    }

    /**
     * Returns PayPal V2 Express Button shape
     *
     * @return string
     */
    public function fcpoGetPayPalExpressButtonShape()
    {
        return PayPal::getInstance()->getButtonShape();
    }

    /**
     * Returns the url the PayPal button leads to after the approval.
     * It is shown in the page, so it is created without token.
     *
     * @return string
     */
    public function fcpoGetPayPalExpressSuccessUrl()
    {
        return Redirect::getInstance()->getSuccessUrl(false, 'fcpoHandlePayPalExpressV2', false, false, '');
    }

    /**
     * Method returns active theme path by checking current theme and its parent
     * If theme is not assignable, 'apex' will be the fallback
     *
     * @return string
     */
    public function fcpoGetActiveThemePath(): string
    {
        $sReturn = 'apex';
        $oTheme = $this->_oFcPoHelper->getFactoryObject(Theme::class);

        $sCurrentActiveId = $oTheme->getActiveThemeId();
        $oTheme->load($sCurrentActiveId);
        $aThemeIds = array_keys($this->_aSupportedThemes);
        $sCurrentParentId = $oTheme->getInfo('parentTheme');

        // we're more interested on the parent than on child theme
        if ($sCurrentParentId) {
            $sCurrentActiveId = $sCurrentParentId;
        }

        if (in_array($sCurrentActiveId, $aThemeIds)) {
            $sReturn = $this->_aSupportedThemes[$sCurrentActiveId];
        }

        return $sReturn;
    }

    /**
     * Template getter for returning ajax controller url
     *
     * @return string
     */
    public function fcpoGetAjaxControllerUrl(): string
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sShopUrl = $oConfig->getShopUrl();
        $sPath = "index.php?cl=FcPayOneAjax";
        return $sShopUrl . $sPath;
    }

    /**
     * Returns if is given paymentid is of type payone
     *
     * @param $sPaymentId
     * @return bool
     */
    public function fcpoIsPayonePayment($sPaymentId): bool
    {
        return FcPayOnePayment::fcIsPayOnePaymentType($sPaymentId);
    }

    /**
     * Returns MD5 hash of current selected deliveryaddress
     *
     * @return string
     */
    public function fcpoGetDelAddrInfo(): string
    {
        $sAddressId = Registry::getRequest()->getRequestParameter('deladrid');
        if (!$sAddressId) {
            $oSession = $this->_oFcPoHelper->fcpoGetSession();
            $sAddressId = $oSession->getVariable('deladrid');
        }

        $oAddress = $this->_oFcPoHelper->getFactoryObject(Address::class);
        $oAddress->load($sAddressId);
        $sEncodedDeliveryAddress = $oAddress->getEncodedDeliveryAddress();

        return (string)$sEncodedDeliveryAddress;
    }

    /**
     * Returns payment error whether from param or session
     *
     * @return mixed
     */
    public function fcpoGetPaymentError(): mixed
    {
        $iPayError = Registry::getRequest()->getRequestParameter('payerror');

        if (!$iPayError) {
            $oSession = $this->_oFcPoHelper->fcpoGetSession();
            $iPayError = $oSession->getVariable('payerror');
        }

        return $iPayError;
    }

    /**
     * Returns payment error text whether from param or session
     *
     * @return mixed
     */
    public function fcpoGetPaymentErrorText(): mixed
    {
        $sPayErrorText = Registry::getRequest()->getRequestParameter('payerrortext');

        if (!$sPayErrorText) {
            $oSession = $this->_oFcPoHelper->fcpoGetSession();
            $sPayErrorText = $oSession->getVariable('payerrortext');
        }

        return $sPayErrorText;
    }

    /**
     * Returns the url of Apple Pay payment library
     *
     * @return string
     */
    public function fcpoGetApplePayLibraryUrl(): string
    {
        return 'https://applepay.cdn-apple.com/jsapi/v1/apple-pay-sdk.js';
    }

    /**
     * Checks if the saved certificate file exists
     *
     * @return bool
     */
    public function fcpoCertificateExists(): bool
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $certificateFilename = $oConfig->getConfigParam('sFCPOAplCertificate');

        if (!$this->fcpoIsValidAplFilename($certificateFilename)) {
            return false;
        }

        return is_file($this->fcpoGetDataFilePath('cert', $certificateFilename));
    }

    /**
     * Checks if the given name can be used as filename for the Apple Pay
     * certificate or key inside the cert directory
     *
     * @param mixed $sFilename
     * @return bool
     */
    public function fcpoIsValidAplFilename(mixed $sFilename): bool
    {
        if (!is_string($sFilename)) {
            return false;
        }

        return (bool)preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]*\.(pem|crt|cer|key|key\.pw)$/i', $sFilename);
    }

    /**
     * Returns the path to credential directory
     *
     * @return string
     */
    public function fcpoGetCertDirPath(): string
    {
        return $this->fcpoGetDataDirPath() . 'cert/';
    }

    /**
     * Returns the directory for files of the module which have to be kept
     * outside of the module directory (not replaced by updates, not reachable from the web)
     *
     * @return string
     */
    public function fcpoGetDataDirPath(): string
    {
        $oFacts = new Facts();

        return $oFacts->getShopRootPath() . '/var/fcpayone/';
    }

    /**
     * Returns the path of a file in a sub directory of the data directory.
     * Files of older module versions are moved there from the module directory on first access.
     *
     * @param string $sDirName  cert or mandates
     * @param string $sFilename plain filename without path
     * @return string
     */
    public function fcpoGetDataFilePath(string $sDirName, string $sFilename): string
    {
        $sDir = $this->fcpoGetDataDirPath() . $sDirName . '/';
        $sPath = $sDir . $sFilename;

        $sOldPath = rtrim($this->getModulePath('fcpayone'), '/') . '/' . $sDirName . '/' . $sFilename;
        if (!is_file($sPath) && is_file($sOldPath)) {
            $this->fcpoCreateDataDir($sDir);
            rename($sOldPath, $sPath);
            chmod($sPath, 0600);
        }

        return $sPath;
    }

    /**
     * Creates the given data directory if it does not exist yet
     *
     * @param string $sDir
     * @return void
     */
    public function fcpoCreateDataDir(string $sDir): void
    {
        if (!is_dir($sDir)) {
            mkdir($sDir, 0700, true);
        }
    }

    /**
     * Returns a newer module version released on GitHub, an empty string if the module is up to date,
     * the check is disabled or failed. Only evaluated in the admin area, at most once per request.
     *
     * @return string
     */
    public function fcpoGetAvailableUpdate(): string
    {
        static $sAvailableUpdate = null;
        if ($sAvailableUpdate !== null) {
            return $sAvailableUpdate;
        }

        $sAvailableUpdate = '';
        try {
            $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
            if ($oConfig->isAdmin() && !$oConfig->getConfigParam('blFCPODisableUpdateCheck')) {
                $sAvailableUpdate = $this->_fcpoGetUpdateCheck()->fcpoGetAvailableUpdate();
            }
        } catch (Throwable) {
            $sAvailableUpdate = '';
        }

        return $sAvailableUpdate;
    }

    /**
     * Returns the version of the installed module
     *
     * @return string
     */
    public function fcpoGetModuleVersion(): string
    {
        return $this->_oFcPoHelper->fcpoGetModuleVersion();
    }

    /**
     * Returns the release page of the module on GitHub
     *
     * @return string
     */
    public function fcpoGetReleasesUrl(): string
    {
        return FcPoUpdateCheck::RELEASES_PAGE_URL;
    }

    /**
     * Returns the update check object
     *
     * @return FcPoUpdateCheck
     */
    protected function _fcpoGetUpdateCheck(): FcPoUpdateCheck
    {
        return new FcPoUpdateCheck($this->_oFcPoHelper->fcpoGetModuleVersion());
    }

    /**
     * Returns the secret of this shop installation, used to sign data stored by the module.
     * It is created on first use.
     *
     * @return string
     * @throws Exception
     */
    public function fcpoGetSecret(): string
    {
        $sDir = $this->fcpoGetDataDirPath();
        $sFile = $sDir . 'secret';

        if (!is_file($sFile)) {
            $this->fcpoCreateDataDir($sDir);
            // The secret is written to a temporary file first and then linked to its final name.
            // So other requests never read a partly written file, and link() fails if a parallel
            // request was faster, which keeps the secret of that request.
            // Some file systems (e.g. SMB mounts) do not support links, then the file is renamed.
            $sTmpFile = $sFile . '.' . bin2hex(random_bytes(8));
            $oFile = @fopen($sTmpFile, 'x');
            if ($oFile) {
                chmod($sTmpFile, 0600);
                fwrite($oFile, bin2hex(random_bytes(32)));
                fclose($oFile);
                if (!@link($sTmpFile, $sFile) && !is_file($sFile)) {
                    @rename($sTmpFile, $sFile);
                }
                if (is_file($sTmpFile)) {
                    unlink($sTmpFile);
                }
            }
        }

        $sSecret = '';
        if (is_file($sFile)) {
            $sSecret = trim((string)file_get_contents($sFile));
        }
        if ($sSecret === '') {
            throw new Exception('Could not create the file ' . $sFile . ', please check the permissions of ' . $sDir);
        }

        return $sSecret;
    }

    /**
     * Returns the token for calling the status forwarding for the given status message
     * from the shop itself (transaction status handler and the transaction log in admin)
     *
     * @param string $sStatusmessageId
     * @return string
     * @throws Exception
     */
    public function fcpoGetForwardToken(string $sStatusmessageId): string
    {
        return hash_hmac('sha256', 'statusforward:' . $sStatusmessageId, $this->fcpoGetSecret());
    }

    /**
     * Returns the device token for the Payla snippet. It contains a random id,
     * which is generated once per session and kept there.
     *
     * @param string $sPaylaPartnerId
     * @param string $sPartnerMerchantId
     * @return string
     * @throws Exception
     */
    public function fcpoGetBNPLDeviceToken(string $sPaylaPartnerId, string $sPartnerMerchantId): string
    {
        $sUUIDv4 = $this->_oFcPoHelper->fcpoGetSessionVariable('fcpoBNPLDeviceId');
        if (empty($sUUIDv4)) {
            $sUUIDv4 = $this->_oFcPoHelper->fcpoGenerateUUIDv4();
            $this->_oFcPoHelper->fcpoSetSessionVariable('fcpoBNPLDeviceId', $sUUIDv4);
        }

        return $sPaylaPartnerId . "_" . $sPartnerMerchantId . "_" . $sUUIDv4;
    }

    /**
     * @param string $sPaymentId
     * @return string
     */
    public function fcpoGetPayoneSecureEnvironment(string $sPaymentId): string
    {
        $sEnvironment = 't'; // test
        if (PaymentHelper::getInstance()->isLiveMode($sPaymentId) === true) {
            $sEnvironment = 'p'; // production/live
        }
        return $sEnvironment;
    }

    /**
     * @return string
     */
    public function fcpoGetMerchantId(): string
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sClientId = $oConfig->getConfigParam('sFCPOMerchantID');

        return (string)$sClientId;
    }

    /**
     * Checks if selected payment method is Google ay now
     *
     * @return bool
     */
    public function fcpoIsGooglePay()
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        /** @var oxBasket $oBasket */
        $oBasket = $oSession->getBasket();
        return ($oBasket->getPaymentId() === 'fcpo_googlepay');
    }

    public function fcpoIsApplePay()
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        /** @var oxBasket $oBasket */
        $oBasket = $oSession->getBasket();
        return ($oBasket->getPaymentId() === 'fcpo_apple_pay');
    }

    public function fcpoGooglePayGetSupportedNetworks() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $return = $this->getSupportedNetworks($oConfig);
        return $return;
    }

    public function fcpoGooglePayGetAllowedCardAuthMethods() {
        return '["PAN_ONLY", "CRYPTOGRAM_3DS"]';
    }

    public function fcpoGooglePayGetAllowPrepaidCards() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $allowPrepaid = $oConfig->getConfigParam('blFCPOGoolepayAllowPrePaidCards');
        return $allowPrepaid ? 'true' : 'false';
    }

    public function fcpoGooglePayGetAllowCreditCards() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $return = $oConfig->getConfigParam('blFCPOGooglepayAllowCreditCards');
        return $return  ? 'true' : 'false';
    }

    public function fcpoGooglePayGetMerchantId() {
        return $this->fcpoGetMerchantId();
    }

    public function fcpoGooglePayGetMode() {
        $sMode = PaymentHelper::getInstance()->isLiveMode('fcpo_googlepay') === true ? 'PRODUCTION' : 'TEST';
        return $sMode;
    }

    public function fcpoGooglePayGetCurrency() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $oCurr = $oConfig->getActShopCurrencyObject();
        return $oCurr->name;
    }

    public function fcpoGooglePayGetMerchantName() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        return $oConfig->getConfigParam('sFCPOGooglepayGoogleMerchantName');
    }

    public function fcpoGooglePayGetShowDisplayItems() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        return $oConfig->getConfigParam('blFCPOSendArticlelist');
    }

    public function fcpoGooglePayGetGoogleMerchantId() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        return $oConfig->getConfigParam('sFCPOGooglepayGoogleMerchantId');
    }
    public function fcpoGooglePayGetButtonColor() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        return $oConfig->getConfigParam('sFCPOGooglePayButtonColor');
    }

    public function fcpoGooglePayGetButtonType() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        return $oConfig->getConfigParam('sFCPOGooglePayButtonType');
    }

    public function fcpoGooglePayGetButtonLocale() {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();
        $oUser = $oBasket->getBasketUser();
        $oCountry = oxNew('oxcountry');
        if ($oCountry->load($oUser->oxuser__oxcountryid->value)) {
            $sCountry = $oCountry->oxcountry__oxisoalpha2->value;
        }
        return strtolower($sCountry);
    }

    public function fcpoGooglePayGetCountryCode() {
        return strtoupper($this->fcpoGooglePayGetButtonLocale());
    }

    public function fcpoGooglePayGetBasketSum() {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();
        return $oBasket->getPriceForPayment();
    }

    public function fcpoGooglePayGetRedirectUrl() {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sRedirectUrl = $oConfig->getCurrentShopUrl() . 'index.php?cl=order';
        return $sRedirectUrl;
    }

    private function getSupportedNetworks($oConfig) {
        if ($oConfig->getConfigParam('blFCPOGoolepayAllowVisa') == true && $oConfig->getConfigParam('blFCPOGoolepayAllowMasterCard') == true) {
            return '["VISA", "MASTERCARD"]';
        } else if ($oConfig->getConfigParam('blFCPOGoolepayAllowVisa') == false && $oConfig->getConfigParam('blFCPOGoolepayAllowMasterCard') == false) {
            return '[]';
        } else if ($oConfig->getConfigParam('blFCPOGoolepayAllowVisa') == true && $oConfig->getConfigParam('blFCPOGoolepayAllowMasterCard') == false) {
            return '["VISA"]';
        } else if ($oConfig->getConfigParam('blFCPOGoolepayAllowVisa') == false && $oConfig->getConfigParam('blFCPOGoolepayAllowMasterCard') == true) {
            return '["MASTERCARD"]';
        }
    }

    public function getGooglePayDisplayItems()
    {
        $aOrderlines = [];
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();

        foreach ($oBasket->getContents() as $oBasketItem) {
            $oArticle = $oBasketItem->getArticle();

            $aOrderline = array(
                'reference' => $oArticle->oxarticles__oxartnum->value,
                'name' =>  $oBasketItem->getTitle(),
                'quantity' => $oBasketItem->getAmount(),
                'unit_price' => $oBasketItem->getUnitPrice()->getBruttoPrice() / $oBasketItem->getAmount(),
                'tax_rate' => $oBasketItem->getVatPercent() * 100,
                'total_amount' => $oBasketItem->getPrice()->getBruttoPrice(),
            );
            $aOrderlines[] = $aOrderline;
        }
        $googlePayDisplayItems = [];
        foreach ($aOrderlines as $index => $displayItem) {
            $googlePayDisplayItems[] = [
                'label' => $displayItem['quantity'] . ' x ' . $displayItem['reference'] . ' : ' . $displayItem['name'],
                'type' => 'LINE_ITEM',
                'price' => (string) $displayItem['total_amount'],
            ];
        }
        $jsonDisplayItems = json_encode($googlePayDisplayItems);
        return $jsonDisplayItems;
    }

    /**
     * Checks if session variable paySafeSessionId exists and returns it if true
     * Otherwise value will be generated, saved and returned
     *
     * @param void
     * @return string
     */
    public function fcpoGetPaySafeSessionId()
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();;
        $sPaySafeSessionId = $oSession->getVariable('paySafeSessionId');

        if ($sPaySafeSessionId) {
            return $sPaySafeSessionId;
        }

        $sPaySafeSessionId =
            $this->_fcpoGetGeneratedPaySafeSessionId();
        $oSession->setVariable('paySafeSessionId', $sPaySafeSessionId);

        return (string) $sPaySafeSessionId;
    }

    /**
     * Creates and returns a pay safe session id
     *
     * @param void
     * @return string
     */
    protected function _fcpoGetGeneratedPaySafeSessionId()
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $oSession = $this->_oFcPoHelper->fcpoGetSession();

        $sMerchantId = $oConfig->getConfigParam('sFCPOMerchantID');
        $sPhpSessionId = $oSession->getId();
        $sTimestamp = microtime(false);
        $sSessionIdInput = $sMerchantId.$sPhpSessionId.$sTimestamp;
        $sPortalKey = $oConfig->getConfigParam('sFCPOPortalKey');
        $sHashSha2 = hash_hmac('sha384', $sSessionIdInput, $sPortalKey);

        return $sHashSha2;
    }

}
