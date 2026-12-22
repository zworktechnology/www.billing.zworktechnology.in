<?php

return [

    /*
    | One-time codes are 4 characters drawn from an alphabet without look-alike
    | characters (no 0/O, 1/I/L), e.g. "3D4X". 31^4 ≈ 923k combinations, which is
    | safe only together with the short expiry and the attempt / send limits below.
    */
    'length' => 4,
    'alphabet' => '23456789ABCDEFGHJKMNPQRSTUVWXYZ',

    // Minutes a code stays valid.
    'ttl' => (int) env('OTP_TTL_MINUTES', 5),

    // Wrong guesses allowed per code before it is burned.
    'max_attempts' => 5,

    // Seconds a user must wait before requesting another code.
    'resend_cooldown' => 60,

    // Codes a user may request per purpose per hour.
    'max_sends_per_hour' => 5,

    // Name shown inside Authy / Google Authenticator.
    'app_issuer' => env('OTP_APP_ISSUER', 'Zwork Billing'),

    // Authenticator app: wrong codes allowed per account before a pause.
    'app_max_attempts' => 5,
    'app_lock_minutes' => 15,

    // Days a browser stays trusted after "Remember this device" (code skipped, password still needed).
    'remember_device_days' => (int) env('OTP_REMEMBER_DEVICE_DAYS', 15),

    // Minutes a pending login / reset / mobile-change step stays open.
    'pending_ttl' => 10,

];
