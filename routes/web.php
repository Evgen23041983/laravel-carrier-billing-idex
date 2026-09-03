<?php


use App\Http\Controllers\sub\ReportController;
use App\Http\Controllers\sub\SubscribeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return 'ok';
});


//MO delivery URL
    Route::post('/cz/mo', [SubscribeController::class, 'smsDeliveryAction']);
//MO notification URL
    Route::post('/cz/mo/report',[ReportController::class, 'notification']);




