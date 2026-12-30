<?php

use Illuminate\Support\Facades\Route;
use Rootvikki\MpesaVerify\Http\C2bController;
use Rootvikki\MpesaVerify\Http\StkCallbackController;

Route::prefix(config('mpesa-verify.route_prefix'))->group(function () {
    Route::post('stk/{uuid}/{token}', StkCallbackController::class)->whereUuid('uuid')->name('mpesa-verify.stk');
    Route::post('c2b/validate/{token}', [C2bController::class, 'validatePayment'])->name('mpesa-verify.c2b.validate');
    Route::post('c2b/confirm/{token}', [C2bController::class, 'confirm'])->name('mpesa-verify.c2b.confirm');
});
