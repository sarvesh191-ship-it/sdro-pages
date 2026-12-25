<?php
require __DIR__ . '/lib.php';
$parent = current_parent();
$student = $parent ? null : current_student();
if (!$parent && !$student) { redirect('./'); }
$d = db();

if ($parent) {
    $q = $d->prepare('SELECT * FROM children WHERE parent_id = ? ORDER BY id'); $q->execute([$parent['id']]);
    $kids = $q->fetchAll();
} else {
    $kids = [$student];
}
$newCode = '';
if ($parent && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'new_code') {
    check_csrf();
    foreach ($kids as $k) { if ((int)$k['id'] === (int)$_POST['child']) { $newCode = student_login((int)$k['id'], true)[1]; } }
    $q->execute([$parent['id']]); $kids = $q->fetchAll();
}
$logout = '<form method="post" action="logout.php" class="inline">' . csrf_field() . '<button class="linkbtn" type="submit">Log out</button></form>';
page_top('Mission dashboard', $logout);

if (!$kids) {
    echo '<div class="note">We couldn’t find a child on this membership yet. Please email <a href="mailto:hello@sdro.live">hello@sdro.live</a> and we’ll fix it.</div>';
    page_bottom(); exit;
}
$cid = (int)($_GET['child'] ?? $kids[0]['id']);
$child = null;
foreach ($kids as $k) { if ((int)$k['id'] === $cid) { $child = $k; } }
if (!$child) { $child = $kids[0]; $cid = (int)$child['id']; }

$g = group_of((int)$child['age']);
$active = (int)$child['active_until'] > now();
$daysLeft = max(0, (int)ceil(((int)$child['active_until'] - now()) / 86400));

$q = $d->prepare('SELECT * FROM missions WHERE starts_at <= ? ORDER BY starts_at DESC, id DESC LIMIT 60'); $q->execute([now()]);
$missions = array_values(array_filter($q->fetchAll(), fn($m) => in_group($m['groups_csv'], $g)));
$missions = array_slice($missions, 0, 12);

$q = $d->prepare('SELECT c.mission_id, c.created_at, m.title, m.xp FROM completions c JOIN missions m ON m.id = c.mission_id WHERE c.child_id = ? ORDER BY c.created_at DESC');
$q->execute([$cid]); $done = $q->fetchAll();
$doneIds = array_column($done, 'mission_id');
$xp = array_sum(array_map('intval', array_column($done, 'xp')));
[$rank, $nextRank, $nextXp, $rankXp] = rank_for($xp);
$pct = $nextXp ? (int)round(100 * ($xp - $rankXp) / max(1, $nextXp - $rankXp)) : 100;

$q = $d->prepare('SELECT * FROM workshops WHERE starts_at >= ? ORDER BY starts_at LIMIT 20'); $q->execute([now() - 2 * 3600]);
$workshops = array_slice(array_values(array_filter($q->fetchAll(), fn($w) => in_group($w['groups_csv'], $g))), 0, 4);

$q = $d->prepare('SELECT * FROM certificates WHERE child_id = ? ORDER BY issued_at DESC'); $q->execute([$cid]); $certs = $q->fetchAll();
$nDone = count($done);
?>
<?php if (count($kids) > 1): ?>
<nav class="kids" aria-label="Choose child">
  <?php foreach ($kids as $k): ?>
    <a class="kid<?= (int)$k['id'] === $cid ? ' on' : '' ?>" href="?child=<?= (int)$k['id'] ?>"><?= h($k['name']) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<section class="hero">
  <div class="stars" aria-hidden="true"></div>
  <div class="herol">
    <p class="kick light"><?= h(GROUPS[$g][0]) ?> · Ages <?= h(GROUPS[$g][1]) ?></p>
    <h1><?= h($child['name']) ?>’s <span>mission control</span></h1>
    <div class="rankrow"><span class="rank"><?= h($rank) ?></span><span class="xp"><b><?= $xp ?></b> XP</span><span class="xp"><b><?= $nDone ?></b> mission<?= $nDone === 1 ? "" : "s" ?> done</span></div>
    <div class="bar" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progress to next rank"><span style="width:<?= $pct ?>%"></span></div>
    <p class="small light"><?= $nextRank ? (($nextXp - $xp) . ' XP to ' . h($nextRank)) : 'Top rank reached!' ?></p>
  </div>
  <div class="heror">
    <?php if ($active): ?>
      <div class="memb ok"><b>Membership active</b><br><?= $daysLeft ?> day<?= $daysLeft === 1 ? '' : 's' ?> left · until <?= date('j M Y', (int)$child['active_until']) ?></div>
      <?php if ($daysLeft <= 5 && $parent): ?><a class="btn small" href="<?= h(cfg()['renew_link']) ?>" rel="noopener">Renew for ₹299</a><?php endif; ?>
    <?php elseif ($parent): ?>
      <div class="memb off"><b>Membership paused</b><br>Renew to unlock this month’s missions and workshops.</div>
      <a class="btn small" href="<?= h(cfg()['renew_link']) ?>" rel="noopener">Renew for ₹299</a>
      <p class="small light">Use <?= h($parent['email']) ?> when you pay.</p>
    <?php else: ?>
      <div class="memb off"><b>Membership paused</b><br>Ask your parent to renew to unlock this month’s missions.</div>
    <?php endif; ?>
  </div>
</section>

