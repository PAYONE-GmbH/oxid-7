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

namespace Fatchip\PayOne\Application\Controller;

use Exception;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Language;
use OxidEsales\Eshop\Core\ViewConfig;

set_time_limit(0);
ini_set('memory_limit', '1024M');
ini_set('log_errors', 1);
ini_set('error_log', '../../../../../source/log/fcpoErrors.log');


$aWhitelist = [];
$aWhitelistForwarded = [];
if (file_exists(dirname(__FILE__) . "/../../config.ipwhitelist.php")) {
    include_once dirname(__FILE__) . "/../../config.ipwhitelist.php";
} else {
    echo 'Config file missing!';
    exit;
}

$sRemoteIp = $_SERVER['REMOTE_ADDR'];
// X-Forwarded-For is only used if the request comes from one of the configured proxies / load balancers.
// The header is read from right to left, the first address which is not a configured proxy is the sender.
if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && in_array($sRemoteIp, $aWhitelistForwarded)) {
    $aIps = array_reverse(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']));
    foreach ($aIps as $sForwardedIp) {
        $sRemoteIp = trim($sForwardedIp);
        if (!in_array($sRemoteIp, $aWhitelistForwarded)) {
            break;
        }
    }
}

if (!in_array($sRemoteIp, $aWhitelist)) {
    $blMatch = false;
    foreach ($aWhitelist as $sIP) {
        if (stripos((string)$sIP, '*') !== false) {
            $sDelimiter = '/';

            $sRegex = preg_quote((string)$sIP, $sDelimiter);
            $sRegex = str_replace('\*', '\d{1,3}', $sRegex);
            $sRegex = $sDelimiter . '^' . $sRegex . '$' . $sDelimiter;

            preg_match($sRegex, (string)$sRemoteIp, $aMatches);
            if (is_array($aMatches) && count($aMatches) == 1 && $aMatches[0] == $sRemoteIp) {
                $blMatch = true;
            }
        }
    }

    if ($blMatch === false) {
        echo 'Access denied';
        exit;
    }
}

class FcPayOneTransactionStatusHandler extends FcPayOneTransactionStatusBase
{

    /**
     * Central point for handling an incoming status message call
     */
    public function __construct()
    {
        parent::__construct();
        try {
            $this->_isKeyValid();
            $this->_isOrderOfKeyShop();
            $sStatusmessageId = $this->log();
            $this->_allowDebit();
            $this->_handleAppointed();
            $this->_handlePaid();
            $this->_handleMapping();
            $this->_handleForwarding($sStatusmessageId);

            echo 'TSOK';
        } catch (Exception $e) {
            echo "Error occured! Please check logfile for details.";
            $this->_logException($e->getMessage());
            return;
        }
    }

    /**
     * Log incoming entry and return its ID
     *
     * @return string
     * @throws Exception
     */
    public function log(): string
    {
        $oUtilsObject = $this->_getUtilsObject();
        $sOxid = $oUtilsObject->generateUId();
        $iOrderNr = $this->_getOrderNr();

        $sQuery = "
            INSERT INTO fcpotransactionstatus (
                OXID,
                FCPO_ORDERNR,
                FCPO_KEY,
                FCPO_TXACTION,
                FCPO_PORTALID,
                FCPO_AID,
                FCPO_CLEARINGTYPE,
                FCPO_TXTIME,
                FCPO_CURRENCY,
                FCPO_USERID,    
                FCPO_ACCESSNAME,
                FCPO_ACCESSCODE,
                FCPO_PARAM,
                FCPO_MODE,
                FCPO_PRICE,
                FCPO_TXID,
                FCPO_REFERENCE,
                FCPO_SEQUENCENUMBER,
                FCPO_COMPANY,
                FCPO_FIRSTNAME,
                FCPO_LASTNAME,
                FCPO_STREET,
                FCPO_ZIP,
                FCPO_CITY,
                FCPO_EMAIL,
                FCPO_COUNTRY,
                FCPO_SHIPPING_COMPANY,
                FCPO_SHIPPING_FIRSTNAME,
                FCPO_SHIPPING_LASTNAME,
                FCPO_SHIPPING_STREET,
                FCPO_SHIPPING_ZIP,
                FCPO_SHIPPING_CITY,
                FCPO_SHIPPING_COUNTRY,
                FCPO_BANKCOUNTRY,
                FCPO_BANKACCOUNT,
                FCPO_BANKCODE,
                FCPO_BANKACCOUNTHOLDER,
                FCPO_CARDEXPIREDATE,
                FCPO_CARDTYPE,  
                FCPO_CARDPAN,
                FCPO_CUSTOMERID,
                FCPO_BALANCE,
                FCPO_RECEIVABLE,
                FCPO_CLEARING_BANKACCOUNTHOLDER,
                FCPO_CLEARING_BANKACCOUNT,
                FCPO_CLEARING_BANKCODE,
                FCPO_CLEARING_BANKNAME,
                FCPO_CLEARING_BANKBIC,
                FCPO_CLEARING_BANKIBAN,         
                FCPO_CLEARING_LEGALNOTE,
                FCPO_CLEARING_DUEDATE,
                FCPO_CLEARING_REFERENCE,
                FCPO_CLEARING_INSTRUCTIONNOTE
            ) VALUES (
                :sOxid,
                :iOrderNr,
                :key,
                :txaction,
                :portalid,
                :aid,
                :clearingtype,
                FROM_UNIXTIME(:txtime),
                :currency,
                :userid,
                :accessname,
                :accesscode,
                :param, 
                :mode,  
                :price, 
                :txid,  
                :reference, 
                :sequencenumber,
                :company,   
                :firstname, 
                :lastname,  
                :street,    
                :zip,   
                :city,  
                :email, 
                :country,   
                :shipping_company,  
                :shipping_firstname,    
                :shipping_lastname, 
                :shipping_street,   
                :shipping_zip,  
                :shipping_city, 
                :shipping_country,  
                :bankcountry,   
                :bankaccount,   
                :bankcode,  
                :bankaccountholder, 
                :cardexpiredate,    
                :cardtype,  
                :cardpan,   
                :customerid,    
                :balance,   
                :receivable,
                :clearing_bankaccountholder,
                :clearing_bankaccount,  
                :clearing_bankcode, 
                :clearing_bankname, 
                :clearing_bankbic,  
                :clearing_bankiban, 
                :clearing_legalnote,
                :clearing_duedate,  
                :clearing_reference,
                :clearing_instructionnote
            )";
        $aParams = [
            'sOxid' => $sOxid,
            'iOrderNr' => $iOrderNr,
            'key' => $this->_getPostedKey(),
            'txaction' => $this->fcGetPostParam('txaction'),
            'portalid' => $this->fcGetPostParam('portalid'),
            'aid' => $this->fcGetPostParam('aid'),
            'clearingtype' => $this->fcGetPostParam('clearingtype'),
            'txtime' => $this->fcGetPostParam('txtime'),
            'currency' => $this->fcGetPostParam('currency'),
            'userid' => $this->fcGetPostParam('userid'),
            'accessname' => $this->fcGetPostParam('accessname'),
            'accesscode' => $this->fcGetPostParam('accesscode'),
            'param' => $this->fcGetPostParam('param'),
            'mode' => $this->fcGetPostParam('mode'),
            'price' => $this->fcGetPostParam('price'),
            'txid' => $this->fcGetPostParam('txid'),
            'reference' => $this->fcGetPostParam('reference'),
            'sequencenumber' => $this->fcGetPostParam('sequencenumber'),
            'company' => $this->fcGetPostParam('company'),
            'firstname' => $this->fcGetPostParam('firstname'),
            'lastname' => $this->fcGetPostParam('lastname'),
            'street' => $this->fcGetPostParam('street'),
            'zip' => $this->fcGetPostParam('zip'),
            'city' => $this->fcGetPostParam('city'),
            'email' => $this->fcGetPostParam('email'),
            'country' => $this->fcGetPostParam('country'),
            'shipping_company' => $this->fcGetPostParam('shipping_company'),
            'shipping_firstname' => $this->fcGetPostParam('shipping_firstname'),
            'shipping_lastname' => $this->fcGetPostParam('shipping_lastname'),
            'shipping_street' => $this->fcGetPostParam('shipping_street'),
            'shipping_zip' => $this->fcGetPostParam('shipping_zip'),
            'shipping_city' => $this->fcGetPostParam('shipping_city'),
            'shipping_country' => $this->fcGetPostParam('shipping_country'),
            'bankcountry' => $this->fcGetPostParam('bankcountry'),
            'bankaccount' => $this->fcGetPostParam('bankaccount'),
            'bankcode' => $this->fcGetPostParam('bankcode'),
            'bankaccountholder' => $this->fcGetPostParam('bankaccountholder'),
            'cardexpiredate' => $this->fcGetPostParam('cardexpiredate'),
            'cardtype' => $this->fcGetPostParam('cardtype'),
            'cardpan' => $this->fcGetPostParam('cardpan'),
            'customerid' => $this->fcGetPostParam('customerid'),
            'balance' => $this->fcGetPostParam('balance'),
            'receivable' => $this->fcGetPostParam('receivable'),
            'clearing_bankaccountholder' => $this->fcGetPostParam('clearing_bankaccountholder'),
            'clearing_bankaccount' => $this->fcGetPostParam('clearing_bankaccount'),
            'clearing_bankcode' => $this->fcGetPostParam('clearing_bankcode'),
            'clearing_bankname' => $this->fcGetPostParam('clearing_bankname'),
            'clearing_bankbic' => $this->fcGetPostParam('clearing_bankbic'),
            'clearing_bankiban' => $this->fcGetPostParam('clearing_bankiban'),
            'clearing_legalnote' => $this->fcGetPostParam('clearing_legalnote'),
            'clearing_duedate' => $this->fcGetPostParam('clearing_duedate'),
            'clearing_reference' => $this->fcGetPostParam('clearing_reference'),
            'clearing_instructionnote' => $this->fcGetPostParam('clearing_instructionnote')
        ];

        try {
            $this->_oFcPoDb->executeStatement($sQuery, $aParams);
        } catch (Exception $oEx) {
            throw $oEx;
        }

        return $sOxid;
    }

    /**
     * @return int
     * @throws DatabaseConnectionException
     */
    protected function _getOrderNr(): int
    {
        $sQuery = "
            SELECT 
                oxordernr 
            FROM 
                oxorder 
            WHERE 
                fcpotxid = :sTxid
            LIMIT 1
        ";

        return (int)$this->_oFcPoDb->fetchOne($sQuery, [
            'sTxid' => $this->fcGetPostParam('txid')
        ]);
    }

    /**
     * Checks based on the transaction status received by PAYONE whether
     * the debit request is available for this order at the moment.
     *
     * @return void
     * @throws Exception
     */
    protected function _allowDebit(): void
    {
        $sTxid = $this->fcGetPostParam('txid');

        $blReturn = false;
        $sAuthMode = $this->_oFcPoDb->fetchOne("SELECT fcpoauthmode FROM oxorder WHERE fcpotxid = :sTxid", [
            'sTxid' => $sTxid
        ]);
        if ($sAuthMode == 'authorization') {
            $blReturn = true;
        } else {
            $iCount = $this->_oFcPoDb->fetchOne("SELECT COUNT(*) FROM fcpotransactionstatus WHERE fcpo_txid = :sTxid AND fcpo_txaction = 'capture'", [
                'sTxid' => $sTxid
            ]);
            if ($iCount > 0) {
                $blReturn = true;
            }
        }

        if (!$blReturn) {
            return;
        }

        $oOrder = $this->_getOrder();
        $sQuery = "UPDATE oxorder SET oxpaid = NOW() WHERE oxid = :sOxid";
        try {
            $this->_oFcPoDb->executeStatement($sQuery, [
                'sOxid' => $oOrder->getId()
            ]);

        } catch (Exception $oEx) {
            throw $oEx;
        }
    }

    /**
     * Checks that the order of the posted txid belongs to a shop of the posted key
     *
     * @return void
     * @throws Exception
     */
    protected function _isOrderOfKeyShop(): void
    {
        if ($this->_isCommandLineCall()) {
            return;
        }

        $oOrder = $this->_getOrder();
        if ($oOrder->getId() && !in_array((string)$oOrder->oxorder__oxshopid->value, $this->_aKeyShopIds, true)) {
            throw new Exception('Order of txid ' . $this->fcGetPostParam('txid') . ' does not belong to the shop of the key!');
        }
    }

    /**
     * Returns order by posted or given txid
     *
     * @param string|null $sTxid
     * @return Order
     * @throws DatabaseConnectionException
     */
    protected function _getOrder(?string $sTxid = null): Order
    {
        if (empty($this->_oFcOrder)) {
            if ($sTxid === null) {
                $sTxid = $this->fcGetPostParam('txid');
            }

            $sQuery = "SELECT oxid FROM oxorder WHERE fcpotxid = :sTxid";
            $sOrderId = $this->_oFcPoDb->fetchOne($sQuery, [
                'sTxid' => $sTxid
            ]);

            $oOrder = oxNew(Order::class);
            $oOrder->load($sOrderId);

            $this->_oFcOrder = $oOrder;
        }

        return $this->_oFcOrder;
    }

    /**
     * Check if appointed signal has been posted and handles it
     * OXID-337
     *
     * @return void
     * @throws Exception
     */
    protected function _handleAppointed(): void
    {
        if ($this->fcGetPostParam('txaction') != 'appointed') {
            return;
        }

        try {
            $oOrder = $this->_getOrder();
            $sOrderId = $oOrder->getId();
            $oLang = oxNew(Language::class);

            $sReplacement = $oLang->translateString('FCPO_REMARK_APPOINTED_MISSING');

            $sQuery = "
                        UPDATE 
                            oxorder 
                        SET 
                            oxfolder = 'ORDERFOLDER_NEW', 
                            oxtransstatus = 'OK',
                            oxremark = REPLACE(oxremark, :sReplacement, '')
                        WHERE 
                            oxid = :sOxid
                        AND 
                            oxtransstatus IN ('ERROR')
                        AND 
                            oxfolder = 'ORDERFOLDER_PROBLEMS'
            ";

            $this->_oFcPoDb->executeStatement($sQuery, [
                'sReplacement' => $sReplacement,
                'sOxid' => $sOrderId
            ]);
        } catch (Exception $oEx) {
            throw $oEx;
        }
    }

    /**
     * Check if paid signal has been posted and handle it
     *
     * @return void
     * @throws Exception
     */
    protected function _handlePaid(): void
    {
        if ($this->fcGetPostParam('txaction') != 'paid') {
            return;
        }

        try {
            $oOrder = $this->_getOrder();
            $sOrderId = $oOrder->getId();
            $oLang = oxNew(Language::class);

            $sReplacement = $oLang->translateString('FCPO_REMARK_APPOINTED_MISSING');

            $sQuery = "
                        UPDATE 
                            oxorder 
                        SET 
                            oxfolder = 'ORDERFOLDER_NEW', 
                            oxtransstatus = 'OK',
                            oxremark = REPLACE(oxremark, :sReplacement, '')
                        WHERE 
                            oxid = :sOxid
                        AND 
                            oxtransstatus IN ('INCOMPLETE', 'ERROR')
                        AND 
                            oxfolder = 'ORDERFOLDER_PROBLEMS'
            ";

            $this->_oFcPoDb->executeStatement($sQuery, [
                'sReplacement' => $sReplacement,
                'sOxid' => $sOrderId
            ]);
        } catch (Exception $oEx) {
            throw $oEx;
        }
    }

    /**
     * Handles shop order status folder by configured mapping
     * (e. g. PENDING to NEW)
     *
     * @return void
     * @throws Exception
     */
    protected function _handleMapping(): void
    {
        $sTxid = $this->fcGetPostParam('txid');
        $sPayoneStatus = $this->fcGetPostParam('txaction');
        $blCheckMapping = ($sTxid && $sPayoneStatus);
        if (!$blCheckMapping) {
            return;
        }

        $oOrder = $this->_getOrder($sTxid);

        $sQuery = "
            SELECT fcpo_folder 
            FROM fcpostatusmapping 
            WHERE 
                  fcpo_payonestatus = :sPayoneStatus 
            AND 
                  fcpo_paymentid = :sPaymentId 
            ORDER BY oxid ASC 
            LIMIT 1
        ";
        $sFolder = $this->_oFcPoDb->fetchOne($sQuery, [
            'sPayoneStatus' => $sPayoneStatus,
            'sPaymentId' => $oOrder->oxorder__oxpaymenttype->value
        ]);
        if (empty($sFolder)) {
            return;
        }

        try {
            $sQuery = "
                UPDATE oxorder 
                SET oxfolder = :sFolder 
                WHERE oxid = :sOxid
            ";
            $this->_oFcPoDb->executeStatement($sQuery, [
                'sFolder' => $sFolder,
                'sOxid' => $oOrder->getId()
            ]);
        } catch (Exception $oEx) {
            throw $oEx;
        }
    }

    /**
     * Handling configured forwarding of statusmessage to other endpoints
     *
     * @param string $sStatusmessageId
     * @return void
     * @throws Exception
     */
    protected function _handleForwarding(string $sStatusmessageId): void
    {
        $this->_logForwardMessage('Handle forwarding for statusmessage id: ' . $sStatusmessageId);
        try {
            $this->_addQueueEntries($sStatusmessageId);
        } catch (Exception $e) {
            throw $e;
        }

        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sTransactionForwardMethod =
            $oConfig->getConfigParam('sTransactionRedirectMethod');

        if ($sTransactionForwardMethod != 'cronjob') {
            $this->_directRedirect($sStatusmessageId);
        }
    }

    /**
     * Method directly redirects to statusforwardcontroller
     *
     * @param string $sStatusmessageId
     * @return void
     */
    protected function _directRedirect(string $sStatusmessageId): void
    {
        $oViewConf = oxNew(ViewConfig::class);
        $sParams = $this->_addParam('token', $oViewConf->fcpoGetForwardToken($sStatusmessageId));
        $sParams .= $this->_addParam('statusmessageid', $sStatusmessageId);

        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sShopUrl = $oConfig->getShopUrl();
        $sSslShopUrl = $oConfig->getSslShopUrl();
        $sConfTimeout = $oConfig->getConfigParam('sTransactionRedirectTimeout');
        $iTimeout = ($sConfTimeout) ? (int)$sConfTimeout : 5500;
        $sParams = substr($sParams, 1);
        $sBaseUrl = (empty($sSslShopUrl)) ? $sShopUrl : $sSslShopUrl;

        $sForwarderUrl = $sBaseUrl . 'index.php?cl=FcPayOneTransactionStatusForwarder';
        $this->_logForwardMessage('Forward transaction id to own controller:' . $sForwarderUrl . '...');

        $oCurl = curl_init($sForwarderUrl);
        curl_setopt($oCurl, CURLOPT_POST, 1);
        curl_setopt($oCurl, CURLOPT_POSTFIELDS, $sParams);

        curl_setopt($oCurl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($oCurl, CURLOPT_SSL_VERIFYHOST, 2);

        curl_setopt($oCurl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($oCurl, CURLOPT_TIMEOUT_MS, $iTimeout);

        curl_exec($oCurl);
        $aResult = curl_getinfo($oCurl);
        $this->_logForwardMessage('Triggered forward! Result: ' . print_r($aResult, true));

        curl_close($oCurl);

    }

}
