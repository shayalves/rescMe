<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\ContactEmailController;
use App\Http\Controllers\Api\ContactPhoneController;
use App\Http\Controllers\Api\DeviceLocationController;
use App\Http\Controllers\Api\EmergencyController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\MessageDeliveryWebhookController;
use App\Http\Controllers\Api\PasswordRecoveryController;
use App\Http\Controllers\Api\VersionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/version', VersionController::class)->name('api.version');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('webhooks/twilio/{delivery}', [MessageDeliveryWebhookController::class, 'twilio'])->name('webhooks.twilio');
Route::post('webhooks/sendgrid', [MessageDeliveryWebhookController::class, 'sendgrid'])->name('webhooks.sendgrid');

// Authentication endpoints grouped under /user prefix
Route::prefix('user')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/google', [AuthController::class, 'google']);
    Route::post('/password/recovery', [PasswordRecoveryController::class, 'sendCode'])->middleware('throttle:password-recovery-request');
    Route::post('/password/recovery/validate', [PasswordRecoveryController::class, 'validateCode'])->middleware('throttle:password-recovery-validation');
    Route::post('/password/recovery/reset', [PasswordRecoveryController::class, 'resetPassword'])->middleware('throttle:password-recovery-validation');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('/me', [AuthController::class, 'me'])->middleware('auth:sanctum');
    Route::match(['put', 'patch'], '/preferences', [AuthController::class, 'updatePreferences'])
        ->middleware('auth:sanctum');
});

// Contact management endpoints
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('contacts', ContactController::class);
    Route::apiResource('contacts.emails', ContactEmailController::class)->only(['store', 'update', 'destroy'])->scoped();
    Route::apiResource('contacts.phones', ContactPhoneController::class)->only(['store', 'update', 'destroy'])->scoped();
    Route::post('messages/{message}/cancel', [MessageController::class, 'cancel']);
    Route::apiResource('messages', MessageController::class);
    Route::post('emergencies', [EmergencyController::class, 'store']);
    Route::post('device/locations', [DeviceLocationController::class, 'store']);
});
