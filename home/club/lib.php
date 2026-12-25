<?php
// 1% Space Club member app: shared helpers. Not a page.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

date_default_timezone_set('Asia/Kolkata');
define('APP_DIR', __DIR__);
define('DATA_DIR', dirname(__DIR__, 2) . '/club-data');   // next to public_html, never inside it
define('DEFAULT_RENEW_LINK', 'https://rzp.io/rzp/spaceclub');
define('MONTH_SECONDS', 30 * 86400);

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/* ---------- storage ---------- */
function data_dir(): string {
    if (!is_dir(DATA_DIR)) { @mkdir(DATA_DIR, 0700, true); }
    return DATA_DIR;
}
function cfg(): array {
    static $c = null;
    if ($c === null) {
        $f = data_dir() . '/config.php';
        $c = is_file($f) ? (require $f) : [];
        if (!is_array($c)) { $c = []; }
        $c += ['mail_from' => 'hello@sdro.live', 'amount_paise' => 29900, 'renew_link' => DEFAULT_RENEW_LINK,
               'site_url' => 'https://sdro.live/club', 'webhook_secret' => '', 'admin_hash' => '', 'cron_key' => '', 'channel_link' => ''];
    }
    return $c;
}
function save_cfg(array $new): void {
    $f = data_dir() . '/config.php';
    $tmp = $f . '.tmp';
    file_put_contents($tmp, "<?php\nreturn " . var_export($new, true) . ";\n", LOCK_EX);
    @chmod($tmp, 0600);
    rename($tmp, $f);
}
function site_url(string $path = ''): string { return rtrim(cfg()['site_url'], '/') . '/' . ltrim($path, '/'); }

