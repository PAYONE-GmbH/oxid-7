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

use Doctrine\DBAL\Connection;
use Exception;
use Fatchip\PayOne\Lib\FcPoHelper;
use OxidEsales\Eshop\Application\Controller\FrontendController;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Core\Controller\BaseController;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\Eshop\Core\Model\BaseModel;
use OxidEsales\Eshop\Core\UtilsObject;

class FcPayOneTransactionStatusBase extends BaseController
{

    /**
     * @var array|null
     */
    protected ?array $_aShopList = null;

    /**
     * Ids of the shops the posted key belongs to
     *
     * @var array
     */
    protected array $_aKeyShopIds = [];

    /**
     * @var string
     */
    protected string $_sLogFile = 'fcpo_message_forwarding.log';

    /**
     * @var string
     */
    protected string $_sExceptionLog = 'fcpo_statusmessage_exception.log';

    /**
     * @var Order
     */
    protected Order $_oFcOrder;

    /**
     * @var UtilsObject|null
     */
    protected ?UtilsObject $_oUtilsObject = null;

    /**
     * @var FcPoHelper
     */
    protected FcPoHelper $_oFcPoHelper;

    /**
     * Centralized Database instance
     *
     * @var Connection
     */
    protected Connection $_oFcPoDb;

    /**
     * @var string
     */
    protected $_sThisTemplate = '@fcpayone/frontend/fcpo_txstatus_base';


    /**
     * Initializing needed things
     */
    public function __construct()
    {
        parent::__construct();
        $this->_oFcPoHelper = oxNew(FcPoHelper::class);
        $this->_oFcPoDb = $this->_oFcPoHelper->fcpoGetPdoDb();
    }

    /**
     * Sets the runtime settings for processing the request.
     * Called once the request has been verified.
     *
     * @return void
     */
    protected function _setRuntimeSettings(): void
    {
        set_time_limit(0);
        ini_set('memory_limit', '1024M');
        ini_set('log_errors', '1');
        ini_set('error_log', $this->_oFcPoHelper->fcpoGetConfig()->getLogsDir() . 'fcpoErrors.log');
    }

    /**
     * Check if key is available and valid. Throw exception if not
     *
     * @return void
     * @throws Exception
     */
    protected function _isKeyValid(): void
    {
        if ($this->_isCommandLineCall()) {
            return;
        }

        $sKey = $this->_getPostedKey();
        if ($sKey === '' || $sKey === '0') {
            throw new Exception('Key missing!');
        }

        // remember the shops the key belongs to, status messages may only change orders of these shops
        $this->_aKeyShopIds = [];
        foreach (['sFCPOPortalKey', 'sFCPOSecinvoicePortalKey', 'sFCPOPLPortalKey'] as $sParam) {
            foreach ($this->_getConfigParams($sParam) as $sShopId => $sConfigKey) {
                if (hash_equals(md5((string)$sConfigKey), $sKey)) {
                    $this->_aKeyShopIds[] = (string)$sShopId;
                }
            }
        }

        if (empty($this->_aKeyShopIds)) {
            throw new Exception('Invalid key!');
        }
    }

    /**
     * Returns the key of the request, it is only accepted as POST parameter
     *
     * @return string
     */
    protected function _getPostedKey(): string
    {
        return (string)filter_input(INPUT_POST, 'key');
    }

    /**
     * Returns if the script is called from command line
     *
     * @return bool
     */
    protected function _isCommandLineCall(): bool
    {
        return defined('STDIN');
    }

    /**
     * Check and return post parameter
     *
     * @param string $sKey
     * @return string
     */
    public function fcGetPostParam(string $sKey): string
    {
        $sReturn = '';
        $mValue = filter_input(INPUT_GET, $sKey, FILTER_SANITIZE_SPECIAL_CHARS);
        if (!$mValue) {
            $mValue = filter_input(INPUT_POST, $sKey, FILTER_SANITIZE_SPECIAL_CHARS);
        }
        if ($mValue) {
            $mValue = utf8_encode((string)$mValue);
            $sReturn = $mValue;
        }

        return $sReturn;
    }

    /**
     * @param string $sParam
     * @return array<int|string, mixed>
     */
    protected function _getConfigParams(string $sParam): array
    {
        $aShops = $this->_getShopList();
        $aParams = [];
        foreach ($aShops as $aShop) {
            $mValue = $this->_oFcPoHelper->fcpoGetConfig()->getShopConfVar($sParam, $aShop);
            if ($mValue) {
                $aParams[$aShop] = $mValue;
            }
        }

        return $aParams;
    }

    /**
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    protected function _getShopList(): array
    {
        if ($this->_aShopList === null) {
            $aShops = [];

            $sQuery = "SELECT oxid FROM oxshops";
            $aRows = $this->_oFcPoDb->fetchAllNumeric($sQuery);

            foreach ($aRows as $aRow) {
                $aShops[] = $aRow[0];
            }

            $this->_aShopList = $aShops;
        }
        return $this->_aShopList;
    }

    /**
     * Logs exception for later analysis
     *
     * @param string $sMessage
     * @return void
     */
    protected function _logException(string $sMessage): void
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sBasePath = $oConfig->getLogsDir();
        $sLogFilePath = $sBasePath . $this->_sExceptionLog;

        $sPrefix = "[" . date('Y-m-d H:i:s') . "] ";
        $sFullMessage = $sPrefix . $sMessage . "\n";

