<?php

declare(strict_types=1);

$ghlCurveCalendarMap = json_decode((string) env('GHL_CURVE_CALENDAR_MAP', '{}'), true);
if (! is_array($ghlCurveCalendarMap)) {
    throw new RuntimeException('GHL_CURVE_CALENDAR_MAP must be a valid JSON object.');
}

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'curve' => [
        'client_id'     => env('CURVE_CLIENT_ID'),
        'client_secret' => env('CURVE_CLIENT_SECRET'),
        'instance'      => env('CURVE_INSTANCE'),
        'token_url'     => env('CURVE_TOKEN_URL', 'https://sso.curvehero.com/connect/token'),
        'api_base'      => env('CURVE_API_BASE', 'https://api.curvehero.com/v1'),
        'scope'         => env('CURVE_SCOPE'),
        'sync_key'      => env('CURVE_SYNC_KEY'),
        'appointment_start_date' => env('CURVE_APPOINTMENT_START_DATE', '2000-01-01 00:00:00'),
    ],

    'ghl' => [
        'base_url' => env('GHL_API_BASE_URL', env('GHL_BASE_URL', 'https://services.leadconnectorhq.com')),
        'access_token' => env('GHL_ACCESS_TOKEN'),
        'location_id' => env('GHL_LOCATION_ID'),
        'calendar_id' => env('GHL_CALENDAR_ID'),
        'calendar_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('GHL_CALENDAR_IDS', ''))
        ))),
        'curve_calendar_map' => $ghlCurveCalendarMap,
        'webhook_secret' => env('GHL_WEBHOOK_SECRET'),
        'sync_lookback_days' => (int) env('GHL_SYNC_LOOKBACK_DAYS', 90),
        'sync_lookahead_days' => (int) env('GHL_SYNC_LOOKAHEAD_DAYS', 365),
    ],

];