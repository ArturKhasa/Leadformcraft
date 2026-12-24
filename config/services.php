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

    'telegram' => [
        'api_url' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),
        // Прокси для запросов к Bot API (http://логин:пароль@адрес:порт): нужен там, откуда Telegram недоступен напрямую
        'proxy' => env('TELEGRAM_PROXY'),
        'init_data_max_age' => (int) env('TELEGRAM_INIT_DATA_MAX_AGE', 86400),
    ],

    // Мини-приложение VK сервиса: в нём формы открываются во ВКонтакте и в Одноклассниках (там у приложения свой id)
    'vk' => [
        'app_id' => env('VK_APP_ID'),
        'secret' => env('VK_APP_SECRET'),
        'ok_app_id' => env('VK_OK_APP_ID'),
        // Сколько секунд после запуска мини-приложения его параметры считаются действительными
        'launch_max_age' => (int) env('VK_LAUNCH_MAX_AGE', 86400),
    ],

    // DaData подставляет в счёт реквизиты плательщика по ИНН. Без ключа их вводят вручную.
    'dadata' => [
        'token' => env('DADATA_TOKEN'),
        'api_url' => env('DADATA_API_URL', 'https://suggestions.dadata.ru/suggestions/api/4_1/rs/'),
    ],

    // ЮKassa принимает оплату тарифов по СБП. Без ключей оплата подтверждается вручную: tariffs:confirm
    'yookassa' => [
        'shop_id' => env('YOOKASSA_SHOP_ID'),
        'secret_key' => env('YOOKASSA_SECRET_KEY'),
        'api_url' => env('YOOKASSA_API_URL', 'https://api.yookassa.ru/v3/'),
        // Ставка НДС в чеке по справочнику ЮKassa: 1 — без НДС
        'vat_code' => (int) env('YOOKASSA_VAT_CODE', 1),
    ],

    // OpenAI правит копию формы по просьбе пользователя («Клонировать с ИИ»). Без ключа кнопка не показывается.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'api_url' => env('OPENAI_API_URL', 'https://api.openai.com/v1'),
        // Прокси (http://логин:пароль@адрес:порт): нужен там, откуда OpenAI недоступен напрямую
        'proxy' => env('OPENAI_PROXY'),
        'model' => env('OPENAI_MODEL', 'gpt-6.2-sol'),
        'image_model' => env('OPENAI_IMAGE_MODEL', 'gpt-image-2.6-flare'),
    ],

    // Счётчик Яндекс Метрики на лендинге; ставится только в production. Пустое значение отключает счётчик.
    'yandex_metrika' => [
        'counter_id' => env('YANDEX_METRIKA_COUNTER_ID', '114910094'),
        // OAuth-токен с правом metrika:write: им сервер загружает офлайн-конверсии. Без токена они не отправляются.
        'token' => env('YANDEX_METRIKA_TOKEN'),
        'api_url' => env('YANDEX_METRIKA_API_URL', 'https://api-metrika.yandex.net'),
        // Идентификаторы целей типа «JavaScript-событие» в счётчике
        'goals' => [
            'registration' => 'registration',
            'purchase' => 'tariff_purchase',
            // Шаги до оплаты: по ним видно, где останавливаются пришедшие из рекламы
            'form_created' => 'form_created',
            'form_shared' => 'form_shared',
            'first_lead' => 'first_lead',
            'tariff_opened' => 'tariff_opened',
        ],
    ],

];
