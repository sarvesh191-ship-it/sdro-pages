<?php
// Daily renewal reminders. Call with the secret key from Admin › Settings, e.g. from a Hostinger cron job.
require __DIR__ . '/lib.php';
header('Content-Type: text/plain');
$key = (string)cfg()['cron_key'];
if ($key === '' || !hash_equals($key, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit("forbidden\n"); }
echo 'Reminders sent: ' . send_renewal_reminders() . "\n";
