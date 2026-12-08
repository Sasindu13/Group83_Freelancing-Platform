<?php
require __DIR__ . '/includes/functions.php';

$stats = get_one("SELECT
    (SELECT COUNT(*) FROM freelancers f JOIN users u ON u.user_id = f.user_id WHERE u.status = 'active') AS freelancers,
    (SELECT COUNT(*) FROM clients) AS clients,
    (SELECT COUNT(*) FROM projects) AS projects,
    (SELECT COUNT(*) FROM projects WHERE status = 'completed') AS completed");

$categories = get_all('SELECT category_name, services_count, total_projects, open_projects FROM vw_ai_service_report ORDER BY total_projects DESC, category_name');
$open = get_all('SELECT * FROM vw_open_projects ORDER BY created_at DESC LIMIT 6');

$pageTitle = 'Home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <h1>Hire AI talent. Deliver AI projects.</h1>
    <p>Connect with freelancers who work in Machine Learning, Deep Learning, NLP, Computer Vision,
        Generative AI and Data Analytics. Post a project, compare proposals and pay in milestones.</p>
    <?php if (user()): ?>
        <a class="btn" href="<?= url(home_for(user()['role'])) ?>">Go to dashboard</a>
    <?php else: ?>
        <a class="btn" href="<?= url('register.php?role=client') ?>">Post a project</a>
        <a class="btn ghost" href="<?= url('register.php?role=freelancer') ?>">Join as a freelancer</a>
    <?php endif; ?>
</section>

<div class="stats">
    <div class="stat accent"><div class="n"><?= (int) $stats['freelancers'] ?></div><div class="l">Active AI freelancers</div></div>
    <div class="stat accent"><div class="n"><?= (int) $stats['clients'] ?></div><div class="l">Clients &amp; organisations</div></div>
    <div class="stat accent"><div class="n"><?= (int) $stats['projects'] ?></div><div class="l">Projects posted</div></div>
    <div class="stat accent"><div class="n"><?= (int) $stats['completed'] ?></div><div class="l">Projects completed</div></div>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Latest open AI projects</h2>
        <?php foreach ($open as $p): ?>
            <div class="review project-card">
                <h3><?= e($p['title']) ?></h3>
                <div class="meta"><?= e($p['category_name']) ?> · <?= e($p['client_name']) ?> ·
                    <?= money($p['budget_min']) ?> – <?= money($p['budget_max']) ?> · <?= (int) $p['proposal_count'] ?> proposals</div>
                <?php foreach (array_filter(explode(', ', (string) $p['required_skills'])) as $s): ?>
                    <span class="tag"><?= e($s) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <?php if (!$open): ?><p class="muted">No open projects right now.</p><?php endif; ?>
    </div>
    <div class="card">
        <h2>AI areas</h2>
        <table>
            <thead><tr><th>Category</th><th class="num">Services</th><th class="num">Projects</th><th class="num">Open</th></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr><td><?= e($c['category_name']) ?></td><td class="num"><?= (int) $c['services_count'] ?></td>
                    <td class="num"><?= (int) $c['total_projects'] ?></td><td class="num"><?= (int) $c['open_projects'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
