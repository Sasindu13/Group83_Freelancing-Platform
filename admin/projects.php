<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

if (is_post()) {
    $id = (int) input('project_id');
    $action = input('action');
    try {
        $assignment = get_one('SELECT assignment_id, status FROM assignments WHERE project_id = ?', [$id]);
        if ($action === 'cancel') {
            if ($assignment && $assignment['status'] === 'active') {
                // trigger trg_assignments_after_update sets the project to cancelled
                run_query("UPDATE assignments SET status = 'cancelled' WHERE assignment_id = ?", [$assignment['assignment_id']]);
            } else {
                run_query("UPDATE projects SET status = 'cancelled' WHERE project_id = ? AND status = 'open'", [$id]);
            }
            flash('success', 'Project cancelled.');
        } elseif ($action === 'reopen' && !$assignment) {
            run_query("UPDATE projects SET status = 'open' WHERE project_id = ? AND status = 'cancelled'", [$id]);
            flash('success', 'Project re-opened.');
        } elseif ($action === 'delete') {
            if ($assignment) {
                flash('error', 'Projects with an assignment cannot be deleted (payment history must be kept). Cancel it instead.');
            } else {
                run_query('DELETE FROM projects WHERE project_id = ?', [$id]);
                flash('success', 'Project deleted.');
            }
        }
    } catch (PDOException $e) {
        flash('error', db_error($e));
    }
    back();
}

$status = $_GET['status'] ?? '';
// Stored procedure: sp_project_report(status)
$projects = call_procedure('CALL sp_project_report(?)', [$status])[0] ?? [];

$pageTitle = 'Monitor Projects';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Monitor projects</h1><p class="muted">Data from stored procedure <code>sp_project_report</code>.</p></div></div>
<div class="tabs">
    <?php foreach (['' => 'All', 'open' => 'Open', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $v): ?>
        <a href="?status=<?= e($k) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= e($v) ?></a>
    <?php endforeach; ?>
</div>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>#</th><th>Project</th><th>Client</th><th>Budget</th><th>Deadline</th><th class="num">Proposals</th><th class="num">Avg bid</th><th>Freelancer</th><th>Progress</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($projects as $p): ?>
            <tr>
                <td><?= (int) $p['project_id'] ?></td>
                <td><b><?= e($p['title']) ?></b><br><small><?= e($p['category_name']) ?></small></td>
                <td><?= e($p['client_name']) ?></td>
                <td class="num"><?= money($p['budget_min']) ?> – <?= money($p['budget_max']) ?></td>
                <td><?= fdate($p['deadline']) ?></td>
                <td class="num"><?= (int) $p['proposal_count'] ?></td>
                <td class="num"><?= $p['avg_bid'] ? money($p['avg_bid']) : '-' ?></td>
                <td><?= e($p['freelancer_name'] ?? '-') ?><?php if ($p['agreed_amount']): ?><br><small><?= money($p['amount_paid']) ?> / <?= money($p['agreed_amount']) ?> paid</small><?php endif; ?></td>
                <td><?= $p['freelancer_name'] ? progress_bar($p['progress']) : '-' ?></td>
                <td><?= badge($p['status']) ?></td>
                <td class="actions">
                    <?php if (in_array($p['status'], ['open', 'in_progress'], true)): ?>
                        <?= action_button('Cancel', ['action' => 'cancel', 'project_id' => $p['project_id']], 'btn-sm btn-amber', 'Cancel this project?') ?>
                    <?php elseif ($p['status'] === 'cancelled' && !$p['freelancer_name']): ?>
                        <?= action_button('Re-open', ['action' => 'reopen', 'project_id' => $p['project_id']], 'btn-sm btn-light') ?>
                    <?php endif; ?>
                    <?php if (!$p['freelancer_name']): ?>
                        <?= action_button('Delete', ['action' => 'delete', 'project_id' => $p['project_id']], 'btn-sm btn-red', 'Delete this project and its proposals?') ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$projects): ?><tr><td colspan="11" class="muted">No projects.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
