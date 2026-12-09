<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

if (is_post()) {
    $id = (int) input('service_id');
    try {
        if (input('action') === 'delete') {
            run_query('DELETE FROM ai_services WHERE service_id = ?', [$id]);
            flash('success', 'Service deleted.');
            redirect('admin/services.php');
        }
        $data = [(int) input('category_id'), input('service_name'), input('description') ?: null,
                 (float) input('base_price'), input('is_active') ? 1 : 0];
        if ($data[1] === '' || !$data[0]) {
            flash('error', 'Service name and category are required.');
            back();
        }
        if ($id) {
            run_query('UPDATE ai_services SET category_id = ?, service_name = ?, description = ?, base_price = ?, is_active = ? WHERE service_id = ?', [...$data, $id]);
            flash('success', 'Service updated.');
        } else {
            run_query('INSERT INTO ai_services (category_id, service_name, description, base_price, is_active) VALUES (?,?,?,?,?)', $data);
            flash('success', 'Service added.');
        }
        redirect('admin/services.php');
    } catch (PDOException $e) {
        flash('error', db_error($e));
        back();
    }
}

$edit = isset($_GET['edit']) ? get_one('SELECT * FROM ai_services WHERE service_id = ?', [(int) $_GET['edit']]) : null;
$categories = get_all('SELECT category_id, name FROM ai_categories ORDER BY name');
$services = get_all('SELECT s.*, c.name AS category,
                         (SELECT COUNT(*) FROM freelancer_services fs WHERE fs.service_id = s.service_id) AS freelancers,
                         (SELECT COUNT(*) FROM projects p WHERE p.service_id = s.service_id) AS projects
                    FROM ai_services s JOIN ai_categories c ON c.category_id = s.category_id ORDER BY c.name, s.service_name');

$pageTitle = 'AI Services';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>AI services</h1><p class="muted">Service catalogue that freelancers offer and clients request.</p></div></div>
<div class="grid grid-2">
    <div class="card">
        <div class="table-wrap"><table><thead><tr><th>Service</th><th>Category</th><th class="num">Base price</th><th class="num">Freelancers</th><th class="num">Projects</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($services as $s): ?>
            <tr>
                <td><b><?= e($s['service_name']) ?></b><br><small><?= e($s['description']) ?></small></td>
                <td><?= e($s['category']) ?></td><td class="num"><?= money($s['base_price']) ?></td>
                <td class="num"><?= (int) $s['freelancers'] ?></td><td class="num"><?= (int) $s['projects'] ?></td>
                <td><?= $s['is_active'] ? badge('active') : '<span class="badge badge-suspended">Inactive</span>' ?></td>
                <td class="actions"><a class="btn btn-sm btn-light" href="?edit=<?= (int) $s['service_id'] ?>">Edit</a>
                    <?= action_button('Delete', ['action' => 'delete', 'service_id' => $s['service_id']], 'btn-sm btn-red', 'Delete this service?') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
    <div class="card">
        <h2><?= $edit ? 'Edit service' : 'Add service' ?></h2>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="service_id" value="<?= (int) ($edit['service_id'] ?? 0) ?>">
            <div class="field"><label>Service name</label><input type="text" name="service_name" value="<?= e($edit['service_name'] ?? '') ?>" required></div>
            <div class="form-row">
                <div class="field"><label>Category</label><select name="category_id" required><?= options($categories, 'category_id', 'name', $edit['category_id'] ?? null, '— Select —') ?></select></div>
                <div class="field"><label>Base price (<?= CURRENCY ?>)</label><input type="number" step="0.01" min="0" name="base_price" value="<?= e($edit['base_price'] ?? '0') ?>"></div>
            </div>
            <div class="field"><label>Description</label><textarea name="description"><?= e($edit['description'] ?? '') ?></textarea></div>
            <div class="field"><label><input type="checkbox" name="is_active" value="1" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>> Active</label></div>
            <button class="btn"><?= $edit ? 'Save changes' : 'Add service' ?></button>
            <?php if ($edit): ?><a class="btn btn-light" href="services.php">Cancel</a><?php endif; ?>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
