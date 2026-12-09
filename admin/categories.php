<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

if (is_post()) {
    $id = (int) input('category_id');
    try {
        if (input('action') === 'delete') {
            run_query('DELETE FROM ai_categories WHERE category_id = ?', [$id]);
            flash('success', 'Category deleted.');
            redirect('admin/categories.php');
        }
        $name = input('name');
        if ($name === '') {
            flash('error', 'Category name is required.');
            back();
        }
        if ($id) {
            run_query('UPDATE ai_categories SET name = ?, description = ? WHERE category_id = ?', [$name, input('description') ?: null, $id]);
            flash('success', 'Category updated.');
        } else {
            run_query('INSERT INTO ai_categories (name, description) VALUES (?, ?)', [$name, input('description') ?: null]);
            flash('success', 'Category added.');
        }
        redirect('admin/categories.php');
    } catch (PDOException $e) {
        flash('error', db_error($e));
        back();
    }
}

$edit = isset($_GET['edit']) ? get_one('SELECT * FROM ai_categories WHERE category_id = ?', [(int) $_GET['edit']]) : null;
$cats = get_all('SELECT c.*, v.skills_count, v.services_count, v.total_projects
                FROM ai_categories c JOIN vw_ai_service_report v ON v.category_id = c.category_id ORDER BY c.name');

$pageTitle = 'AI Categories';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>AI categories</h1><p class="muted">The AI areas used to group skills, services and projects.</p></div></div>
<div class="grid grid-2">
    <div class="card">
        <table><thead><tr><th>Name</th><th class="num">Skills</th><th class="num">Services</th><th class="num">Projects</th><th></th></tr></thead><tbody>
        <?php foreach ($cats as $c): ?>
            <tr>
                <td><b><?= e($c['name']) ?></b><br><small><?= e($c['description']) ?></small></td>
                <td class="num"><?= (int) $c['skills_count'] ?></td><td class="num"><?= (int) $c['services_count'] ?></td><td class="num"><?= (int) $c['total_projects'] ?></td>
                <td class="actions"><a class="btn btn-sm btn-light" href="?edit=<?= (int) $c['category_id'] ?>">Edit</a>
                    <?= action_button('Delete', ['action' => 'delete', 'category_id' => $c['category_id']], 'btn-sm btn-red', 'Delete this category?') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
    <div class="card">
        <h2><?= $edit ? 'Edit category' : 'Add category' ?></h2>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="category_id" value="<?= (int) ($edit['category_id'] ?? 0) ?>">
            <div class="field"><label>Name</label><input type="text" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
            <div class="field"><label>Description</label><textarea name="description"><?= e($edit['description'] ?? '') ?></textarea></div>
            <button class="btn"><?= $edit ? 'Save changes' : 'Add category' ?></button>
            <?php if ($edit): ?><a class="btn btn-light" href="categories.php">Cancel</a><?php endif; ?>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
