<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Shop defaults (Phase 0 / Key Decisions)
    |--------------------------------------------------------------------------
    | Money is ALWAYS stored as integer minor units (kobo/cents). Never float.
    | Tax: VAT-inclusive by default (7.5% = 750 basis points), per-shop override.
    | Negative stock: blocked by default, per-shop override on the team row.
    | Customers are per-shop; wallets are per-shop (one wallet per customer+shop).
    | Base currency is per shop (teams.currency_code); foreign-currency columns
    | (currency / exchange_rate_micro / base_amount) exist from day one (Phase 8.4).
    */

    'currency_code' => env('SHOP_CURRENCY', 'NGN'),
    'currency_symbol' => env('SHOP_CURRENCY_SYMBOL', '₦'),
    'currency_decimals' => 2,

    'timezone' => env('APP_TIMEZONE', 'Africa/Lagos'),
    'locale' => env('APP_LOCALE', 'en'),

    'tax' => [
        'inclusive_by_default' => true,
        'rate_bps_default' => 750, // 7.5%
        'name' => 'VAT',
    ],

    'allow_negative_stock' => false,

    'receipt' => [
        'header' => env('SHOP_RECEIPT_HEADER', 'Thank you for shopping with us!'),
        'footer' => env('SHOP_RECEIPT_FOOTER', 'Goods bought in good condition cannot be returned.'),
        'paper' => '80mm',
    ],

    'payment_methods' => ['cash', 'card', 'transfer', 'wallet', 'credit'],

    'exchange_rates' => [
        'api_url' => env('EXCHANGE_RATE_API_URL'), // e.g. https://open.er-api.com/v6/latest/USD
    ],

    'backup' => [
        'disk' => env('BACKUP_DISK', 'local'),
        'path' => env('BACKUP_PATH', 'backups'),
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),
    ],

    'messaging' => [
        'provider' => env('MESSAGE_PROVIDER', 'log'), // log (default) | whatsapp (Meta Cloud API) | termii (SMS)
        'default_country_code' => env('MESSAGE_DEFAULT_COUNTRY_CODE', '234'),
        'daily_cap_per_customer' => (int) env('MESSAGE_DAILY_CAP', 5),
        'log_channel' => env('MESSAGE_LOG_CHANNEL', 'stack'),
        'termii' => [
            'api_key' => env('TERMII_API_KEY'),
            'sender_id' => env('TERMII_SENDER_ID', 'AldidsBuy'),
            'channel' => env('TERMII_CHANNEL', 'generic'),
        ],
        'whatsapp' => [
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
            'api_version' => env('WHATSAPP_API_VERSION', 'v22.0'),
            'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
            'app_secret' => env('WHATSAPP_APP_SECRET'),
            // Set to an approved template name for business-initiated sends; body becomes {{1}}.
            'template_name' => env('WHATSAPP_TEMPLATE_NAME'),
            'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        ],
    ],

    // Roles scoped per shop. Owner has every permission.
    'roles' => [
        'owner' => ['*'],
        'manager' => [
            'shop.settings', 'shop.members.manage',
            'products.manage', 'catalog.manage', 'inventory.manage', 'purchases.manage',
            'suppliers.manage', 'stock.adjust', 'stock.transfer', 'stock.take',
            'customers.manage', 'wallet.topup', 'wallet.repay', 'wallet.adjust',
            'sales.create', 'sales.void', 'sales.return', 'shifts.manage',
            'reports.view', 'payables.manage', 'labels.print', 'messages.send',
            'currencies.manage',
        ],
        'cashier' => [
            'products.view', 'sales.create', 'sales.view', 'customers.view', 'customers.create',
            'wallet.topup', 'wallet.repay', 'labels.print', 'messages.send',
        ],
        'stock_keeper' => [
            'products.view', 'products.manage', 'catalog.manage', 'inventory.manage',
            'purchases.manage', 'suppliers.manage', 'stock.adjust', 'stock.transfer',
            'stock.take', 'labels.print', 'reports.view',
        ],
    ],
];