<div class="grid2">
  <section class="panel">
    <h2>This week’s <span class="hl">missions</span></h2>
    <?php if (!$missions): ?>
      <p class="muted">Your first missions arrive soon. Check back this week!</p>
    <?php endif; ?>
    <div class="missions">
    <?php foreach ($missions as $i => $m): $isDone = in_array($m['id'], $doneIds); ?>
      <article class="mission<?= $isDone ? ' done' : '' ?>">
        <div class="mhead"><h3><?= h($m['title']) ?></h3><span class="pill">+<?= (int)$m['xp'] ?> XP</span></div>
        <p class="mdate"><?= date('j M', (int)$m['starts_at']) ?><?= $i === 0 ? ' · Newest' : '' ?></p>
        <?php if ($m['body'] !== ''): ?><p><?= nl2br(h($m['body'])) ?></p><?php endif; ?>
        <div class="mact">
          <?php if ($active && $m['link'] !== ''): ?><a class="btn ghost small" href="<?= h($m['link']) ?>" target="_blank" rel="noopener">Open worksheet</a><?php endif; ?>
          <?php if ($isDone): ?>
            <span class="donetag">✓ Mission complete</span>
          <?php elseif ($active): ?>
            <form method="post" action="complete.php" class="inline"><?= csrf_field() ?><input type="hidden" name="child" value="<?= $cid ?>"><input type="hidden" name="mission" value="<?= (int)$m['id'] ?>"><button class="btn small" type="submit">I finished this mission</button></form>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
    </div>
  </section>

  <aside class="side">
    <section class="panel">
      <h2>Live <span class="hl">workshops</span></h2>
      <?php if (!$workshops): ?><p class="muted">The next workshop date will appear here.</p><?php endif; ?>
      <?php foreach ($workshops as $w): ?>
        <div class="ws">
          <p class="wst"><?= h($w['title']) ?></p>
          <p class="small"><?= date('D j M, g:i A', (int)$w['starts_at']) ?> IST<br><span class="muted" data-ts="<?= (int)$w['starts_at'] ?>"></span></p>
          <?php if ($active && $w['link'] !== ''): ?><a class="btn small" href="<?= h($w['link']) ?>" target="_blank" rel="noopener">Join on Zoom</a>
          <?php elseif (!$active): ?><p class="small muted">Renew to get the join link.</p><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
    <?php if ($parent): ?>
    <section class="panel">
      <h2>Student <span class="hl">login</span></h2>
      <p class="small"><?= h($child['name']) ?> can log in at <b>sdro.live/club</b> without your email or WhatsApp.</p>
      <p class="creds">Username <b><?= h($child['username']) ?></b><br>Secret code <b><?= h($child['code']) ?></b></p>
      <?php if ($newCode !== ''): ?><p class="small" style="color:#1d7a43"><b>New code saved.</b> The old one no longer works.</p><?php endif; ?>
      <form method="post" class="inline" onsubmit="return confirm('Make a new secret code? The old code will stop working.')"><?= csrf_field() ?><input type="hidden" name="action" value="new_code"><input type="hidden" name="child" value="<?= $cid ?>"><button class="linkbtn" type="submit">Make a new secret code</button></form>
    </section>
    <?php $ch = valid_link((string)cfg()['channel_link']); if ($ch !== ''): ?>
    <section class="panel chan">
      <h2>WhatsApp <span class="hl">community</span></h2>
      <p class="small">Weekly challenges, workshop reminders and launch alerts for parents.</p>
      <a class="btn small wa" href="<?= h($ch) ?>" target="_blank" rel="noopener">Join the community</a>
    </section>
    <?php endif; endif; ?>
    <section class="panel">
      <h2><span class="hl">Badges</span></h2>
      <div class="badges">
      <?php foreach (BADGES as $b): $got = $nDone >= $b[0]; ?>
        <div class="bdg<?= $got ? ' got' : '' ?>" title="<?= h($b[2]) ?>">
          <span class="bico" aria-hidden="true"><?= $got ? '★' : '☆' ?></span>
          <span><b><?= h($b[1]) ?></b><small><?= $got ? 'Earned' : h($b[2]) ?></small></span>
        </div>
      <?php endforeach; ?>
      </div>
    </section>
  </aside>
</div>

<section class="panel">
  <h2><?= h($child['name']) ?>’s <span class="hl">certificates</span></h2>
  <?php if (!$certs): ?><p class="muted">Certificates appear here as <?= h($child['name']) ?> completes challenges. Keep going!</p><?php endif; ?>
  <div class="certs">
    <?php foreach ($certs as $c): ?>
      <a class="cert" href="cert.php?c=<?= h($c['code']) ?>"><span class="cseal" aria-hidden="true">1%</span><span><b><?= h($c['title']) ?></b><small>Issued <?= date('j M Y', (int)$c['issued_at']) ?> · View &amp; download</small></span></a>
    <?php endforeach; ?>
  </div>
</section>

<section class="panel">
  <h2>Mission <span class="hl">portfolio</span></h2>
  <?php if (!$done): ?><p class="muted">Every mission <?= h($child['name']) ?> finishes is saved here, building a portfolio of space learning.</p><?php endif; ?>
  <ol class="timeline">
    <?php foreach ($done as $c): ?>
      <li><span class="tdot" aria-hidden="true"></span><b><?= h($c['title']) ?></b><span class="muted"> · <?= date('j M Y', (int)$c['created_at']) ?> · +<?= (int)$c['xp'] ?> XP</span></li>
    <?php endforeach; ?>
  </ol>
</section>
<?php page_bottom();
