<?php
require __DIR__ . '/../includes/functions.php';
require_role('freelancer');
$fid = profile_id();

$cat = (int) ($_GET['category'] ?? 0);
$search = trim($_GET['q'] ?? '');
$sort = $_GET['sort'] ?? 'match';

$where = ['1=1'];
$params = [$fid, $fid];
if ($cat) { $where[] = 'v.category_id = ?'; $params[] = $cat; }
if ($search !== '') { $where[] = '(v.title LIKE ? OR v.description LIKE ? OR v.required_skills LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
$order = [
    'match'  => 'match_pct DESC, v.created_at DESC',
    'newest' => 'v.created_at DESC',
    'budget' => 'v.budget_max DESC',
][$sort] ?? 'match_pct DESC';

$projects = get_all('SELECT v.*, fn_skill_match_percent(?, v.project_id) AS match_pct,
                         (SELECT status FROM proposals pr WHERE pr.project_id = v.project_id AND pr.freelancer_id = ?) AS my_status
                    FROM vw_open_projects v
                   WHERE ' . implode(' AND ', $where) . " ORDER BY $order", $params);
$categories = get_all('SELECT category_id, name FROM ai_categories ORDER BY name');

$pageTitle = 'Browse Projects';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Available AI projects</h1><p class="muted"><?= count($projects) ?> open projects · match % from UDF <code>fn_skill_match_percent</code></p></div></div>
<form class="filters" method="get">
    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search title, description or skill">
    <select name="category"><?= options($categories, 'category_id', 'name', $cat, 'All categories') ?></select>
    <select name="sort">
        <option value="match" <?= $sort === 'match' ? 'selected' : '' ?>>Best skill match</option>
        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
        <option value="budget" <?= $sort === 'budget' ? 'selected' : '' ?>>Highest budget</option>
    </select>
    <button class="btn">Apply</button> <a class="btn btn-light" href="projects.php">Reset</a>
</form>
<div class="grid grid-2">
    <?php foreach ($projects as $p):
        $cls = $p['match_pct'] >= 75 ? 'high' : ($p['match_pct'] >= 40 ? 'mid' : 'low'); ?>
        <div class="card project-card">
            <h3><a href="project_view.php?id=<?= (int) $p['project_id'] ?>"><?= e($p['title']) ?></a></h3>
            <div class="meta"><?= e($p['category_name']) ?> · <?= e($p['client_name']) ?> · posted <?= fdate($p['created_at']) ?></div>
            <p><?= e(mb_strimwidth($p['description'], 0, 180, '…')) ?></p>
            <?php foreach (array_filter(explode(', ', (string) $p['required_skills'])) as $s): ?><span class="tag"><?= e($s) ?></span><?php endforeach; ?>
            <p style="margin-top:.6rem">
                <b><?= money($p['budget_min']) ?> – <?= money($p['budget_max']) ?></b> · deadline <?= fdate($p['deadline']) ?> ·
                <?= (int) $p['proposal_count'] ?> proposals · <span class="match <?= $cls ?>"><?= (int) $p['match_pct'] ?>% match</span>
            </p>
            <?php if ($p['my_status']): ?>
                You applied: <?= badge($p['my_status']) ?>
            <?php else: ?>
                <a class="btn btn-sm" href="project_view.php?id=<?= (int) $p['project_id'] ?>">View &amp; apply</a>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?php if (!$projects): ?><div class="card muted">No open projects match your filters.</div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
