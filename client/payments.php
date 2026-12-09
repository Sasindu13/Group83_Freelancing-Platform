<?php
require __DIR__ . '/../includes/functions.php';
require_role('client');
$cid = profile_id();

$summary = get_all('SELECT * FROM vw_project_payment_summary WHERE client_id = ? ORDER BY outstanding_amount DESC, project_id DESC', [$cid]);
$history = get_all('SELECT pay.*, v.title, v.freelancer_name, v.project_id
                   FROM payments pay JOIN vw_project_payment_summary v ON v.assignment_id = pay.assignment_id
                  WHERE v.client_id = ? ORDER BY pay.created_at DESC', [$cid]);
// add up the totals for the cards at the top
$totals = ['agreed' => 0, 'paid' => 0, 'outstanding' => 0];
foreach ($summary as $s) {
    $totals['agreed'] += $s['agreed_amount'];
    $totals['paid'] += $s['amount_paid'];
    if ($s['assignment_status'] != 'cancelled') {   // cancelled work is not owed anymore
        $totals['outstanding'] += $s['outstanding_amount'];
    }
}

$pageTitle = 'Payments';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Payments</h1><p class="muted">Balances come from view <code>vw_project_payment_summary</code>.</p></div></div>
<div class="stats">
    <div class="stat accent"><div class="n"><?= money($totals['agreed']) ?></div><div class="l">Total contracted</div></div>
    <div class="stat"><div class="n"><?= money($totals['paid']) ?></div><div class="l">Paid</div></div>
    <div class="stat"><div class="n"><?= money($totals['outstanding']) ?></div><div class="l">Outstanding</div></div>
</div>
<div class="card">
    <h2>Balances per project</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Project</th><th>Freelancer</th><th class="num">Agreed</th><th class="num">Paid</th><th class="num">Outstanding</th><th>Payment</th><th>Work</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($summary as $s): ?>
            <tr><td><?= e($s['title']) ?></td><td><?= e($s['freelancer_name']) ?></td>
                <td class="num"><?= money($s['agreed_amount']) ?></td><td class="num"><?= money($s['amount_paid']) ?></td>
                <td class="num"><b><?= money($s['outstanding_amount']) ?></b></td><td><?= badge($s['payment_status']) ?></td><td><?= badge($s['assignment_status']) ?></td>
                <td><?php if ($s['outstanding_amount'] > 0 && $s['assignment_status'] !== 'cancelled'): ?><a class="btn btn-sm btn-green" href="project_view.php?id=<?= (int) $s['project_id'] ?>">Pay</a><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$summary): ?><tr><td colspan="8" class="muted">No hired work yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="card">
    <h2>Payment history</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Ref</th><th>Project</th><th>Freelancer</th><th class="num">Amount</th><th>Method</th><th>Date</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $p): ?>
            <tr><td><code><?= e($p['transaction_ref']) ?></code></td><td><a href="project_view.php?id=<?= (int) $p['project_id'] ?>"><?= e($p['title']) ?></a><br><small><?= e($p['notes']) ?></small></td>
                <td><?= e($p['freelancer_name']) ?></td><td class="num"><?= money($p['amount']) ?></td><td><?= e(label($p['payment_method'])) ?></td>
                <td><?= fdate($p['paid_at'] ?? $p['created_at']) ?></td><td><?= badge($p['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="7" class="muted">No payments yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
