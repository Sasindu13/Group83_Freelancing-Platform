<?php
require __DIR__ . '/../includes/functions.php';
require_role('client');

$id = (int) ($_GET['id'] ?? 0);
$project = get_one('SELECT p.*, c.name AS category, s.service_name
                  FROM projects p
                  JOIN ai_categories c ON c.category_id = p.category_id
                  LEFT JOIN ai_services s ON s.service_id = p.service_id
                 WHERE p.project_id = ? AND p.client_id = ?', [$id, profile_id()]);
if (!$project) {
    flash('error', 'Project not found.');
    redirect('client/projects.php');
}
$assignment = get_one('SELECT a.*, u.full_name AS freelancer_name, u.user_id AS freelancer_user_id
                     FROM assignments a JOIN freelancers f ON f.freelancer_id = a.freelancer_id JOIN users u ON u.user_id = f.user_id
                    WHERE a.project_id = ?', [$id]);

/* ---------- actions ---------- */
if (is_post()) {
    $action = input('action');
    try {
        switch ($action) {
            case 'add_requirement':
                if ($project['status'] === 'open' && input('requirement_text') !== '') {
                    run_query('INSERT INTO project_requirements (project_id, requirement_text, priority, is_mandatory) VALUES (?,?,?,?)', [
                        $id, mb_substr(input('requirement_text'), 0, 255),
                        in_array(input('priority'), ['low', 'medium', 'high'], true) ? input('priority') : 'medium',
                        input('is_mandatory') ? 1 : 0,
                    ]);
                    flash('success', 'Requirement added.');
                }
                break;

            case 'delete_requirement':
                run_query('DELETE FROM project_requirements WHERE requirement_id = ? AND project_id = ?', [(int) input('requirement_id'), $id]);
                flash('success', 'Requirement removed.');
                break;

            case 'accept':
                // Stored procedure validates and creates the assignment; triggers update statuses
                call_procedure('CALL sp_assign_freelancer(?, ?, @aid)', [(int) input('proposal_id'), profile_id()]);
                flash('success', 'Freelancer selected. The project is now in progress and the other proposals were rejected automatically.');
                break;

            case 'reject':
                run_query("UPDATE proposals SET status = 'rejected' WHERE proposal_id = ? AND project_id = ? AND status = 'pending'", [(int) input('proposal_id'), $id]);
                flash('success', 'Proposal rejected.');
                break;

            case 'cancel':
                if ($project['status'] === 'open') {
                    run_query("UPDATE projects SET status = 'cancelled' WHERE project_id = ?", [$id]);
                    flash('success', 'Project cancelled.');
                }
                break;

            case 'complete':
                if ($assignment && $assignment['status'] === 'active') {
                    run_query("UPDATE assignments SET status = 'completed' WHERE assignment_id = ?", [$assignment['assignment_id']]);
                    flash('success', 'Work marked as completed. You can now pay any remaining balance and leave a review.');
                }
                break;

            case 'pay':
                if ($assignment) {
                    $amount = round((float) input('amount'), 2);
                    $method = input('payment_method');
                    if ($amount <= 0 || !in_array($method, ['card', 'bank_transfer', 'paypal', 'wallet'], true)) {
                        flash('error', 'Enter a valid amount and payment method.');
                        break;
                    }
                    $ref = 'TXN-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
                    // trg_payments_before_insert validates the amount; trg_payments_after_insert updates the balance
                    run_query("INSERT INTO payments (assignment_id, amount, payment_method, transaction_ref, status, notes) VALUES (?,?,?,?, 'completed', ?)",
                        [$assignment['assignment_id'], $amount, $method, $ref, input('notes') ?: null]);
                    flash('success', 'Payment of ' . money($amount) . ' recorded (ref ' . $ref . ').');
                }
                break;

            case 'review':
                $rating = (int) input('rating');
                if ($assignment && $rating >= 1 && $rating <= 5) {
                    run_query("INSERT INTO reviews (assignment_id, reviewer_user_id, reviewee_user_id, reviewer_role, rating, comment) VALUES (?,?,?, 'client', ?, ?)",
                        [$assignment['assignment_id'], uid(), $assignment['freelancer_user_id'], $rating, input('comment') ?: null]);
                    flash('success', 'Thank you for your review.');
                }
                break;
        }
    } catch (PDOException $e) {
        flash('error', db_error($e));
    }
    back();
}

/* ---------- data ---------- */
$skills = get_all('SELECT s.skill_name, ps.importance FROM project_skills ps JOIN skills s ON s.skill_id = ps.skill_id WHERE ps.project_id = ? ORDER BY ps.importance, s.skill_name', [$id]);
$requirements = get_all("SELECT * FROM project_requirements WHERE project_id = ? ORDER BY FIELD(priority, 'high', 'medium', 'low'), requirement_id", [$id]);
$proposals = get_all("SELECT pr.*, u.full_name, f.freelancer_id, f.headline, f.avg_rating, f.hourly_rate,
                          fn_skill_match_percent(pr.freelancer_id, pr.project_id) AS match_pct,
                          (SELECT COUNT(*) FROM assignments x WHERE x.freelancer_id = f.freelancer_id AND x.status = 'completed') AS completed_jobs
                     FROM proposals pr
                     JOIN freelancers f ON f.freelancer_id = pr.freelancer_id
                     JOIN users u ON u.user_id = f.user_id
                    WHERE pr.project_id = ?
                    ORDER BY FIELD(pr.status, 'accepted', 'pending', 'rejected', 'withdrawn'), match_pct DESC, pr.bid_amount", [$id]);
$payments = $assignment ? get_all('SELECT * FROM payments WHERE assignment_id = ? ORDER BY created_at DESC', [$assignment['assignment_id']]) : [];
$myReview = $assignment ? get_one("SELECT * FROM reviews WHERE assignment_id = ? AND reviewer_role = 'client'", [$assignment['assignment_id']]) : null;
$theirReview = $assignment ? get_one("SELECT * FROM reviews WHERE assignment_id = ? AND reviewer_role = 'freelancer'", [$assignment['assignment_id']]) : null;

$pageTitle = $project['title'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><?= e($project['title']) ?> <?= badge($project['status']) ?></h1>
        <p class="muted"><?= e($project['category']) ?><?= $project['service_name'] ? ' · ' . e($project['service_name']) : '' ?> · posted <?= fdate($project['created_at']) ?></p>
    </div>
    <div class="actions">
        <?php if ($project['status'] === 'open'): ?>
            <a class="btn btn-light" href="project_form.php?id=<?= $id ?>">Edit</a>
            <?= action_button('Cancel project', ['action' => 'cancel'], 'btn-red', 'Cancel this project? Pending proposals will remain closed.') ?>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Project details</h2>
        <p><?= nl2br(e($project['description'])) ?></p>
        <dl class="dl">
            <dt>Budget</dt><dd><?= money($project['budget_min']) ?> – <?= money($project['budget_max']) ?></dd>
            <dt>Deadline</dt><dd><?= fdate($project['deadline']) ?></dd>
            <dt>Skills</dt><dd><?php foreach ($skills as $s): ?><span class="tag"><?= e($s['skill_name']) ?><?= $s['importance'] === 'preferred' ? ' (preferred)' : '' ?></span><?php endforeach; ?></dd>
        </dl>
    </div>
    <div class="card">
        <h2>Requirements</h2>
        <table><tbody>
        <?php foreach ($requirements as $r): ?>
            <tr><td><?= e($r['requirement_text']) ?> <?= $r['is_mandatory'] ? '' : '<small>(optional)</small>' ?></td><td><span class="badge badge-priority-<?= e($r['priority']) ?>"><?= e(label($r['priority'])) ?></span></td>
                <td><?php if ($project['status'] === 'open'): ?><?= action_button('×', ['action' => 'delete_requirement', 'requirement_id' => $r['requirement_id']], 'btn-sm btn-light') ?><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$requirements): ?><tr><td class="muted">No requirements listed.</td></tr><?php endif; ?>
        </tbody></table>
        <?php if ($project['status'] === 'open'): ?>
            <form method="post" class="filters" style="margin-top:.8rem">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_requirement">
                <input type="text" name="requirement_text" placeholder="New requirement" required style="flex:1">
                <select name="priority"><?= enum_options(['high', 'medium', 'low'], 'medium') ?></select>
                <label style="font-weight:400"><input type="checkbox" name="is_mandatory" value="1" checked> Mandatory</label>
                <button class="btn btn-sm">Add</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($assignment): ?>
<div class="card">
    <h2>Assigned freelancer: <?= e($assignment['freelancer_name']) ?> <?= badge($assignment['status']) ?></h2>
    <div class="stats">
        <div class="stat"><div class="n"><?= money($assignment['agreed_amount']) ?></div><div class="l">Agreed amount</div></div>
        <div class="stat"><div class="n"><?= money($assignment['amount_paid']) ?></div><div class="l">Paid</div></div>
        <div class="stat"><div class="n"><?= money($assignment['outstanding_amount']) ?></div><div class="l">Outstanding <?= badge($assignment['payment_status']) ?></div></div>
        <div class="stat"><div class="n"><?= fdate($assignment['due_date']) ?></div><div class="l">Due date</div></div>
    </div>
    <?= progress_bar($assignment['progress']) ?>
    <p class="muted" style="margin-top:.5rem">Started <?= fdate($assignment['start_date']) ?><?= $assignment['completed_at'] ? ' · completed ' . fdate($assignment['completed_at']) : '' ?>
        · platform fee <?= money($assignment['platform_fee']) ?> (UDF <code>fn_platform_fee</code>)</p>
    <?php if ($assignment['status'] === 'active'): ?>
        <?= action_button('Mark work as completed', ['action' => 'complete'], 'btn-green', 'Confirm the freelancer has delivered all the work?') ?>
    <?php endif; ?>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Payments</h2>
        <table><thead><tr><th>Ref</th><th class="num">Amount</th><th>Method</th><th>Date</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($payments as $p): ?>
            <tr><td><code><?= e($p['transaction_ref']) ?></code><br><small><?= e($p['notes']) ?></small></td><td class="num"><?= money($p['amount']) ?></td>
                <td><?= e(label($p['payment_method'])) ?></td><td><?= fdate($p['paid_at'] ?? $p['created_at']) ?></td><td><?= badge($p['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$payments): ?><tr><td colspan="5" class="muted">No payments yet.</td></tr><?php endif; ?>
        </tbody></table>
        <?php if ($assignment['status'] !== 'cancelled' && $assignment['outstanding_amount'] > 0): ?>
            <h3 style="margin-top:1rem">Make a payment</h3>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="pay">
                <div class="form-row">
                    <div class="field"><label>Amount (max <?= money($assignment['outstanding_amount']) ?>)</label>
                        <input type="number" name="amount" step="0.01" min="1" max="<?= e($assignment['outstanding_amount']) ?>" value="<?= e($assignment['outstanding_amount']) ?>" required></div>
                    <div class="field"><label>Method</label><select name="payment_method"><?= enum_options(['card', 'bank_transfer', 'paypal', 'wallet']) ?></select></div>
                </div>
                <div class="field"><label>Note</label><input type="text" name="notes" placeholder="e.g. Milestone 1"></div>
                <button class="btn btn-green">Pay now</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>Reviews</h2>
        <?php if ($myReview): ?>
            <div class="review"><b>Your review:</b> <?= stars($myReview['rating']) ?><p><?= e($myReview['comment']) ?></p></div>
        <?php elseif ($assignment['status'] === 'completed'): ?>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="review">
                <div class="field"><label>Rate <?= e($assignment['freelancer_name']) ?></label>
                    <select name="rating"><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= str_repeat('★', $i) ?> (<?= $i ?>)</option><?php endfor; ?></select></div>
                <div class="field"><label>Comment</label><textarea name="comment" maxlength="500"></textarea></div>
                <button class="btn">Submit review</button>
            </form>
        <?php else: ?>
            <p class="muted">You can review the freelancer after the work is completed.</p>
        <?php endif; ?>
        <?php if ($theirReview): ?>
            <div class="review"><b>Freelancer's review of you:</b> <?= stars($theirReview['rating']) ?><p><?= e($theirReview['comment']) ?></p></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <h2>Proposals (<?= count($proposals) ?>)</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Freelancer</th><th class="num">Bid</th><th class="num">Days</th><th class="num">Skill match</th><th>Cover letter</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($proposals as $p):
            $cls = $p['match_pct'] >= 75 ? 'high' : ($p['match_pct'] >= 40 ? 'mid' : 'low'); ?>
            <tr>
                <td><a href="<?= url('view_freelancer.php?id=' . $p['freelancer_id']) ?>"><b><?= e($p['full_name']) ?></b></a><br>
                    <small><?= e($p['headline']) ?></small><br><?= stars($p['avg_rating']) ?> <small><?= (int) $p['completed_jobs'] ?> jobs</small></td>
                <td class="num"><?= money($p['bid_amount']) ?></td>
                <td class="num"><?= (int) $p['estimated_days'] ?></td>
                <td class="num"><span class="match <?= $cls ?>"><?= (int) $p['match_pct'] ?>%</span></td>
                <td style="max-width:360px"><?= e($p['cover_letter']) ?><br><small><?= fdate($p['submitted_at']) ?></small></td>
                <td><?= badge($p['status']) ?></td>
                <td class="actions">
                    <?php if ($p['status'] === 'pending' && $project['status'] === 'open'): ?>
                        <?= action_button('Accept', ['action' => 'accept', 'proposal_id' => $p['proposal_id']], 'btn-sm btn-green', 'Hire ' . $p['full_name'] . ' for ' . money($p['bid_amount']) . '?') ?>
                        <?= action_button('Reject', ['action' => 'reject', 'proposal_id' => $p['proposal_id']], 'btn-sm btn-light') ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$proposals): ?><tr><td colspan="7" class="muted">No proposals yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<p><a href="projects.php">← Back to my projects</a></p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
