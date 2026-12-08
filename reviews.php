<?php
require __DIR__ . '/includes/functions.php';
require_role(['client', 'freelancer']);

// same SELECT for both lists, only the WHERE is different
$select = "SELECT r.*, p.title, p.project_id, ru.full_name AS reviewer_name, ee.full_name AS reviewee_name
             FROM reviews r
             JOIN assignments a ON a.assignment_id = r.assignment_id
             JOIN projects p    ON p.project_id    = a.project_id
             JOIN users ru      ON ru.user_id      = r.reviewer_user_id
             JOIN users ee      ON ee.user_id      = r.reviewee_user_id";

$received = get_all($select . ' WHERE r.reviewee_user_id = ? ORDER BY r.created_at DESC', [uid()]);
$given    = get_all($select . ' WHERE r.reviewer_user_id = ? ORDER BY r.created_at DESC', [uid()]);

// average rating received
$avg = 0;
if (count($received) > 0) {
    $sum = 0;
    foreach ($received as $r) {
        $sum += $r['rating'];
    }
    $avg = $sum / count($received);
}

$pageTitle = 'Reviews';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div><h1>Ratings &amp; reviews</h1><p class="muted">Reviews are left after an assignment is completed.</p></div>
</div>
<div class="stats">
    <div class="stat accent"><div class="n"><?= stars($avg) ?></div><div class="l">Average rating received</div></div>
    <div class="stat"><div class="n"><?= count($received) ?></div><div class="l">Reviews received</div></div>
    <div class="stat"><div class="n"><?= count($given) ?></div><div class="l">Reviews given</div></div>
</div>
<div class="grid grid-2">
    <?php foreach (['Received' => $received, 'Given' => $given] as $title => $list): ?>
    <div class="card">
        <h2><?= $title ?></h2>
        <?php foreach ($list as $r): ?>
            <div class="review">
                <?= stars($r['rating']) ?> — <b><?= e($title === 'Received' ? $r['reviewer_name'] : $r['reviewee_name']) ?></b>
                <div class="muted"><?= e($r['title']) ?> · <?= fdate($r['created_at']) ?></div>
                <p><?= e($r['comment']) ?></p>
            </div>
        <?php endforeach; ?>
        <?php if (!$list): ?><p class="muted">No reviews yet.</p><?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
