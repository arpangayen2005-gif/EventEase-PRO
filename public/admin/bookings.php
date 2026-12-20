
<?php
require_once __DIR__.'/../../app/bootstrap.php';
require_admin();

// Booking statistics
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_bookings,
        SUM(CASE WHEN booking_status='confirmed' THEN 1 ELSE 0 END) AS confirmed,
        SUM(CASE WHEN booking_status='pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN booking_status='cancelled' THEN 1 ELSE 0 END) AS cancelled,
        SUM(CASE WHEN payment_status='paid' THEN 1 ELSE 0 END) AS paid,
        COALESCE(
            SUM(CASE WHEN payment_status='paid' THEN amount ELSE 0 END),
            0
        ) AS revenue
    FROM bookings
")->fetch();

// Fetch all bookings
$bookings = $pdo->query("
    SELECT
        b.*,
        u.name AS customer_name,
        u.email AS customer_email,
        e.title AS event_title,
        e.event_date,
        e.city
    FROM bookings b
    LEFT JOIN users u ON u.id = b.user_id
    LEFT JOIN events e ON e.id = b.event_id
    ORDER BY b.id DESC
")->fetchAll();

$pageTitle = 'Booking Management';
require __DIR__.'/../includes/header.php';
?>

<div class="section-head">
    <div>
        <div class="eyebrow" style="color:#7655ff">
            Administration centre
        </div>
        <h2>Booking Management</h2>
        <p class="muted">Monitor and manage customer bookings.</p>
    </div>
</div>

<div class="stats">

    <div class="stat">
        <span class="muted">Total bookings</span>
        <strong><?= (int)$stats['total_bookings'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Confirmed</span>
        <strong><?= (int)$stats['confirmed'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Pending</span>
        <strong><?= (int)$stats['pending'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Cancelled</span>
        <strong><?= (int)$stats['cancelled'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Paid bookings</span>
        <strong><?= (int)$stats['paid'] ?></strong>
    </div>

    <div class="stat">
        <span class="muted">Total revenue</span>
        <strong><?= money((float)$stats['revenue']) ?></strong>
    </div>

</div>

<section class="panel" style="margin-top:25px">

    <div class="section-head">
        <div>
            <h2>All Customer Bookings</h2>
            <p class="muted">Complete booking transaction history</p>
        </div>
    </div>

    <?php if (!$bookings): ?>

        <p class="muted">No bookings available.</p>

    <?php else: ?>

    <div style="overflow-x:auto">

        <table style="width:100%;border-collapse:collapse;min-width:1000px">

            <thead>
                <tr style="text-align:left;border-bottom:1px solid #ddd">
                    <th style="padding:12px">Booking ID</th>
                    <th style="padding:12px">Customer</th>
                    <th style="padding:12px">Event</th>
                    <th style="padding:12px">Event Date</th>
                    <th style="padding:12px">Seats</th>
                    <th style="padding:12px">Amount</th>
                    <th style="padding:12px">Booking Status</th>
                    <th style="padding:12px">Payment Status</th>
                </tr>
            </thead>

            <tbody>

            <?php foreach ($bookings as $b): ?>

                <?php
                $seatData = json_decode($b['seats_json'], true);

                if (is_array($seatData)) {
                    $seats = implode(', ', $seatData);
                } else {
                    $seats = $b['seats_json'];
                }
                ?>

                <tr style="border-bottom:1px solid #eee">

                    <td style="padding:12px">
                        <strong><?= e($b['booking_code']) ?></strong>
                    </td>

                    <td style="padding:12px">
                        <?= e($b['customer_name'] ?? 'Unknown') ?>
                        <br>
                        <small class="muted">
                            <?= e($b['customer_email'] ?? '') ?>
                        </small>
                    </td>

                    <td style="padding:12px">
                        <?= e($b['event_title'] ?? 'Event unavailable') ?>
                        <br>
                        <small class="muted">
                            <?= e($b['city'] ?? '') ?>
                        </small>
                    </td>

                    <td style="padding:12px">
                        <?= e($b['event_date'] ?? 'N/A') ?>
                    </td>

                    <td style="padding:12px">
                        <?= e($seats) ?>
                    </td>

                    <td style="padding:12px">
                        <strong><?= money((float)$b['amount']) ?></strong>
                    </td>

                    <td style="padding:12px">

                        <?php if ($b['booking_status'] === 'confirmed'): ?>

                            <span style="color:#16834a;font-weight:bold">
                                ● Confirmed
                            </span>

                        <?php elseif ($b['booking_status'] === 'pending'): ?>

                            <span style="color:#b7791f;font-weight:bold">
                                ● Pending
                            </span>

                        <?php else: ?>

                            <span style="color:#d33;font-weight:bold">
                                ● Cancelled
                            </span>

                        <?php endif; ?>

                    </td>

                    <td style="padding:12px">

                        <?php if ($b['payment_status'] === 'paid'): ?>

                            <span style="color:#16834a;font-weight:bold">
                                ● Paid
                            </span>

                        <?php elseif ($b['payment_status'] === 'failed'): ?>

                            <span style="color:#d33;font-weight:bold">
                                ● Failed
                            </span>

                        <?php elseif ($b['payment_status'] === 'refunded'): ?>

                            <span style="color:#7655ff;font-weight:bold">
                                ● Refunded
                            </span>

                        <?php else: ?>

                            <span style="color:#b7791f;font-weight:bold">
                                ● Pending
                            </span>

                        <?php endif; ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <?php endif; ?>

</section>

<?php require __DIR__.'/../includes/footer.php'; ?>
