<?php
require __DIR__ . '/lib.php';
$parent = current_parent();
$student = $parent ? null : current_student();
if (!$parent && !$student) { redirect('./'); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('dashboard.php'); }
check_csrf();
$cid = (int)($_POST['child'] ?? 0);
$mid = (int)($_POST['mission'] ?? 0);
$d = db();
if ($parent) {
    $q = $d->prepare('SELECT * FROM children WHERE id = ? AND parent_id = ?'); $q->execute([$cid, $parent['id']]);
    $child = $q->fetch();
} else {
    $child = ((int)$student['id'] === $cid) ? $student : null;
}
$q = $d->prepare('SELECT * FROM missions WHERE id = ? AND starts_at <= ?'); $q->execute([$mid, now()]);
$m = $q->fetch();
if ($child && $m && (int)$child['active_until'] > now() && in_group($m['groups_csv'], group_of((int)$child['age']))) {
    $d->prepare('INSERT OR IGNORE INTO completions(child_id, mission_id, created_at) VALUES(?, ?, ?)')->execute([$cid, $mid, now()]);
}
redirect('dashboard.php?child=' . $cid);
