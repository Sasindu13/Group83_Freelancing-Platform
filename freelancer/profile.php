<?php
require __DIR__ . '/../includes/functions.php';
require_role('freelancer');
$fid = profile_id();

if (is_post()) {
    $action = input('action');
    try {
        switch ($action) {
            case 'profile':
                if (input('full_name') === '' || input('headline') === '') {
                    flash('error', 'Name and headline are required.');
                    break;
                }
                run_query('UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?', [input('full_name'), input('phone') ?: null, uid()]);
                run_query('UPDATE freelancers SET headline = ?, bio = ?, country = ?, hourly_rate = ?, experience_years = ?, availability = ?, portfolio_url = ? WHERE freelancer_id = ?', [
                    input('headline'), input('bio') ?: null, input('country') ?: 'Sri Lanka', (float) input('hourly_rate'),
                    (int) input('experience_years'), in_array(input('availability'), ['available', 'busy', 'unavailable'], true) ? input('availability') : 'available',
                    input('portfolio_url') ?: null, $fid,
                ]);
                $_SESSION['user']['full_name'] = input('full_name');
                flash('success', 'Profile updated.');
                break;

            case 'add_skill':
                run_query('INSERT INTO freelancer_skills (freelancer_id, skill_id, proficiency, years_experience) VALUES (?,?,?,?)
                   ON DUPLICATE KEY UPDATE proficiency = VALUES(proficiency), years_experience = VALUES(years_experience)',
                    [$fid, (int) input('skill_id'), input('proficiency'), (int) input('years_experience')]);
                flash('success', 'Skill saved.');
                break;

            case 'remove_skill':
                run_query('DELETE FROM freelancer_skills WHERE freelancer_id = ? AND skill_id = ?', [$fid, (int) input('skill_id')]);
                flash('success', 'Skill removed.');
                break;

            case 'add_service':
                run_query('INSERT INTO freelancer_services (freelancer_id, service_id, custom_rate, delivery_days, description) VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE custom_rate = VALUES(custom_rate), delivery_days = VALUES(delivery_days), description = VALUES(description)',
                    [$fid, (int) input('service_id'), (float) input('custom_rate'), (int) input('delivery_days'), input('description') ?: null]);
                flash('success', 'Service saved.');
                break;

            case 'remove_service':
                run_query('DELETE FROM freelancer_services WHERE freelancer_id = ? AND service_id = ?', [$fid, (int) input('service_id')]);
                flash('success', 'Service removed.');
                break;

            case 'password':
                $hash = get_value('SELECT password_hash FROM users WHERE user_id = ?', [uid()]);
                if (!password_verify(input('current'), $hash)) {
                    flash('error', 'Current password is incorrect.');
                } elseif (strlen(input('new')) < 8 || input('new') !== input('confirm')) {
                    flash('error', 'The new password must be at least 8 characters and both entries must match.');
                } else {
                    run_query('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash(input('new'), PASSWORD_DEFAULT), uid()]);
                    flash('success', 'Password changed.');
                }
                break;
        }
    } catch (PDOException $e) {
        flash('error', db_error($e));
    }
    back();
}

$p = get_one('SELECT u.full_name, u.email, u.phone, f.* FROM freelancers f JOIN users u ON u.user_id = f.user_id WHERE f.freelancer_id = ?', [$fid]);
$mySkills = get_all('SELECT fs.*, s.skill_name, c.name AS category FROM freelancer_skills fs JOIN skills s ON s.skill_id = fs.skill_id
                    JOIN ai_categories c ON c.category_id = s.category_id WHERE fs.freelancer_id = ? ORDER BY c.name, s.skill_name', [$fid]);
$myServices = get_all('SELECT fs.*, s.service_name, s.base_price FROM freelancer_services fs JOIN ai_services s ON s.service_id = fs.service_id
                      WHERE fs.freelancer_id = ? ORDER BY s.service_name', [$fid]);
$allSkills = get_all("SELECT s.skill_id, CONCAT(c.name, ' — ', s.skill_name) AS label FROM skills s JOIN ai_categories c ON c.category_id = s.category_id ORDER BY c.name, s.skill_name");
$allServices = get_all("SELECT service_id, CONCAT(service_name, ' (base ', FORMAT(base_price, 0), ')') AS label FROM ai_services WHERE is_active = 1 ORDER BY service_name");

$pageTitle = 'Profile & Skills';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Profile, skills &amp; services</h1><p class="muted">Clients see this on your <a href="<?= url('view_freelancer.php?id=' . $fid) ?>">public profile</a>.</p></div>
    <div><?= stars($p['avg_rating']) ?></div>
</div>
<div class="grid grid-2">
    <div class="card">
        <h2>Profile</h2>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="profile">
            <div class="form-row">
                <div class="field"><label>Full name</label><input type="text" name="full_name" value="<?= e($p['full_name']) ?>" required></div>
                <div class="field"><label>Phone</label><input type="text" name="phone" value="<?= e($p['phone']) ?>"></div>
            </div>
            <div class="field"><label>Headline</label><input type="text" name="headline" maxlength="150" value="<?= e($p['headline']) ?>" required></div>
            <div class="field"><label>Bio</label><textarea name="bio"><?= e($p['bio']) ?></textarea></div>
            <div class="form-row">
                <div class="field"><label>Country</label><input type="text" name="country" value="<?= e($p['country']) ?>"></div>
                <div class="field"><label>Hourly rate (<?= CURRENCY ?>)</label><input type="number" step="0.01" min="0" name="hourly_rate" value="<?= e($p['hourly_rate']) ?>"></div>
            </div>
            <div class="form-row">
                <div class="field"><label>Experience (years)</label><input type="number" min="0" max="60" name="experience_years" value="<?= e($p['experience_years']) ?>"></div>
                <div class="field"><label>Availability</label><select name="availability"><?= enum_options(['available', 'busy', 'unavailable'], $p['availability']) ?></select></div>
            </div>
            <div class="field"><label>Portfolio URL</label><input type="url" name="portfolio_url" value="<?= e($p['portfolio_url']) ?>"></div>
            <button class="btn">Save profile</button>
        </form>
    </div>
    <div>
        <div class="card">
            <h2>My AI skills (<?= count($mySkills) ?>)</h2>
            <table><thead><tr><th>Skill</th><th>Level</th><th class="num">Years</th><th></th></tr></thead><tbody>
            <?php foreach ($mySkills as $s): ?>
                <tr><td><?= e($s['skill_name']) ?><br><small><?= e($s['category']) ?></small></td><td><?= e(label($s['proficiency'])) ?></td><td class="num"><?= (int) $s['years_experience'] ?></td>
                    <td><?= action_button('Remove', ['action' => 'remove_skill', 'skill_id' => $s['skill_id']], 'btn-sm btn-light') ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
            <form method="post" class="filters" style="margin-top:.8rem">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_skill">
                <select name="skill_id" required><?= options($allSkills, 'skill_id', 'label', null, '— Skill —') ?></select>
                <select name="proficiency"><?= enum_options(['beginner', 'intermediate', 'advanced', 'expert'], 'intermediate') ?></select>
                <input type="number" name="years_experience" min="0" max="50" value="1" style="min-width:80px;width:80px" title="Years">
                <button class="btn btn-sm">Add / update</button>
            </form>
        </div>
        <div class="card">
            <h2>AI services I offer (<?= count($myServices) ?>)</h2>
            <table><thead><tr><th>Service</th><th class="num">My rate</th><th class="num">Days</th><th></th></tr></thead><tbody>
            <?php foreach ($myServices as $s): ?>
                <tr><td><?= e($s['service_name']) ?><br><small><?= e($s['description']) ?></small></td><td class="num"><?= money($s['custom_rate']) ?></td><td class="num"><?= (int) $s['delivery_days'] ?></td>
                    <td><?= action_button('Remove', ['action' => 'remove_service', 'service_id' => $s['service_id']], 'btn-sm btn-light') ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
            <form method="post" style="margin-top:.8rem">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_service">
                <div class="form-row">
                    <div class="field"><label>Service</label><select name="service_id" required><?= options($allServices, 'service_id', 'label', null, '— Select —') ?></select></div>
                    <div class="field"><label>My rate</label><input type="number" step="0.01" min="1" name="custom_rate" required></div>
                    <div class="field"><label>Delivery days</label><input type="number" min="1" max="365" name="delivery_days" value="14" required></div>
                </div>
                <div class="field"><label>Short description</label><input type="text" name="description" maxlength="255"></div>
                <button class="btn btn-sm">Add / update service</button>
            </form>
        </div>
    </div>
</div>
<div class="card" style="max-width:520px">
    <h2>Change password</h2>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="field"><label>Current password</label><input type="password" name="current" required></div>
        <div class="form-row">
            <div class="field"><label>New password</label><input type="password" name="new" minlength="8" required></div>
            <div class="field"><label>Confirm</label><input type="password" name="confirm" minlength="8" required></div>
        </div>
        <button class="btn">Change password</button>
    </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
