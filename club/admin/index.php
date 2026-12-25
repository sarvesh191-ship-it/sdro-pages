<?php
require dirname(__DIR__) . '/lib.php';
start_session();
$c = cfg();
if ($c['admin_hash'] === '') { redirect('setup.php'); }
$d = db();

/* ---------- login ---------- */
if (!is_admin()) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        if (rate_limited('admin:' . client_ip(), 6, 900)) { $err = 'Too many attempts. Wait 15 minutes.'; }
        elseif (password_verify((string)($_POST['password'] ?? ''), $c['admin_hash'])) {
            session_regenerate_id(true); $_SESSION['admin'] = 1; redirect('./');
        } else { usleep(400000); $err = 'That password isn’t right.'; }
    }
    page_top('Admin');
    echo '<section class="auth"><div class="authcard"><p class="kick">Admin</p><h1>Club <span class="hl">admin</span></h1>';
    if ($err) { echo '<div class="note bad">' . h($err) . '</div>'; }
    echo '<form method="post" class="stack">' . csrf_field() . '<label for="pw">Password</label><input id="pw" name="password" type="password" autocomplete="current-password" required><button class="btn" type="submit">Log in</button></form></div></section>';
    page_bottom(); exit;
}

/* ---------- actions ---------- */
$msg = '';
function groups_from_post(): string {
    $g = array_values(array_intersect(array_keys(GROUPS), (array)($_POST['groups'] ?? [])));
    return $g ? implode(',', $g) : implode(',', array_keys(GROUPS));
}
function ts_from_post(string $date, string $time = '00:00'): int {
    $t = strtotime(trim($date) . ' ' . trim($time) . ' Asia/Kolkata');
    return $t ?: now();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['action'] ?? '');
    if ($a === 'logout') { unset($_SESSION['admin']); redirect('./'); }
    if ($a === 'add_mission') {
        $title = clean_text((string)$_POST['title'], 120);
        if ($title !== '') {
            $d->prepare('INSERT INTO missions(title, body, link, xp, groups_csv, starts_at, created_at) VALUES(?,?,?,?,?,?,?)')->execute([
                $title, clean_text((string)$_POST['body'], 2000), valid_link((string)$_POST['link']),
                max(0, min(500, (int)$_POST['xp'])), groups_from_post(), ts_from_post((string)$_POST['date']), now()]);
            $msg = 'Mission added.';
        }
    } elseif ($a === 'del_mission') {
        $d->prepare('DELETE FROM missions WHERE id = ?')->execute([(int)$_POST['id']]); $msg = 'Mission deleted.';
    } elseif ($a === 'add_workshop') {
        $title = clean_text((string)$_POST['title'], 120);
        if ($title !== '') {
            $d->prepare('INSERT INTO workshops(title, starts_at, link, groups_csv, created_at) VALUES(?,?,?,?,?)')->execute([
                $title, ts_from_post((string)$_POST['date'], (string)$_POST['time']), valid_link((string)$_POST['link']), groups_from_post(), now()]);
            $msg = 'Workshop added.';
        }
    } elseif ($a === 'del_workshop') {
        $d->prepare('DELETE FROM workshops WHERE id = ?')->execute([(int)$_POST['id']]); $msg = 'Workshop deleted.';
    } elseif ($a === 'add_member') {
        $email = strtolower(clean_text((string)$_POST['email'], 160));
        $child = clean_text((string)$_POST['child'], 60);
        $age = (int)$_POST['age'];
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && $child !== '' && $age >= 6 && $age <= 14) {
            [$pid, $newCid] = add_membership($email, clean_text((string)$_POST['pname'], 80), clean_text((string)$_POST['phone'], 32), $child, $age, max(1, min(12, (int)$_POST['months'])));
            if (!empty($_POST['send'])) { welcome_email($pid, $newCid); }
            $msg = 'Member saved' . (!empty($_POST['send']) ? ' and welcome email sent.' : '.');
        } else { $msg = 'Please give a valid email, the child’s name and an age from 6 to 14.'; }
    } elseif ($a === 'extend') {
        extend_child((int)$_POST['child'], 1); $msg = 'Added one month.';
    } elseif ($a === 'send_link') {
        $q = $d->prepare('SELECT c.id, c.parent_id FROM children c WHERE c.id = ?'); $q->execute([(int)$_POST['child']]);
        if ($r = $q->fetch()) { welcome_email((int)$r['parent_id'], (int)$r['id']); $msg = 'Welcome email sent again (community link, student login and parent link).'; }
    } elseif ($a === 'new_code') {
        [$u, $code] = student_login((int)$_POST['child'], true); $msg = "New secret code for $u: $code";
    } elseif ($a === 'del_child') {
        $d->prepare('DELETE FROM children WHERE id = ?')->execute([(int)$_POST['child']]);
        $d->exec('DELETE FROM parents WHERE id NOT IN (SELECT parent_id FROM children)');
        $msg = 'Member removed.';
    } elseif ($a === 'reminders') {
        $msg = 'Renewal reminders sent: ' . send_renewal_reminders() . '.';
    } elseif ($a === 'issue_cert') {
        $title = clean_text((string)$_POST['title'], 60);
        $cid = (int)$_POST['child'];
        if ($title !== '' && $cid) {
            $code = strtoupper(substr(str_replace(['0', 'O', '1', 'I'], '', bin2hex(random_bytes(10))), 0, 10));
            $d->prepare('INSERT INTO certificates(code, child_id, title, description, issued_at) VALUES(?,?,?,?,?)')
              ->execute([$code, $cid, $title, clean_text((string)$_POST['desc'], 240), now()]);
            $msg = 'Certificate issued.';
        }
    } elseif ($a === 'del_cert') {
        $d->prepare('DELETE FROM certificates WHERE id = ?')->execute([(int)$_POST['id']]); $msg = 'Certificate deleted.';
    } elseif ($a === 'settings') {
        $secret = trim((string)$_POST['secret']);
        if ($secret !== '') { $c['webhook_secret'] = $secret; }
        $c['renew_link'] = valid_link((string)$_POST['renew']) ?: DEFAULT_RENEW_LINK;
        $c['channel_link'] = valid_link((string)$_POST['channel']);
        $from = strtolower(clean_text((string)$_POST['from'], 120));
        if (filter_var($from, FILTER_VALIDATE_EMAIL)) { $c['mail_from'] = $from; }
        $c['amount_paise'] = max(100, (int)round(((float)$_POST['amount']) * 100));
        if (strlen((string)$_POST['newpw']) >= 10) { $c['admin_hash'] = password_hash((string)$_POST['newpw'], PASSWORD_DEFAULT); }
        save_cfg($c);
        $msg = 'Settings saved.';
    }
    $tab = preg_replace('/[^a-z]/', '', (string)($_POST['tab'] ?? 'missions'));
    redirect('./?tab=' . $tab . '&msg=' . rawurlencode($msg));
}

