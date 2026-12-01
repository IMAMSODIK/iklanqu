<?php
return [
 'due_days' => (int) env('SETTLEMENT_DUE_DAYS', 7),
 'auto_suspend' => filter_var(env('SETTLEMENT_AUTO_SUSPEND', false), FILTER_VALIDATE_BOOLEAN),
 'remind_days' => env('SETTLEMENT_REMIND_DAYS', '3'),
 'invoice_prefix' => env('SETTLEMENT_INVOICE_PREFIX', 'SETTLE'),
];
