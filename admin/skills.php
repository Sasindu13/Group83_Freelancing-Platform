<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

if (is_post()) {
    $id = (int) input('skill_id');
    try {
        if (input('action') === 'delete') {
            run_query('DELETE FROM skills WHERE skill_id = ?', [$id]);
            flash('success', 'Skill deleted.');
            redirect('admin/skills.php');
        }
        $data = [(int) input('category_id'), input('skill_name'), input('description') ?: null];
        if ($data[1] === '' || !$data[0]) {
            flash('error', 'Skill name and category are required.');
            back();
        }
        if ($id) {
            run_query('UPDATE skills SET category_id = ?, skill_name = ?, description = ? WHERE skill_id = ?', [...$data, $id]);
            flash('success', 'Skill updated.');
        } else {
            run_query('INSERT INTO skills (category_id, skill_name, description) VALUES (?,?,?)', $data);
            flash('success', 'Skill added.');
        }
        redirect('admin/skills.php');
    } catch (PDOException $e) {
        flash('error', db_error($e));
        back();
    }
}

$edit = isset($_GET['edit']) ? get_one('SELECT * FROM skills WHERE skill_id = ?', [(int) $_GET['edit']]) : null;
$categories = get_all('SELECT category_id, name FROM ai_categories ORDER BY name');
$skills = get_all('SELECT s.*, c.name AS category,
                       (SELECT COUNT(*) FROM freelancer_skills fs WHERE fs.skill_id = s.skill_id) AS freelancers,
                       (SELECT COUNT(*) FROM project_skills ps WHERE ps.skill_id = s.skill_id) AS projects
                  FROM skills s JOIN ai_categories c ON c.category_id = s.category_id ORDER BY c.name, s.skill_name');

$pageTitle = 'AI Skills';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>AI skills</h1><p class="muted">Skills freelancers can add and projects can require.</p></div></div>
<div class="grid grid-2">
    <div class="card">
        <table><thead><tr><th>Skill</th><th>Category</th><th class="num">Freelancers</th><th class="num">Projects</th><th></th></tr></thead><tbody>
        <?php foreach ($skills as $s): ?>
            <tr>
                <td><b><?= e($s['skill_name']) ?></b><br><small><?= e($s['description']) ?></small></td>
                <td><?= e($s['category']) ?></td><td class="num"><?= (int) $s['freelancers'] ?></td><td class="num"><?= (int) $s['projects'] ?></td>
                <td class="actions"><a class="btn btn-sm btn-light" href="?edit=<?= (int) $s['skill_id'] ?>">Edit</a>
                    <?= action_button('Delete', ['action' => 'delete', 'skill_id' => $s['skill_id']], 'btn-sm btn-red', 'Delete this skill? It will be removed from freelancers and projects.') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
    <div class="card">
        <h2><?= $edit ? 'Edit skill' : 'Add skill' ?></h2>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="skill_id" value="<?= (int) ($edit['skill_id'] ?? 0) ?>">
            <div class="field"><label>Skill name</label><input type="text" name="skill_name" value="<?= e($edit['skill_name'] ?? '') ?>" required></div>
            <div class="field"><label>Category</label><select name="category_id" required><?= options($categories, 'category_id', 'name', $edit['category_id'] ?? null, '— Select —') ?></select></div>
            <div class="field"><label>Description</label><textarea name="description"><?= e($edit['description'] ?? '') ?></textarea></div>
            <button class="btn"><?= $edit ? 'Save changes' : 'Add skill' ?></button>
            <?php if ($edit): ?><a class="btn btn-light" href="skills.php">Cancel</a><?php endif; ?>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
