<?php
// Top part of every page (header + sidebar menu).
// Set $pageTitle before including this file.
$pageTitle = $pageTitle ?? APP_NAME;
$u = user();

$menus = [
    'admin' => [
        'admin/index.php'      => 'Dashboard',
        'admin/users.php'      => 'Users',
        'admin/categories.php' => 'AI Categories',
        'admin/skills.php'     => 'AI Skills',
        'admin/services.php'   => 'AI Services',
        'admin/projects.php'   => 'Projects',
        'admin/proposals.php'  => 'Proposals',
        'admin/payments.php'   => 'Payments',
        'admin/complaints.php' => 'Complaints',
        'manager/reports.php'  => 'Reports',
    ],
    'manager' => [
        'manager/index.php'   => 'Dashboard',
        'manager/reports.php' => 'Reports',
    ],
    'client' => [
        'client/index.php'            => 'Dashboard',
        'client/projects.php'         => 'My Projects',
        'client/project_form.php'     => 'Post a Project',
        'client/find_freelancers.php' => 'Find Freelancers',
        'client/payments.php'         => 'Payments',
        'reviews.php'                 => 'Reviews',
        'complaints.php'              => 'Complaints',
        'client/profile.php'          => 'My Profile',
    ],
    'freelancer' => [
        'freelancer/index.php'       => 'Dashboard',
        'freelancer/projects.php'    => 'Browse Projects',
        'freelancer/proposals.php'   => 'My Proposals',
        'freelancer/assignments.php' => 'My Work',
        'freelancer/payments.php'    => 'Payments',
        'reviews.php'                => 'Reviews',
        'complaints.php'             => 'Complaints',
        'freelancer/profile.php'     => 'Profile & Skills',
    ],
];
// which page are we on? (e.g. "client/projects.php") - used to highlight the menu link
$current = str_replace(BASE_URL . '/', '', $_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body class="<?= $u ? 'has-sidebar' : '' ?>">
<header class="topbar">
    <a class="brand" href="<?= url($u ? home_for($u['role']) : 'index.php') ?>"><span class="logo">AI</span> <?= e(APP_NAME) ?></a>
    <nav class="topnav">
        <?php if ($u): ?>
            <span class="who"><?= e($u['full_name']) ?> <span class="role-tag"><?= e(label($u['role'])) ?></span></span>
            <a href="<?= url('logout.php') ?>" class="btn btn-sm btn-light">Logout</a>
        <?php else: ?>
            <a href="<?= url('index.php') ?>">Home</a>
            <a href="<?= url('login.php') ?>">Login</a>
            <a href="<?= url('register.php') ?>" class="btn btn-sm">Join now</a>
        <?php endif; ?>
    </nav>
</header>

<?php if ($u): ?>
<aside class="sidebar">
    <?php foreach ($menus[$u['role']] ?? [] as $href => $text): ?>
        <a href="<?= url($href) ?>" class="<?= $current === $href ? 'active' : '' ?>"><?= e($text) ?></a>
    <?php endforeach; ?>
</aside>
<?php endif; ?>

<main class="content">
    <?php foreach (flashes() as $msg): ?>
        <div class="alert alert-<?= e($msg['type']) ?>"><?= e($msg['message']) ?></div>
    <?php endforeach; ?>
