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
 * @link          http://www.payone.de
 * @copyright (C) Payone GmbH
 * @version       OXID eShop CE
 */

namespace Fatchip\PayOne\Application\Controller\Admin;

use OxidEsales\Eshop\Core\DisplayError;
use OxidEsales\Eshop\Core\Registry;

/**
 * Extensions > Modules > PAYONE: shows a notice of the shop if a newer module version is available
 */
class FcPayOneModuleMain extends FcPayOneModuleMain_parent
{
    public const FCPO_MODULE_ID = 'fcpayone';

    /**
     * Adds the update notice to the shop's message box of the module details
     *
     * @return string
     */
    public function render()
    {
        $sTemplate = parent::render();

        if (($this->_aViewData['sModuleId'] ?? '') === self::FCPO_MODULE_ID) {
            $this->_fcpoAddUpdateNotice();
        }

        return $sTemplate;
    }

    /**
     * Passes the notice to the shop's message display, it is shown by headitem.html.twig
     *
     * @return void
     */
    protected function _fcpoAddUpdateNotice(): void
    {
        $oViewConf = $this->getViewConfig();
        $sAvailableUpdate = $oViewConf->fcpoGetAvailableUpdate();
        if ($sAvailableUpdate === '') {
            return;
        }

        $oNotice = oxNew(DisplayError::class);
        $oNotice->setMessage('FCPO_UPDATE_NOTICE');
        $oNotice->setFormatParameters([
            $sAvailableUpdate,
            $oViewConf->fcpoGetModuleVersion(),
            $oViewConf->fcpoGetReleasesUrl(),
        ]);
        Registry::getUtilsView()->addErrorToDisplay($oNotice);
    }
}