/* ---------- views ---------- */
$tab = preg_replace('/[^a-z]/', '', (string)($_GET['tab'] ?? 'missions')) ?: 'missions';
$msg = clean_text((string)($_GET['msg'] ?? ''), 200);
if (!empty($_GET['saved'])) { $msg = 'Admin set up. Next, add the webhook secret and your WhatsApp community link here.'; }
$nav = '<a href="../" target="_blank">Member site</a><form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="logout"><button class="linkbtn" type="submit">Log out</button></form>';
page_top('Admin', $nav);
$tabs = ['missions' => 'Missions', 'workshops' => 'Workshops', 'members' => 'Members', 'certificates' => 'Certificates', 'settings' => 'Settings'];
echo '<h1>Club <span class="hl">admin</span></h1><nav class="tabs">';
foreach ($tabs as $k => $v) { echo '<a class="tab' . ($k === $tab ? ' on' : '') . '" href="?tab=' . $k . '">' . $v . '</a>'; }
echo '</nav>';
if ($msg) { echo '<div class="note ok">' . h($msg) . '</div>'; }
function hidden(string $action, string $tab): string { return csrf_field() . '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="tab" value="' . h($tab) . '">'; }
function group_checks(): string {
    $o = '<div class="checks">';
    foreach (GROUPS as $k => $g) { $o .= '<label><input type="checkbox" name="groups[]" value="' . $k . '" checked> ' . h($g[0]) . ' (' . h($g[1]) . ')</label>'; }
    return $o . '</div>';
}
function group_names(string $csv): string {
    $n = array_map(fn($k) => GROUPS[$k][0] ?? $k, explode(',', $csv));
    return count($n) === count(GROUPS) ? 'All ages' : implode(', ', $n);
}

