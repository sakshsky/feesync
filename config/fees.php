<?php
return [
    'account' => env('FEESYNC_RECEIVING_ACCOUNT','school-main'),
    'payee' => env('FEESYNC_EXPECTED_PAYEE'),
    'high' => (float) env('FEESYNC_CONFIDENCE_HIGH',0.90),
    'low' => (float) env('FEESYNC_CONFIDENCE_LOW',0.60),
    'holidays' => array_filter(array_map('trim',explode(',',(string) env('FEESYNC_SCHOOL_HOLIDAYS','')))),
    'timezone' => 'Asia/Kolkata',
];
