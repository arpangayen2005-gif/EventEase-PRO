
<?php
require_once __DIR__.'/../../app/bootstrap.php';
require_admin();

// Payment statistics
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_transactions,
        COALESCE(SUM(CASE WHEN payment_status='success' THEN amount ELSE 0 END),0) AS total_revenue,
        SUM(CASE WHEN payment_status='success' THEN 1 ELSE 0 END) AS successful,
        SUM(CASE WHEN payment_status='failed' THEN 1 ELSE 0 END) AS failed,
        SUM(CASE WHEN payment_status='pending' THEN 1 ELSE 0 END) AS pending
    FROM payment_transactions
")->fetch();

// Recent payment transactions
$payments = $pdo->query("
    SELECT
        pt.*,
        u.name AS customer_name,
        u.email AS customer_email,
        b.event_id,
        e.title AS event_title
    FROM payment_transactions pt
    LEFT JOIN users u ON u.id = pt.user_id
    LEFT JOIN bookings b ON b.id = pt.booking_id
    LEFT JOIN events e ON e.id = b.event_id
    ORDER BY pt.id DESC
    LIMIT 100
")->fetchAll();

$pageTitle = 'Payment Management';
require __DIR__.'/../includes/header.php';
?>

<div class="section-head">
    <div>
        <div class="eyebrow" style="color:#7655ff">Financial control centre</div>
        <h2>Payment Management</h2>
        <p class="muted">Monitor transactions and booking revenue.</p>
    </div>
</div>

<div class="stats">
    <div class="stat">
        <span class="muted">Total transactions</span>
        <strong><?= (int)$stats['total_transactions'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Total revenue</span>
        <strong><?= money((float)$stats['total_revenue']) ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Successful payments</span>
        <strong><?= (int)$stats['successful'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Failed payments</span>
        <strong><?= (int)$stats['failed'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Pending payments</span>
        <strong><?= (int)$stats['pending'] ?></strong>
    </div>
</div>

<section class="panel" style="margin-top:25px">
    <div class="section-head">
        <div>
            <h2>Transaction History</h2>
            <p class="muted">Latest 100 payment records</p>
        </div>
    </div>

    <?php if (!$payments): ?>
        <p class="muted">No payment transactions found yet.</p>
    <?php else: ?>

    <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;min-width:850px">
            <thead>
                <tr style="text-align:left;border-bottom:1px solid #ddd">
                    <th style="padding:12px">Payment ID</th>
                    <th style="padding:12px">Customer</th>
                    <th style="padding:12px">Event</th>
                    <th style="padding:12px">Amount</th>
                    <th style="padding:12px">Status</th>
                    <th style="padding:12px">Date</th>
                </tr>
            </thead>

            <tbody>
            <?php foreach ($payments as $p): ?>
                <tr style="border-bottom:1px solid #eee">
                    <td style="padding:12px">
                        <strong><?= e($p['razorpay_payment_id']) ?></strong>
                        <br>
                        <small class="muted">
                            Booking #<?= (int)$p['booking_id'] ?>
                        </small>
                    </td>

                    <td style="padding:12px">
                        <?= e($p['customer_name'] ?? 'Unknown') ?>
                        <br>
                        <small class="muted">
                            <?= e($p['customer_email'] ?? '') ?>
                        </small>
                    </td>

                    <td style="padding:12px">
                        <?= e($p['event_title'] ?? 'Event unavailable') ?>
                    </td>

                    <td style="padding:12px">
                        <strong><?= money((float)$p['amount']) ?></strong>
                    </td>

                    <td style="padding:12px">
                        <?php if ($p['payment_status'] === 'success'): ?>
                            <span style="color:#16834a;font-weight:bold">● Success</span>
                        <?php elseif ($p['payment_status'] === 'failed'): ?>
                            <span style="color:#d33;font-weight:bold">● Failed</span>
                        <?php else: ?>
                            <span style="color:#b7791f;font-weight:bold">● Pending</span>
                        <?php endif; ?>
                    </td>

                    <td style="padding:12px">
                        <?= e($p['created_at']) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php endif; ?>
</section>

<?php require __DIR__.'/../includes/footer.php'; ?>
