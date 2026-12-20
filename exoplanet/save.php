<?php
// SDRO Exoplanet Expert: saves one record per student (matched by email).
// Data lives outside public_html so visitors can never download it.
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }
$raw = file_get_contents('php://input', false, null, 0, 4096);
$in = json_decode($raw, true);
if (!is_array($in)) { http_response_code(400); echo '{"ok":false}'; exit; }

function f($in, $k, $max = 80) {
  $v = isset($in[$k]) ? (string)$in[$k] : '';
  $v = preg_replace('/[\x00-\x1F\x7F]/u', '', $v);
  return mb_substr(trim($v), 0, $max);
}
$email = mb_strtolower(f($in, 'email', 120));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { http_response_code(422); echo '{"ok":false}'; exit; }
$event = f($in, 'event', 20) === 'Completed' ? 'Completed' : 'Registered';

$dir = dirname(__DIR__, 2) . '/exo-data';
if (!is_dir($dir)) { mkdir($dir, 0700, true); }
$file = $dir . '/students.json';
$fp = fopen($file, 'c+');
if (!$fp || !flock($fp, LOCK_EX)) { http_response_code(500); echo '{"ok":false}'; exit; }
$data = json_decode(stream_get_contents($fp) ?: '{}', true) ?: [];
if (count($data) > 20000 && !isset($data[$email])) { flock($fp, LOCK_UN); fclose($fp); http_response_code(507); echo '{"ok":false}'; exit; }

$now = date('Y-m-d H:i');
$r = $data[$email] ?? ['registered' => $now, 'status' => 'Registered', 'completed' => '', 'score' => '', 'rank' => '', 'xp' => '', 'planet' => '', 'reg' => ''];
$r['name'] = f($in, 'name', 60);
$r['email'] = $email;
$r['age'] = f($in, 'age', 6);
$r['last_seen'] = $now;
if ($event === 'Completed') {
  $r['status'] = 'Certified';
  if ($r['completed'] === '') $r['completed'] = $now;
  $r['score'] = max((int)$r['score'], min(10, max(0, (int)f($in, 'score', 3))));
  $r['rank'] = f($in, 'rank', 40);
  $r['xp'] = (int)f($in, 'xp', 6);
  $r['planet'] = f($in, 'planet', 40);
  if ($r['reg'] === '') $r['reg'] = f($in, 'reg', 20);
}
$data[$email] = $r;
ftruncate($fp, 0); rewind($fp);
fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
fflush($fp); flock($fp, LOCK_UN); fclose($fp);
echo '{"ok":true}';