if ($tab === 'missions') { ?>
<section class="panel"><h2>Add a <span class="hl">mission</span></h2>
<form method="post" class="formgrid"><?= hidden('add_mission', 'missions') ?>
  <div class="full"><label for="mt">Title</label><input id="mt" name="title" required maxlength="120" placeholder="Week 1: Phases of the Moon"></div>
  <div class="full"><label for="mb">What to do</label><textarea id="mb" name="body" rows="4" maxlength="2000" placeholder="Download the worksheet, watch the Moon for 3 nights and draw what you see."></textarea></div>
  <div><label for="ml">Worksheet or resource link (https://…)</label><input id="ml" name="link" type="url" placeholder="https://drive.google.com/…"></div>
  <div><label for="mx">XP</label><input id="mx" name="xp" type="number" min="0" max="500" value="50"></div>
  <div><label for="md">Show from (date)</label><input id="md" name="date" type="date" value="<?= date('Y-m-d') ?>"></div>
  <div class="full"><label>Age groups</label><?= group_checks() ?></div>
  <div class="full"><button class="btn" type="submit">Add mission</button></div>
</form></section>
<section class="panel"><h2>All <span class="hl">missions</span></h2><div class="scroll"><table class="tbl"><tr><th>From</th><th>Title</th><th>Groups</th><th>XP</th><th>Done by</th><th></th></tr>
<?php foreach ($d->query('SELECT m.*, (SELECT COUNT(*) FROM completions c WHERE c.mission_id = m.id) n FROM missions m ORDER BY starts_at DESC') as $m): ?>
<tr><td><?= date('j M Y', (int)$m['starts_at']) ?></td><td><b><?= h($m['title']) ?></b><?= $m['link'] ? '<br><a href="' . h($m['link']) . '" target="_blank" rel="noopener">resource</a>' : '' ?></td><td><?= h(group_names($m['groups_csv'])) ?></td><td><?= (int)$m['xp'] ?></td><td><?= (int)$m['n'] ?></td>
<td><form method="post" onsubmit="return confirm('Delete this mission? Children lose its XP.')"><?= hidden('del_mission', 'missions') ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="linkbtn" type="submit">Delete</button></form></td></tr>
<?php endforeach; ?></table></div></section>
<?php } elseif ($tab === 'workshops') { ?>
<section class="panel"><h2>Add a live <span class="hl">workshop</span></h2>
<form method="post" class="formgrid"><?= hidden('add_workshop', 'workshops') ?>
  <div class="full"><label for="wt">Title</label><input id="wt" name="title" required maxlength="120" placeholder="Live: How rockets reach orbit"></div>
  <div><label for="wd">Date</label><input id="wd" name="date" type="date" required></div>
  <div><label for="wtm">Time (IST)</label><input id="wtm" name="time" type="time" required value="17:00"></div>
  <div class="full"><label for="wl">Zoom link (https://…)</label><input id="wl" name="link" type="url" placeholder="https://zoom.us/j/…"></div>
  <div class="full"><label>Age groups</label><?= group_checks() ?></div>
  <div class="full"><button class="btn" type="submit">Add workshop</button></div>
</form></section>
<section class="panel"><h2>Upcoming &amp; past <span class="hl">workshops</span></h2><div class="scroll"><table class="tbl"><tr><th>When (IST)</th><th>Title</th><th>Groups</th><th></th></tr>
<?php foreach ($d->query('SELECT * FROM workshops ORDER BY starts_at DESC') as $w): ?>
<tr><td><?= date('D j M Y, g:i A', (int)$w['starts_at']) ?></td><td><b><?= h($w['title']) ?></b></td><td><?= h(group_names($w['groups_csv'])) ?></td>
<td><form method="post"><?= hidden('del_workshop', 'workshops') ?><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="linkbtn" type="submit">Delete</button></form></td></tr>
<?php endforeach; ?></table></div></section>
<?php } elseif ($tab === 'members') {
$rows = $d->query('SELECT c.*, p.email, p.name pname, p.phone, (SELECT COALESCE(SUM(m.xp),0) FROM completions x JOIN missions m ON m.id = x.mission_id WHERE x.child_id = c.id) xp FROM children c JOIN parents p ON p.id = c.parent_id ORDER BY c.active_until DESC')->fetchAll();
$activeN = count(array_filter($rows, fn($r) => (int)$r['active_until'] > now())); ?>
<section class="panel"><h2>Add a member <span class="hl">manually</span></h2>
<p class="muted">For existing students, cash or bank payments, or a payment the webhook missed. Adding the same parent email and child name again adds more months.</p>
<form method="post" class="formgrid"><?= hidden('add_member', 'members') ?>
  <div><label for="ae">Parent’s email</label><input id="ae" name="email" type="email" required></div>
  <div><label for="ap">Parent’s name</label><input id="ap" name="pname" maxlength="80"></div>
  <div><label for="aph">Phone / WhatsApp</label><input id="aph" name="phone" maxlength="32"></div>
  <div><label for="ac">Child’s name</label><input id="ac" name="child" required maxlength="60"></div>
  <div><label for="aa">Child’s age</label><select id="aa" name="age"><?php for ($i = 6; $i <= 14; $i++) { echo "<option" . ($i === 10 ? ' selected' : '') . ">$i</option>"; } ?></select></div>
  <div><label for="am">Months</label><input id="am" name="months" type="number" min="1" max="12" value="1"></div>
  <div class="full checks"><label><input type="checkbox" name="send" value="1" checked> Email the parent the welcome email (WhatsApp community link + student login)</label></div>
  <div class="full"><button class="btn" type="submit">Save member</button></div>
</form></section>
<section class="panel"><h2>Members <span class="hl"><?= $activeN ?> active</span></h2>
<form method="post" style="margin-bottom:12px"><?= hidden('reminders', 'members') ?><button class="btn ghost small" type="submit">Send renewal reminders now (months ending within 5 days)</button></form>
<div class="scroll"><table class="tbl"><tr><th>Child</th><th>Student login</th><th>Parent</th><th>Group</th><th>Status</th><th>XP</th><th></th></tr>
<?php foreach ($rows as $r): $on = (int)$r['active_until'] > now(); ?>
<tr><td><b><?= h($r['name']) ?></b><br><span class="muted"><?= (int)$r['age'] ?> yrs</span></td>
<td><code><?= h($r['username']) ?></code><br><code><?= h($r['code']) ?></code></td>
<td><?= h($r['pname']) ?><br><a href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a><br><span class="muted"><?= h($r['phone']) ?></span></td>
<td><?= h(GROUPS[group_of((int)$r['age'])][0]) ?></td>
<td><span class="tag <?= $on ? 'ok' : 'off' ?>"><?= $on ? 'Active' : 'Ended' ?></span><br><span class="muted">until <?= date('j M Y', (int)$r['active_until']) ?></span></td>
<td><?= (int)$r['xp'] ?></td>
<td><form method="post" class="inline"><?= hidden('extend', 'members') ?><input type="hidden" name="child" value="<?= (int)$r['id'] ?>"><button class="linkbtn" type="submit">+1 month</button></form><br>
<form method="post" class="inline"><?= hidden('send_link', 'members') ?><input type="hidden" name="child" value="<?= (int)$r['id'] ?>"><button class="linkbtn" type="submit">Resend welcome email</button></form><br>
<form method="post" class="inline"><?= hidden('new_code', 'members') ?><input type="hidden" name="child" value="<?= (int)$r['id'] ?>"><button class="linkbtn" type="submit">New secret code</button></form><br>
<form method="post" class="inline" onsubmit="return confirm('Remove this child and all their progress?')"><?= hidden('del_child', 'members') ?><input type="hidden" name="child" value="<?= (int)$r['id'] ?>"><button class="linkbtn" type="submit">Remove</button></form></td></tr>
<?php endforeach; ?></table></div></section>
<?php } elseif ($tab === 'certificates') {
$kids = $d->query('SELECT c.id, c.name, p.email FROM children c JOIN parents p ON p.id = c.parent_id ORDER BY c.name')->fetchAll(); ?>
<section class="panel"><h2>Issue a <span class="hl">certificate</span></h2>
<form method="post" class="formgrid"><?= hidden('issue_cert', 'certificates') ?>
  <div class="full"><label for="cc">Child</label><select id="cc" name="child" required><?php foreach ($kids as $k) { echo '<option value="' . (int)$k['id'] . '">' . h($k['name'] . ' — ' . $k['email']) . '</option>'; } ?></select></div>
  <div class="full"><label for="ct">Certificate title</label><input id="ct" name="title" required maxlength="60" placeholder="Moon Watcher"></div>
  <div class="full"><label for="cd">Line under the title (optional)</label><input id="cd" name="desc" maxlength="240" placeholder="for observing and recording the phases of the Moon in the 1% Space Club."></div>
  <div class="full"><button class="btn" type="submit">Issue certificate</button></div>
</form></section>
<section class="panel"><h2>Issued <span class="hl">certificates</span></h2><div class="scroll"><table class="tbl"><tr><th>Date</th><th>Child</th><th>Title</th><th>Link</th><th></th></tr>
<?php foreach ($d->query('SELECT cf.*, c.name FROM certificates cf JOIN children c ON c.id = cf.child_id ORDER BY issued_at DESC') as $cf): ?>
<tr><td><?= date('j M Y', (int)$cf['issued_at']) ?></td><td><?= h($cf['name']) ?></td><td><b><?= h($cf['title']) ?></b></td><td><a href="../cert.php?c=<?= h($cf['code']) ?>" target="_blank">View</a></td>
<td><form method="post"><?= hidden('del_cert', 'certificates') ?><input type="hidden" name="id" value="<?= (int)$cf['id'] ?>"><button class="linkbtn" type="submit">Delete</button></form></td></tr>
<?php endforeach; ?></table></div></section>
<?php } else { ?>
<section class="panel"><h2>Club <span class="hl">settings</span></h2>
<form method="post" class="formgrid"><?= hidden('settings', 'settings') ?>
  <div class="full"><label for="sch">WhatsApp community invite link (goes only in the parents’ welcome email and parent dashboard, never to students)</label><input id="sch" name="channel" type="url" value="<?= h($c['channel_link']) ?>" placeholder="https://chat.whatsapp.com/…"></div>
  <div class="full"><label for="sr">Renewal payment link</label><input id="sr" name="renew" type="url" value="<?= h($c['renew_link']) ?>"></div>
  <div><label for="sa">Membership price (₹) that the webhook accepts</label><input id="sa" name="amount" type="number" min="1" step="1" value="<?= h((string)((int)$c['amount_paise'] / 100)) ?>"></div>
  <div><label for="sf">Send emails from</label><input id="sf" name="from" type="email" value="<?= h($c['mail_from']) ?>"></div>
  <div class="full"><label for="ss">Razorpay webhook secret <?= $c['webhook_secret'] !== '' ? '(saved — leave empty to keep it)' : '(not set yet)' ?></label><input id="ss" name="secret" type="password" autocomplete="off"></div>
  <div class="full"><label for="snp">New admin password (leave empty to keep the current one)</label><input id="snp" name="newpw" type="password" autocomplete="new-password" minlength="10"></div>
  <div class="full"><button class="btn" type="submit">Save settings</button></div>
</form></section>
<section class="panel"><h2>Connect <span class="hl">Razorpay</span></h2>
<p>In Razorpay: <b>Settings → Webhooks → Add New Webhook</b></p>
<ul><li>Webhook URL: <b><?= h(site_url('webhook.php')) ?></b></li><li>Secret: the same secret you save above</li><li>Event: <b>payment.captured</b></li></ul>
<h2 style="margin-top:22px">Daily <span class="hl">renewal reminders</span></h2>
<p>To send reminders automatically, add a daily cron job in hPanel (Advanced → Cron Jobs) that opens this address:</p>
<p><code style="word-break:break-all"><?= h(site_url('cron.php?key=' . $c['cron_key'])) ?></code></p>
<p class="muted">Keep this address private. You can also send reminders by hand from the Members tab.</p>
</section>
<?php }
page_bottom();
