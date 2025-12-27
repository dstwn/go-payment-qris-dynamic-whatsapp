<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\V1\WebhookController;

Route::prefix('v1')->group(function () {
    // Default webhook endpoint with rate limiting: 100 requests per minute
    Route::post('webhooks/{configKey?}', WebhookController::class)
        ->middleware('throttle:100,1')
        ->name('webhook');
    
    // WhatsApp webhook endpoint (no rate limit for internal WhatsApp service)
    Route::post('webhooks/whatsapp', WebhookController::class)
        ->defaults('configKey', 'whatsapp')
        ->name('webhook.whatsapp');
});
