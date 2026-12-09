<?php
require __DIR__ . '/../includes/functions.php';
require_role(['manager', 'admin']);

$reports = [
    'freelancers' => ['Freelancer summary',      'View vw_freelancer_project_summary'],
    'clients'     => ['Client summary',          'View vw_client_project_summary'],
    'payments'    => ['Project payments',        'View vw_project_payment_summary'],
    'services'    => ['AI service report',       'View vw_ai_service_report'],
    'projects'    => ['Project report',          'Procedure sp_project_report'],
    'revenue'     => ['Revenue report',          'Procedure sp_revenue_report'],
    'freelancer'  => ['Single freelancer',       'Procedure sp_freelancer_report'],
    'skills'      => ['Freelancers by skill',    'Procedure sp_find_freelancers_by_skills'],
];
$r = $_GET['r'] ?? 'freelancers';
if (!isset($reports[$r])) {
    $r = 'freelancers';
}

$data = [];
$extra = [];
$money = [];
$badges = [];

switch ($r) {
    case 'freelancers':
        $data = get_all('SELECT freelancer_id, full_name, headline, availability, hourly_rate, avg_rating, skill_count, total_proposals,
                             accepted_proposals, active_projects, completed_projects, total_contract_value, net_earnings
                        FROM vw_freelancer_project_summary ORDER BY net_earnings DESC');
        $money = ['hourly_rate', 'total_contract_value', 'net_earnings'];
        $badges = ['availability'];
        break;
    case 'clients':
        $data = get_all('SELECT client_id, client_name, contact_name, client_type, industry, total_projects, open_projects,
                             in_progress_projects, completed_projects, cancelled_projects, total_spent
                        FROM vw_client_project_summary ORDER BY total_spent DESC');
        $money = ['total_spent'];
        break;
    case 'payments':
        $data = get_all('SELECT project_id, title, client_name, freelancer_name, agreed_amount, platform_fee, amount_paid,
                             outstanding_amount, payment_status, assignment_status, progress, payment_count, last_payment_at
                        FROM vw_project_payment_summary ORDER BY project_id');
        $money = ['agreed_amount', 'platform_fee', 'amount_paid', 'outstanding_amount'];
        $badges = ['payment_status', 'assignment_status'];
        break;
    case 'services':
        $data = get_all('SELECT category_name, services_count, skills_count, freelancers_offering, total_projects,
                             open_projects, completed_projects, total_revenue
                        FROM vw_ai_service_report ORDER BY total_revenue DESC');
        $money = ['total_revenue'];
        break;
    case 'projects':
        $extra['status'] = $_GET['status'] ?? '';
        $data = call_procedure('CALL sp_project_report(?)', [$extra['status']])[0] ?? [];
        $money = ['budget_min', 'budget_max', 'avg_bid', 'agreed_amount', 'amount_paid'];
        $badges = ['status'];
        break;
    case 'revenue':
        $extra['from'] = $_GET['from'] ?? date('Y') . '-01-01';
        $extra['to'] = $_GET['to'] ?? date('Y-m-d');
        $data = call_procedure('CALL sp_revenue_report(?, ?)', [$extra['from'], $extra['to']])[0] ?? [];
        $money = ['gross_amount', 'platform_revenue', 'freelancer_payout'];
        // add a TOTAL row at the bottom
        if ($data) {
            $total = ['period' => 'TOTAL', 'payment_count' => 0, 'gross_amount' => 0, 'platform_revenue' => 0, 'freelancer_payout' => 0];
            foreach ($data as $d) {
                $total['payment_count'] += $d['payment_count'];
                $total['gross_amount'] += $d['gross_amount'];
                $total['platform_revenue'] += $d['platform_revenue'];
                $total['freelancer_payout'] += $d['freelancer_payout'];
            }
            $data[] = $total;
        }
        break;
    case 'freelancer':
        $extra['list'] = get_all('SELECT f.freelancer_id, u.full_name FROM freelancers f JOIN users u ON u.user_id = f.user_id ORDER BY u.full_name');
        $extra['id'] = (int) ($_GET['id'] ?? ($extra['list'][0]['freelancer_id'] ?? 0));
        $sets = call_procedure('CALL sp_freelancer_report(?)', [$extra['id']]);
        $extra['summary'] = $sets[0][0] ?? null;
        $data = $sets[1] ?? [];
        $money = ['agreed_amount', 'amount_paid', 'outstanding_amount'];
        $badges = ['payment_status', 'assignment_status'];
        break;
    case 'skills':
        $extra['skills'] = get_all('SELECT s.skill_id, s.skill_name, c.name AS category FROM skills s JOIN ai_categories c ON c.category_id = s.category_id ORDER BY c.name, s.skill_name');
        $extra['selected'] = [];
        if (isset($_GET['skills']) && is_array($_GET['skills'])) {
            foreach ($_GET['skills'] as $sid) {
                $extra['selected'][] = (int) $sid;
            }
        }
        $extra['min'] = (float) ($_GET['min'] ?? 0);
        if ($extra['selected']) {
            $sets = call_procedure('CALL sp_find_freelancers_by_skills(?, ?)', [implode(',', $extra['selected']), $extra['min']]);
            $data = $sets[0] ?? [];
        }
        $money = ['hourly_rate'];
        $badges = ['availability'];
        break;
}

if (isset($_GET['export'])) {
    send_csv($r . '-report-' . date('Ymd') . '.csv', $data);
}

$exportUrl = '?' . http_build_query(array_merge($_GET, ['export' => 1]));
$pageTitle = 'Reports';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Reports</h1><p class="muted">Reports on projects, freelancers, clients, services and payments.</p></div>
</div>
<div class="tabs">
    <?php foreach ($reports as $key => [$title]): ?>
        <a href="?r=<?= $key ?>" class="<?= $r === $key ? 'active' : '' ?>"><?= e($title) ?></a>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="page-head" style="margin-bottom:.6rem">
        <div><h2 style="margin:0"><?= e($reports[$r][0]) ?></h2><small>Source: <code><?= e($reports[$r][1]) ?></code></small></div>
        <?php if ($data): ?><a class="btn btn-light btn-sm" href="<?= e($exportUrl) ?>">Export CSV</a><?php endif; ?>
    </div>

    <?php if ($r === 'projects'): ?>
        <form class="filters" method="get"><input type="hidden" name="r" value="projects">
            <select name="status"><?= enum_options(['open', 'in_progress', 'completed', 'cancelled'], $extra['status'], 'All statuses') ?></select>
            <button class="btn">Run</button></form>
    <?php elseif ($r === 'revenue'): ?>
        <form class="filters" method="get"><input type="hidden" name="r" value="revenue">
            <div><label>From</label><input type="date" name="from" value="<?= e($extra['from']) ?>"></div>
            <div><label>To</label><input type="date" name="to" value="<?= e($extra['to']) ?>"></div>
            <button class="btn">Run</button></form>
    <?php elseif ($r === 'freelancer'): ?>
        <form class="filters" method="get"><input type="hidden" name="r" value="freelancer">
            <select name="id" onchange="this.form.submit()"><?= options($extra['list'], 'freelancer_id', 'full_name', $extra['id']) ?></select></form>
        <?php if ($s = $extra['summary']): ?>
            <div class="stats">
                <div class="stat"><div class="n"><?= stars($s['avg_rating']) ?></div><div class="l"><?= e($s['full_name']) ?> — <?= e($s['headline']) ?></div></div>
                <div class="stat"><div class="n"><?= (int) $s['total_proposals'] ?> / <?= (int) $s['accepted_proposals'] ?></div><div class="l">Proposals / accepted</div></div>
                <div class="stat"><div class="n"><?= (int) $s['active_projects'] ?> / <?= (int) $s['completed_projects'] ?></div><div class="l">Active / completed</div></div>
                <div class="stat"><div class="n"><?= money($s['net_earnings']) ?></div><div class="l">Net earnings</div></div>
            </div>
            <h3>Project history</h3>
        <?php endif; ?>
    <?php elseif ($r === 'skills'): ?>
        <form method="get"><input type="hidden" name="r" value="skills">
            <div class="checks">
                <?php foreach ($extra['skills'] as $s): ?>
                    <label><input type="checkbox" name="skills[]" value="<?= (int) $s['skill_id'] ?>" <?= in_array((int) $s['skill_id'], $extra['selected'], true) ? 'checked' : '' ?>>
                        <?= e($s['skill_name']) ?> <small><?= e($s['category']) ?></small></label>
                <?php endforeach; ?>
            </div>
            <div class="filters" style="margin-top:.8rem">
                <div><label>Minimum rating</label><input type="number" name="min" min="0" max="5" step="0.5" value="<?= e($extra['min']) ?>"></div>
                <button class="btn">Search</button></div>
        </form>
        <?php if (!$extra['selected']): ?><p class="muted">Select one or more skills.</p><?php endif; ?>
    <?php endif; ?>

    <?php if ($r !== 'skills' || $extra['selected']): ?>
        <?= render_table($data, $money, $badges) ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