        $oLogFile = fopen($sLogFilePath, 'a');
        fwrite($oLogFile, $sFullMessage);
        fclose($oLogFile);
    }

    /**
     * Adding param
     *
     * @param string $sKey
     * @param mixed $mValue
     * @return string
     */
    protected function _addParam(string $sKey, mixed $mValue): string
    {
        $sParams = '';
        if (is_array($mValue)) {
            foreach ($mValue as $sKey2 => $mValue2) {
                $sParams .= $this->_addParam($sKey . '[' . $sKey2 . ']', $mValue2);
            }
        } else {
            $sParams .= "&" . $sKey . "=" . urlencode((string)$mValue);
        }
        return $sParams;
    }

    /**
     * Method collects redirect targets and add them to statusforward queue
     *
     * @param string $sStatusmessageId
     * @param string|null $sPayoneStatus
     * @return void
     * @throws Exception
     */
    protected function _addQueueEntries(string $sStatusmessageId, ?string $sPayoneStatus = null): void
    {
        try {
            if ($sPayoneStatus === null) {
                $sPayoneStatus = $this->fcGetPostParam('txaction');
            }

            $sQuery = "
            SELECT 
                OXID
            FROM 
                fcpostatusforwarding 
            WHERE 
                fcpo_payonestatus = :sPayoneStatus";

            $aRows = $this->_oFcPoDb->fetchAllNumeric($sQuery, [
                'sPayoneStatus' => $sPayoneStatus
            ]);

            $this->_logForwardMessage('Add forwardings to queue: ' . print_r($aRows, true));

            foreach ($aRows as $aRow) {
                $sForwardId = (string)$aRow[0];
                $this->_addToQueue($sStatusmessageId, $sForwardId);
            }
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Logs given message if logging is activated
     *
     * @param string $sMessage
     * @return void
     */
    protected function _logForwardMessage(string $sMessage): void
    {
        $blLoggingAllowed = $this->_fcCheckLoggingAllowed();
        if (!$blLoggingAllowed) return;

        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sBasePath = $oConfig->getLogsDir();
        $sLogFilePath = $sBasePath . $this->_sLogFile;
        $sPrefix = "[" . date('Y-m-d H:i:s') . "] ";
        $sFullMessage = $sPrefix . $sMessage . "\n";

        $oLogFile = fopen($sLogFilePath, 'a');
        fwrite($oLogFile, $sFullMessage);
        fclose($oLogFile);
    }

    /**
     * Check if logging is activated by configuration
     * @return bool
     */
    protected function _fcCheckLoggingAllowed(): bool
    {
        $oConfig = $this->_oFcPoHelper->fcpoGetConfig();
        $sLogMethod =
            $oConfig->getConfigParam('sTransactionRedirectLogging');

        return $sLogMethod == 'all';
    }

    /**
     * Add certain combination of transaction and forward configuration
     * to queue
     *
     * @param string $sStatusmessageId
     * @param string $sForwardId
     * @return void
     * @throws Exception
     */
    protected function _addToQueue(string $sStatusmessageId, string $sForwardId): void
    {
        try {
            if ($this->_queueEntryExists($sStatusmessageId, $sForwardId)) {
                $this->_logForwardMessage(
                    'Entry already exists. Skipping. StatusmessageId: ' .
                    $sStatusmessageId .
                    ', ForwardId: ' .
                    $sForwardId
                );
                return;
            }
            $oUtilsObject = $this->_getUtilsObject();
            $sOxid = $oUtilsObject->generateUId();

            $sQuery = "
                INSERT INTO fcpostatusforwardqueue
                (
                    OXID,
                    FCSTATUSMESSAGEID,
                    FCSTATUSFORWARDID,
                    FCTRIES,
                    FCLASTTRY,
                    FCLASTREQUEST,
                    FCLASTRESPONSE
                )
                VALUES
                (
                    :sOxid,
                    :sStatusmessageId,
                    :sForwardId,
                    '0',
                    '0000-00-00 00:00:00',
                    '',
                    ''
                )
            ";

            $this->_oFcPoDb->executeStatement($sQuery, [
                'sOxid' => $sOxid,
                'sStatusmessageId' => $sStatusmessageId,
                'sForwardId' => $sForwardId,
            ]);
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Checks if a certain combination of statusmessageid already
     * exists
     *
     * @param string $sStatusmessageId
     * @param string $sForwardId
     * @return bool
     * @throws DatabaseConnectionException
     */
    protected function _queueEntryExists(string $sStatusmessageId, string $sForwardId): bool
    {
        $sQuery = "
                SELECT COUNT(*) 
                FROM fcpostatusforwardqueue
                WHERE
                    FCSTATUSMESSAGEID = :sStatusmessageId
                 AND
                    FCSTATUSFORWARDID = :sForwardId
        ";

        $iRows = (int) $this->_oFcPoDb->fetchOne($sQuery, [
            'sStatusmessageId' => $sStatusmessageId,
            'sForwardId' => $sForwardId
        ]);

        return ($iRows > 0);
    }

    /**
     * Returns instance of oxUtilsObject
     *
     * @return UtilsObject
     * @throws Exception
     */
    protected function _getUtilsObject(): UtilsObject
    {
        if ($this->_oUtilsObject === null) {
            try {
                $this->_oUtilsObject = oxNew(UtilsObject::class);
            } catch (Exception $e) {
                throw $e;
            }
        }

        return $this->_oUtilsObject;
    }

}
