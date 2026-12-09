<?php
require __DIR__ . '/../includes/functions.php';
require_role('freelancer');
$fid = profile_id();
//var_dump($fid);

$s = get_one('SELECT * FROM vw_freelancer_project_summary WHERE freelancer_id = ?', [$fid]);
$pending = (int) get_value("SELECT COUNT(*) FROM proposals WHERE freelancer_id = ? AND status = 'pending'", [$fid]);

// Recommended projects ranked with UDF fn_skill_match_percent
$recommended = get_all('SELECT v.*, fn_skill_match_percent(?, v.project_id) AS match_pct
                       FROM vw_open_projects v
                      WHERE NOT EXISTS (SELECT 1 FROM proposals pr WHERE pr.project_id = v.project_id AND pr.freelancer_id = ?)
                      HAVING match_pct > 0
                      ORDER BY match_pct DESC, v.created_at DESC LIMIT 5', [$fid, $fid]);
$active = get_all("SELECT * FROM vw_project_payment_summary WHERE freelancer_id = ? AND assignment_status = 'active' ORDER BY due_date", [$fid]);

$pageTitle = 'Freelancer Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Welcome, <?= e(user()['full_name']) ?></h1><p class="muted"><?= e($s['headline']) ?> · <?= badge($s['availability']) ?></p></div>
    <a class="btn" href="projects.php">Browse AI projects</a>
</div>
<?php if ((int) $s['skill_count'] === 0): ?>
    <div class="alert alert-info">Add your AI skills on the <a href="profile.php">Profile &amp; Skills</a> page so projects can be matched to you.</div>
<?php endif; ?>
<div class="stats">
    <div class="stat accent"><div class="n"><?= money($s['net_earnings']) ?></div><div class="l">Net earnings</div></div>
    <div class="stat"><div class="n"><?= stars($s['avg_rating']) ?></div><div class="l">Rating</div></div>
    <div class="stat"><div class="n"><?= (int) $s['total_proposals'] ?></div><div class="l">Proposals sent</div></div>
    <div class="stat"><div class="n"><?= $pending ?></div><div class="l">Awaiting response</div></div>
    <div class="stat"><div class="n"><?= (int) $s['active_projects'] ?></div><div class="l">Active projects</div></div>
    <div class="stat"><div class="n"><?= (int) $s['completed_projects'] ?></div><div class="l">Completed</div></div>
</div>
<div class="grid grid-2">
    <div class="card">
        <h2>Recommended for your skills</h2>
        <?php foreach ($recommended as $p):
            $cls = $p['match_pct'] >= 75 ? 'high' : ($p['match_pct'] >= 40 ? 'mid' : 'low'); ?>
            <div class="review project-card">
                <h3><a href="project_view.php?id=<?= (int) $p['project_id'] ?>"><?= e($p['title']) ?></a> <span class="match <?= $cls ?>"><?= (int) $p['match_pct'] ?>% match</span></h3>
                <div class="meta"><?= e($p['category_name']) ?> · <?= e($p['client_name']) ?> · <?= money($p['budget_min']) ?> – <?= money($p['budget_max']) ?> · <?= (int) $p['proposal_count'] ?> proposals</div>
            </div>
        <?php endforeach; ?>
        <?php if (!$recommended): ?><p class="muted">No matching open projects right now.</p><?php endif; ?>
    </div>
    <div class="card">
        <h2>Active work</h2>
        <?php foreach ($active as $a): ?>
            <div class="review">
                <b><?= e($a['title']) ?></b> — <?= e($a['client_name']) ?>
                <?= progress_bar($a['progress']) ?>
                <small>Due <?= fdate($a['due_date']) ?> · received <?= money($a['amount_paid']) ?> of <?= money($a['agreed_amount']) ?></small>
            </div>
        <?php endforeach; ?>
        <?php if (!$active): ?><p class="muted">No active projects.</p><?php endif; ?>
        <a href="assignments.php">Manage my work →</a>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
