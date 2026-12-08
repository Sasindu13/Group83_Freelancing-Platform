<?php
require __DIR__ . '/includes/functions.php';

if (user()) {
    redirect(home_for(user()['role']));
}

$f = [
    'role' => $_GET['role'] ?? 'client', 'full_name' => '', 'email' => '', 'phone' => '',
    'client_type' => 'organization', 'organization_name' => '', 'industry' => '', 'country' => 'Sri Lanka',
    'headline' => '', 'hourly_rate' => '',
];

if (is_post()) {
    foreach ($f as $k => $v) {
        $f[$k] = input($k, $v);
    }
    $password = input('password');
    $errors = [];

    if (!in_array($f['role'], ['client', 'freelancer'], true)) $errors[] = 'Choose an account type.';
    if (strlen($f['full_name']) < 3) $errors[] = 'Full name must be at least 3 characters.';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($password !== input('password_confirm')) $errors[] = 'Passwords do not match.';
    if (get_value('SELECT COUNT(*) FROM users WHERE email = ?', [$f['email']])) $errors[] = 'This email is already registered.';
    if ($f['role'] === 'client' && $f['client_type'] === 'organization' && $f['organization_name'] === '') $errors[] = 'Organisation name is required.';
    if ($f['role'] === 'freelancer' && $f['headline'] === '') $errors[] = 'Professional headline is required.';

    if ($errors) {
        foreach ($errors as $err) flash('error', $err);
    } else {
        try {
            $conn->beginTransaction();
            run_query('INSERT INTO users (full_name, email, password_hash, phone, role) VALUES (?,?,?,?,?)',
                [$f['full_name'], $f['email'], password_hash($password, PASSWORD_DEFAULT), $f['phone'] ?: null, $f['role']]);
            $userId = (int) $conn->lastInsertId();

            if ($f['role'] === 'client') {
                run_query('INSERT INTO clients (user_id, client_type, organization_name, industry, country) VALUES (?,?,?,?,?)',
                    [$userId, $f['client_type'], $f['client_type'] === 'organization' ? $f['organization_name'] : null,
                     $f['industry'] ?: null, $f['country'] ?: 'Sri Lanka']);
            } else {
                run_query('INSERT INTO freelancers (user_id, headline, country, hourly_rate) VALUES (?,?,?,?)',
                    [$userId, $f['headline'], $f['country'] ?: 'Sri Lanka', (float) $f['hourly_rate']]);
            }
            $conn->commit();

            login_user(get_one('SELECT * FROM users WHERE user_id = ?', [$userId]));
            flash('success', 'Account created. Welcome to ' . APP_NAME . '!');
            redirect($f['role'] === 'freelancer' ? 'freelancer/profile.php' : 'client/index.php');
        } catch (PDOException $e) {
            $conn->rollBack();
            flash('error', db_error($e));
        }
    }
}

$pageTitle = 'Register';
require __DIR__ . '/includes/header.php';
?>
<div class="auth wide">
    <div class="card">
        <h1>Create an account</h1>
        <p class="muted">Join as a client to hire AI talent, or as a freelancer to offer AI services.</p>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label>I want to</label>
                <select name="role" id="role" onchange="toggleRole()">
                    <option value="client" <?= $f['role'] === 'client' ? 'selected' : '' ?>>Hire freelancers (Client)</option>
                    <option value="freelancer" <?= $f['role'] === 'freelancer' ? 'selected' : '' ?>>Work as a freelancer</option>
                </select>
            </div>
            <div class="form-row">
                <div class="field"><label>Full name</label><input type="text" name="full_name" value="<?= e($f['full_name']) ?>" required></div>
                <div class="field"><label>Email</label><input type="email" name="email" value="<?= e($f['email']) ?>" required></div>
            </div>
            <div class="form-row">
                <div class="field"><label>Phone</label><input type="text" name="phone" value="<?= e($f['phone']) ?>"></div>
                <div class="field"><label>Country</label><input type="text" name="country" value="<?= e($f['country']) ?>"></div>
            </div>

            <div id="client-fields">
                <div class="form-row">
                    <div class="field"><label>Client type</label>
                        <select name="client_type"><?= enum_options(['organization', 'individual'], $f['client_type']) ?></select></div>
                    <div class="field"><label>Organisation name</label><input type="text" name="organization_name" value="<?= e($f['organization_name']) ?>"></div>
                    <div class="field"><label>Industry</label><input type="text" name="industry" value="<?= e($f['industry']) ?>"></div>
                </div>
            </div>
            <div id="freelancer-fields">
                <div class="form-row">
                    <div class="field"><label>Professional headline</label><input type="text" name="headline" value="<?= e($f['headline']) ?>" placeholder="e.g. NLP Engineer"></div>
                    <div class="field"><label>Hourly rate (<?= CURRENCY ?>)</label><input type="number" step="0.01" min="0" name="hourly_rate" value="<?= e($f['hourly_rate']) ?>"></div>
                </div>
            </div>

            <div class="form-row">
                <div class="field"><label>Password</label><input type="password" name="password" minlength="8" required></div>
                <div class="field"><label>Confirm password</label><input type="password" name="password_confirm" minlength="8" required></div>
            </div>
            <button class="btn btn-block">Create account</button>
        </form>
        <p class="muted" style="margin-top:1rem">Already registered? <a href="<?= url('login.php') ?>">Log in</a></p>
    </div>
</div>
<script>
function toggleRole() {
    var r = document.getElementById('role').value;
    document.getElementById('client-fields').style.display = r === 'client' ? '' : 'none';
    document.getElementById('freelancer-fields').style.display = r === 'freelancer' ? '' : 'none';
}
toggleRole();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
