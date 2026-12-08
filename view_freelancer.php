<?php
require __DIR__ . '/includes/functions.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$f = get_one('SELECT v.*, fr.bio, fr.experience_years, fr.portfolio_url
            FROM vw_freelancer_project_summary v JOIN freelancers fr ON fr.freelancer_id = v.freelancer_id
           WHERE v.freelancer_id = ?', [$id]);
if (!$f) {
    flash('error', 'Freelancer not found.');
    redirect(home_for(user()['role']));
}

$skills = get_all('SELECT s.skill_name, c.name AS category, fs.proficiency, fs.years_experience
                  FROM freelancer_skills fs JOIN skills s ON s.skill_id = fs.skill_id JOIN ai_categories c ON c.category_id = s.category_id
                 WHERE fs.freelancer_id = ? ORDER BY c.name, s.skill_name', [$id]);
$services = get_all('SELECT s.service_name, fs.custom_rate, fs.delivery_days, fs.description
                    FROM freelancer_services fs JOIN ai_services s ON s.service_id = fs.service_id
                   WHERE fs.freelancer_id = ? ORDER BY s.service_name', [$id]);
$reviews = get_all("SELECT r.rating, r.comment, r.created_at, u.full_name, p.title
                   FROM reviews r JOIN assignments a ON a.assignment_id = r.assignment_id
                   JOIN projects p ON p.project_id = a.project_id JOIN users u ON u.user_id = r.reviewer_user_id
                  WHERE a.freelancer_id = ? AND r.reviewer_role = 'client' ORDER BY r.created_at DESC", [$id]);

$pageTitle = $f['full_name'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><?= e($f['full_name']) ?></h1>
        <p class="muted"><?= e($f['headline']) ?> · <?= e($f['country']) ?> · <?= badge($f['availability']) ?></p>
    </div>
    <div><?= stars($f['avg_rating']) ?></div>
</div>
<div class="stats">
    <div class="stat"><div class="n"><?= money($f['hourly_rate']) ?></div><div class="l">Hourly rate</div></div>
    <div class="stat"><div class="n"><?= (int) $f['experience_years'] ?> yrs</div><div class="l">Experience</div></div>
    <div class="stat"><div class="n"><?= (int) $f['completed_projects'] ?></div><div class="l">Completed projects</div></div>
    <div class="stat"><div class="n"><?= (int) $f['active_projects'] ?></div><div class="l">Active projects</div></div>
</div>
<div class="grid grid-2">
    <div class="card">
        <h2>About</h2>
        <p><?= nl2br(e($f['bio'] ?: 'No bio yet.')) ?></p>
        <?php if ($f['portfolio_url']): ?><p><a href="<?= e($f['portfolio_url']) ?>" target="_blank" rel="noopener">Portfolio ↗</a></p><?php endif; ?>
        <h3>AI skills</h3>
        <table><thead><tr><th>Skill</th><th>Category</th><th>Level</th><th class="num">Years</th></tr></thead><tbody>
        <?php foreach ($skills as $s): ?>
            <tr><td><?= e($s['skill_name']) ?></td><td><?= e($s['category']) ?></td><td><?= e(label($s['proficiency'])) ?></td><td class="num"><?= (int) $s['years_experience'] ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
    <div class="card">
        <h2>AI services offered</h2>
        <?php foreach ($services as $s): ?>
            <div class="review"><b><?= e($s['service_name']) ?></b> — <?= money($s['custom_rate']) ?> · <?= (int) $s['delivery_days'] ?> days
                <div class="muted"><?= e($s['description']) ?></div></div>
        <?php endforeach; ?>
        <?php if (!$services): ?><p class="muted">No services listed.</p><?php endif; ?>
        <h2 style="margin-top:1rem">Client reviews</h2>
        <?php foreach ($reviews as $r): ?>
            <div class="review"><?= stars($r['rating']) ?> <b><?= e($r['full_name']) ?></b>
                <div class="muted"><?= e($r['title']) ?> · <?= fdate($r['created_at']) ?></div><p><?= e($r['comment']) ?></p></div>
        <?php endforeach; ?>
        <?php if (!$reviews): ?><p class="muted">No reviews yet.</p><?php endif; ?>
    </div>
</div>
<p><a href="javascript:history.back()">← Back</a></p>
<?php require __DIR__ . '/includes/footer.php'; ?>
