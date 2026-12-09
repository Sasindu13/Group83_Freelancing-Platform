<?php
require __DIR__ . '/../includes/functions.php';
require_role('client');

if (is_post()) {
    try {
        if (input('action') === 'password') {
            $hash = get_value('SELECT password_hash FROM users WHERE user_id = ?', [uid()]);
            if (!password_verify(input('current'), $hash)) {
                flash('error', 'Current password is incorrect.');
            } elseif (strlen(input('new')) < 8 || input('new') !== input('confirm')) {
                flash('error', 'The new password must be at least 8 characters and both entries must match.');
            } else {
                run_query('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash(input('new'), PASSWORD_DEFAULT), uid()]);
                flash('success', 'Password changed.');
            }
        } else {
            $type = input('client_type') === 'organization' ? 'organization' : 'individual';
            if (input('full_name') === '' || ($type === 'organization' && input('organization_name') === '')) {
                flash('error', 'Name (and organisation name for organisations) is required.');
                back();
            }
            run_query('UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?', [input('full_name'), input('phone') ?: null, uid()]);
            run_query('UPDATE clients SET client_type = ?, organization_name = ?, industry = ?, country = ?, website = ? WHERE client_id = ?', [
                $type, $type === 'organization' ? input('organization_name') : null, input('industry') ?: null,
                input('country') ?: 'Sri Lanka', input('website') ?: null, profile_id(),
            ]);
            $_SESSION['user']['full_name'] = input('full_name');
            flash('success', 'Profile updated.');
        }
    } catch (PDOException $e) {
        flash('error', db_error($e));
    }
    back();
}

$p = get_one('SELECT u.full_name, u.email, u.phone, u.created_at, c.* FROM clients c JOIN users u ON u.user_id = c.user_id WHERE c.client_id = ?', [profile_id()]);

$pageTitle = 'My Profile';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Client profile</h1><p class="muted">Member since <?= fdate($p['created_at']) ?> · client rating <?= stars(client_rating(uid())) ?></p></div></div>
<div class="grid grid-2">
    <div class="card">
        <h2>Details</h2>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-row">
                <div class="field"><label>Contact name</label><input type="text" name="full_name" value="<?= e($p['full_name']) ?>" required></div>
                <div class="field"><label>Email (login)</label><input type="email" value="<?= e($p['email']) ?>" disabled></div>
            </div>
            <div class="form-row">
                <div class="field"><label>Phone</label><input type="text" name="phone" value="<?= e($p['phone']) ?>"></div>
                <div class="field"><label>Client type</label><select name="client_type"><?= enum_options(['organization', 'individual'], $p['client_type']) ?></select></div>
            </div>
            <div class="form-row">
                <div class="field"><label>Organisation name</label><input type="text" name="organization_name" value="<?= e($p['organization_name']) ?>"></div>
                <div class="field"><label>Industry</label><input type="text" name="industry" value="<?= e($p['industry']) ?>"></div>
            </div>
            <div class="form-row">
                <div class="field"><label>Country</label><input type="text" name="country" value="<?= e($p['country']) ?>"></div>
                <div class="field"><label>Website</label><input type="url" name="website" value="<?= e($p['website']) ?>"></div>
            </div>
            <button class="btn">Save profile</button>
        </form>
    </div>
    <div class="card">
        <h2>Change password</h2>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <div class="field"><label>Current password</label><input type="password" name="current" required></div>
            <div class="field"><label>New password</label><input type="password" name="new" minlength="8" required></div>
            <div class="field"><label>Confirm new password</label><input type="password" name="confirm" minlength="8" required></div>
            <button class="btn">Change password</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
