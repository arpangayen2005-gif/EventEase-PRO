
<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_login();

$currentUser = user();

$st = $pdo->prepare("
    SELECT
        b.*,
        e.title,
        e.event_date,
        e.event_time,
        e.venue,
        e.city
    FROM bookings b
    JOIN events e ON e.id = b.event_id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");
$st->execute([$currentUser['id']]);
$bookings = $st->fetchAll();

$pageTitle = 'My Dashboard';

require __DIR__ . '/../includes/header.php';
?>

<div class="container">

    <section class="hero">
        <h1>Welcome, <?= htmlspecialchars($currentUser['name']) ?>!</h1>
        <p>Manage your bookings, tickets and event experiences.</p>

        <a class="btn" href="<?= url('events/index.php') ?>">
            Discover Events
        </a>
    </section>

    <section class="section">
        <h2>My Bookings</h2>

        <?php if (!$bookings): ?>

            <div class="card">
                <h3>No bookings yet</h3>
                <p>Explore exciting events and book your first ticket!</p>

                <a class="btn" href="<?= url('events/index.php') ?>">
                    Explore Events
                </a>
            </div>

        <?php else: ?>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Date</th>
                            <th>Seats</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Booking</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($bookings as $b): ?>

                        <?php
                        $seats = json_decode($b['seats_json'], true);
                        if (!is_array($seats)) {
                            $seats = [];
                        }

                        $canCancel =
                            $b['payment_status'] === 'paid' &&
                            $b['booking_status'] === 'confirmed' &&
                            empty($b['checked_in_at']) &&
                            ($b['refund_status'] ?? 'not_requested') === 'not_requested';
                        ?>

                        <tr>
                            <td>
                                <strong>
                                    <?= htmlspecialchars($b['title']) ?>
                                </strong>
                                <br>
                                <small>
                                    <?= htmlspecialchars($b['venue']) ?>,
                                    <?= htmlspecialchars($b['city']) ?>
                                </small>
                                <br>
                                <small>
                                    Booking:
                                    <?= htmlspecialchars($b['booking_code']) ?>
                                </small>
                            </td>

                            <td>
                                <?= htmlspecialchars($b['event_date']) ?>
                                <br>
                                <?= htmlspecialchars($b['event_time']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(implode(', ', $seats)) ?>
                            </td>

                            <td>
                                ₹<?= number_format((float)$b['amount'], 2) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(ucfirst($b['payment_status'])) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(ucfirst($b['booking_status'])) ?>
                            </td>

                            <td>

                                <?php if (
                                    $b['payment_status'] === 'paid' &&
                                    $b['booking_status'] === 'confirmed'
                                ): ?>

                                    <a class="btn"
                                       href="<?= url('bookings/ticket.php?id=' . (int)$b['id']) ?>">
                                        View Ticket
                                    </a>

                                <?php endif; ?>

                                <?php if ($canCancel): ?>

                                    <a class="btn btn-outline"
                                       href="<?= url('bookings/cancel.php?id=' . (int)$b['id']) ?>">
                                        Cancel Booking
                                    </a>

                                <?php elseif (
                                    ($b['refund_status'] ?? 'not_requested') === 'requested'
                                ): ?>

                                    <span>Cancellation Requested</span>

                                <?php elseif (
                                    ($b['refund_status'] ?? 'not_requested') === 'approved'
                                ): ?>

                                    <span>Cancellation Approved</span>

                                <?php elseif (
                                    ($b['refund_status'] ?? 'not_requested') === 'processed'
                                ): ?>

                                    <span>Refund Processed</span>

                                <?php elseif (
                                    ($b['refund_status'] ?? 'not_requested') === 'rejected'
                                ): ?>

                                    <span>Cancellation Rejected</span>

                                <?php endif; ?>

                            </td>
                        </tr>

                    <?php endforeach; ?>

                    </tbody>
                </table>
            </div>

        <?php endif; ?>

    </section>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
