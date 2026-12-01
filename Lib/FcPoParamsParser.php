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
 * PHP version 5
 *
 * @copyright 2003 - 2016 Payone GmbH
 * @version   OXID eShop CE
 * @link      http://www.payone.de
 */

namespace Fatchip\PayOne\Lib;

use OxidEsales\Eshop\Application\Model\Address;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\ViewConfig;

class FcPoParamsParser
{
    /**
     * Helper object
     *
     * @var FcPoHelper
     */
    protected FcPoHelper $_oFcPoHelper;

    /**
     * @var User|null
     */
    protected ?User $_oUser = null;

    /**
     * Class constructor, sets all required parameters for requests.
     */
    public function __construct()
    {
        $this->_oFcPoHelper = oxNew(FcPoHelper::class);
    }

    /**
     * @param string $sClientToken
     * @param string $sParamsJson
     * @return string
     */
    public function fcpoGetKlarnaWidgetJS(string $sClientToken, string $sParamsJson): string
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();
        $oUser = $oBasket->getUser();

        $aParams = json_decode($sParamsJson, true);
        $aCustomer = $this->_fcpoGetKlarnaCustomerParams();
        $aBilling = $this->_fcpoGetKlarnaBillingParams();

        // set params depending on private person / company
        if ($oUser->oxuser__oxcompany->value != '') {
            $aBilling['organization_name'] = $oUser->oxuser__oxcompany->value;
            $aCustomer['organization_registration_id'] = $oUser->oxuser__oxustid->value;
        }

        $aShipping = $this->_fcpoGetKlarnaShippingParams();
        $aPurchase = $this->_fcpoGetKlarnaPurchaseParams();
        $aOrderlines = $this->_fcpoGetKlarnaOrderlinesParams();
        $aOrder = $this->_fcpoGetKlarnaOrderParams();


        $aKlarnaWidgetSearch = ['%%TOKEN%%', '%%PAYMENT_CONTAINER_ID%%', '%%PAYMENT_CATEGORY%%', '%%KLARNA_CUSTOMER%%', '%%KLARNA_BILLING%%', '%%KLARNA_SHIPPING%%', '%%KLARNA_PURCHASE%%', '%%KLARNA_ORDERLINES%%', '%%KLARNA_ORDER%%'];

        $sContainerId = 'klarna_widget_combined_container';
        if (isset($aParams['payment_container_id']) && preg_match('/^[A-Za-z0-9_-]+$/', $aParams['payment_container_id'])) {
            $sContainerId = $aParams['payment_container_id'];
        }

        $sPaymentCategory = '';
        $aAllowedCategories = ['pay_later', 'pay_over_time', 'direct_debit', 'pay_now'];
        if (isset($aParams['payment_category']) && in_array($aParams['payment_category'], $aAllowedCategories, true)) {
            $sPaymentCategory = $aParams['payment_category'];
        }

        // keeps the values valid inside the quoted JS strings of the widget snippet
        $iJsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;

        $aKlarnaWidgetReplace = [$sClientToken, $sContainerId, $sPaymentCategory, json_encode($aCustomer, $iJsonFlags), json_encode($aBilling, $iJsonFlags), json_encode($aShipping, $iJsonFlags), json_encode($aPurchase, $iJsonFlags), json_encode($aOrderlines, $iJsonFlags), json_encode($aOrder, $iJsonFlags)];

        $sKlarnaWidgetJS = file_get_contents($this->_fcpoGetKlarnaWidgetPath());
        $sKlarnaWidgetJS = str_replace($aKlarnaWidgetSearch, $aKlarnaWidgetReplace, $sKlarnaWidgetJS);

