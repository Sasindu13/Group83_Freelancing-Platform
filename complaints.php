<?php
require __DIR__ . '/includes/functions.php';
require_role(['client', 'freelancer']);

// Projects this user is involved in (for linking a complaint to a project)
if (user()['role'] === 'client') {
    $myProjects = get_all('SELECT project_id, title FROM projects WHERE client_id = ? ORDER BY created_at DESC', [profile_id()]);
} else {
    $myProjects = get_all('SELECT DISTINCT p.project_id, p.title FROM projects p JOIN proposals pr ON pr.project_id = p.project_id
                         WHERE pr.freelancer_id = ? ORDER BY p.created_at DESC', [profile_id()]);
}

if (is_post()) {
    $subject = input('subject');
    $desc = input('description');
    $projectId = (int) input('project_id');

    // only allow a project that really belongs to this user
    $allowed = false;
    foreach ($myProjects as $p) {
        if ($p['project_id'] == $projectId) {
            $allowed = true;
        }
    }
    if (!$allowed) {
        $projectId = null;
    }
    if (strlen($subject) < 5 || strlen($desc) < 10) {
        flash('error', 'Please enter a subject (5+ characters) and a description (10+ characters).');
    } else {
        run_query('INSERT INTO complaints (raised_by, project_id, subject, description) VALUES (?,?,?,?)', [uid(), $projectId, $subject, $desc]);
        flash('success', 'Your complaint has been submitted. An administrator will review it.');
        back();
    }
}

$complaints = get_all('SELECT c.*, p.title, h.full_name AS handler
                      FROM complaints c
                      LEFT JOIN projects p ON p.project_id = c.project_id
                      LEFT JOIN users h ON h.user_id = c.handled_by
                     WHERE c.raised_by = ? ORDER BY c.created_at DESC', [uid()]);

$pageTitle = 'Complaints';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h1>Complaints &amp; disputes</h1><p class="muted">Raise an issue with the platform administrators.</p></div></div>
<div class="grid grid-2">
    <div class="card">
        <h2>New complaint</h2>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field"><label>Subject</label><input type="text" name="subject" maxlength="150" required></div>
            <div class="field"><label>Related project (optional)</label>
                <select name="project_id"><?= options($myProjects, 'project_id', 'title', null, '— None —') ?></select></div>
            <div class="field"><label>Description</label><textarea name="description" required></textarea></div>
            <button class="btn">Submit complaint</button>
        </form>
    </div>
    <div class="card">
        <h2>My complaints</h2>
        <?php foreach ($complaints as $c): ?>
            <div class="review">
                <b><?= e($c['subject']) ?></b> <?= badge($c['status']) ?>
                <div class="muted"><?= fdate($c['created_at']) ?><?= $c['title'] ? ' · ' . e($c['title']) : '' ?></div>
                <p><?= e($c['description']) ?></p>
                <?php if ($c['resolution']): ?>
                    <div class="alert alert-info"><b>Resolution<?= $c['handler'] ? ' by ' . e($c['handler']) : '' ?>:</b> <?= e($c['resolution']) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if (!$complaints): ?><p class="muted">You have not raised any complaints.</p><?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
