<?php
require __DIR__ . '/../includes/functions.php';
require_role('client');

$status = $_GET['status'] ?? '';
$params = [profile_id()];
$extra = '';
if ($status !== '') {
    $extra = ' AND p.status = ?';
    $params[] = $status;
}
$projects = get_all("SELECT p.*, c.name AS category,
                         (SELECT COUNT(*) FROM proposals pr WHERE pr.project_id = p.project_id) AS proposals,
                         (SELECT COUNT(*) FROM proposals pr WHERE pr.project_id = p.project_id AND pr.status = 'pending') AS pending,
                         u.full_name AS freelancer, a.progress, a.payment_status
                    FROM projects p
                    JOIN ai_categories c ON c.category_id = p.category_id
                    LEFT JOIN assignments a ON a.project_id = p.project_id
                    LEFT JOIN freelancers f ON f.freelancer_id = a.freelancer_id
                    LEFT JOIN users u ON u.user_id = f.user_id
                   WHERE p.client_id = ? $extra
                   ORDER BY p.created_at DESC", $params);

$pageTitle = 'My Projects';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>My projects</h1><p class="muted"><?= count($projects) ?> projects</p></div>
    <a class="btn" href="project_form.php">+ Post a project</a>
</div>
<div class="tabs">
    <?php foreach (['' => 'All', 'open' => 'Open', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $v): ?>
        <a href="?status=<?= e($k) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= e($v) ?></a>
    <?php endforeach; ?>
</div>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>Project</th><th>Budget</th><th>Deadline</th><th class="num">Proposals</th><th>Freelancer</th><th>Progress</th><th>Payment</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($projects as $p): ?>
            <tr>
                <td><a href="project_view.php?id=<?= (int) $p['project_id'] ?>"><b><?= e($p['title']) ?></b></a><br><small><?= e($p['category']) ?></small></td>
                <td class="num"><?= money($p['budget_min']) ?> – <?= money($p['budget_max']) ?></td>
                <td><?= fdate($p['deadline']) ?></td>
                <td class="num"><?= (int) $p['proposals'] ?><?= $p['pending'] && $p['status'] === 'open' ? ' <span class="badge badge-pending">' . (int) $p['pending'] . ' new</span>' : '' ?></td>
                <td><?= e($p['freelancer'] ?? '-') ?></td>
                <td><?= $p['freelancer'] ? progress_bar($p['progress']) : '-' ?></td>
                <td><?= $p['payment_status'] ? badge($p['payment_status']) : '-' ?></td>
                <td><?= badge($p['status']) ?></td>
                <td class="actions"><a class="btn btn-sm" href="project_view.php?id=<?= (int) $p['project_id'] ?>">Open</a>
                    <?php if ($p['status'] === 'open'): ?><a class="btn btn-sm btn-light" href="project_form.php?id=<?= (int) $p['project_id'] ?>">Edit</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$projects): ?><tr><td colspan="9" class="muted">No projects found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
