<?php
return [
 'timeout_seconds' => (int) env('SAP_SERVICE_LAYER_TIMEOUT', 20),
 'allow_hosts' => array_filter(explode(',',env('SAP_SERVICE_LAYER_ALLOWED_HOSTS',''))),
 'read_only_business_methods' => ['GET'],
 'session_authentication_exception' => 'POST /Login',
 'verify_tls' => true,
];
