<?php

return [
    /*
     | Static app credentials sent by the mobile app in the `token_mail` and
     | `token` request headers on every call. Set both in .env.
     */
    'token_mail' => env('MOBILE_API_TOKEN_MAIL'),
    'token' => env('MOBILE_API_TOKEN'),

    // Maximum quantity of one product option in the cart.
    'max_line_quantity' => (int) env('MOBILE_API_MAX_QTY', 100),

    // OTP settings (OTP is e-mailed to the address on the account).
    'otp_ttl_minutes' => 10,
    'otp_resend_seconds' => 60,
    'otp_max_attempts' => 5,

    // Return the OTP in the JSON response. Only honoured when APP_DEBUG=true,
    // so the API can be tested before SMTP is configured.
    'expose_otp' => (bool) env('MOBILE_API_EXPOSE_OTP', false),

    // Directory (under public/) where uploaded photos / KYC documents are kept.
    'upload_dir' => 'uploads/users',
];
