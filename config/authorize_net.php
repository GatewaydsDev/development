<?php

return [
    'api_login_id' => env('AUTHORIZE_NET_API_LOGIN_ID', ''),
    'transaction_key' => env('AUTHORIZE_NET_TRANSACTION_KEY', ''),
    'public_client_key' => env('AUTHORIZE_NET_PUBLIC_CLIENT_KEY', ''),
    'signature_key' => env('AUTHORIZE_NET_SIGNATURE_KEY', ''),
    'environment' => env('AUTHORIZE_NET_ENVIRONMENT', 'sandbox'),
];
