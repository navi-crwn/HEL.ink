<?php

return [
    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],
    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    // The check against bots on sign-in, sign-up, password reset and guest feedback. Without keys those forms are refused in
    // production, so that a lost key never switches it off by itself; TURNSTILE_ENABLED=false goes without it on purpose.
    'turnstile' => [
        'enabled' => env('TURNSTILE_ENABLED', true) === '' || env('TURNSTILE_ENABLED', true),   // left empty is not "off"
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => rtrim((string) env('APP_URL'), '/').'/auth/google/callback',
    ],
    'ip_api' => [
        'base_url' => 'http://ip-api.com/json/',
        'fields' => '66846719', // country,countryCode,region,regionName,city,isp,org,as
    ],
    'ipinfo' => [
        'api_key' => env('IPINFO_API_KEY'), // Optional, 50k/month free without key
    ],
    'abstractapi' => [
        'api_key' => env('ABSTRACTAPI_KEY'), // Required, 20k/month free
    ],
    'proxycheck' => [
        'api_key' => env('PROXYCHECK_API_KEY'), // Optional, 1k/day free, 10k with key
    ],
    'iphub' => [
        'api_key' => env('IPHUB_API_KEY'), // Required, 1k/day free
    ],
    'ipqualityscore' => [
        'api_key' => env('IPQUALITYSCORE_API_KEY'), // Required, 5k/month free
    ],
    // Services that are given the IP address of a sign-in, one switch each, off by default (App\Support\OutsideLookups).
    // The same names as in LinkHop. The first five say where a sign-in comes from and are asked only when the local
    // database has no answer; the last four say whether it uses a VPN or proxy. A key above switches nothing on.
    'visitor_lookups' => [
        'freeipapi' => env('SEND_VISITOR_IP_TO_FREEIPAPI', false),
        'ipapi' => env('SEND_VISITOR_IP_TO_IPAPI_COM', false),
        'ipapico' => env('SEND_VISITOR_IP_TO_IPAPI_CO', false),
        'ipinfo' => env('SEND_VISITOR_IP_TO_IPINFO', false),
        'abstractapi' => env('SEND_VISITOR_IP_TO_ABSTRACTAPI', false),
        'proxycheck' => env('SEND_VISITOR_IP_TO_PROXYCHECK', false),
        'iphub' => env('SEND_VISITOR_IP_TO_IPHUB', false),
        'ipqualityscore' => env('SEND_VISITOR_IP_TO_IPQUALITYSCORE', false),
        'vpnapi' => env('SEND_VISITOR_IP_TO_VPNAPI', false),
    ],
    // Files on this server that say where an address is (city) and whose network it is (asn). A symbolic link works;
    // without a file the place of a sign-in is unknown.
    'geolite' => [
        'city_db' => env('GEOLITE_CITY_DB') ?: storage_path('app/GeoLite2-City.mmdb'),
        'asn_db' => env('GEOLITE_ASN_DB') ?: storage_path('app/GeoLite2-ASN.mmdb'),
    ],
];
