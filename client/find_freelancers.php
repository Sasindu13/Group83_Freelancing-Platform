<?php
require __DIR__ . '/../includes/functions.php';
require_role('client');

$skills = get_all('SELECT s.skill_id, s.skill_name, c.name AS category FROM skills s JOIN ai_categories c ON c.category_id = s.category_id ORDER BY c.name, s.skill_name');
$grouped = [];
foreach ($skills as $s) {
    $grouped[$s['category']][] = $s;
}
// ticked skill ids from the form (as numbers)
$selected = [];
if (isset($_GET['skills']) && is_array($_GET['skills'])) {
    foreach ($_GET['skills'] as $sid) {
        $selected[] = (int) $sid;
    }
}
$min = (float) ($_GET['min'] ?? 0);

$results = [];
if (count($selected) > 0) {
    // the procedure takes the skill ids as one text value like "3,5,8"
    $sets = call_procedure('CALL sp_find_freelancers_by_skills(?, ?)', [implode(',', $selected), $min]);
    $results = $sets[0] ?? [];
}

$pageTitle = 'Find Freelancers';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Find AI freelancers</h1><p class="muted">Ranked by matching skills, then rating (stored procedure <code>sp_find_freelancers_by_skills</code>).</p></div></div>
<form method="get" class="card">
    <?php foreach ($grouped as $cat => $list): ?>
        <div class="check-group"><b><?= e($cat) ?></b>
            <div class="checks">
                <?php foreach ($list as $s): ?>
                    <label><input type="checkbox" name="skills[]" value="<?= (int) $s['skill_id'] ?>" <?= in_array((int) $s['skill_id'], $selected, true) ? 'checked' : '' ?>> <?= e($s['skill_name']) ?></label>
                <?php endforeach; ?>
            </div></div>
    <?php endforeach; ?>
    <div class="filters" style="margin-top:.6rem">
        <div><label>Minimum rating</label><select name="min"><?php foreach ([0, 3, 3.5, 4, 4.5] as $v): ?><option value="<?= $v ?>" <?= $min == $v ? 'selected' : '' ?>><?= $v ? $v . '+' : 'Any' ?></option><?php endforeach; ?></select></div>
        <button class="btn">Search</button>
    </div>
</form>

<?php if ($selected): ?>
<div class="card">
    <h2><?= count($results) ?> freelancers found</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Freelancer</th><th>Matched skills</th><th class="num">Matches</th><th>Rating</th><th class="num">Hourly</th><th>Availability</th></tr></thead>
        <tbody>
        <?php foreach ($results as $r): ?>
            <tr>
                <td><a href="<?= url('view_freelancer.php?id=' . $r['freelancer_id']) ?>"><b><?= e($r['full_name']) ?></b></a><br><small><?= e($r['headline']) ?></small></td>
                <td><?= e($r['matched_skill_list']) ?></td>
                <td class="num"><?= (int) $r['matched_skills'] ?> / <?= count($selected) ?></td>
                <td><?= stars($r['avg_rating']) ?></td>
                <td class="num"><?= money($r['hourly_rate']) ?></td>
                <td><?= badge($r['availability']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$results): ?><tr><td colspan="6" class="muted">No freelancers match these skills.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
