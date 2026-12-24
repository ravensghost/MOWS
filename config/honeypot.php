<?php

declare(strict_types=1);

use App\Support\AntiBotSpamResponder;
use Spatie\Honeypot\EncryptedTime;

return [
    /*
     * Master switch controlled dynamically at runtime by VerifyAntiBotGuard
     * using Global Configurations (antibot_honeypot_enabled).
     */
    'enabled' => (bool) env('HONEYPOT_ENABLED', false),

    /*
     * Hidden trap field name; bots that fill this field are rejected.
     */
    'name_field_name' => env('HONEYPOT_NAME', 'antibot_website'),

    /*
     * Keep field name deterministic for MOWS forms and PHPUnit feature tests.
     */
    'randomize_name_field_name' => false,

    /*
     * When enabled, verify that a minimum number of seconds elapsed between
     * form render and submission.
     */
    'valid_from_timestamp' => true,

    /*
     * Encrypted timestamp field name rendered alongside the honeypot trap.
     */
    'valid_from_field_name' => env('HONEYPOT_VALID_FROM', 'antibot_token'),

    /*
     * Default minimum seconds before a submission is accepted (overridden at
     * runtime by Global Configurations antibot_min_seconds).
     */
    'amount_of_seconds' => (int) env('HONEYPOT_SECONDS', 3),

    /*
     * Return MOWS's canonical 4-key AJAX JSON error (422) or redirect back.
     */
    'respond_to_spam_with' => AntiBotSpamResponder::class,

    /*
     * Leave empty so forms never accidentally bypass honeypot checks.
     */
    'honeypot_fields_required_for_all_forms' => false,

    /*
     * Encrypt the rendered form timestamp using Laravel's APP_KEY.
     */
    'encrypter' => EncryptedTime::class,
];
