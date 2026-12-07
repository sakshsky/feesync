<?php
return [
    'enabled'=>env('WHATSAPP_ENABLED',false),
    'version'=>env('WHATSAPP_GRAPH_VERSION'),
    'number'=>env('WHATSAPP_PHONE_NUMBER_ID'),
    'display_number'=>env('WHATSAPP_SCHOOL_NUMBER'),
    'token'=>env('WHATSAPP_ACCESS_TOKEN'),
    'secret'=>env('WHATSAPP_APP_SECRET'),
    'verify'=>env('WHATSAPP_VERIFY_TOKEN'),
    'reminder'=>env('WHATSAPP_REMINDER_TEMPLATE'),
    'receipt'=>env('WHATSAPP_RECEIPT_TEMPLATE'),
    'fee_link_template'=>env('WHATSAPP_FEE_LINK_TEMPLATE'),
    'notice'=>env('WHATSAPP_NOTICE_TEMPLATE'),
    'locale'=>env('WHATSAPP_TEMPLATE_LANGUAGE','en'),
];
