<?php
// Razorpay webhook: event payment.captured from the 1% Space Club payment page.
// Verifies Razorpay's signature, then creates or extends the child's membership and emails the parent a login link.
require __DIR__ . '/lib.php';
header('Content-Type: application/json');

function reply(int $code, string $msg): void { http_response_code($code); echo json_encode(['status' => $msg]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { reply(405, 'method not allowed'); }
$secret = (string)cfg()['webhook_secret'];
if ($secret === '') { reply(503, 'not configured'); }
$raw = (string)file_get_contents('php://input', false, null, 0, 200000);
$sig = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');
if ($sig === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), $sig)) { reply(401, 'bad signature'); }

$ev = json_decode($raw, true);
if (!is_array($ev) || ($ev['event'] ?? '') !== 'payment.captured') { reply(200, 'ignored event'); }
$p = $ev['payload']['payment']['entity'] ?? null;
if (!is_array($p)) { reply(200, 'no payment'); }

$payId = clean_text((string)($p['id'] ?? ''), 64);
$amount = (int)($p['amount'] ?? 0);
if ($payId === '' || ($p['currency'] ?? '') !== 'INR' || $amount !== (int)cfg()['amount_paise']) { reply(200, 'not a club payment'); }

$q = db()->prepare('SELECT 1 FROM payments WHERE id = ?'); $q->execute([$payId]);
if ($q->fetchColumn()) { reply(200, 'already processed'); }

$email = strtolower(clean_text((string)($p['email'] ?? ''), 160));
$phone = clean_text((string)($p['contact'] ?? ''), 32);
$child = ''; $age = 0; $parentName = '';
foreach ((array)($p['notes'] ?? []) as $k => $v) {
    $key = strtolower(preg_replace('/[^a-z]/i', '', (string)$k));
    $val = is_scalar($v) ? (string)$v : '';
    if ($email === '' && str_contains($key, 'email') && filter_var(trim($val), FILTER_VALIDATE_EMAIL)) { $email = strtolower(trim($val)); }
    if (str_contains($key, 'child') && str_contains($key, 'name')) { $child = clean_text($val, 60); }
    elseif (str_contains($key, 'child') && str_contains($key, 'age')) { $age = (int)preg_replace('/\D/', '', $val); }
    elseif (str_contains($key, 'parent') && str_contains($key, 'name')) { $parentName = clean_text($val, 80); }
    elseif ($key === 'name' && $parentName === '') { $parentName = clean_text($val, 80); }
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { reply(200, 'no email'); }
if ($child === '') { $child = 'Explorer'; }
if ($age < 6 || $age > 14) { $age = 10; }

$d = db();
$d->beginTransaction();
try {
    [$pid, $cid, $isNew] = add_membership($email, $parentName, $phone, $child, $age, 1);
    $d->prepare('INSERT INTO payments(id, child_id, amount, created_at) VALUES(?, ?, ?, ?)')->execute([$payId, $cid, $amount, now()]);
    $d->commit();
} catch (Throwable $e) {
    $d->rollBack();
    reply(500, 'could not save');
}
if ($isNew) { welcome_email($pid, $cid); } else { renewal_thanks_email($pid, $cid); }
reply(200, 'ok');
