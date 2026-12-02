<?php

use App\Http\Controllers\GhlWebhookController;
use App\Http\Middleware\VerifyGhlWebhookSecret;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/ghl', [GhlWebhookController::class, 'handle'])
    ->middleware(VerifyGhlWebhookSecret::class);