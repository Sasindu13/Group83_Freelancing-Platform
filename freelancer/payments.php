<?php
require __DIR__ . '/../includes/functions.php';
require_role('freelancer');
$fid = profile_id();

$earnings = (float) get_value('SELECT fn_freelancer_earnings(?)', [$fid]);
$summary = get_all('SELECT * FROM vw_project_payment_summary WHERE freelancer_id = ? ORDER BY project_id DESC', [$fid]);
$history = get_all('SELECT pay.*, v.title, v.client_name, v.platform_fee, v.agreed_amount
                   FROM payments pay JOIN vw_project_payment_summary v ON v.assignment_id = pay.assignment_id
                  WHERE v.freelancer_id = ? ORDER BY pay.created_at DESC', [$fid]);
$received = 0;
$pending = 0;
foreach ($summary as $s) {
    $received += $s['amount_paid'];
    if ($s['assignment_status'] != 'cancelled') {
        $pending += $s['outstanding_amount'];
    }
}

$pageTitle = 'Payments';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Payment information</h1><p class="muted">Net earnings from UDF <code>fn_freelancer_earnings</code>.</p></div></div>
<div class="stats">
    <div class="stat accent"><div class="n"><?= money($earnings) ?></div><div class="l">Net earnings (after fees)</div></div>
    <div class="stat"><div class="n"><?= money($received) ?></div><div class="l">Gross received</div></div>
    <div class="stat"><div class="n"><?= money($received - $earnings) ?></div><div class="l">Platform fees</div></div>
    <div class="stat"><div class="n"><?= money($pending) ?></div><div class="l">Still to be paid</div></div>
</div>
<div class="card">
    <h2>Per project</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Project</th><th>Client</th><th class="num">Agreed</th><th class="num">Fee</th><th class="num">Received</th><th class="num">Outstanding</th><th>Payment</th><th>Work</th></tr></thead>
        <tbody>
        <?php foreach ($summary as $s): ?>
            <tr><td><?= e($s['title']) ?></td><td><?= e($s['client_name']) ?></td><td class="num"><?= money($s['agreed_amount']) ?></td>
                <td class="num"><?= money($s['platform_fee']) ?></td><td class="num"><?= money($s['amount_paid']) ?></td>
                <td class="num"><?= money($s['outstanding_amount']) ?></td><td><?= badge($s['payment_status']) ?></td><td><?= badge($s['assignment_status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$summary): ?><tr><td colspan="8" class="muted">No accepted projects yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="card">
    <h2>Transactions</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Ref</th><th>Project</th><th>Client</th><th class="num">Amount</th><th class="num">Fee share</th><th class="num">Net</th><th>Method</th><th>Date</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $p): $fee = $p['amount'] * $p['platform_fee'] / $p['agreed_amount']; ?>
            <tr><td><code><?= e($p['transaction_ref']) ?></code></td><td><?= e($p['title']) ?><br><small><?= e($p['notes']) ?></small></td><td><?= e($p['client_name']) ?></td>
                <td class="num"><?= money($p['amount']) ?></td><td class="num"><?= money($fee) ?></td><td class="num"><?= money($p['amount'] - $fee) ?></td>
                <td><?= e(label($p['payment_method'])) ?></td><td><?= fdate($p['paid_at'] ?? $p['created_at']) ?></td><td><?= badge($p['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="9" class="muted">No payments yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
