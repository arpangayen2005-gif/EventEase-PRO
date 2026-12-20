
<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_login();

$currentUser = user();
$pageTitle = 'Cancel Booking';

if (empty($_SESSION['cancel_csrf'])) {
    $_SESSION['cancel_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = 'error';

$bookingId = (int)($_GET['id'] ?? $_POST['booking_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $reason = trim($_POST['reason'] ?? '');

    if (!hash_equals($_SESSION['cancel_csrf'], $token)) {
        $message = 'Invalid security token. Refresh and try again.';
    } elseif ($reason === '') {
        $message = 'Please enter a cancellation reason.';
    } else {
        try {
            $st = $pdo->prepare(
                "SELECT * FROM bookings
                 WHERE id = ? AND user_id = ?
                 FOR UPDATE"
            );

            $pdo->beginTransaction();
            $st->execute([$bookingId, $currentUser['id']]);
            $booking = $st->fetch();

            if (!$booking) {
                throw new RuntimeException('Booking not found.');
            }

            if (
                $booking['payment_status'] !== 'paid' ||
                $booking['booking_status'] !== 'confirmed'
            ) {
                throw new RuntimeException(
                    'Only paid and confirmed bookings can be cancelled.'
                );
            }

            if (!empty($booking['checked_in_at'])) {
                throw new RuntimeException(
                    'This ticket has already been used and cannot be cancelled.'
                );
            }

            if ($booking['refund_status'] !== 'not_requested') {
                throw new RuntimeException(
                    'A cancellation or refund request already exists.'
                );
            }

            $update = $pdo->prepare(
                "UPDATE bookings
                 SET cancellation_reason = ?,
                     refund_status = 'requested',
                     cancellation_requested_at = NOW()
                 WHERE id = ?"
            );

            $update->execute([$reason, $bookingId]);

            $pdo->commit();

            $message = 'Cancellation request submitted successfully! Please wait for admin approval.';
            $messageType = 'success';

        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'Unable to submit your request. Please try again.';
        }
    }
}

// Load booking details
$st = $pdo->prepare(
    "SELECT b.*, e.title, e.event_date, e.venue, e.city
     FROM bookings b
     JOIN events e ON e.id = b.event_id
     WHERE b.id = ? AND b.user_id = ?"
);

$st->execute([$bookingId, $currentUser['id']]);
$booking = $st->fetch();

require __DIR__ . '/../includes/header.php';
?>

<div class="section-head">
    <div>
        <div class="eyebrow" style="color:#7655ff">
            BOOKING MANAGEMENT
        </div>
        <h2>Cancellation Request</h2>
        <p class="muted">Manage your event booking cancellation.</p>
    </div>

    <a class="btn" href="<?= url('dashboard/index.php') ?>">
        My Bookings
    </a>
</div>

<div class="panel" style="max-width:700px;margin:auto">

    <?php if ($message): ?>
        <div class="panel"
             style="margin-bottom:20px;border:1px solid <?= $messageType === 'success' ? '#16a34a' : '#dc2626' ?>">

            <strong style="color:<?= $messageType === 'success' ? '#16a34a' : '#dc2626' ?>">
                <?= e($message) ?>
            </strong>
        </div>
    <?php endif; ?>

    <?php if (!$booking): ?>

        <h2>Booking Not Found</h2>
        <p class="muted">
            We couldn't find this booking in your account.
        </p>

    <?php else: ?>

        <h2><?= e($booking['title']) ?></h2>

        <p class="muted">
            Booking Code: <?= e($booking['booking_code']) ?>
        </p>

        <div style="margin:20px 0">
            <p><strong>Date:</strong> <?= e($booking['event_date']) ?></p>
            <p><strong>Venue:</strong> <?= e($booking['venue']) ?>, <?= e($booking['city']) ?></p>
            <p><strong>Seats:</strong> <?= e(implode(', ', json_decode($booking['seats_json'], true) ?: [])) ?></p>
            <p><strong>Amount:</strong> <?= money((float)$booking['amount']) ?></p>
            <p><strong>Payment:</strong> <?= e($booking['payment_status']) ?></p>
            <p><strong>Booking:</strong> <?= e($booking['booking_status']) ?></p>
            <p><strong>Refund:</strong> <?= e($booking['refund_status']) ?></p>
        </div>

        <?php if ($booking['refund_status'] !== 'not_requested'): ?>

            <div class="panel">
                <h3>Cancellation Request Status</h3>
                <p>
                    <strong><?= e(ucwords(str_replace('_', ' ', $booking['refund_status']))) ?></strong>
                </p>

                <?php if ($booking['cancellation_reason']): ?>
                    <p>
                        <strong>Your reason:</strong>
                        <?= e($booking['cancellation_reason']) ?>
                    </p>
                <?php endif; ?>
            </div>

        <?php elseif (
            $booking['payment_status'] === 'paid' &&
            $booking['booking_status'] === 'confirmed' &&
            empty($booking['checked_in_at'])
        ): ?>

            <h3>Request Cancellation</h3>

            <p class="muted">
                Your request will be reviewed by the administrator.
                Refund approval and processing are separate steps.
            </p>

            <form method="POST">
                <input type="hidden" name="booking_id"
                       value="<?= (int)$booking['id'] ?>">

                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION['cancel_csrf']) ?>">

                <label for="reason"><strong>Cancellation Reason</strong></label>

                <textarea
                    id="reason"
                    name="reason"
                    rows="5"
                    required
                    maxlength="1000"
                    placeholder="Please explain why you want to cancel this booking..."
                    style="width:100%;margin:12px 0;padding:12px"
                ></textarea>

                <button type="submit" class="btn">
                    Submit Cancellation Request
                </button>
            </form>

        <?php else: ?>

            <p class="muted">
                This booking is not eligible for cancellation.
            </p>

        <?php endif; ?>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
