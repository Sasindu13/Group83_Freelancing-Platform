<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

$s = get_one("SELECT
    (SELECT COUNT(*) FROM users WHERE role = 'freelancer') AS freelancers,
    (SELECT COUNT(*) FROM users WHERE role = 'client') AS clients,
    (SELECT COUNT(*) FROM users WHERE status = 'suspended') AS suspended,
    (SELECT COUNT(*) FROM projects WHERE status = 'open') AS open_projects,
    (SELECT COUNT(*) FROM projects WHERE status = 'in_progress') AS active_projects,
    (SELECT COUNT(*) FROM proposals WHERE status = 'pending') AS pending_proposals,
    (SELECT COUNT(*) FROM payments WHERE status = 'pending') AS pending_payments,
    (SELECT COUNT(*) FROM complaints WHERE status IN ('open','in_review')) AS open_complaints,
    (SELECT IFNULL(SUM(amount),0) FROM payments WHERE status = 'completed') AS gross,
    (SELECT IFNULL(ROUND(SUM(p.amount * a.platform_fee / a.agreed_amount),2),0)
       FROM payments p JOIN assignments a ON a.assignment_id = p.assignment_id WHERE p.status = 'completed') AS revenue");

$recentProjects = get_all('SELECT p.project_id, p.title, p.status, p.created_at, COALESCE(c.organization_name, u.full_name) AS client
                          FROM projects p JOIN clients c ON c.client_id = p.client_id JOIN users u ON u.user_id = c.user_id
                         ORDER BY p.created_at DESC LIMIT 6');
$recentComplaints = get_all("SELECT c.complaint_id, c.subject, c.status, c.created_at, u.full_name
                            FROM complaints c JOIN users u ON u.user_id = c.raised_by
                           WHERE c.status IN ('open','in_review') ORDER BY c.created_at DESC LIMIT 6");

$pageTitle = 'Admin Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Admin dashboard</h1><p class="muted">Platform overview and items that need attention.</p></div></div>
<div class="stats">
    <div class="stat accent"><div class="n"><?= (int) $s['freelancers'] ?></div><div class="l">Freelancers</div></div>
    <div class="stat accent"><div class="n"><?= (int) $s['clients'] ?></div><div class="l">Clients</div></div>
    <div class="stat"><div class="n"><?= (int) $s['open_projects'] ?></div><div class="l">Open projects</div></div>
    <div class="stat"><div class="n"><?= (int) $s['active_projects'] ?></div><div class="l">Projects in progress</div></div>
    <div class="stat"><div class="n"><?= money($s['gross']) ?></div><div class="l">Payments processed</div></div>
    <div class="stat"><div class="n"><?= money($s['revenue']) ?></div><div class="l">Platform fee revenue</div></div>
</div>
<div class="stats">
    <div class="stat"><div class="n"><?= (int) $s['pending_proposals'] ?></div><div class="l"><a href="proposals.php?status=pending">Pending proposals</a></div></div>
    <div class="stat"><div class="n"><?= (int) $s['pending_payments'] ?></div><div class="l"><a href="payments.php?status=pending">Pending payments</a></div></div>
    <div class="stat"><div class="n"><?= (int) $s['open_complaints'] ?></div><div class="l"><a href="complaints.php">Open complaints</a></div></div>
    <div class="stat"><div class="n"><?= (int) $s['suspended'] ?></div><div class="l"><a href="users.php?status=suspended">Suspended accounts</a></div></div>
</div>
<div class="grid grid-2">
    <div class="card">
        <h2>Latest projects</h2>
        <table><thead><tr><th>Project</th><th>Client</th><th>Status</th><th>Posted</th></tr></thead><tbody>
        <?php foreach ($recentProjects as $p): ?>
            <tr><td><?= e($p['title']) ?></td><td><?= e($p['client']) ?></td><td><?= badge($p['status']) ?></td><td><?= fdate($p['created_at']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
    <div class="card">
        <h2>Complaints needing action</h2>
        <table><thead><tr><th>Subject</th><th>Raised by</th><th>Status</th><th>Date</th></tr></thead><tbody>
        <?php foreach ($recentComplaints as $c): ?>
            <tr><td><a href="complaints.php?edit=<?= (int) $c['complaint_id'] ?>"><?= e($c['subject']) ?></a></td><td><?= e($c['full_name']) ?></td><td><?= badge($c['status']) ?></td><td><?= fdate($c['created_at']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$recentComplaints): ?><tr><td colspan="4" class="muted">Nothing pending.</td></tr><?php endif; ?>
        </tbody></table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
