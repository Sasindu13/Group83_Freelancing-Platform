<?php
require __DIR__ . '/../includes/functions.php';
require_role('client');

$id = (int) ($_GET['id'] ?? 0);
$project = null;
if ($id) {
    $project = get_one('SELECT * FROM projects WHERE project_id = ? AND client_id = ?', [$id, profile_id()]);
    if (!$project || $project['status'] !== 'open') {
        flash('error', 'Only your own open projects can be edited.');
        redirect('client/projects.php');
    }
}

$f = [
    'title'       => $project['title'] ?? '',
    'description' => $project['description'] ?? '',
    'category_id' => $project['category_id'] ?? '',
    'service_id'  => $project['service_id'] ?? '',
    'budget_min'  => $project['budget_min'] ?? '',
    'budget_max'  => $project['budget_max'] ?? '',
    'deadline'    => $project['deadline'] ?? date('Y-m-d', strtotime('+30 days')),
];
// skills already saved for this project (when editing)
$selectedSkills = [];
if ($id) {
    foreach (get_all('SELECT skill_id FROM project_skills WHERE project_id = ?', [$id]) as $s) {
        $selectedSkills[] = (int) $s['skill_id'];
    }
}

if (is_post()) {
    foreach ($f as $k => $v) {
        $f[$k] = input($k);
    }
    $selectedSkills = [];
    foreach ((array) input('skills', []) as $sid) {
        $selectedSkills[] = (int) $sid;
    }
    $errors = [];
    if (strlen($f['title']) < 5) $errors[] = 'Title must be at least 5 characters.';
    if (strlen($f['description']) < 20) $errors[] = 'Description must be at least 20 characters.';
    if (!$f['category_id']) $errors[] = 'Choose an AI category.';
    if ((float) $f['budget_min'] <= 0 || (float) $f['budget_max'] < (float) $f['budget_min']) $errors[] = 'Maximum budget must be greater than or equal to the minimum (both above zero).';
    if (strtotime($f['deadline']) <= strtotime('today')) $errors[] = 'Deadline must be a future date.';
    if (!$selectedSkills) $errors[] = 'Select at least one required skill.';

    if ($errors) {
        foreach ($errors as $err) flash('error', $err);
    } else {
        try {
            if ($id) {
                $conn->beginTransaction();
                run_query('UPDATE projects SET title = ?, description = ?, category_id = ?, service_id = ?, budget_min = ?, budget_max = ?, deadline = ?
                    WHERE project_id = ? AND client_id = ?', [
                    $f['title'], $f['description'], (int) $f['category_id'], (int) $f['service_id'] ?: null,
                    $f['budget_min'], $f['budget_max'], $f['deadline'], $id, profile_id(),
                ]);
                run_query('DELETE FROM project_skills WHERE project_id = ?', [$id]);
                $ins = $conn->prepare("INSERT INTO project_skills (project_id, skill_id, importance) VALUES (?, ?, 'required')");
                foreach ($selectedSkills as $sid) {
                    $ins->execute([$id, $sid]);
                }
                $conn->commit();
                flash('success', 'Project updated.');
            } else {
                // Stored procedure creates the project and its skills in one transaction
                call_procedure('CALL sp_create_project(?, ?, ?, ?, ?, ?, ?, ?, ?, @new_id)', [
                    profile_id(), (int) $f['category_id'], (int) $f['service_id'], $f['title'], $f['description'],
                    $f['budget_min'], $f['budget_max'], $f['deadline'], implode(',', $selectedSkills),
                ]);
                $id = (int) get_value('SELECT @new_id');

                $ins = $conn->prepare('INSERT INTO project_requirements (project_id, requirement_text, priority) VALUES (?, ?, ?)');
                foreach (preg_split('/\R/', (string) input('requirements')) as $line) {
                    if (trim($line) !== '') {
                        $ins->execute([$id, mb_substr(trim($line), 0, 255), 'medium']);
                    }
                }
                flash('success', 'Project posted. Freelancers can now send proposals.');
            }
            redirect('client/project_view.php?id=' . $id);
        } catch (PDOException $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            flash('error', db_error($e));
        }
    }
}

$categories = get_all('SELECT category_id, name FROM ai_categories ORDER BY name');
$services = get_all("SELECT s.service_id, CONCAT(s.service_name, ' (', c.name, ')') AS label FROM ai_services s JOIN ai_categories c ON c.category_id = s.category_id WHERE s.is_active = 1 ORDER BY c.name, s.service_name");
$skills = get_all('SELECT s.skill_id, s.skill_name, c.name AS category FROM skills s JOIN ai_categories c ON c.category_id = s.category_id ORDER BY c.name, s.skill_name');
$grouped = [];
foreach ($skills as $s) {
    $grouped[$s['category']][] = $s;
}

$pageTitle = $id ? 'Edit Project' : 'Post a Project';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1><?= $id ? 'Edit project' : 'Post an AI project' ?></h1>
    <p class="muted"><?= $id ? 'Only open projects can be edited.' : 'Saved with stored procedure sp_create_project.' ?></p></div></div>
<form method="post" class="card">
    <?= csrf_field() ?>
    <div class="field"><label>Project title</label><input type="text" name="title" maxlength="150" value="<?= e($f['title']) ?>" required></div>
    <div class="field"><label>Description</label><textarea name="description" rows="5" required><?= e($f['description']) ?></textarea></div>
    <div class="form-row">
        <div class="field"><label>AI category</label><select name="category_id" required><?= options($categories, 'category_id', 'name', $f['category_id'], '— Select —') ?></select></div>
        <div class="field"><label>Service type (optional)</label><select name="service_id"><?= options($services, 'service_id', 'label', $f['service_id'], '— None —') ?></select></div>
    </div>
    <div class="form-row">
        <div class="field"><label>Budget min (<?= CURRENCY ?>)</label><input type="number" step="0.01" min="1" name="budget_min" value="<?= e($f['budget_min']) ?>" required></div>
        <div class="field"><label>Budget max (<?= CURRENCY ?>)</label><input type="number" step="0.01" min="1" name="budget_max" value="<?= e($f['budget_max']) ?>" required></div>
        <div class="field"><label>Deadline</label><input type="date" name="deadline" value="<?= e($f['deadline']) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required></div>
    </div>
    <div class="field">
        <label>Required skills</label>
        <?php foreach ($grouped as $cat => $list): ?>
            <div class="check-group"><b><?= e($cat) ?></b>
                <div class="checks">
                    <?php foreach ($list as $s): ?>
                        <label><input type="checkbox" name="skills[]" value="<?= (int) $s['skill_id'] ?>" <?= in_array((int) $s['skill_id'], $selectedSkills, true) ? 'checked' : '' ?>> <?= e($s['skill_name']) ?></label>
                    <?php endforeach; ?>
                </div></div>
        <?php endforeach; ?>
    </div>
    <?php if (!$id): ?>
        <div class="field"><label>Requirements (one per line, optional)</label>
            <textarea name="requirements" placeholder="e.g. Minimum 90% accuracy&#10;Deliver source code and documentation"><?= e(input('requirements')) ?></textarea></div>
    <?php endif; ?>
    <button class="btn"><?= $id ? 'Save changes' : 'Post project' ?></button>
    <a class="btn btn-light" href="projects.php">Cancel</a>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
