<?php
// SDRO Exoplanet Expert: private results page (password protected).
session_start();
$dir = dirname(__DIR__, 2) . '/exo-data';
$cfg = @include $dir . '/config.php';
$hash = is_array($cfg) ? ($cfg['password_hash'] ?? '') : '';
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');
$err = '';
if (isset($_POST['pw'])) {
  usleep(400000);
  if ($hash && password_verify((string)$_POST['pw'], $hash)) { session_regenerate_id(true); $_SESSION['sdro_exo'] = 1; header('Location: results.php'); exit; }
  $err = 'Wrong password.';
}
if (isset($_GET['logout'])) { $_SESSION = []; session_destroy(); header('Location: results.php'); exit; }
$in = !empty($_SESSION['sdro_exo']);
$rows = [];
if ($in) {
  $data = json_decode(@file_get_contents($dir . '/students.json') ?: '{}', true) ?: [];
  $rows = array_values($data);
  usort($rows, fn($a, $b) => strcmp($b['registered'] ?? '', $a['registered'] ?? ''));
}
$cols = ['registered' => 'Registered on', 'name' => 'Full name', 'email' => 'Email', 'age' => 'Age', 'status' => 'Status', 'completed' => 'Completed on', 'score' => 'Score /10', 'rank' => 'Rank', 'xp' => 'XP', 'planet' => 'Planet discovered', 'reg' => 'Certificate Reg No.'];
if ($in && isset($_GET['csv'])) {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="SDRO Exoplanet Expert students ' . date('Y-m-d') . '.csv"');
  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, array_values($cols));
  foreach ($rows as $r) {
    fputcsv($out, array_map(function ($k) use ($r) { $v = (string)($r[$k] ?? ''); return preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v; }, array_keys($cols)));
  }
  exit;
}
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$total = count($rows); $cert = count(array_filter($rows, fn($r) => ($r['status'] ?? '') === 'Certified'));
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Exoplanet Expert results · SDRO</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700&family=Barlow:wght@400;600;700&display=swap">
<style>
*{box-sizing:border-box}body{margin:0;background:#F4F7FE;color:#0f1a33;font:16px/1.5 Barlow,system-ui,sans-serif}
main{max-width:1240px;margin:0 auto;padding:28px 16px 60px}h1{font:700 clamp(32px,5vw,48px)/1 'Barlow Condensed',sans-serif;text-transform:uppercase;margin:0 0 6px}
h1 span{color:#2f6bf0}.btn{display:inline-block;background:#ff7a1a;color:#fff;border:0;border-radius:999px;padding:12px 22px;font-weight:700;text-decoration:none;text-transform:uppercase;letter-spacing:.04em;font-size:14px;cursor:pointer}
.ghost{background:#fff;color:#0f1a33;border:1.5px solid #e2e8f5}.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:16px 0}
.stat{background:#fff;border:1px solid #e2e8f5;border-radius:18px;padding:14px 20px}.stat b{display:block;font:700 34px 'Barlow Condensed',sans-serif;color:#2f6bf0}
.box{background:#fff;border:1px solid #e2e8f5;border-radius:20px;overflow:auto}table{border-collapse:collapse;width:100%;font-size:14px}
th,td{padding:10px 12px;text-align:left;border-bottom:1px solid #eef2fa;white-space:nowrap}th{background:#0b1430;color:#fff;position:sticky;top:0}
.c{color:#1f9d63;font-weight:700}.login{max-width:380px;margin:12vh auto;background:#fff;border:1px solid #e2e8f5;border-radius:22px;padding:28px}
input{width:100%;font:inherit;padding:12px 14px;border-radius:12px;border:1.5px solid #e2e8f5;margin:10px 0 14px}.err{color:#e5484d;font-weight:600}
</style></head><body><main>
<?php if (!$in): ?>
<form class="login" method="post"><h1>Exoplanet <span>Expert</span></h1><p>Student results · SDRO Space School</p>
<label for="pw"><b>Password</b></label><input id="pw" name="pw" type="password" autocomplete="current-password" required autofocus>
<?php if ($err): ?><p class="err"><?= e($err) ?></p><?php endif; ?><button class="btn" type="submit">Open results</button></form>
<?php else: ?>
<h1>Exoplanet <span>Expert</span> students</h1>
<div class="row"><div class="stat"><b><?= $total ?></b>Registered</div><div class="stat"><b><?= $cert ?></b>Certified</div><div class="stat"><b><?= $total - $cert ?></b>Still training</div></div>
<div class="row"><a class="btn" href="results.php?csv=1">Download for Google Sheets (CSV)</a><a class="btn ghost" href="results.php?logout=1">Log out</a></div>
<div class="box"><table><thead><tr><?php foreach ($cols as $label): ?><th><?= e($label) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="<?= count($cols) ?>">No students yet.</td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?><tr><?php foreach (array_keys($cols) as $k): ?><td<?= ($k === 'status' && ($r[$k] ?? '') === 'Certified') ? ' class="c"' : '' ?>><?= e($r[$k] ?? '') ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<p style="color:#5b6580;font-size:14px">To open in Google Sheets: download the CSV, then in Google Sheets choose File → Import → Upload.</p>
<?php endif; ?>
</main></body></html>
