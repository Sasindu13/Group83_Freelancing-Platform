<?php
require __DIR__ . '/../includes/functions.php';
require_role(['manager', 'admin']);

// show the latest year that has payments, unless a year was picked
$latestYear = get_value("SELECT YEAR(MAX(paid_at)) FROM payments WHERE status = 'completed'");
if (!$latestYear) {
    $latestYear = date('Y');
}
$year = (int) ($_GET['year'] ?? $latestYear);

$years = [];
foreach (get_all("SELECT DISTINCT YEAR(paid_at) AS y FROM payments WHERE paid_at IS NOT NULL ORDER BY y DESC") as $y) {
    $years[] = $y['y'];
}

$k = get_one("SELECT
    (SELECT COUNT(*) FROM projects) AS projects,
    (SELECT COUNT(*) FROM projects WHERE status = 'completed') AS completed,
    (SELECT COUNT(*) FROM freelancers f JOIN users u ON u.user_id = f.user_id WHERE u.status = 'active') AS freelancers,
    (SELECT COUNT(*) FROM clients) AS clients,
    (SELECT IFNULL(SUM(amount),0) FROM payments WHERE status = 'completed') AS gross,
    (SELECT IFNULL(ROUND(SUM(p.amount * a.platform_fee / a.agreed_amount),2),0)
       FROM payments p JOIN assignments a ON a.assignment_id = p.assignment_id WHERE p.status = 'completed') AS revenue,
    (SELECT IFNULL(SUM(outstanding_amount),0) FROM assignments WHERE status <> 'cancelled') AS outstanding,
    (SELECT IFNULL(AVG(agreed_amount),0) FROM assignments) AS avg_value,
    (SELECT IFNULL(AVG(rating),0) FROM reviews WHERE reviewer_role = 'client') AS avg_rating,
    (SELECT ROUND(COUNT(*) / NULLIF((SELECT COUNT(*) FROM projects),0), 2) FROM proposals) AS proposals_per_project");

// Stored procedure: monthly revenue for the chosen year
$sets = call_procedure('CALL sp_revenue_report(?, ?)', ["$year-01-01", "$year-12-31"]);
$trendRows = $sets[0] ?? [];

// put the rows in an array by month ('2026-03' => row) so empty months can be filled with 0
$byMonth = [];
foreach ($trendRows as $t) {
    $byMonth[$t['period']] = $t;
}
$months = [];
$maxGross = 1;   // biggest month, used to scale the bars (start at 1 so we never divide by 0)
for ($m = 1; $m <= 12; $m++) {
    $key = $year . '-' . str_pad($m, 2, '0', STR_PAD_LEFT);
    if (isset($byMonth[$key])) {
        $months[$key] = $byMonth[$key];
    } else {
        $months[$key] = ['gross_amount' => 0, 'platform_revenue' => 0, 'payment_count' => 0];
    }
    if ($months[$key]['gross_amount'] > $maxGross) {
        $maxGross = $months[$key]['gross_amount'];
    }
}

$categories = get_all('SELECT * FROM vw_ai_service_report ORDER BY total_revenue DESC, total_projects DESC');
$maxCat = 1;
foreach ($categories as $c) {
    if ($c['total_revenue'] > $maxCat) {
        $maxCat = $c['total_revenue'];
    }
}
$statusCounts = get_all('SELECT status, COUNT(*) AS n FROM projects GROUP BY status ORDER BY n DESC');
$topFreelancers = get_all('SELECT freelancer_id, full_name, completed_projects, avg_rating, net_earnings FROM vw_freelancer_project_summary ORDER BY net_earnings DESC LIMIT 5');
$topClients = get_all('SELECT client_name, total_projects, completed_projects, total_spent FROM vw_client_project_summary ORDER BY total_spent DESC LIMIT 5');

$pageTitle = 'Manager Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Platform analytics</h1><p class="muted">Activity, revenue trends and category performance.</p></div>
    <a class="btn" href="reports.php">Open reports →</a>
</div>
<div class="stats">
    <div class="stat accent"><div class="n"><?= money($k['gross']) ?></div><div class="l">Total payments processed</div></div>
    <div class="stat accent"><div class="n"><?= money($k['revenue']) ?></div><div class="l">Platform revenue (fees)</div></div>
    <div class="stat"><div class="n"><?= money($k['outstanding']) ?></div><div class="l">Outstanding balances</div></div>
    <div class="stat"><div class="n"><?= money($k['avg_value']) ?></div><div class="l">Average contract value</div></div>
    <div class="stat"><div class="n"><?= (int) $k['projects'] ?> <small>/ <?= (int) $k['completed'] ?> done</small></div><div class="l">Projects</div></div>
    <div class="stat"><div class="n"><?= (int) $k['freelancers'] ?> / <?= (int) $k['clients'] ?></div><div class="l">Freelancers / clients</div></div>
    <div class="stat"><div class="n"><?= e($k['proposals_per_project']) ?></div><div class="l">Proposals per project</div></div>
    <div class="stat"><div class="n"><?= stars($k['avg_rating']) ?></div><div class="l">Average freelancer rating</div></div>
</div>

<div class="card">
    <div class="page-head" style="margin-bottom:0">
        <h2>Monthly payment trend — <?= $year ?></h2>
        <form method="get" class="filters" style="margin:0"><select name="year" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?><option <?= (int) $y === $year ? 'selected' : '' ?>><?= (int) $y ?></option><?php endforeach; ?>
        </select></form>
    </div>
    <div class="bars">
        <?php foreach ($months as $m): ?>
            <div class="bar"><span class="v"><?= $m['gross_amount'] > 0 ? number_format((float) $m['gross_amount']) : '' ?></span>
                <div style="height:<?= round((float) $m['gross_amount'] / $maxGross * 100) ?>%" title="Fees: <?= money($m['platform_revenue']) ?>"></div></div>
        <?php endforeach; ?>
    </div>
    <div class="bar-labels"><?php foreach (array_keys($months) as $key): ?><span><?= date('M', strtotime($key . '-01')) ?></span><?php endforeach; ?></div>
    <p class="muted" style="margin-top:.6rem">Data from stored procedure <code>sp_revenue_report</code>. Hover a bar to see the platform fee.</p>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Revenue by AI category</h2>
        <?php foreach ($categories as $c): ?>
            <div class="hbar"><span class="name"><?= e($c['category_name']) ?></span>
                <span class="track"><div style="width:<?= round((float) $c['total_revenue'] / $maxCat * 100) ?>%"></div></span>
                <span class="v"><?= money($c['total_revenue']) ?></span></div>
        <?php endforeach; ?>
    </div>
    <div class="card">
        <h2>Projects by status</h2>
        <?php
        $tot = 0;
        foreach ($statusCounts as $s) {
            $tot += $s['n'];
        }
        foreach ($statusCounts as $s): ?>
            <div class="hbar"><span class="name"><?= badge($s['status']) ?></span>
                <span class="track"><div style="width:<?= round($s['n'] / $tot * 100) ?>%;background:#6366f1"></div></span>
                <span class="v"><?= (int) $s['n'] ?></span></div>
        <?php endforeach; ?>
    </div>
    <div class="card">
        <h2>Top freelancers by earnings</h2>
        <table><thead><tr><th>Freelancer</th><th class="num">Completed</th><th>Rating</th><th class="num">Net earnings</th></tr></thead><tbody>
        <?php foreach ($topFreelancers as $f): ?>
            <tr><td><a href="<?= url('view_freelancer.php?id=' . $f['freelancer_id']) ?>"><?= e($f['full_name']) ?></a></td><td class="num"><?= (int) $f['completed_projects'] ?></td>
                <td><?= stars($f['avg_rating']) ?></td><td class="num"><?= money($f['net_earnings']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
    <div class="card">
        <h2>Top clients by spend</h2>
        <table><thead><tr><th>Client</th><th class="num">Projects</th><th class="num">Completed</th><th class="num">Spent</th></tr></thead><tbody>
        <?php foreach ($topClients as $c): ?>
            <tr><td><?= e($c['client_name']) ?></td><td class="num"><?= (int) $c['total_projects'] ?></td><td class="num"><?= (int) $c['completed_projects'] ?></td><td class="num"><?= money($c['total_spent']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
