<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

$status = $_GET['status'] ?? '';
$params = [];
$where = '';
if ($status !== '') {
    $where = 'WHERE pr.status = ?';
    $params[] = $status;
}

$proposals = get_all("SELECT pr.*, p.title, p.budget_min, p.budget_max, p.status AS project_status,
                          u.full_name AS freelancer, f.freelancer_id, f.avg_rating,
                          fn_skill_match_percent(pr.freelancer_id, pr.project_id) AS match_pct
                     FROM proposals pr
                     JOIN projects p    ON p.project_id = pr.project_id
                     JOIN freelancers f ON f.freelancer_id = pr.freelancer_id
                     JOIN users u       ON u.user_id = f.user_id
                     $where
                    ORDER BY pr.submitted_at DESC", $params);

$counts = get_all('SELECT status, COUNT(*) AS n FROM proposals GROUP BY status');

$pageTitle = 'Monitor Proposals';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Monitor proposals</h1><p class="muted">Skill match uses UDF <code>fn_skill_match_percent</code>.</p></div></div>
<div class="stats">
    <?php foreach ($counts as $c): ?><div class="stat"><div class="n"><?= (int) $c['n'] ?></div><div class="l"><?= e(label($c['status'])) ?></div></div><?php endforeach; ?>
</div>
<div class="tabs">
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'] as $k => $v): ?>
        <a href="?status=<?= e($k) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= e($v) ?></a>
    <?php endforeach; ?>
</div>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>Project</th><th>Freelancer</th><th class="num">Bid</th><th>Budget</th><th class="num">Days</th><th class="num">Skill match</th><th>Submitted</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($proposals as $p): ?>
            <tr>
                <td><?= e($p['title']) ?> <?= badge($p['project_status']) ?></td>
                <td><a href="<?= url('view_freelancer.php?id=' . $p['freelancer_id']) ?>"><?= e($p['freelancer']) ?></a><br><?= stars($p['avg_rating']) ?></td>
                <td class="num"><?= money($p['bid_amount']) ?></td>
                <td><small><?= money($p['budget_min']) ?> – <?= money($p['budget_max']) ?></small></td>
                <td class="num"><?= (int) $p['estimated_days'] ?></td>
                <td class="num"><?= (int) $p['match_pct'] ?>%</td>
                <td><?= fdate($p['submitted_at']) ?></td>
                <td><?= badge($p['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$proposals): ?><tr><td colspan="8" class="muted">No proposals.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
