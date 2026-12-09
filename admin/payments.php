<?php
require __DIR__ . '/../includes/functions.php';
require_role('admin');

$allowed = [
    'pending'   => ['completed', 'failed'],
    'completed' => ['refunded'],
    'failed'    => [],
    'refunded'  => [],
];

if (is_post()) {
    $id = (int) input('payment_id');
    $new = input('status');
    $pay = get_one('SELECT * FROM payments WHERE payment_id = ?', [$id]);
    if (!$pay || !in_array($new, $allowed[$pay['status']] ?? [], true)) {
        flash('error', 'That status change is not allowed.');
    } else {
        try {
            // trg_payments_after_update recalculates the assignment balance
            run_query('UPDATE payments SET status = ?, paid_at = IF(? = \'completed\', NOW(), paid_at) WHERE payment_id = ?', [$new, $new, $id]);
            flash('success', 'Payment marked as ' . $new . '.');
        } catch (PDOException $e) {
            flash('error', db_error($e));
        }
    }
    back();
}

$status = $_GET['status'] ?? '';
$tab = $_GET['tab'] ?? 'payments';
$params = [];
$where = '';
if ($status !== '') {
    $where = 'WHERE pay.status = ?';
    $params[] = $status;
}
$payments = get_all("SELECT pay.*, v.title, v.client_name, v.freelancer_name, v.platform_fee, v.agreed_amount
                    FROM payments pay
                    JOIN vw_project_payment_summary v ON v.assignment_id = pay.assignment_id
                    $where ORDER BY pay.created_at DESC", $params);
$summary = get_all('SELECT * FROM vw_project_payment_summary ORDER BY outstanding_amount DESC');

$pageTitle = 'Payments';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Payment management</h1><p class="muted">Payment triggers keep each assignment's paid / outstanding amounts up to date.</p></div></div>
<div class="tabs">
    <a href="?tab=payments" class="<?= $tab === 'payments' ? 'active' : '' ?>">Transactions</a>
    <a href="?tab=summary" class="<?= $tab === 'summary' ? 'active' : '' ?>">Balances per project</a>
</div>

<?php if ($tab === 'payments'): ?>
<form class="filters" method="get"><input type="hidden" name="tab" value="payments">
    <select name="status"><?= enum_options(['pending', 'completed', 'failed', 'refunded'], $status, 'All statuses') ?></select>
    <button class="btn">Filter</button>
</form>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>Ref</th><th>Project</th><th>Client → Freelancer</th><th class="num">Amount</th><th class="num">Fee share</th><th>Method</th><th>Created</th><th>Paid</th><th>Status</th><th>Change</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $p): ?>
            <tr>
                <td><code><?= e($p['transaction_ref']) ?></code></td>
                <td><?= e($p['title']) ?><br><small><?= e($p['notes']) ?></small></td>
                <td><?= e($p['client_name']) ?> → <?= e($p['freelancer_name']) ?></td>
                <td class="num"><?= money($p['amount']) ?></td>
                <td class="num"><?= money($p['amount'] * $p['platform_fee'] / $p['agreed_amount']) ?></td>
                <td><?= e(label($p['payment_method'])) ?></td>
                <td><?= fdate($p['created_at']) ?></td>
                <td><?= fdate($p['paid_at']) ?></td>
                <td><?= badge($p['status']) ?></td>
                <td class="actions">
                    <?php foreach ($allowed[$p['status']] as $to): ?>
                        <?= action_button(label($to), ['payment_id' => $p['payment_id'], 'status' => $to], 'btn-sm ' . ($to === 'completed' ? 'btn-green' : 'btn-red'), 'Mark this payment as ' . $to . '?') ?>
                    <?php endforeach; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$payments): ?><tr><td colspan="10" class="muted">No payments.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php else: ?>
<div class="card">
    <p class="muted">From view <code>vw_project_payment_summary</code>.</p>
    <div class="table-wrap"><table>
        <thead><tr><th>Project</th><th>Client</th><th>Freelancer</th><th class="num">Agreed</th><th class="num">Fee</th><th class="num">Paid</th><th class="num">Outstanding</th><th>Payment</th><th>Work</th></tr></thead>
        <tbody>
        <?php foreach ($summary as $s): ?>
            <tr>
                <td><?= e($s['title']) ?></td><td><?= e($s['client_name']) ?></td><td><?= e($s['freelancer_name']) ?></td>
                <td class="num"><?= money($s['agreed_amount']) ?></td><td class="num"><?= money($s['platform_fee']) ?></td>
                <td class="num"><?= money($s['amount_paid']) ?></td><td class="num"><b><?= money($s['outstanding_amount']) ?></b></td>
                <td><?= badge($s['payment_status']) ?></td><td><?= badge($s['assignment_status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
