<?php

/*
 * How guests pay: bank transfer or DuitNow QR, then they upload proof of
 * payment and staff confirm it (docs/rooms-and-payments.md). There is no
 * online payment gateway. Set the values in the server's .env; anything left
 * empty is simply not shown.
 */
return [
    'bank_name' => env('PAYMENT_BANK_NAME', ''),
    'account_name' => env('PAYMENT_ACCOUNT_NAME', ''),
    'account_number' => env('PAYMENT_ACCOUNT_NUMBER', ''),

    // DuitNow QR image, relative to public/. Shown only when the file exists.
    'qr_image' => env('PAYMENT_QR_IMAGE', 'images/payment/duitnow-qr.png'),
    // Name printed under the QR code (normally the account name).
    'qr_payee' => env('PAYMENT_QR_PAYEE', ''),

    // DuitNow Cross Border QR: overseas apps that can pay the same QR code
    // (PayNet, as listed by Alliance Bank). Shown under the QR; [] hides it.
    'cross_border' => [
        'Singapore' => 'Development Bank of Singapore (DBS), United Overseas Bank (UOB), Overseas Chinese Banking Corporation (OCBC), Maybank SG (MBB SG)',
        'China' => 'UnionPay, Alipay+, WeChat Pay',
        'South Korea' => 'BC Card App (or Paybooc)',
        'Cambodia' => 'Bakong App, Maybank2u KH app',
        'Thailand' => 'Bangkok Bank (BBL), Siam Commercial Bank (SCB), Bank of Ayudhaya (BAY), CIMB Thai',
        'Indonesia' => 'Participating Indonesian banks and e-wallets (check with your bank)',
    ],

    // WhatsApp number for payment questions, any format ("+60 12-345 6789").
    'whatsapp' => env('PAYMENT_WHATSAPP', '+60 12-348 8437'), // Danum / Lahad Datu reservations line

    // Proof of payment: largest file accepted, in kilobytes.
    'receipt_max_kb' => 5120,
];
