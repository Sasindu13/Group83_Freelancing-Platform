<?php
require __DIR__ . '/../includes/functions.php';
require_role('freelancer');
$fid = profile_id();
$id = (int) ($_GET['id'] ?? 0);

$project = get_one('SELECT p.*, c.name AS category, s.service_name, COALESCE(cl.organization_name, u.full_name) AS client_name,
                       cl.industry, cl.country AS client_country, u.user_id AS client_user_id, u.created_at AS client_since
                  FROM projects p
                  JOIN ai_categories c ON c.category_id = p.category_id
                  LEFT JOIN ai_services s ON s.service_id = p.service_id
                  JOIN clients cl ON cl.client_id = p.client_id
                  JOIN users u ON u.user_id = cl.user_id
                 WHERE p.project_id = ?', [$id]);
$mine = $project ? get_one('SELECT * FROM proposals WHERE project_id = ? AND freelancer_id = ?', [$id, $fid]) : null;

// Freelancers may view open projects, or any project they applied to
if (!$project || ($project['status'] !== 'open' && !$mine)) {
    flash('error', 'Project not found or no longer open.');
    redirect('freelancer/projects.php');
}

if (is_post()) {
    try {
        if (input('action') === 'propose') {
            $bid = round((float) input('bid_amount'), 2);
            $days = (int) input('estimated_days');
            $letter = input('cover_letter');
            if ($bid <= 0 || $days < 1 || strlen($letter) < 20) {
                flash('error', 'Enter a bid above zero, the number of days, and a cover letter of at least 20 characters.');
            } else {
                // trg_proposals_before_insert rejects proposals for projects that are not open
                run_query('INSERT INTO proposals (project_id, freelancer_id, bid_amount, estimated_days, cover_letter) VALUES (?,?,?,?,?)',
                    [$id, $fid, $bid, $days, $letter]);
                flash('success', 'Proposal submitted. The client will be able to review it.');
            }
        } elseif (input('action') === 'withdraw' && $mine) {
            run_query("UPDATE proposals SET status = 'withdrawn' WHERE proposal_id = ? AND freelancer_id = ? AND status = 'pending'", [$mine['proposal_id'], $fid]);
            flash('success', 'Proposal withdrawn.');
        }
    } catch (PDOException $e) {
        flash('error', db_error($e));
    }
    back();
}

$skills = get_all('SELECT s.skill_id, s.skill_name, ps.importance,
                       EXISTS(SELECT 1 FROM freelancer_skills fs WHERE fs.skill_id = s.skill_id AND fs.freelancer_id = ?) AS have
                  FROM project_skills ps JOIN skills s ON s.skill_id = ps.skill_id WHERE ps.project_id = ?', [$fid, $id]);
$requirements = get_all("SELECT * FROM project_requirements WHERE project_id = ? ORDER BY FIELD(priority, 'high', 'medium', 'low')", [$id]);
$match = (int) get_value('SELECT fn_skill_match_percent(?, ?)', [$fid, $id]);
$proposalCount = (int) get_value('SELECT COUNT(*) FROM proposals WHERE project_id = ?', [$id]);
$avgBid = get_value('SELECT AVG(bid_amount) FROM proposals WHERE project_id = ?', [$id]);
$clientProjects = (int) get_value('SELECT COUNT(*) FROM projects WHERE client_id = ?', [$project['client_id']]);

$pageTitle = $project['title'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><?= e($project['title']) ?> <?= badge($project['status']) ?></h1>
        <p class="muted"><?= e($project['category']) ?><?= $project['service_name'] ? ' · ' . e($project['service_name']) : '' ?> · posted <?= fdate($project['created_at']) ?></p>
    </div>
    <div class="match <?= $match >= 75 ? 'high' : ($match >= 40 ? 'mid' : 'low') ?>" style="font-size:1.3rem"><?= $match ?>% skill match</div>
</div>
<div class="grid grid-2">
    <div class="card">
        <h2>Description</h2>
        <p><?= nl2br(e($project['description'])) ?></p>
        <dl class="dl">
            <dt>Budget</dt><dd><?= money($project['budget_min']) ?> – <?= money($project['budget_max']) ?></dd>
            <dt>Deadline</dt><dd><?= fdate($project['deadline']) ?></dd>
            <dt>Proposals</dt><dd><?= $proposalCount ?><?= $avgBid ? ' · average bid ' . money($avgBid) : '' ?></dd>
            <dt>Skills</dt><dd><?php foreach ($skills as $s): ?><span class="tag <?= $s['have'] ? 'have' : '' ?>"><?= $s['have'] ? '✓ ' : '' ?><?= e($s['skill_name']) ?></span><?php endforeach; ?></dd>
        </dl>
        <h3 style="margin-top:1rem">Requirements</h3>
        <ul>
            <?php foreach ($requirements as $r): ?>
                <li><?= e($r['requirement_text']) ?> <small>(<?= e($r['priority']) ?><?= $r['is_mandatory'] ? ', mandatory' : ', optional' ?>)</small></li>
            <?php endforeach; ?>
            <?php if (!$requirements): ?><li class="muted">No extra requirements listed.</li><?php endif; ?>
        </ul>
    </div>
    <div>
        <div class="card">
            <h2>About the client</h2>
            <dl class="dl">
                <dt>Client</dt><dd><?= e($project['client_name']) ?></dd>
                <dt>Industry</dt><dd><?= e($project['industry'] ?? '-') ?></dd>
                <dt>Country</dt><dd><?= e($project['client_country']) ?></dd>
                <dt>Projects posted</dt><dd><?= $clientProjects ?></dd>
                <dt>Rating</dt><dd><?= stars(client_rating((int) $project['client_user_id'])) ?></dd>
            </dl>
        </div>
        <div class="card">
            <?php if ($mine): ?>
                <h2>Your proposal <?= badge($mine['status']) ?></h2>
                <dl class="dl">
                    <dt>Bid</dt><dd><?= money($mine['bid_amount']) ?></dd>
                    <dt>Delivery</dt><dd><?= (int) $mine['estimated_days'] ?> days</dd>
                    <dt>Submitted</dt><dd><?= fdate($mine['submitted_at'], 'd M Y H:i') ?></dd>
                </dl>
                <p><?= nl2br(e($mine['cover_letter'])) ?></p>
                <?php if ($mine['status'] === 'pending'): ?>
                    <?= action_button('Withdraw proposal', ['action' => 'withdraw'], 'btn-red', 'Withdraw this proposal?') ?>
                <?php elseif ($mine['status'] === 'accepted'): ?>
                    <a class="btn btn-green" href="assignments.php">Go to my work</a>
                <?php endif; ?>
            <?php else: ?>
                <h2>Submit a proposal</h2>
                <form method="post">
                    <?= csrf_field() ?><input type="hidden" name="action" value="propose">
                    <div class="form-row">
                        <div class="field"><label>Your bid (<?= CURRENCY ?>)</label><input type="number" name="bid_amount" step="0.01" min="1" value="<?= e($project['budget_min']) ?>" required></div>
                        <div class="field"><label>Estimated days</label><input type="number" name="estimated_days" min="1" max="730" value="14" required></div>
                    </div>
                    <p class="muted">Platform fee on this bid is deducted from payments: 10% up to <?= money(1000) ?>, 8% up to <?= money(5000) ?>, 5% above.</p>
                    <div class="field"><label>Cover letter</label><textarea name="cover_letter" rows="6" minlength="20" required placeholder="Explain your approach, relevant experience and deliverables."></textarea></div>
                    <button class="btn">Send proposal</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<p><a href="projects.php">← Back to projects</a></p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