        return (string)$sKlarnaWidgetJS;
    }

    /**
     * Returns customer params for klarna widget
     *
     * @return array
     */
    protected function _fcpoGetKlarnaCustomerParams(): array
    {
        $oUser = $this->_fcpoGetUser();
        $sGender = ($oUser->oxuser__oxsal->value == 'MR') ? 'male' : 'female';

        return ['date_of_birth' => ($oUser->oxuser__oxbirthdate->value === '0000-00-00') ? '' : $oUser->oxuser__oxbirthdate->value, 'gender' => $sGender, 'national_identification_number' => $oUser->oxuser__fcpopersonalid->value];
    }

    /**
     * Returns user object of current logged-in user
     *
     * @return User
     */
    protected function _fcpoGetUser(): User
    {
        if ($this->_oUser === null) {
            $oSession = $this->_oFcPoHelper->fcpoGetSession();
            $oBasket = $oSession->getBasket();
            $this->_oUser = $oBasket->getUser();
        }

        return $this->_oUser;
    }

    /**
     * Returns customer billing address params for klarna widget
     *
     * @return array
     */
    protected function _fcpoGetKlarnaBillingParams(): array
    {
        $oUser = $this->_fcpoGetUser();

        return ['given_name' => $oUser->oxuser__oxfname->value, 'family_name' => $oUser->oxuser__oxlname->value, 'email' => $oUser->oxuser__oxusername->value, 'title' => $this->fcpoGetTitle(), 'street_address' => $oUser->oxuser__oxstreet->value . " " . $oUser->oxuser__oxstreetnr->value, 'street_address2' => $oUser->oxuser__oxaddinfo->value, 'postal_code' => $oUser->oxuser__oxzip->value, 'city' => $oUser->oxuser__oxcity->value, 'region' => $oUser->getStateTitle(), 'phone' => $oUser->oxuser__oxfon->value, 'country' => $oUser->fcpoGetUserCountryIso(), 'organization_name' => $oUser->oxuser__oxcompany->value];
    }

    /**
     * Returns country specific title.
     *
     * @return string
     */
    public function fcpoGetTitle(): string
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();
        $oUser = $oBasket->getUser();
        $sGender = ($oUser->oxuser__oxsal->value == 'MR') ? 'male' : 'female';
        $sCountryIso2 = $oUser->fcpoGetUserCountryIso();
        $sTitle = '';
        switch ($sCountryIso2) {
            case 'AT':
            case 'CH':
            case 'DE':
                $sTitle = ($sGender === 'male') ? 'Herr' : 'Frau';
                break;
            case 'GB':
            case 'US':
                $sTitle = ($sGender === 'male') ? 'Mr' : 'Ms';
                break;
            case 'DK':
            case 'FI':
            case 'SE':
            case 'NL':
            case 'NO':
                $sTitle = ($sGender === 'male') ? 'Dhr.' : 'Mevr.';
                break;
        }
        return $sTitle;
    }

    /**
     * Returns customer billing address params for klarna widget
     *
     * @return array
     */
    protected function _fcpoGetKlarnaShippingParams(): array
    {
        $oUser = $this->_fcpoGetUser();

        $oShippingAddress = $this->_fcpoGetShippingAddress();
        $blHasShipping = !!$oShippingAddress;

        if ($blHasShipping) {
            return ['given_name' => $oShippingAddress->oxaddress__oxfname->value, 'family_name' => $oShippingAddress->oxaddress__oxlname->value, 'email' => $oUser->oxuser__oxusername->value, 'title' => $this->fcpoGetTitle(), 'street_address' => $oShippingAddress->oxaddress__oxstreet->value . " " . $oShippingAddress->oxaddress__oxstreetnr->value, 'street_address2' => $oShippingAddress->oxaddress__oxaddinfo->value, 'postal_code' => $oShippingAddress->oxaddress__oxzip->value, 'city' => $oShippingAddress->oxaddress__oxcity->value, 'region' => "", 'phone' => $oShippingAddress->oxaddress__oxfon->value, 'country' => $oShippingAddress->fcpoGetUserCountryIso(), 'organization_name' => $oShippingAddress->oxaddress__oxcompany->value];
        } else {
            return $this->_fcpoGetKlarnaBillingParams();
        }
    }

    /**
     * Returns an object with the shipping address.
     *
     * @return bool|Address
     */
    protected function _fcpoGetShippingAddress(): bool|Address
    {
        if (!($sAddressId = $this->_oFcPoHelper->fcpoGetRequestParameter('deladrid'))) {
            $sAddressId = $this->_oFcPoHelper->fcpoGetSessionVariable('deladrid');
        }

        if (!$sAddressId) {
            return false;
        }

        $oShippingAddress = oxNew(Address::class);
        $oShippingAddress->load($sAddressId);

        return $oShippingAddress;
    }

    /**
     * Return needed data for performing authorization
     *
     * @return array
     */
    protected function _fcpoGetKlarnaPurchaseParams(): array
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $oUser = $this->_fcpoGetUser();
        $oCur = $oConfig->getActShopCurrencyObject();

        return ['purchase_country' => $oUser->fcpoGetUserCountryIso(), 'purchase_currency' => $oCur->name];
    }

    /**
     * Returns and brings basket positions into appropriate form
     *
     * @return array
     */
    protected function _fcpoGetKlarnaOrderlinesParams(): array
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();

        $aOrderlines = [];
        foreach ($oBasket->getContents() as $oBasketItem) {
            $oArticle = $oBasketItem->getArticle();

            $aOrderline = ['reference' => $oArticle->oxarticles__oxartnum->value, 'name' => $oBasketItem->getTitle(), 'quantity' => $oBasketItem->getAmount(), 'unit_price' => (int)round($this->_oFcPoHelper->fcpoGetCentPrice($oBasketItem->getUnitPrice()->getBruttoPrice())), 'tax_rate' => $oBasketItem->getVatPercent() * 100, 'total_amount' => (int)round($this->_oFcPoHelper->fcpoGetCentPrice($oBasketItem->getPrice()->getBruttoPrice()))];
            $aOrderlines[] = $aOrderline;
        }

        // add shipping information to order
        // ToDO check Datatypes and Conversion
        $sDeliveryCosts = $this->_fcpoFetchDeliveryCostsFromBasket($oBasket);

        $oDelivery = $oBasket->getCosts('oxdelivery');

        $sDeliveryCosts = (float)str_replace(',', '.', $sDeliveryCosts);
        if ($sDeliveryCosts > 0) {
            $iDeliveryCosts = (int)round($this->_oFcPoHelper->fcpoGetCentPrice($sDeliveryCosts));
            $aOrderlineShipping = ['reference' => 'delivery', 'name' => 'Standard Versand', 'quantity' => 1, 'unit_price' => $iDeliveryCosts, 'tax_rate' => (string)$oDelivery->getVat() * 100, 'total_amount' => $iDeliveryCosts];
            $aOrderlines[] = $aOrderlineShipping;
        }

        return $aOrderlines;
    }

    /**
     * Returns delivery costs of given basket object
     *
     * @param Basket $oBasket
     * @return float
     */
    protected function _fcpoFetchDeliveryCostsFromBasket(Basket $oBasket): float
    {
        $oDelivery = $oBasket->getCosts('oxdelivery');
        if ($oDelivery === null) return 0.0;

        return $oDelivery->getBruttoPrice();
    }

    /**
     * Returns and brings basket positions into appropriate form
     *
     * @return array
     */
    protected function _fcpoGetKlarnaOrderParams(): array
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();
        $dAmount = $oBasket->getPrice()->getBruttoPrice();
        $dTaxAmount = $oBasket->getPrice()->getVat();

        return [
            'order_amount' => (int)round($this->_oFcPoHelper->fcpoGetCentPrice($dAmount)),
            'order_tax_amount' => (int)round($this->_oFcPoHelper->fcpoGetCentPrice($dTaxAmount)),
        ];
    }

    /**
     * Returns the path to a text file with js for the klarna widget.
     *
     * @return string
     */
    protected function _fcpoGetKlarnaWidgetPath(): string
    {
        $oViewConf = $this->_oFcPoHelper->getFactoryObject(ViewConfig::class);
        return $oViewConf->getModulePath('fcpayone') . '/snippets/fcpoKlarnaWidget.txt';
    }

    /**
     * Returns and brings basket positions into appropriate form
     *
     * @return array
     */
    protected function _fcpoGetKlarnaOrderdata(): array
    {
        $oSession = $this->_oFcPoHelper->fcpoGetSession();
        $oBasket = $oSession->getBasket();
        $aOrderData = [];

        foreach ($oBasket->getContents() as $oBasketItem) {
            $oArticle = $oBasketItem->getArticle();
            $aOrderData['orderlines'][] = ['reference' => $oArticle->oxarticles__oxartnum->value, 'name' => $oBasketItem->getTitle(), 'quantity' => $oBasketItem->getAmount(), 'unit_price' => $oBasketItem->getUnitPrice()->getBruttoPrice(), 'tax_rate' => $oBasketItem->getVatPercent(), 'total_amount' => $oBasketItem->getPrice()->getBruttoPrice()];
        }

        $dAmount = $oBasket->getPrice()->getBruttoPrice();
        $dTaxAmount = $oBasket->getPrice()->getVat();

        $aOrderData['order_amount'] =
            $this->_oFcPoHelper->fcpoGetCentPrice($dAmount);
        $aOrderData['order_tax_amount'] =
            $this->_oFcPoHelper->fcpoGetCentPrice($dTaxAmount);

        return $aOrderData;
    }

    /**
     * Removes params that are not used for this country.
     *
     * @param array $aKlarnaData
     * @return array
     */
    protected function _fcpoRemoveKlarnaDataForCountry(array $aKlarnaData): array
    {
        $oUser = $this->_fcpoGetUser();
        $sCountryIso2 = $oUser->fcpoGetUserCountryIso();
        switch ($sCountryIso2) {
            case 'AT':
            case 'DE':
                unset(
                    $aKlarnaData['order_amount'],
                    $aKlarnaData['order_tax_amount']
                );
                break;
            case 'DK':
                unset(
                    $aKlarnaData['billing_address']['title'],
                    $aKlarnaData['billing_address']['street_address_2'],
                    $aKlarnaData['shipping_address']['title'],
                    $aKlarnaData['shipping_address']['street_address_2'],
                    $aKlarnaData['customer']['date_of_birth']
                );
                break;
            case 'FI':
            case 'SE':
                unset(
                    $aKlarnaData['billing_address']['street_address_2'],
                    $aKlarnaData['billing_address']['region'],
                    $aKlarnaData['shipping_address']['street_address_2'],
                    $aKlarnaData['shipping_address']['region'],
                    $aKlarnaData['customer']['date_of_birth']
                );
                break;
            case 'GB':
            case 'US':
                break;
            case 'NL':
                unset(
                    $aKlarnaData['billing_address']['street_address_2'],
                    $aKlarnaData['shipping_address']['street_address_2']
                );
                break;
            case 'NO':
                unset(
                    $aKlarnaData['billing_address']['title'],
                    $aKlarnaData['shipping_address_address']['title'],
                    $aKlarnaData['customer']['date_of_birth']
                );
                break;
        }
        return $aKlarnaData;
    }

}
