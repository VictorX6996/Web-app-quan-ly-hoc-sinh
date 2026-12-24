<?php
require __DIR__ . '/_api.php';
[$k, $d] = api_begin('POST');
tenant_heartbeat($k, $d);
api_out(200, ['ok' => true]);
