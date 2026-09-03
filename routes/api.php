<?php

use App\Http\Controllers\CheckDataController;
use App\Http\Controllers\ClickIdController;
use App\Http\Controllers\ot\ReportOtController;
use App\Http\Controllers\ot\SubscribeOtController;
use App\Http\Controllers\StatasticController;
use App\Http\Controllers\sub\PinSubscribeController;
use App\Http\Controllers\sub\RebillController;
use App\Http\Controllers\sub\ReportController;
use App\Http\Controllers\sub\SubscribeController;
use App\Http\Controllers\TestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

//Add clickid log url
Route::post('/addData', [ClickIdController::class, 'insertClickID']);
//Add API data clickid log url
Route::post('/addDataWRAPI', [ClickIdController::class, 'insertClickIdAPI']);

Route::match(['get', 'post'],'/sub/notification',  [ReportController::class, 'idexCallback']);
Route::post('/sub/delivery ',[SubscribeController::class, 'smsDeliveryAction']);


//check number url
Route::post('/checkMsisdn', [CheckDataController::class, 'checkMsisdn']);

//check msisdn in admin
Route::post('/checkNumber',[StatasticController::class, 'checkApiNumber']);

//download data to admin
Route::post('/raw',[StatasticController::class, 'getRawDataAPI'])->middleware('api.key');;
Route::post('/rawAdmin',[StatasticController::class, 'getRawDataAPIAdmin'])->middleware('api.key');;
Route::post('/rawAdminNew',[StatasticController::class, 'getRawDataAPIAdminNew']);
Route::post('/getRawDataAPI',[StatasticController::class, 'getRawDataAPIAction'])->middleware('api.key');
Route::post('/admin-raw-csv',[StatasticController::class, 'getRawDataAPICSV']);

//Route::post('/confirm-pin-generation',[PinSubscribeController::class, 'addNumber']);
//Route::post('/checkAndSendNumberFromFormV2',[PinSubscribeController::class, 'addNumber']);

Route::post('/confirm-pin-generation',[PinSubscribeController::class, 'addNumber'])->middleware('add.number');
Route::post('/confirm-pin-verification',[PinSubscribeController::class, 'checkPin'])->middleware('add.pin');


// check user flag in service access
Route::post('/checkUnqId', [CheckDataController::class, 'checkUniqueId'])->middleware('api.key');
Route::post('/addBlackList', [CheckDataController::class, 'addBlackList']);

Route::post('/events', [CheckDataController::class, 'insertEvents']);


//test url
Route::match(['get', 'post'],'/test', [TestController::class, 'test']);

//update landing clickbutton Data
Route::post('/updateDataWR', [CheckDataController::class, 'updateClickButton']);

Route::get('/insertClickLogTemp',[ClickIdController::class, 'insertClickLogTemp']);

Route::get('/delClickLog',[ClickIdController::class, 'delClickLog']);

Route::get('/rebill', [RebillController::class, 'smsRebill']);

Route::post('/sendCloseSubscriptionRequest', [PinSubscribeController::class, 'sendCloseSubscriptionRequest']);

Route::get('/querySubscription', [PinSubscribeController::class, 'querySubscription']);

Route::post('/blockNumber',[CheckDataController::class, 'blockNumber']);

Route::post('/getLookupData',[StatasticController::class, 'getLookupData']);

Route::post('/report-data', [StatasticController::class, 'getReportDailyData']);
Route::post('/report-rebills', [StatasticController::class, 'getReportDataWithRebills']);

Route::post('/antifraudGetJs',[PinSubscribeController::class, 'antifraudGetJs']);
