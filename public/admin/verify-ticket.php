
<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_login();

// Only administrators can access this page.
$currentUser = user();

if (($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied. Admin permission required.');
}

$pageTitle = 'QR Ticket Verification';

if (empty($_SESSION['eventease_csrf'])) {
    $_SESSION['eventease_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

// Process scanned or manually entered ticket.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['eventease_csrf'], $token)) {
        $message = 'Invalid security token. Refresh the page and try again.';
        $messageType = 'error';
    } else {
        $bookingCode = trim($_POST['booking_code'] ?? '');

        // QR format: EVENTEASE-TICKET:BOOKING_CODE
        if (strpos($bookingCode, 'EVENTEASE-TICKET:') === 0) {
            $bookingCode = substr($bookingCode, strlen('EVENTEASE-TICKET:'));
        }

        if ($bookingCode === '') {
            $message = 'Please scan or enter a booking code.';
            $messageType = 'error';
        } else {
            try {
                $pdo->beginTransaction();

                $st = $pdo->prepare(
                    "SELECT b.*, e.title
                     FROM bookings b
                     JOIN events e ON e.id = b.event_id
                     WHERE b.booking_code = ?
                     FOR UPDATE"
                );
                $st->execute([$bookingCode]);
                $booking = $st->fetch();

                if (!$booking) {
                    $message = 'Invalid ticket. Booking not found.';
                    $messageType = 'error';
                } elseif (
                    $booking['payment_status'] !== 'paid' ||
                    $booking['booking_status'] !== 'confirmed'
                ) {
                    $message = 'This ticket is not valid. Payment or booking is not confirmed.';
                    $messageType = 'error';
                } elseif (!empty($booking['checked_in_at'])) {
                    $message = 'This ticket has already been used.';
                    $messageType = 'error';
                } else {
                    $update = $pdo->prepare(
                        "UPDATE bookings
                         SET checked_in_at = NOW()
                         WHERE id = ? AND checked_in_at IS NULL"
                    );
                    $update->execute([$booking['id']]);

                    if ($update->rowCount() === 1) {
                        $message = 'SUCCESS! Ticket verified. Customer checked in for ' . $booking['title'] . '.';
                        $messageType = 'success';
                    } else {
                        $message = 'This ticket has already been used.';
                        $messageType = 'error';
                    }
                }

                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = 'Something went wrong while verifying the ticket.';
                $messageType = 'error';
            }
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="section-head">
    <div>
        <div class="eyebrow" style="color:#7655ff">EVENT ENTRY MANAGEMENT</div>
        <h2>QR Ticket Verification</h2>
        <p class="muted">Scan a customer's digital ticket to verify event entry.</p>
    </div>
    <a class="btn" href="<?= url('admin/index.php') ?>">Back to Admin</a>
</div>

<div class="panel" style="max-width:750px;margin:auto">
    <h2>Scan Customer Ticket</h2>
    <p class="muted">Allow camera access and point it at the customer's QR code.</p>

    <?php if ($message): ?>
        <div class="panel" style="margin:18px 0;border:2px solid <?= $messageType === 'success' ? '#16a34a' : '#dc2626' ?>">
            <strong style="color:<?= $messageType === 'success' ? '#16a34a' : '#dc2626' ?>">
                <?= e($message) ?>
            </strong>
        </div>
    <?php endif; ?>

    <div id="reader" style="width:100%;max-width:500px;margin:20px auto"></div>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= e($_SESSION['eventease_csrf']) ?>">

        <label for="booking_code"><strong>Booking Code / QR Result</strong></label>

        <input
            type="text"
            id="booking_code"
            name="booking_code"
            placeholder="Scan QR or enter booking code"
            required
            style="width:100%;margin:12px 0;padding:14px"
        >

        <button type="submit" class="btn" style="width:100%">
            Verify Ticket & Check In
        </button>
    </form>

    <p class="muted" style="margin-top:18px;text-align:center">
        Each confirmed ticket can be checked in only once.
    </p>
</div>

<script src="https://unpkg.com/html5-qrcode"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('booking_code');

    if (typeof Html5Qrcode === 'undefined') {
        return;
    }

    const scanner = new Html5Qrcode("reader");

    Html5Qrcode.getCameras().then(cameras => {
        if (cameras && cameras.length) {
            scanner.start(
                cameras[0].id,
                { fps: 10, qrbox: { width: 250, height: 250 } },
                decodedText => {
                    input.value = decodedText;
                    scanner.stop();
                },
                () => {}
            ).catch(error => {
                console.log('Camera could not start:', error);
            });
        }
    }).catch(error => {
        console.log('No camera available:', error);
    });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
