<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Gateways\Http\Controllers\Api\V1\PaymentConfigController;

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

Route::middleware('auth:api')->get('/Gateways', function (Request $request) {
    return $request->user();
});

use Modules\Gateways\Http\Controllers\Api\V1\MockWaveController;
use Modules\Gateways\Http\Controllers\Api\V1\PaymentMethodsController;

Route::group(['prefix' => 'v1', 'as'=>'v1.'], function () {
    Route::get('payment-config', [PaymentConfigController::class, 'payment_config_get']);
    Route::get('driver/config/get-payment-methods', [PaymentMethodsController::class, 'getPaymentMethods']);
    Route::post('payments/initiate', [MockWaveController::class, 'initiatePayment']);
    Route::post('mock-wave/recharge', [MockWaveController::class, 'recharge']);
    Route::post('wave/checkout/session', [MockWaveController::class, 'createCheckoutSession']);
    Route::post('wave/webhook', [MockWaveController::class, 'webhook']);
    Route::post('orange/checkout/session', [MockWaveController::class, 'createOrangeCheckoutSession']);
    Route::post('payments/om/webhook', [MockWaveController::class, 'orangeMoneyWebhook']);
});

// also support non-v1 path used by mobile app
Route::get('driver/config/get-payment-methods', [PaymentMethodsController::class, 'getPaymentMethods']);
Route::post('payments/initiate', [MockWaveController::class, 'initiatePayment']);
Route::post('payments/om/webhook', [MockWaveController::class, 'orangeMoneyWebhook']);