function db(): PDO {
    static $p = null;
    if ($p) { return $p; }
    $p = new PDO('sqlite:' . data_dir() . '/club.sqlite');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $p->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $p->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 4000;');
    $p->exec(<<<SQL
CREATE TABLE IF NOT EXISTS parents(id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE, name TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS children(id INTEGER PRIMARY KEY, parent_id INTEGER NOT NULL REFERENCES parents(id) ON DELETE CASCADE, name TEXT NOT NULL, age INTEGER NOT NULL, active_until INTEGER NOT NULL DEFAULT 0, reminded_at INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS payments(id TEXT PRIMARY KEY, child_id INTEGER REFERENCES children(id) ON DELETE SET NULL, amount INTEGER NOT NULL, created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS login_tokens(token_hash TEXT PRIMARY KEY, parent_id INTEGER NOT NULL REFERENCES parents(id) ON DELETE CASCADE, expires_at INTEGER NOT NULL, used INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS missions(id INTEGER PRIMARY KEY, title TEXT NOT NULL, body TEXT NOT NULL DEFAULT '', link TEXT NOT NULL DEFAULT '', xp INTEGER NOT NULL DEFAULT 50, groups_csv TEXT NOT NULL, starts_at INTEGER NOT NULL, created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS workshops(id INTEGER PRIMARY KEY, title TEXT NOT NULL, starts_at INTEGER NOT NULL, link TEXT NOT NULL DEFAULT '', groups_csv TEXT NOT NULL, created_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS completions(child_id INTEGER NOT NULL REFERENCES children(id) ON DELETE CASCADE, mission_id INTEGER NOT NULL REFERENCES missions(id) ON DELETE CASCADE, created_at INTEGER NOT NULL, PRIMARY KEY(child_id, mission_id));
CREATE TABLE IF NOT EXISTS certificates(id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, child_id INTEGER NOT NULL REFERENCES children(id) ON DELETE CASCADE, title TEXT NOT NULL, description TEXT NOT NULL DEFAULT '', issued_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS attempts(k TEXT NOT NULL, ts INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS attempts_k ON attempts(k, ts);
SQL);
    $cols = array_column($p->query('PRAGMA table_info(children)')->fetchAll(), 'name');
    if (!in_array('username', $cols, true)) {
        $p->exec("ALTER TABLE children ADD COLUMN username TEXT NOT NULL DEFAULT ''; ALTER TABLE children ADD COLUMN code TEXT NOT NULL DEFAULT '';");
    }
    $p->exec("CREATE UNIQUE INDEX IF NOT EXISTS children_user ON children(username) WHERE username <> ''");
    return $p;
}

/* ---------- small helpers ---------- */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now(): int { return time(); }
function redirect(string $to): void { header('Location: ' . $to, true, 303); exit; }
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0'), 0, 64); }
function clean_text(string $s, int $max): string {
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}
function valid_link(string $u): string {
    $u = trim($u);
    return ($u !== '' && preg_match('~^https://[^\s<>"]+$~i', $u)) ? $u : '';
}
function rate_limited(string $key, int $max, int $window): bool {
    $d = db(); $t = now();
    $d->prepare('DELETE FROM attempts WHERE ts < ?')->execute([$t - 86400]);
    $q = $d->prepare('SELECT COUNT(*) FROM attempts WHERE k = ? AND ts > ?'); $q->execute([$key, $t - $window]);
    if ((int)$q->fetchColumn() >= $max) { return true; }
    $d->prepare('INSERT INTO attempts(k, ts) VALUES(?, ?)')->execute([$key, $t]);
    return false;
}

/* ---------- groups, ranks, badges ---------- */
const GROUPS = [
    'junior'     => ['Junior Explorers', '6–7'],
    'explorers'  => ['Space Explorers', '8–9'],
    'scientists' => ['Young Space Scientists', '10–12'],
    'cadets'     => ['Research Cadets', '13–14'],
];
function group_of(int $age): string {
    return $age <= 7 ? 'junior' : ($age <= 9 ? 'explorers' : ($age <= 12 ? 'scientists' : 'cadets'));
}
function in_group(string $csv, string $g): bool { return in_array($g, explode(',', $csv), true); }
const RANKS = [[0, 'Cadet'], [100, 'Explorer'], [300, 'Navigator'], [700, 'Commander'], [1200, 'Space Ace']];
function rank_for(int $xp): array {
    $cur = RANKS[0]; $next = null;
    foreach (RANKS as $i => $r) { if ($xp >= $r[0]) { $cur = $r; $next = RANKS[$i + 1] ?? null; } }
    return [$cur[1], $next ? $next[1] : null, $next ? $next[0] : null, $cur[0]];
}
const BADGES = [[1, 'First Mission', 'Completed your first mission'], [3, 'Lift-off', '3 missions completed'],
                [6, 'Orbit Achiever', '6 missions completed'], [12, 'Mission Specialist', '12 missions completed'],
                [25, 'Deep Space Voyager', '25 missions completed']];

/* ---------- sessions & CSRF ---------- */
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('sdroclub');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/club', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
}
function csrf_field(): string { start_session(); return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
function check_csrf(): void {
    start_session();
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Your session expired. Please go back and try again.'); }
}
function current_parent(): ?array {
    start_session();
    if (empty($_SESSION['pid'])) { return null; }
    $q = db()->prepare('SELECT * FROM parents WHERE id = ?'); $q->execute([(int)$_SESSION['pid']]);
    return $q->fetch() ?: null;
}
function require_parent(): array { $p = current_parent(); if (!$p) { redirect('./'); } return $p; }
function current_student(): ?array {
    start_session();
    if (empty($_SESSION['kid'])) { return null; }
    $q = db()->prepare('SELECT * FROM children WHERE id = ?'); $q->execute([(int)$_SESSION['kid']]);
    return $q->fetch() ?: null;
}

/* ---------- student logins (username + secret code, for children without email or WhatsApp) ---------- */
const CODE_WORDS = ['COMET','ORBIT','ROCKET','NOVA','LUNA','MARS','SATURN','PULSAR','QUASAR','NEBULA','GALAXY','METEOR','APOLLO','VEGA',
                    'SIRIUS','TITAN','ORION','PHOBOS','EUROPA','JUPITER','VENUS','MERCURY','NEPTUNE','PLUTO','ASTRO','STAR','COSMOS',
                    'GEMINI','LYRA','ANDROMEDA','HUBBLE','KEPLER','CHANDRA','ARYABHATA','GAGAN','SOYUZ','ZENITH','AURORA','ECLIPSE','SOLAR'];
function norm_login(string $s): string { return strtoupper(preg_replace('/[^a-z0-9]/i', '', $s)); }
function new_student_code(): string { return CODE_WORDS[random_int(0, count(CODE_WORDS) - 1)] . '-' . random_int(1000, 9999); }
/** Make sure a child has a username and code. With $newCode, give them a fresh code. Returns [username, code]. */
function student_login(int $cid, bool $newCode = false): array {
    $d = db();
    $q = $d->prepare('SELECT name, username, code FROM children WHERE id = ?'); $q->execute([$cid]); $c = $q->fetch();
    if (!$c) { return ['', '']; }
    $user = $c['username'];
    if ($user === '') {
        $stem = substr(strtolower(preg_replace('/[^a-z]/i', '', explode(' ', trim($c['name']))[0])), 0, 10) ?: 'cadet';
        do {
            $user = $stem . random_int(100, 999);
            $q = $d->prepare('SELECT 1 FROM children WHERE username = ?'); $q->execute([$user]);
        } while ($q->fetchColumn());
    }
    $code = ($c['code'] === '' || $newCode) ? new_student_code() : $c['code'];
    $d->prepare('UPDATE children SET username = ?, code = ? WHERE id = ?')->execute([$user, $code, $cid]);
    return [$user, $code];
}
function student_block(int $cid): string {
    [$u, $code] = student_login($cid);
    $q = db()->prepare('SELECT name FROM children WHERE id = ?'); $q->execute([$cid]); $name = (string)$q->fetchColumn();
    return '<div style="background:#071029;color:#fff;border-radius:14px;padding:16px 18px;margin:18px 0">'
        . '<b style="color:#FFB36B">Student login for ' . h($name) . '</b><br>'
        . '<span style="font-size:13px;color:#C9D6F5">Your child can log in by themselves at <a href="' . h(site_url()) . '" style="color:#8FB4FF">sdro.live/club</a> to see missions and updates. No email or WhatsApp needed.</span>'
        . '<p style="margin:10px 0 0;font-size:16px">Username: <b style="font-family:monospace;font-size:18px">' . h($u) . '</b><br>Secret code: <b style="font-family:monospace;font-size:18px">' . h($code) . '</b></p></div>';
}
function is_admin(): bool { start_session(); return !empty($_SESSION['admin']) && cfg()['admin_hash'] !== ''; }

/* ---------- login links & email ---------- */
function new_login_link(int $parentId, int $ttl): string {
    $tok = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO login_tokens(token_hash, parent_id, expires_at) VALUES(?, ?, ?)')
        ->execute([hash('sha256', $tok), $parentId, now() + $ttl]);
    db()->prepare('DELETE FROM login_tokens WHERE expires_at < ?')->execute([now() - 86400]);
    return site_url('login.php?t=' . $tok);
}
function send_mail(string $to, string $subject, string $html): bool {
    $from = cfg()['mail_from'];
    if (getenv('CLUB_DEV')) {   // local testing: write to a log instead of sending
        file_put_contents(data_dir() . '/mail.log', "TO: $to\nSUBJECT: $subject\n$html\n-----\n", FILE_APPEND);
        return true;
    }
    $headers = implode("\r\n", ['MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8',
        'From: 1% Space Club <' . $from . '>', 'Reply-To: ' . $from]);
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers, '-f' . $from);
}
function email_shell(string $inner): string {
    return '<!doctype html><html><body style="margin:0;background:#F4F7FE;font-family:Arial,Helvetica,sans-serif;color:#1A2238">'
        . '<div style="max-width:560px;margin:0 auto;padding:28px 18px">'
        . '<div style="background:#071029;border-radius:18px 18px 0 0;padding:22px 26px;color:#fff;font-weight:bold;letter-spacing:2px;font-size:15px">'
        . '<span style="display:inline-block;background:#0d1a44;border:2px solid #FF7A1A;border-radius:10px;padding:6px 9px;margin-right:10px">1%</span>SPACE CLUB <span style="color:#8FB4FF;font-size:11px">BY SDRO</span></div>'
        . '<div style="background:#fff;border-radius:0 0 18px 18px;padding:26px;font-size:15px;line-height:1.6">' . $inner . '</div>'
        . '<p style="font-size:12px;color:#6B7591;text-align:center;margin-top:16px">1% Space Club · SDRO Space School · <a href="mailto:hello@sdro.live" style="color:#1E4FB8">hello@sdro.live</a></p>'
        . '</div></body></html>';
}
function channel_block(): string {
    $u = valid_link((string)cfg()['channel_link']);
    if ($u === '') { return ''; }
    return '<p style="background:#F4F7FE;border-radius:12px;padding:14px 16px;margin:18px 0"><b>Join the WhatsApp community</b> for your child’s age group: weekly challenges, workshop reminders and launch alerts.<br>'
        . '<a href="' . h($u) . '" style="color:#1E4FB8;font-weight:bold">Join the 1% Space Club community →</a></p>';
}
function email_button(string $url, string $label): string {
    return '<p style="margin:22px 0"><a href="' . h($url) . '" style="background:#E2560B;color:#fff;text-decoration:none;font-weight:bold;padding:14px 24px;border-radius:999px;display:inline-block">' . h($label) . '</a></p>';
}

/* ---------- membership ---------- */
function extend_child(int $childId, int $months = 1): void {
    $q = db()->prepare('SELECT active_until FROM children WHERE id = ?'); $q->execute([$childId]);
    $base = max(now(), (int)$q->fetchColumn());
    db()->prepare('UPDATE children SET active_until = ?, reminded_at = 0 WHERE id = ?')->execute([$base + $months * MONTH_SECONDS, $childId]);
}
/** Find or create parent + child, then extend the child's membership. Returns [parentId, childId]. */
function add_membership(string $email, string $parentName, string $phone, string $childName, int $age, int $months = 1): array {
    $d = db(); $email = strtolower(trim($email));
    $q = $d->prepare('SELECT id FROM parents WHERE email = ?'); $q->execute([$email]);
    $pid = (int)($q->fetchColumn() ?: 0);
    if (!$pid) {
        $d->prepare('INSERT INTO parents(email, name, phone, created_at) VALUES(?, ?, ?, ?)')->execute([$email, $parentName, $phone, now()]);
        $pid = (int)$d->lastInsertId();
    } else {
        if ($parentName !== '') { $d->prepare("UPDATE parents SET name = ? WHERE id = ? AND name = ''")->execute([$parentName, $pid]); }
        if ($phone !== '') { $d->prepare('UPDATE parents SET phone = ? WHERE id = ?')->execute([$phone, $pid]); }
    }
    $q = $d->prepare('SELECT id FROM children WHERE parent_id = ? AND lower(name) = lower(?)'); $q->execute([$pid, $childName]);
    $cid = (int)($q->fetchColumn() ?: 0);
    if ($cid) { $isExisting = true; }
    if (!$cid) {
        $d->prepare('INSERT INTO children(parent_id, name, age, created_at) VALUES(?, ?, ?, ?)')->execute([$pid, $childName, $age, now()]);
        $cid = (int)$d->lastInsertId();
    } elseif ($age >= 6 && $age <= 14) {
        $d->prepare('UPDATE children SET age = ? WHERE id = ?')->execute([$age, $cid]);
    }
    $isNew = !isset($isExisting);
    extend_child($cid, $months);
    student_login($cid);
    return [$pid, $cid, $isNew];
}
function welcome_email(int $parentId, int $childId): void {
    $q = db()->prepare('SELECT p.email, p.name, c.name AS child FROM parents p JOIN children c ON c.parent_id = p.id WHERE p.id = ? AND c.id = ?');
    $q->execute([$parentId, $childId]); $p = $q->fetch();
    if (!$p) { return; }
    $link = new_login_link($parentId, 3 * 86400);
    $hi = $p['name'] !== '' ? 'Hi ' . h($p['name']) . ',' : 'Hi,';
    send_mail($p['email'], 'Welcome to the 1% Space Club! 🚀', email_shell(
        "<p>$hi</p><p>Thank you for joining the <b>1% Space Club</b>! Here’s everything <b>" . h($p['child']) . "</b> needs to get started.</p>"
        . channel_block()
        . '<p><b>Prefer your child not to use WhatsApp?</b> They can follow every update on their own mission dashboard instead: this week’s challenge, live workshop links, badges, certificates and their portfolio.</p>'
        . student_block($childId)
        . '<p>You can also open the dashboard yourself:</p>'
        . email_button($link, 'Open the parent dashboard')
        . '<p style="font-size:13px;color:#5B6580">This button works for 3 days. After that, log in any time at <a href="' . h(site_url()) . '">sdro.live/club</a> with this email address.</p>'
        . '<p>Clear skies,<br>Team 1% Space Club</p>'));
}
function renewal_thanks_email(int $parentId, int $childId): void {
    $q = db()->prepare('SELECT p.email, p.name, c.name AS child, c.active_until FROM parents p JOIN children c ON c.parent_id = p.id WHERE p.id = ? AND c.id = ?');
    $q->execute([$parentId, $childId]); $r = $q->fetch();
    if (!$r) { return; }
    $hi = $r['name'] !== '' ? 'Hi ' . h($r['name']) . ',' : 'Hi,';
    send_mail($r['email'], 'Thanks for renewing the 1% Space Club 🚀', email_shell(
        "<p>$hi</p><p>Thank you! <b>" . h($r['child']) . "</b>'s membership now runs until <b>" . date('j F Y', (int)$r['active_until']) . '</b>.</p>'
        . email_button(new_login_link($parentId, 3 * 86400), 'Open the mission dashboard')
        . '<p>Clear skies,<br>Team 1% Space Club</p>'));
}
/** Email parents whose child's month ends within 5 days. Returns how many emails were sent. */
function send_renewal_reminders(): int {
    $d = db(); $t = now();
    $q = $d->prepare('SELECT c.id, c.name, c.active_until, p.email, p.name AS pname FROM children c JOIN parents p ON p.id = c.parent_id
                      WHERE c.active_until > ? AND c.active_until < ? AND c.reminded_at = 0');
    $q->execute([$t, $t + 5 * 86400]);
    $n = 0;
    foreach ($q->fetchAll() as $r) {
        $hi = $r['pname'] !== '' ? 'Hi ' . h($r['pname']) . ',' : 'Hi,';
        $ok = send_mail($r['email'], str_replace(["\r", "\n"], '', $r['name']) . '’s next month of space missions is ready', email_shell(
            "<p>$hi</p><p><b>" . h($r['name']) . "</b>'s 1% Space Club month ends on <b>" . date('j F Y', (int)$r['active_until']) . '</b>.</p>'
            . '<p>Renew for ₹299 to keep the weekly challenges, live workshops and badges coming. There’s no autopay, so nothing happens unless you choose to renew.</p>'
            . email_button(cfg()['renew_link'], 'Renew for ₹299')
            . '<p style="font-size:13px;color:#5B6580">Please use this same email address when you pay, so the month is added to ' . h($r['name']) . '’s account.</p>'
            . '<p>Clear skies,<br>Team 1% Space Club</p>'));
        if ($ok) { $d->prepare('UPDATE children SET reminded_at = ? WHERE id = ?')->execute([$t, $r['id']]); $n++; }
    }
    return $n;
}

/* ---------- page shell ---------- */
function page_top(string $title, string $nav = ''): void {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Frame-Options: DENY');
    $base = (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/')) ? '../' : '';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex, nofollow"><title>' . h($title) . ' · 1% Space Club</title>'
       . '<link rel="icon" href="/space-club/img/icon.png">'
       . '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Barlow:wght@400;500;600;700&display=swap" rel="stylesheet">'
       . '<link rel="stylesheet" href="' . $base . 'assets/club.css?v=2"></head><body>'
       . '<header class="top"><div class="wrap topin"><a class="brand" href="' . $base . './"><span class="badge1">1%</span><span class="bw"><b>SPACE CLUB</b><small>BY SDRO</small></span></a>'
       . '<nav class="topnav">' . $nav . '</nav></div></header><main class="wrap main">';
}
function page_bottom(): void {
    echo '</main><footer class="foot wrap"><span>© ' . date('Y') . ' 1% Space Club · SDRO Space School · <a href="mailto:hello@sdro.live">hello@sdro.live</a></span>'
       . '<span><a href="/privacy/">Privacy</a> · <a href="/terms/">Terms</a></span></footer>'
       . '<script>document.querySelectorAll("[data-ts]").forEach(function(e){try{var d=new Date(+e.dataset.ts*1000);e.textContent=d.toLocaleString(undefined,{weekday:"short",day:"numeric",month:"short",hour:"numeric",minute:"2-digit"})+" your time";}catch(_){}});</script>'
       . '</body></html>';
}
