<?php

namespace Fatchip\PayOne\Tests\Unit\Application\Controller;

use Exception;
use Fatchip\PayOne\Application\Controller\FcPayOneOrderView;
use Fatchip\PayOne\Application\Helper\PayPal;
use Fatchip\PayOne\Lib\FcPoHelper;
use Fatchip\PayOne\Lib\FcPoRequest;
use Fatchip\PayOne\Tests\Unit\FcBaseUnitTestCase;
use OxidEsales\Eshop\Application\Model\Address;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\DeliverySet;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\Config;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Session;
use OxidEsales\Eshop\Core\Utils;
use OxidEsales\Eshop\Core\UtilsObject;
use OxidEsales\Eshop\Core\UtilsView;

class FcPayOneOrderViewTest extends FcBaseUnitTestCase
{
    public function testExecute_Mandate()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoMandateAcceptanceNeeded', 'fcpoIsPresaveOrder'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_fcpoMandateAcceptanceNeeded')->willReturn(true);
        $oFcPayOneOrderView->method('fcpoIsPresaveOrder')->willReturn(false);

        $oMockConfig = $this->getMockBuilder(Config::class)
            ->setMethods(['getConfigParam'])
            ->disableOriginalConstructor()->getMock();
        $oMockConfig->method('getConfigParam')->willReturn(true);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetRequestParameter')->willReturn('false');
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oMockConfig);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $mResponse = $mExpect = $oFcPayOneOrderView->execute();

        $this->assertEquals($mExpect, $mResponse);
    }

    public function testExecute_Parent()
    {
        $oMockBasket = $this->getMockBuilder(Basket::class)
            ->setMethods(['getUser'])
            ->disableOriginalConstructor()->getMock();
        $oMockBasket->method('getUser')->willReturn(true);

        $oMockSession = $this->getMockBuilder(Session::class)
            ->setMethods(['getBasket'])
            ->disableOriginalConstructor()->getMock();
        $oMockSession->method('getBasket')->willReturn($oMockBasket);

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoMandateAcceptanceNeeded', 'fcpoIsPresaveOrder'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_fcpoMandateAcceptanceNeeded')->willReturn(false);
        $oFcPayOneOrderView->method('fcpoIsPresaveOrder')->willReturn(false);

        $oMockConfig = $this->getMockBuilder(Config::class)
            ->setMethods(['getConfigParam'])
            ->disableOriginalConstructor()->getMock();
        $oMockConfig->method('getConfigParam')->willReturn(true);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetRequestParameter')->willReturn('true');
        $oFcPoHelper->method('getSession')->willReturn($oMockSession);
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oMockConfig);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $mResponse = $mExpect = $oFcPayOneOrderView->execute();

        $this->assertEquals($mExpect, $mResponse);
    }

    public function testFcpoHandlePayPalExpress_PositiveCall()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_handlePayPalExpressCall'])
            ->disableOriginalConstructor()->getMock();

        $oMockUtilsView = $this->getMockBuilder(UtilsView::class)
            ->setMethods(['addErrorToDisplay'])
            ->disableOriginalConstructor()->getMock();
        $oMockUtilsView->method('addErrorToDisplay')->willReturn(null);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetUtilsView')->willReturn($oMockUtilsView);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals(null, $oFcPayOneOrderView->fcpoHandlePayPalExpress());
        $this->assertEquals(null, $oFcPayOneOrderView->fcpoHandlePayPalExpressV2());
    }

    public function testFcpoHandlePayPalExpress_Exception()
    {
        $oMockException = new Exception();

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_handlePayPalExpressCall'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_handlePayPalExpressCall')->willThrowException($oMockException);

        $oMockUtilsView = $this->getMockBuilder(UtilsView::class)
            ->setMethods(['addErrorToDisplay'])
            ->disableOriginalConstructor()->getMock();
        $oMockUtilsView->method('addErrorToDisplay')->willReturn(null);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetUtilsView')->willReturn($oMockUtilsView);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $sExpected = 'basket';

        $this->assertEquals($sExpected, $oFcPayOneOrderView->fcpoHandlePayPalExpress());
        $this->assertEquals($sExpected, $oFcPayOneOrderView->fcpoHandlePayPalExpressV2());
    }

    public function testGetNextStep()
    {
        $iMockSuccess = 1;
        $sMockRedirectAction = 'thankyou';

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->disableOriginalConstructor()->getMock();

        $this->assertEquals($sMockRedirectAction, $this->invokeMethod($oFcPayOneOrderView, 'getNextStep', [$iMockSuccess]));
    }

    public function testFcpoDoesExpressUserAlreadyExist()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->disableOriginalConstructor()->getMock();

        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['fcpoDoesUserAlreadyExist'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->method('fcpoDoesUserAlreadyExist')->willReturn('someUserId');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockUser);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('someUserId', $this->invokeMethod($oFcPayOneOrderView, '_fcpoDoesExpressUserAlreadyExist', ['someEmail']));
    }

    public function testFcpoGetIdByUserName()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();

        $oMockOrder = $this->getMockBuilder(Order::class)
            ->setMethods(['fcpoGetIdByUserName'])
            ->disableOriginalConstructor()->getMock();
        $oMockOrder->method('fcpoGetIdByUserName')->willReturn('someId');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockOrder);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('someId', $this->invokeMethod($oFcPayOneOrderView, '_fcpoGetIdByUserName', ['someUserName']));
    }

    public function testFcpoGetIdByCode()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();

        $oMockOrder = $this->getMockBuilder(Order::class)
            ->setMethods(['fcpoGetIdByCode'])
            ->disableOriginalConstructor()->getMock();
        $oMockOrder->method('fcpoGetIdByCode')->willReturn('someId');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockOrder);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('someId', $this->invokeMethod($oFcPayOneOrderView, '_fcpoGetIdByCode', ['someCode']));
    }

    public function testFcpoGetSal_MR()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();

        $oMockOrder = $this->getMockBuilder(Order::class)
            ->setMethods(['fcpoGetSalByFirstName'])
            ->disableOriginalConstructor()->getMock();
        $oMockOrder->method('fcpoGetSalByFirstName')->willReturn('Herr');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockOrder);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('MR', $this->invokeMethod($oFcPayOneOrderView, '_fcpoGetSal', ['someFirstName']));
    }

    public function testFcpoGetSal_MRS()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();

        $oMockOrder = $this->getMockBuilder(Order::class)
            ->setMethods(['fcpoGetSalByFirstName'])
            ->disableOriginalConstructor()->getMock();
        $oMockOrder->method('fcpoGetSalByFirstName')->willReturn('Frau');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockOrder);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals('MRS', $this->invokeMethod($oFcPayOneOrderView, '_fcpoGetSal', ['someFirstName']));
    }

    public function testFcpoIsSamePayPalUser_ReturnsTrueWhenAllAddressFieldsMatch()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoGetIdByCode'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_fcpoGetIdByCode')->willReturn('countryId');

        $aResponseParam = [
            'add_paydata[shipping_firstname]' => 'someFirstName',
            'add_paydata[shipping_lastname]' => 'someLastName',
            'add_paydata[shipping_city]' => 'someCity',
            'add_paydata[shipping_street]' => 'someStreet 123',
            'add_paydata[shipping_addressaddition]' => 'someAddition',
            'add_paydata[shipping_zip]' => 'someZip',
            'add_paydata[shipping_country]' => 'DE',
        ];

        $oMockUserParam = $this->getMockBuilder(User::class)->setMethods(['load'])->disableOriginalConstructor()->getMock();
        $oMockUserParam->oxuser__oxfname = new Field('someFirstName');
        $oMockUserParam->oxuser__oxlname = new Field('someLastName');
        $oMockUserParam->oxuser__oxcity = new Field('someCity');
        $oMockUserParam->oxuser__oxstreet = new Field('someStreet');
        $oMockUserParam->oxuser__oxstreetnr = new Field('123');
        $oMockUserParam->oxuser__oxaddinfo = new Field('someAddition');
        $oMockUserParam->oxuser__oxzip = new Field('someZip');
        $oMockUserParam->oxuser__oxcountryid = new Field('countryId');

        $this->assertTrue($this->invokeMethod($oFcPayOneOrderView, '_fcpoIsSamePayPalUser', [$oMockUserParam, $aResponseParam]));
    }

    public function testFcpoIsSamePayPalUser_ReturnsFalseWhenAnyAddressFieldDiffers()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoGetIdByCode'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_fcpoGetIdByCode')->willReturnMap([
            ['DE', 'countryId'],
            ['AT', 'otherCountryId'],
        ]);

        $aResponseParam = [
            'add_paydata[shipping_firstname]' => 'someFirstName',
            'add_paydata[shipping_lastname]' => 'someLastName',
            'add_paydata[shipping_city]' => 'someCity',
            'add_paydata[shipping_street]' => 'someStreet 123',
            'add_paydata[shipping_addressaddition]' => 'someAddition',
            'add_paydata[shipping_zip]' => 'someZip',
            'add_paydata[shipping_country]' => 'DE',
        ];

        $oMockUserParam = $this->getMockBuilder(User::class)->setMethods(['load'])->disableOriginalConstructor()->getMock();
        $oMockUserParam->oxuser__oxfname = new Field('someFirstName');
        $oMockUserParam->oxuser__oxlname = new Field('someLastName');
        $oMockUserParam->oxuser__oxcity = new Field('someCity');
        $oMockUserParam->oxuser__oxstreet = new Field('someStreet');
        $oMockUserParam->oxuser__oxstreetnr = new Field('123');
        $oMockUserParam->oxuser__oxaddinfo = new Field('someAddition');
        $oMockUserParam->oxuser__oxzip = new Field('someZip');
        $oMockUserParam->oxuser__oxcountryid = new Field('countryId');

        $aDifferentAddressResponses = [
            ['add_paydata[shipping_firstname]' => 'otherFirstName'],
            ['add_paydata[shipping_lastname]' => 'otherLastName'],
            ['add_paydata[shipping_city]' => 'otherCity'],
            ['add_paydata[shipping_street]' => 'otherStreet 123'],
            ['add_paydata[shipping_street]' => 'someStreet 124'],
            ['add_paydata[shipping_addressaddition]' => 'otherAddition'],
            ['add_paydata[shipping_zip]' => 'otherZip'],
            ['add_paydata[shipping_country]' => 'AT'],
        ];

        foreach ($aDifferentAddressResponses as $aDifferentAddress) {
            $aResponse = array_merge($aResponseParam, $aDifferentAddress);
            $this->assertFalse($this->invokeMethod($oFcPayOneOrderView, '_fcpoIsSamePayPalUser', [$oMockUserParam, $aResponse]));
        }
    }

    public function testFcpoHandlePaypalExpressUser_RemoveAddressFromSession()
    {
        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['getId', 'load'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->method('getId')->willReturn(true);
        $oMockUser->method('load')->willReturn(true);
        $oMockUser->oxuser__oxusername = new Field('someEmail');

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods([
                'getUser',
                '_fcpoDoesExpressUserAlreadyExist',
                '_fcpoIsSamePayPalUser',
                '_fcpoCreateExpressDelAddress',
                '_fcpoThrowException',
            ])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('getUser')->willReturn($oMockUser);
        $oFcPayOneOrderView->method('_fcpoDoesExpressUserAlreadyExist')->willReturn('someUserId');
        $oFcPayOneOrderView->method('_fcpoIsSamePayPalUser')->willReturnOnConsecutiveCalls(true, true);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockUser);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $aParams = [
            'add_paydata[shipping_street]' => 'someStreet someStreetNr',
            'add_paydata[shipping_addressaddition]' => 'someAddition',
            'add_paydata[email]' => 'someUserMail',
            'add_paydata[shipping_firstname]' => 'someFirstName',
            'add_paydata[shipping_lastname]' => 'someLastName',
            'add_paydata[shipping_city]' => 'someCity',
            'add_paydata[shipping_zip]' => 'someZip',
            'add_paydata[shipping_country]' => 'someCountry',
        ];

        $mResponse = $mExpect = $this->invokeMethod($oFcPayOneOrderView, '_fcpoHandleExpressUser', [$aParams]);

        $this->assertEquals($mExpect, $mResponse);
    }

    public function testFcpoHandlePaypalExpressUser_CreatePaypalDelAddress()
    {
        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['getId', 'load'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->method('getId')->willReturn(true);
        $oMockUser->method('load')->willReturn(true);
        $oMockUser->oxuser__oxusername = new Field('someEmail');

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods([
                'getUser',
                '_fcpoDoesExpressUserAlreadyExist',
                '_fcpoIsSamePayPalUser',
                '_fcpoCreateExpressDelAddress',
                '_fcpoThrowException',
            ])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('getUser')->willReturn($oMockUser);
        $oFcPayOneOrderView->method('_fcpoDoesExpressUserAlreadyExist')->willReturn('someUserId');
        $oFcPayOneOrderView->method('_fcpoIsSamePayPalUser')->willReturnOnConsecutiveCalls(false, false);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockUser);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $aParams = [
            'add_paydata[shipping_street]' => 'someStreet someStreetNr',
            'add_paydata[shipping_addressaddition]' => 'someAddition',
            'add_paydata[email]' => 'someUserMail',
            'add_paydata[shipping_firstname]' => 'someFirstName',
            'add_paydata[shipping_lastname]' => 'someLastName',
            'add_paydata[shipping_city]' => 'someCity',
            'add_paydata[shipping_zip]' => 'someZip',
            'add_paydata[shipping_country]' => 'someCountry',
        ];

        $mResponse = $mExpect = $this->invokeMethod($oFcPayOneOrderView, '_fcpoHandleExpressUser', [$aParams]);

        $this->assertEquals($mExpect, $mResponse);
    }

    public function testFcpoHandlePaypalExpressUser_ThrowException()
    {
        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['getId', 'load'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->method('getId')->willReturn(true);
        $oMockUser->method('load')->willReturn(true);
        $oMockUser->oxuser__oxusername = new Field('someEmail');

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods([
                'getUser',
                '_fcpoDoesExpressUserAlreadyExist',
                '_fcpoIsSamePayPalUser',
                '_fcpoCreateExpressDelAddress',
                '_fcpoThrowException',
            ])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('getUser')->willReturn(false);
        $oFcPayOneOrderView->method('_fcpoDoesExpressUserAlreadyExist')->willReturn('someUserId');
        $oFcPayOneOrderView->method('_fcpoIsSamePayPalUser')->willReturnOnConsecutiveCalls(false, false);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockUser);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $aParams = [
            'add_paydata[shipping_street]' => 'someStreet someStreetNr',
            'add_paydata[shipping_addressaddition]' => 'someAddition',
            'add_paydata[email]' => 'someUserMail',
            'add_paydata[shipping_firstname]' => 'someFirstName',
            'add_paydata[shipping_lastname]' => 'someLastName',
            'add_paydata[shipping_city]' => 'someCity',
            'add_paydata[shipping_zip]' => 'someZip',
            'add_paydata[shipping_country]' => 'someCountry',
        ];

        $mResponse = $mExpect = $this->invokeMethod($oFcPayOneOrderView, '_fcpoHandleExpressUser', [$aParams]);

        $this->assertEquals($mExpect, $mResponse);
    }

    public function testFcpoHandlePaypalExpressUser_CreatePaypalAddress()
    {
        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['getId', 'load', 'exists', 'getCoreTableName'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->method('getId')->willReturn(true);
        $oMockUser->method('load')->willReturn(true);
        $oMockUser->method('exists')->willReturn(false);
        $oMockUser->method('getCoreTableName')->willReturn('oxuser');
        $oMockUser->oxuser__oxusername = new Field('someEmail');

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods([
                'getUser',
                '_fcpoDoesExpressUserAlreadyExist',
                '_fcpoIsSamePayPalUser',
                '_fcpoCreateExpressDelAddress',
                '_fcpoThrowException',
                '_fcpoGetIdByUserName',
                '_fcpoGetSal',
                '_fcpoGetIdByCode'
            ])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('getUser')->willReturn($oMockUser);
        $oFcPayOneOrderView->method('_fcpoDoesExpressUserAlreadyExist')->willReturn(false);
        $oFcPayOneOrderView->method('_fcpoIsSamePayPalUser')->willReturnOnConsecutiveCalls(true, false);
        $oFcPayOneOrderView->method('_fcpoGetIdByUserName')->willReturn('someUserId');
        $oFcPayOneOrderView->method('_fcpoGetSal')->willReturn('MR');
        $oFcPayOneOrderView->method('_fcpoGetIdByCode')->willReturn('TEST');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockUser);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);
        $this->invokeSetAttribute($oMockUser, '_oFcPoHelper', $oFcPoHelper);

        $aParams = [
            'add_paydata[shipping_street]' => 'someStreet someStreetNr',
            'add_paydata[shipping_addressaddition]' => 'someAddition',
            'add_paydata[email]' => 'someUserMail',
            'add_paydata[shipping_firstname]' => 'someFirstName',
            'add_paydata[shipping_lastname]' => 'someLastName',
            'add_paydata[shipping_city]' => 'someCity',
            'add_paydata[shipping_zip]' => 'someZip',
            'add_paydata[shipping_country]' => 'someCountry',
        ];

        $mResponse = $mExpect = $this->invokeMethod($oFcPayOneOrderView, '_fcpoHandleExpressUser', [$aParams]);

        $this->assertEquals($mExpect, $mResponse);
    }

    public function testFcpoThrowException()
    {
        $this->wrapExpectException('Exception');

        $oFcPayOneOrderView = new FcPayOneOrderView();

        $oMockException = $this->getMockBuilder(Exception::class)
            ->setMethods(['setMessage'])
            ->disableOriginalConstructor()->getMock();

        UtilsObject::setClassInstance(Exception::class, $oMockException);

        $this->invokeMethod($oFcPayOneOrderView, '_fcpoThrowException', ['someMessage']);

        UtilsObject::resetClassInstances();
    }

    public function testHandlePayPalExpressCall()
    {
        $oMockBasket = $this->getMockBuilder(Basket::class)
            ->setMethods([
                'setBasketUser',
                'setPayment',
                'setShipping',
                'onUpdate',
                'calculateBasket'
            ])
            ->disableOriginalConstructor()->getMock();
        $oMockBasket->method('setBasketUser')->willReturn(true);
        $oMockBasket->method('setPayment')->willReturn(true);
        $oMockBasket->method('setShipping')->willReturn(true);
        $oMockBasket->method('onUpdate')->willReturn(true);
        $oMockBasket->method('calculateBasket')->willReturn(true);

        $oMockSession = $this->getMockBuilder(Session::class)
            ->setMethods(['getBasket'])
            ->disableOriginalConstructor()->getMock();
        $oMockSession->method('getBasket')->willReturn($oMockBasket);

        $aDeliverySetData = ['1', '1', []];
        $oMockOxDeliverySet = $this->getMockBuilder(DeliverySet::class)
            ->setMethods(['getDeliverySetData'])
            ->disableOriginalConstructor()->getMock();
        $oMockOxDeliverySet->method('getDeliverySetData')->willReturn($aDeliverySetData);

        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['load'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->method('load')->willReturn(true);
        $oMockUser->oxuser__oxusername = new Field('someEmail');

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoHandleUser', '_fcpoDoesExpressUserAlreadyExist', '_fcpoIsSamePayPalUser', 'getUser'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_fcpoHandleUser')->willReturn($oMockUser);
        $oFcPayOneOrderView->method('_fcpoDoesExpressUserAlreadyExist')->willReturn('someEmail');
        $oFcPayOneOrderView->method('_fcpoIsSamePayPalUser')->willReturn(true);
        $oFcPayOneOrderView->method('getUser')->willReturn($oMockUser);

        $aMockOutput = [
            'add_paydata[email]' => 'someEmail'
        ];
        $oMockRequest = $this->getMockBuilder(FcPoRequest::class)
            ->setMethods(['sendRequestGenericPayment', 'load'])
            ->disableOriginalConstructor()->getMock();
        $oMockRequest->method('sendRequestGenericPayment')->willReturn($aMockOutput);
        $oMockRequest->method('load')->willReturn(true);

        $oMockOrder = $this->getMockBuilder(Order::class)
            ->setMethods(['load', 'fcpoGetIdByUserName'])
            ->disableOriginalConstructor()->getMock();
        $oMockOrder->method('load')->willReturn(true);
        $oMockOrder->method('fcpoGetIdByUserName')->willReturn('someUserId');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturn('someValue');
        $oFcPoHelper->method('fcpoGetSession')->willReturn($oMockSession);
        $oFcPoHelper->method('getFactoryObject')->willReturnOnConsecutiveCalls($oMockRequest, $oMockUser, $oMockOxDeliverySet);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $mResponse = $mExpect = $this->invokeMethod($oFcPayOneOrderView, '_handlePayPalExpressCall', [PayPal::PPE_EXPRESS]);

        $this->assertEquals($mExpect, $mResponse);
    }

    /**
     * Returns the order view for _handlePayPalExpressCall with the given session and request token
     *
     * @param array $aSession
     * @param string|null $sRequestToken
     * @param array $aRedirects
     * @return FcPayOneOrderView
     */
    protected function getPayPalExpressRetryTestObject(array &$aSession, ?string $sRequestToken, array &$aRedirects): FcPayOneOrderView
    {
        $oMockUtils = $this->getMockBuilder(Utils::class)
            ->setMethods(['redirect'])
            ->disableOriginalConstructor()->getMock();
        $oMockUtils->method('redirect')->willReturnCallback(function ($sUrl) use (&$aRedirects) {
            $aRedirects[] = $sUrl;
        });

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturnCallback(function ($sName) use (&$aSession) {
            return $aSession[$sName] ?? null;
        });
        $oFcPoHelper->method('fcpoDeleteSessionVariable')->willReturnCallback(function ($sName) use (&$aSession) {
            unset($aSession[$sName]);
        });
        $oFcPoHelper->method('fcpoGetRequestParameter')->willReturnMap([['fcpotoken', $sRequestToken]]);
        $oFcPoHelper->method('fcpoGetUtils')->willReturn($oMockUtils);

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['getUser'])
            ->disableOriginalConstructor()->getMock();
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        return $oFcPayOneOrderView;
    }

    public function testHandlePayPalExpressCall_RetryReturnFromPayPal()
    {
        $aSession = [
            'fcpoPayPalExpressToken' => 'someToken',
            'blFcpoPayonePayPalExpressRetry' => true,
            'blFcpoPayonePayPalSuccessUrl' => 'someSuccessUrl',
        ];
        $aRedirects = [];
        $oFcPayOneOrderView = $this->getPayPalExpressRetryTestObject($aSession, 'someToken', $aRedirects);

        $this->invokeMethod($oFcPayOneOrderView, '_handlePayPalExpressCall', [PayPal::PPE_V2_EXPRESS]);

        $this->assertEquals(['someSuccessUrl'], $aRedirects);
        $this->assertEquals([], $aSession);
    }

    public function testHandlePayPalExpressCall_RetryWithoutToken()
    {
        $aSession = [
            'fcpoPayPalExpressToken' => 'someToken',
            'blFcpoPayonePayPalExpressRetry' => true,
            'blFcpoPayonePayPalSuccessUrl' => 'someSuccessUrl',
        ];
        $aRedirects = [];

        foreach ([null, 'otherToken'] as $sRequestToken) {
            $oFcPayOneOrderView = $this->getPayPalExpressRetryTestObject($aSession, $sRequestToken, $aRedirects);
            $this->invokeMethod($oFcPayOneOrderView, '_handlePayPalExpressCall', [PayPal::PPE_V2_EXPRESS]);
        }

        $this->assertEquals([], $aRedirects);
        $this->assertEquals('someToken', $aSession['fcpoPayPalExpressToken']);
        $this->assertEquals('someSuccessUrl', $aSession['blFcpoPayonePayPalSuccessUrl']);
    }

    public function testFcpoMandateAcceptanceNeeded_Yes()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();
        $aMockMandate = [
            'mandate_status' => 'pending',
            'mandate_text' => 'someText',
        ];

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturn($aMockMandate);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals(true, $this->invokeMethod($oFcPayOneOrderView, '_fcpoMandateAcceptanceNeeded'));
    }

    public function testFcpoMandateAcceptanceNeeded_No()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();
        $aMockMandate = [
            'someblabla' => 'falseValue',
            'mandate_next' => 'moreCrap',
        ];

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturn($aMockMandate);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $this->assertEquals(false, $this->invokeMethod($oFcPayOneOrderView, '_fcpoMandateAcceptanceNeeded'));
    }

    public function testFcpoIsMandateError()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();
        $this->invokeSetAttribute($oFcPayOneOrderView, '_blFcpoConfirmMandateError', false);

        $this->assertEquals(false, $this->invokeMethod($oFcPayOneOrderView, 'fcpoIsMandateError'));
    }

    public function testValidateTermsAndConditions()
    {
        $oMockBasket = $this->getMockBuilder(Basket::class)
            ->setMethods(['hasArticlesWithDownloadableAgreement'])
            ->disableOriginalConstructor()->getMock();
        $oMockBasket->method('hasArticlesWithDownloadableAgreement')->willReturn(true);

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['getBasket'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('getBasket')->willReturn($oMockBasket);

        $oMockConfig = $this->getMockBuilder(Config::class)
            ->setMethods(['getConfigParam', 'getRequestParameter'])
            ->disableOriginalConstructor()->getMock();
        $oMockConfig->method('getConfigParam')->willReturnOnConsecutiveCalls(true, true);
        $oMockConfig->method('getRequestParameter')->willReturn(true);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('fcpoGetConfig')->willReturn($oMockConfig);
        $oFcPoHelper->method('fcpoGetRequestParameter')->willReturnOnConsecutiveCalls(true, true);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $blResponse = $this->invokeMethod($oFcPayOneOrderView, 'validateTermsAndConditions');

        $this->assertEquals(true, $blResponse);
    }

    public function testFcpoSplitAddress()
    {
        $oFcPayOneOrderView = new FcPayOneOrderView();

        $sInput = "MyStreet 123";

        $aExpect = ['MyStreet', '123'];

        $aResult = $this->invokeMethod($oFcPayOneOrderView, '_fcpoSplitAddress', [$sInput]);

        $this->assertEquals($aExpect, $aResult);
    }

    public function testFcpoCreatePayPalDelAddress_HasAddressId()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoGetExistingPayPalAddressId', '_fcpoSplitAddress'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_fcpoGetExistingPayPalAddressId')->willReturn('someAddressId');
        $oFcPayOneOrderView->method('_fcpoSplitAddress')->willReturn(['MyStreet', '123']);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->expects($this->once())->method('fcpoSetSessionVariable')->with('deladrid', 'someAddressId');
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $aMockResponse = ['add_paydata[shipping_addressaddition]' => 'someAddition'];

        $this->assertEquals(null, $this->invokeMethod($oFcPayOneOrderView, '_fcpoCreateExpressDelAddress', [$aMockResponse, 'someUserId']));
    }

    public function testFcpoCreatePayPalDelAddress_NoAddressId()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods([
                '_fcpoGetExistingPayPalAddressId',
                '_fcpoSplitAddress',
                '_fcpoGetIdByCode',
                '_fcpoGetSal'
            ])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->method('_fcpoGetExistingPayPalAddressId')->willReturn('someAddressId');
        $oFcPayOneOrderView->method('_fcpoSplitAddress')->willReturn(['MyStreet', '123']);
        $oFcPayOneOrderView->method('_fcpoGetIdByCode')->willReturn('someCountryId');
        $oFcPayOneOrderView->method('_fcpoGetSal')->willReturn('someSalutation');

        $oMockAddress = $this->getMockBuilder(Address::class)
            ->setMethods(['save',])
            ->disableOriginalConstructor()->getMock();
        $oMockAddress->method('save')->willReturn(true);

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockAddress);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $aMockResponse = ['add_paydata[shipping_addressaddition]' => 'someAddition'];

        $this->assertEquals(null, $this->invokeMethod($oFcPayOneOrderView, '_fcpoCreateExpressDelAddress', [$aMockResponse, 'someUserId']));
    }

    public function testFcpoGetExistingPayPalAddressId_Success()
    {
        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoGetIdByCode'])
            ->disableOriginalConstructor()->getMock();

        $oMockOrder = $this->getMockBuilder(Order::class)
            ->setMethods(['fcpoGetAddressIdByResponse'])
            ->disableOriginalConstructor()->getMock();
        $oMockOrder->expects($this->once())->method('fcpoGetAddressIdByResponse')
            ->with($this->anything(), 'MyStreet', '123', 'someUserId')
            ->willReturn('someAddressId');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockOrder);
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $aMockResponse = ['add_paydata[shipping_street]' => 'MyStreet 123'];

        $this->assertEquals('someAddressId', $this->invokeMethod($oFcPayOneOrderView, '_fcpoGetExistingPayPalAddressId', [$aMockResponse, 'someUserId']));
    }

    public function testFcpoCreateUserByResponse_CreatesNewGuest()
    {
        $oMockUser = $this->getMockBuilder(User::class)
            ->setMethods(['load', 'save', 'createUser', 'addToGroup', 'fcpoUnsetGroups'])
            ->disableOriginalConstructor()->getMock();
        $oMockUser->expects($this->never())->method('load');
        $oMockUser->expects($this->never())->method('save');
        $oMockUser->expects($this->once())->method('createUser')->willReturn(true);
        $oMockUser->expects($this->once())->method('addToGroup')->with('oxidnotyetordered');

        $oFcPayOneOrderView = $this->getMockBuilder(FcPayOneOrderView::class)
            ->setMethods(['_fcpoGetIdByUserName', '_fcpoGetIdByCode', '_fcpoGetSal'])
            ->disableOriginalConstructor()->getMock();
        $oFcPayOneOrderView->expects($this->never())->method('_fcpoGetIdByUserName');
        $oFcPayOneOrderView->method('_fcpoGetIdByCode')->willReturn('someCountryId');
        $oFcPayOneOrderView->method('_fcpoGetSal')->willReturn('MR');

        $oFcPoHelper = $this->getMockBuilder(FcPoHelper::class)->disableOriginalConstructor()->getMock();
        $oFcPoHelper->method('getFactoryObject')->willReturn($oMockUser);
        $oFcPoHelper->method('fcpoGetSessionVariable')->willReturn(PayPal::PPE_V2_EXPRESS);
        $oFcPoHelper->expects($this->once())->method('fcpoDeleteSessionVariable')->with('deladrid');
        $this->invokeSetAttribute($oFcPayOneOrderView, '_oFcPoHelper', $oFcPoHelper);

        $aResponse = [
            'add_paydata[email]' => 'guest@example.com',
            'add_paydata[shipping_firstname]' => 'Some',
            'add_paydata[shipping_lastname]' => 'Guest',
            'add_paydata[shipping_street]' => 'Somestreet 1',
            'add_paydata[shipping_city]' => 'Somecity',
            'add_paydata[shipping_zip]' => '12345',
            'add_paydata[shipping_country]' => 'DE',
        ];

        $oUser = $this->invokeMethod($oFcPayOneOrderView, '_fcpoCreateUserByResponse', [$aResponse]);

        $this->assertSame($oMockUser, $oUser);
        $this->assertEquals('guest@example.com', $oUser->oxuser__oxusername->value);
        $this->assertInstanceOf(Field::class, $oUser->oxuser__oxustid);
        $this->assertSame('', $oUser->oxuser__oxustid->value);
        $this->assertInstanceOf(Field::class, $oUser->oxuser__oxfax);
        $this->assertSame('', $oUser->oxuser__oxfax->value);
    }
}
