<?php
require __DIR__ . '/../includes/functions.php';
require_role('client');
$cid = profile_id();

$s = get_one('SELECT * FROM vw_client_project_summary WHERE client_id = ?', [$cid]);
$pendingProposals = (int) get_value("SELECT COUNT(*) FROM proposals pr JOIN projects p ON p.project_id = pr.project_id
                               WHERE p.client_id = ? AND pr.status = 'pending' AND p.status = 'open'", [$cid]);
$outstanding = (float) get_value("SELECT IFNULL(SUM(outstanding_amount),0) FROM vw_project_payment_summary WHERE client_id = ? AND assignment_status <> 'cancelled'", [$cid]);

$projects = get_all('SELECT p.project_id, p.title, p.status, p.deadline, p.budget_min, p.budget_max,
                         (SELECT COUNT(*) FROM proposals pr WHERE pr.project_id = p.project_id AND pr.status = \'pending\') AS pending
                    FROM projects p WHERE p.client_id = ? ORDER BY p.created_at DESC LIMIT 6', [$cid]);
$active = get_all("SELECT * FROM vw_project_payment_summary WHERE client_id = ? AND assignment_status = 'active'", [$cid]);

$pageTitle = 'Client Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Welcome, <?= e(user()['full_name']) ?></h1><p class="muted"><?= e($s['client_name'] ?? '') ?></p></div>
    <a class="btn" href="project_form.php">+ Post a new AI project</a>
</div>
<div class="stats">
    <div class="stat accent"><div class="n"><?= (int) ($s['total_projects'] ?? 0) ?></div><div class="l">Projects posted</div></div>
    <div class="stat"><div class="n"><?= (int) ($s['open_projects'] ?? 0) ?></div><div class="l">Open</div></div>
    <div class="stat"><div class="n"><?= (int) ($s['in_progress_projects'] ?? 0) ?></div><div class="l">In progress</div></div>
    <div class="stat"><div class="n"><?= (int) ($s['completed_projects'] ?? 0) ?></div><div class="l">Completed</div></div>
    <div class="stat"><div class="n"><?= $pendingProposals ?></div><div class="l">Proposals to review</div></div>
    <div class="stat"><div class="n"><?= money($s['total_spent'] ?? 0) ?></div><div class="l">Total spent</div></div>
    <div class="stat"><div class="n"><?= money($outstanding) ?></div><div class="l">Outstanding</div></div>
</div>
<div class="grid grid-2">
    <div class="card">
        <h2>Recent projects</h2>
        <table><thead><tr><th>Project</th><th>Status</th><th class="num">New proposals</th><th>Deadline</th></tr></thead><tbody>
        <?php foreach ($projects as $p): ?>
            <tr><td><a href="project_view.php?id=<?= (int) $p['project_id'] ?>"><?= e($p['title']) ?></a></td><td><?= badge($p['status']) ?></td>
                <td class="num"><?= (int) $p['pending'] ?></td><td><?= fdate($p['deadline']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$projects): ?><tr><td colspan="4" class="muted">You have not posted any projects yet.</td></tr><?php endif; ?>
        </tbody></table>
    </div>
    <div class="card">
        <h2>Work in progress</h2>
        <?php foreach ($active as $a): ?>
            <div class="review">
                <a href="project_view.php?id=<?= (int) $a['project_id'] ?>"><b><?= e($a['title']) ?></b></a> — <?= e($a['freelancer_name']) ?>
                <?= progress_bar($a['progress']) ?>
                <small>Paid <?= money($a['amount_paid']) ?> of <?= money($a['agreed_amount']) ?> · due <?= fdate($a['due_date']) ?></small>
            </div>
        <?php endforeach; ?>
        <?php if (!$active): ?><p class="muted">No active work.</p><?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
