<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send any email
    | messages sent by your application. Alternative mailers may be setup
    | and used as needed; however, this mailer will be used by default.
    |
    */

    'default' => env('MAIL_MAILER', 'smtp'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers to be used while
    | sending an e-mail. You will specify which one you are using for your
    | mailers below. You are free to add additional mailers as required.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses",
    |            "postmark", "log", "array", "failover"
    |
    */

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'host' => env('MAIL_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PORT', 587),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'mailgun' => [
            'transport' => 'mailgun',
        ],

        'postmark' => [
            'transport' => 'postmark',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -t -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all e-mails sent by your application to be sent from
    | the same address. Here, you may specify a name and address that is
    | used globally for all e-mails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Email for DDoS Alerts
    |--------------------------------------------------------------------------
    |
    | This email address will receive DDoS protection alerts and notifications.
    | If not set, it will use the MAIL_FROM_ADDRESS as fallback.
    |
    */

    'admin_email' => env('TO_CEO', 'info@catchaguide.com'),

    'to_email' => env('TO_MAIL', 'info@catchaguide.com'),

    'cc_email' => env('CC_MAIL', env('TO_MAIL', 'info@catchaguide.com')),

    /*
    |--------------------------------------------------------------------------
    | Recipient allowlist outside production
    |--------------------------------------------------------------------------
    |
    | Staging runs on a copy of production data, so its bookings, offers and
    | reminder jobs would mail real guests and guides. Outside production,
    | App\Listeners\RestrictMailRecipients drops every recipient not listed
    | here (comma-separated addresses, or "@domain.com" for a whole domain).
    | On by default on staging, where an empty list sends nothing at all;
    | elsewhere set MAIL_RESTRICT_RECIPIENTS=true to turn it on. Never active
    | in production.
    |
    */

    'restrict_recipients' => (bool) env('MAIL_RESTRICT_RECIPIENTS', env('APP_ENV') === 'staging'),

    'recipient_allowlist' => array_values(array_filter(array_map(
        fn (string $entry) => strtolower(trim($entry)),
        explode(',', (string) env('MAIL_RECIPIENT_ALLOWLIST', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Markdown Mail Settings
    |--------------------------------------------------------------------------
    |
    | If you are using Markdown based email rendering, you may configure your
    | theme and component paths here, allowing you to customize the design
    | of the emails. Or, you may simply stick with the Laravel defaults!
    |
    */

    'markdown' => [
        'theme' => 'default',

        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],

];
