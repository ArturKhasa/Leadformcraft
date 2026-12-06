<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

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

    'max' => [
        'api_url' => env('MAX_API_URL', 'https://platform-api2.max.ru'),
        // Корневой сертификат Минцифры (Russian Trusted Root CA), которым подписан сертификат API MAX
        'ca_bundle' => resource_path('certs/russian_trusted_root_ca.pem'),
        // Сколько секунд после открытия мини-приложения его данные запуска считаются действительными
        'init_data_max_age' => (int) env('MAX_INIT_DATA_MAX_AGE', 86400),
    ],

    // ЮKassa принимает оплату тарифов по СБП. Без ключей оплата подтверждается вручную: tariffs:confirm
    'yookassa' => [
        'shop_id' => env('YOOKASSA_SHOP_ID'),
        'secret_key' => env('YOOKASSA_SECRET_KEY'),
        'api_url' => env('YOOKASSA_API_URL', 'https://api.yookassa.ru/v3/'),
        // Ставка НДС в чеке по справочнику ЮKassa: 1 — без НДС
        'vat_code' => (int) env('YOOKASSA_VAT_CODE', 1),
    ],

    // Счётчик Яндекс Метрики на лендинге; ставится только в production. Пустое значение отключает счётчик.
    'yandex_metrika' => [
        'counter_id' => env('YANDEX_METRIKA_COUNTER_ID', '114910094'),
    ],

];
