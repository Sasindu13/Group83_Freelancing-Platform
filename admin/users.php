<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

if (is_post()) {
    $action = input('action');
    $id = (int) input('user_id');
    try {
        if ($action === 'toggle' && $id !== uid()) {
            run_query("UPDATE users SET status = IF(status = 'active', 'suspended', 'active') WHERE user_id = ?", [$id]);
            flash('success', 'Account status updated.');
        } elseif ($action === 'delete' && $id !== uid()) {
            run_query('DELETE FROM users WHERE user_id = ?', [$id]);
            flash('success', 'Account deleted.');
        } elseif ($action === 'create_staff') {
            $name = input('full_name');
            $email = input('email');
            $role = input('role');
            $pass = input('password');
            if (strlen($name) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8 || !in_array($role, ['admin', 'manager'], true)) {
                flash('error', 'Enter a name, a valid email, a role and a password of at least 8 characters.');
            } else {
                run_query('INSERT INTO users (full_name, email, password_hash, phone, role) VALUES (?,?,?,?,?)',
                    [$name, $email, password_hash($pass, PASSWORD_DEFAULT), input('phone') ?: null, $role]);
                flash('success', 'Staff account created.');
            }
        } elseif ($id === uid()) {
            flash('error', 'You cannot change your own account here.');
        }
    } catch (PDOException $e) {
        flash('error', db_error($e) . ($e->errorInfo[1] == 1451 ? ' Suspend the account instead.' : ''));
    }
    back();
}

$role = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');

$where = ['1=1'];
$params = [];
if ($role !== '') { $where[] = 'u.role = ?'; $params[] = $role; }
if ($status !== '') { $where[] = 'u.status = ?'; $params[] = $status; }
if ($search !== '') { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR c.organization_name LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }

$users = get_all('SELECT u.*, f.freelancer_id, f.headline, c.organization_name
                 FROM users u
                 LEFT JOIN freelancers f ON f.user_id = u.user_id
                 LEFT JOIN clients c ON c.user_id = u.user_id
                WHERE ' . implode(' AND ', $where) . ' ORDER BY u.role, u.full_name', $params);

$pageTitle = 'Manage Users';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Freelancer, client &amp; staff accounts</h1><p class="muted"><?= count($users) ?> accounts</p></div></div>

<form class="filters" method="get">
    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name, email, organisation">
    <select name="role"><?= enum_options(['admin', 'manager', 'client', 'freelancer'], $role, 'All roles') ?></select>
    <select name="status"><?= enum_options(['active', 'suspended'], $status, 'Any status') ?></select>
    <button class="btn">Filter</button> <a class="btn btn-light" href="users.php">Reset</a>
</form>

<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Details</th><th>Status</th><th>Joined</th><th>Last login</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['full_name']) ?></td>
                <td><?= e($u['email']) ?></td>
                <td><?= badge($u['role']) ?></td>
                <td><?php if ($u['freelancer_id']): ?><a href="<?= url('view_freelancer.php?id=' . $u['freelancer_id']) ?>"><?= e($u['headline']) ?></a><?php else: ?><?= e($u['organization_name']) ?><?php endif; ?></td>
                <td><?= badge($u['status']) ?></td>
                <td><?= fdate($u['created_at']) ?></td>
                <td><?= fdate($u['last_login'], 'd M Y H:i') ?></td>
                <td class="actions">
                    <?php if ((int) $u['user_id'] !== uid()): ?>
                        <?= action_button($u['status'] === 'active' ? 'Suspend' : 'Activate', ['action' => 'toggle', 'user_id' => $u['user_id']], 'btn-sm btn-amber') ?>
                        <?= action_button('Delete', ['action' => 'delete', 'user_id' => $u['user_id']], 'btn-sm btn-red', 'Delete this account permanently?') ?>
                    <?php else: ?><small>(you)</small><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>

<div class="card">
    <h2>Add a staff account</h2>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="create_staff">
        <div class="form-row">
            <div class="field"><label>Full name</label><input type="text" name="full_name" required></div>
            <div class="field"><label>Email</label><input type="email" name="email" required></div>
            <div class="field"><label>Phone</label><input type="text" name="phone"></div>
            <div class="field"><label>Role</label><select name="role"><?= enum_options(['admin', 'manager']) ?></select></div>
            <div class="field"><label>Password</label><input type="password" name="password" minlength="8" required></div>
        </div>
        <button class="btn">Create staff account</button>
    </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
