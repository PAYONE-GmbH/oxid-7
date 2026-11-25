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

use Doctrine\DBAL\Query\QueryBuilder;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Lib\FcPoRequest;
use OxidEsales\Eshop\Application\Controller\FrontendController;
use OxidEsales\Eshop\Application\Model\Payment;

/**
 * Description of FcPayOneMandateDownload
 *
 * @author Robert
 */
class FcPayOneMandateDownload extends FrontendController
{
    /**
     * Helper object for dealing with different shop versions
     *
     * @var object
     */
    private $_oFcpoHelper;

    /**
     * init object construction
     */
    public function __construct()
    {
        parent::__construct();
        $this->_oFcpoHelper = oxNew(FcPoHelper::class);
    }

    /**
     * Render overloading
     *
     */
    public function render(): void
    {
        parent::render();
        $this->_fcpoMandateDownloadAction();
        exit();
    }

    /**
     * Triggers download action for mandate
     *
     */
    private function _fcpoMandateDownloadAction(): void
    {
        $oQuery = $this->_fcpoGetMandateQuery();
        if ($oQuery === null) {
            echo 'Permission denied!';
            return;
        }

        $aResult = $oQuery->execute()->fetchNumeric();
        if (empty($aResult) || empty($aResult[0])) {
            echo 'Permission denied!';
            return;
        }

        $sFilename = basename((string)$aResult[0]);
        $sOrderId = (string)$aResult[1];
        $sMode = (string)$aResult[2];
        $sPaymentId = (string)$aResult[3];
        $sPath = $this->getViewConfig()->fcpoGetDataFilePath('mandates', $sFilename);

        if (!file_exists($sPath)) {
            $this->_redownloadMandate($sFilename, $sOrderId, $sMode, $sPaymentId);
        }

        if (!file_exists($sPath)) {
            echo 'Error: File not found!';#
            return;
        }

        header("Content-Type: application/pdf");
        header("Content-Disposition: attachment; filename=\"{$sFilename}\"");
        readfile($sPath);
    }

    /**
     * Return query for fetching mandate mandatory information.
     * Logged in users get the mandates of their own orders, guests only
     * the mandate of the order they just finished in this session.
     *
     * @return QueryBuilder|null null if no mandate can be offered
     */
    private function _fcpoGetMandateQuery(): ?QueryBuilder
    {
        $oQuery = $this->_oFcpoHelper->fcpoGetPdoDb()->createQueryBuilder();

        $oQuery
            ->select('a.fcpo_filename', 'b.oxid', 'b.fcpomode', 'b.oxpaymenttype')
            ->from('fcpopdfmandates', 'a')
            ->innerJoin('a', 'oxorder', 'b', 'a.oxorderid = b.oxid')
            ->setMaxResults(1);

        $sOrderId = (string)$this->_oFcpoHelper->fcpoGetRequestParameter('id');
        $oUser = $this->getUser();

        if (!$oUser) {
            $sGuestOrderId = (string)$this->_oFcpoHelper->fcpoGetSessionVariable('sFcpoMandateOrderId');
            if ($sGuestOrderId === '' || ($sOrderId !== '' && $sOrderId !== $sGuestOrderId)) {
                return null;
            }

            $oQuery
                ->where('b.oxid = :sOxid')
                ->setParameter('sOxid', $sGuestOrderId);
            return $oQuery;
        }

        if ($sOrderId !== '') {
            $oQuery
                ->where('b.oxid = :sOxid AND b.oxuserid = :sUserId')
                ->setParameter('sOxid', $sOrderId)
                ->setParameter('sUserId', $oUser->getId());
            return $oQuery;
        }

        $oQuery
            ->where('b.oxuserid = :sUserId')
            ->setParameter('sUserId', $oUser->getId())
            ->orderBy('b.oxorderdate', 'DESC');
        return $oQuery;
    }

    /**
     * Redownload existing mandate from payone platform
     *
     * @param string $sMandateFilename
     * @param string $sOrderId
     * @param string $sMode
     * @param string $sPaymentId
     */
    private function _redownloadMandate(string $sMandateFilename, string $sOrderId, string $sMode, string $sPaymentId): void
    {
        $sMandateIdentification = str_replace('.pdf', '', $sMandateFilename);
        if ($sMode === '') {
            $oPayment = oxNew(Payment::class);
            $oPayment->load($sPaymentId);
            $sMode = $oPayment->fcpoGetOperationMode();
        }

        $oPORequest = oxNew(FcPoRequest::class);
        $oPORequest->sendRequestGetFile($sOrderId, $sMandateIdentification, $sMode);
    }
}

$oDownload = oxNew(FcPayOneMandateDownload::class);
$oDownload->render();
