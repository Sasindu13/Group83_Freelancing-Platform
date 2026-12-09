<?php
require __DIR__ . '/../includes/functions.php';
require_role('freelancer');
$fid = profile_id();

if (is_post()) {
    $aid = (int) input('assignment_id');
    $a = get_one('SELECT a.*, c.user_id AS client_user_id FROM assignments a JOIN projects p ON p.project_id = a.project_id
                JOIN clients c ON c.client_id = p.client_id WHERE a.assignment_id = ? AND a.freelancer_id = ?', [$aid, $fid]);
    try {
        if (!$a) {
            flash('error', 'Assignment not found.');
        } elseif (input('action') === 'progress' && $a['status'] === 'active') {
            $pct = max(0, min(100, (int) input('progress')));
            run_query('UPDATE assignments SET progress = ? WHERE assignment_id = ?', [$pct, $aid]);
            flash('success', 'Progress updated to ' . $pct . '%.' . ($pct === 100 ? ' The client can now mark the work as completed.' : ''));
        } elseif (input('action') === 'review') {
            $rating = (int) input('rating');
            if ($rating < 1 || $rating > 5) {
                flash('error', 'Choose a rating from 1 to 5.');
            } else {
                // trg_reviews_before_insert only allows reviews on completed assignments
                run_query("INSERT INTO reviews (assignment_id, reviewer_user_id, reviewee_user_id, reviewer_role, rating, comment) VALUES (?,?,?, 'freelancer', ?, ?)",
                    [$aid, uid(), $a['client_user_id'], $rating, input('comment') ?: null]);
                flash('success', 'Review submitted.');
            }
        }
    } catch (PDOException $e) {
        flash('error', db_error($e));
    }
    back();
}

$work = get_all("SELECT v.*, (SELECT COUNT(*) FROM reviews r WHERE r.assignment_id = v.assignment_id AND r.reviewer_role = 'freelancer') AS reviewed,
                     (SELECT r.rating FROM reviews r WHERE r.assignment_id = v.assignment_id AND r.reviewer_role = 'client') AS client_rating
                FROM vw_project_payment_summary v
               WHERE v.freelancer_id = ?
               ORDER BY FIELD(v.assignment_status, 'active', 'completed', 'cancelled'), v.due_date", [$fid]);

$pageTitle = 'My Work';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>My accepted projects</h1><p class="muted">Update progress on active work, then review the client once the work is completed.</p></div></div>
<?php foreach ($work as $w): ?>
    <div class="card">
        <div class="page-head" style="margin-bottom:.4rem">
            <div><h2 style="margin:0"><?= e($w['title']) ?> <?= badge($w['assignment_status']) ?></h2>
                <small><?= e($w['client_name']) ?> · <?= fdate($w['start_date']) ?> → due <?= fdate($w['due_date']) ?></small></div>
            <div><?= badge($w['payment_status']) ?></div>
        </div>
        <div class="stats">
            <div class="stat"><div class="n"><?= money($w['agreed_amount']) ?></div><div class="l">Agreed</div></div>
            <div class="stat"><div class="n"><?= money($w['platform_fee']) ?></div><div class="l">Platform fee</div></div>
            <div class="stat"><div class="n"><?= money($w['amount_paid']) ?></div><div class="l">Received</div></div>
            <div class="stat"><div class="n"><?= money($w['outstanding_amount']) ?></div><div class="l">Outstanding</div></div>
        </div>
        <?= progress_bar($w['progress']) ?>
        <div style="margin-top:.8rem">
        <?php if ($w['assignment_status'] === 'active'): ?>
            <form method="post" class="filters">
                <?= csrf_field() ?><input type="hidden" name="action" value="progress"><input type="hidden" name="assignment_id" value="<?= (int) $w['assignment_id'] ?>">
                <div><label>Progress %</label><input type="number" name="progress" min="0" max="100" value="<?= (int) $w['progress'] ?>" style="min-width:100px;width:100px"></div>
                <button class="btn btn-sm">Update progress</button>
            </form>
        <?php elseif ($w['assignment_status'] === 'completed'): ?>
            <?php if ($w['client_rating']): ?><p>Client rated you <?= stars($w['client_rating']) ?></p><?php endif; ?>
            <?php if (!$w['reviewed']): ?>
                <form method="post" class="filters">
                    <?= csrf_field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="assignment_id" value="<?= (int) $w['assignment_id'] ?>">
                    <div><label>Rate the client</label><select name="rating"><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= str_repeat('★', $i) ?></option><?php endfor; ?></select></div>
                    <div style="flex:1"><label>Comment</label><input type="text" name="comment" maxlength="500"></div>
                    <button class="btn btn-sm">Submit review</button>
                </form>
            <?php else: ?><p class="muted">You have reviewed this client.</p><?php endif; ?>
        <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php if (!$work): ?><div class="card muted">No accepted projects yet. <a href="projects.php">Find projects</a></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
