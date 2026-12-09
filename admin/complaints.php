<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

$statuses = ['open', 'in_review', 'resolved', 'closed'];

if (is_post()) {
    $id = (int) input('complaint_id');
    $status = input('status');
    if (!in_array($status, $statuses, true)) {
        flash('error', 'Invalid status.');
    } else {
        $done = in_array($status, ['resolved', 'closed'], true);
        run_query('UPDATE complaints
              SET status = ?, resolution = ?, handled_by = ?,
                  resolved_at = IF(?, IFNULL(resolved_at, NOW()), NULL)
            WHERE complaint_id = ?', [$status, input('resolution') ?: null, uid(), $done ? 1 : 0, $id]);
        flash('success', 'Complaint updated.');
    }
    redirect('admin/complaints.php');
}

$filter = $_GET['status'] ?? '';
$params = [];
$where = '';
if ($filter !== '') {
    $where = 'WHERE c.status = ?';
    $params[] = $filter;
}
$complaints = get_all("SELECT c.*, u.full_name AS raised_name, u.role AS raised_role, p.title, h.full_name AS handler
                      FROM complaints c
                      JOIN users u ON u.user_id = c.raised_by
                      LEFT JOIN projects p ON p.project_id = c.project_id
                      LEFT JOIN users h ON h.user_id = c.handled_by
                      $where
                     ORDER BY FIELD(c.status, 'open', 'in_review', 'resolved', 'closed'), c.created_at DESC", $params);
$edit = isset($_GET['edit']) ? get_one('SELECT c.*, u.full_name AS raised_name FROM complaints c JOIN users u ON u.user_id = c.raised_by WHERE complaint_id = ?', [(int) $_GET['edit']]) : null;

$pageTitle = 'Complaints';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Complaints &amp; disputes</h1></div></div>

<?php if ($edit): ?>
<div class="card">
    <h2>Handle: <?= e($edit['subject']) ?></h2>
    <p class="muted">Raised by <?= e($edit['raised_name']) ?> on <?= fdate($edit['created_at'], 'd M Y H:i') ?></p>
    <p><?= nl2br(e($edit['description'])) ?></p>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="complaint_id" value="<?= (int) $edit['complaint_id'] ?>">
        <div class="form-row">
            <div class="field"><label>Status</label><select name="status"><?= enum_options($statuses, $edit['status']) ?></select></div>
        </div>
        <div class="field"><label>Resolution / notes</label><textarea name="resolution"><?= e($edit['resolution']) ?></textarea></div>
        <button class="btn">Save</button> <a class="btn btn-light" href="complaints.php">Cancel</a>
    </form>
</div>
<?php endif; ?>

<div class="tabs">
    <a href="?status=" class="<?= $filter === '' ? 'active' : '' ?>">All</a>
    <?php foreach ($statuses as $st): ?>
        <a href="?status=<?= e($st) ?>" class="<?= $filter === $st ? 'active' : '' ?>"><?= e(label($st)) ?></a>
    <?php endforeach; ?>
</div>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>#</th><th>Subject</th><th>Raised by</th><th>Project</th><th>Created</th><th>Status</th><th>Handled by</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($complaints as $c): ?>
            <tr>
                <td><?= (int) $c['complaint_id'] ?></td>
                <td><b><?= e($c['subject']) ?></b><br><small><?= e($c['description']) ?></small>
                    <?php if ($c['resolution']): ?><br><small><b>Resolution:</b> <?= e($c['resolution']) ?></small><?php endif; ?></td>
                <td><?= e($c['raised_name']) ?><br><?= badge($c['raised_role']) ?></td>
                <td><?= e($c['title'] ?? '-') ?></td>
                <td><?= fdate($c['created_at']) ?></td>
                <td><?= badge($c['status']) ?></td>
                <td><?= e($c['handler'] ?? '-') ?></td>
                <td><a class="btn btn-sm" href="?edit=<?= (int) $c['complaint_id'] ?>">Handle</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
