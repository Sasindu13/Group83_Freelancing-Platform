<?php
require __DIR__ . '/../includes/functions.php';
require_role('freelancer');
$fid = profile_id();

if (is_post() && input('action') === 'withdraw') {
    run_query("UPDATE proposals SET status = 'withdrawn' WHERE proposal_id = ? AND freelancer_id = ? AND status = 'pending'", [(int) input('proposal_id'), $fid]);
    flash('success', 'Proposal withdrawn.');
    back();
}

$status = $_GET['status'] ?? '';
$params = [$fid];
$extra = '';
if ($status !== '') {
    $extra = ' AND pr.status = ?';
    $params[] = $status;
}
$proposals = get_all("SELECT pr.*, p.title, p.status AS project_status, p.budget_min, p.budget_max, COALESCE(c.organization_name, u.full_name) AS client_name
                     FROM proposals pr
                     JOIN projects p ON p.project_id = pr.project_id
                     JOIN clients c ON c.client_id = p.client_id
                     JOIN users u ON u.user_id = c.user_id
                    WHERE pr.freelancer_id = ? $extra
                    ORDER BY pr.submitted_at DESC", $params);

$pageTitle = 'My Proposals';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>My proposals</h1><p class="muted"><?= count($proposals) ?> proposals</p></div></div>
<div class="tabs">
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'] as $k => $v): ?>
        <a href="?status=<?= e($k) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= e($v) ?></a>
    <?php endforeach; ?>
</div>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>Project</th><th>Client</th><th>Budget</th><th class="num">My bid</th><th class="num">Days</th><th>Submitted</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($proposals as $p): ?>
            <tr>
                <td><a href="project_view.php?id=<?= (int) $p['project_id'] ?>"><?= e($p['title']) ?></a><br><?= badge($p['project_status']) ?></td>
                <td><?= e($p['client_name']) ?></td>
                <td><small><?= money($p['budget_min']) ?> – <?= money($p['budget_max']) ?></small></td>
                <td class="num"><?= money($p['bid_amount']) ?></td>
                <td class="num"><?= (int) $p['estimated_days'] ?></td>
                <td><?= fdate($p['submitted_at']) ?></td>
                <td><?= badge($p['status']) ?></td>
                <td><?php if ($p['status'] === 'pending'): ?><?= action_button('Withdraw', ['action' => 'withdraw', 'proposal_id' => $p['proposal_id']], 'btn-sm btn-light', 'Withdraw this proposal?') ?><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$proposals): ?><tr><td colspan="8" class="muted">No proposals. <a href="projects.php">Browse projects</a></td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
