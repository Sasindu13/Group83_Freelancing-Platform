<?php
require __DIR__ . '/includes/functions.php';

if (user()) {
    redirect(home_for(user()['role']));
}

$email = '';
if (is_post()) {
    $email = input('email');
    $u = get_one('SELECT * FROM users WHERE email = ?', [$email]);

    if (!$u || !password_verify(input('password'), $u['password_hash'])) {
        flash('error', 'Invalid email or password.');
    } elseif ($u['status'] !== 'active') {
        flash('error', 'Your account is suspended. Please contact the administrator.');
    } else {
        login_user($u);
        flash('success', 'Welcome back, ' . $u['full_name'] . '!');
        redirect(home_for($u['role']));
    }
}

$pageTitle = 'Login';
require __DIR__ . '/includes/header.php';
?>
<div class="auth">
    <div class="card">
        <h1>Log in</h1>
        <p class="muted">Access your AI FreelanceHub account.</p>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field"><label>Email</label><input type="email" name="email" value="<?= e($email) ?>" required autofocus></div>
            <div class="field"><label>Password</label><input type="password" name="password" required></div>
            <button class="btn btn-block">Log in</button>
        </form>
        <p class="muted" style="margin-top:1rem">No account? <a href="<?= url('register.php') ?>">Register</a></p>
    </div>
    <div class="card demo">
        <b>Demo accounts</b> (password <code>password123</code>)<br>
        Admin: <code>admin@aifreelance.lk</code><br>
        Manager: <code>manager@aifreelance.lk</code><br>
        Client: <code>shalini@medicare.lk</code>, <code>ruwan@retailhub.lk</code><br>
        Freelancer: <code>daniel@example.com</code>, <code>emily@example.com</code>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
