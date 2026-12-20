
<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_login();

$currentUser = user();

if (($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Admin access required.');
}

if (!defined('RAZORPAY_KEY_ID') || !defined('RAZORPAY_KEY_SECRET')) {
    exit('Razorpay credentials are missing from config/config.php');
}

if (empty($_SESSION['refund_csrf'])) {
    $_SESSION['refund_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

function razorpayRefundRequest($method, $endpoint, $payload = null, $idempotencyKey = null)
{
    $url = 'https://api.razorpay.com/v1/' . ltrim($endpoint, '/');

    $ch = curl_init($url);

    $headers = ['Content-Type: application/json'];

    if ($idempotencyKey) {
        $headers[] = 'X-Refund-Idempotency: ' . $idempotencyKey;
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERPWD => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30
    ]);

    if ($payload !== null) {
        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            json_encode($payload)
        );
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false) {
        throw new Exception('Razorpay connection error: ' . $curlError);
    }

    $data = json_decode($response, true);

    if (!is_array($data)) {
        throw new Exception('Invalid response received from Razorpay.');
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        $description = $data['error']['description']
            ?? 'Razorpay request failed.';

        throw new Exception($description);
    }

    return $data;
}

function updateRefundStatus($pdo, $bookingId, $refund)
{
    $status = strtolower($refund['status'] ?? '');

    if (!in_array($status, ['pending', 'processed', 'failed'])) {
        throw new Exception('Unknown Razorpay refund status.');
    }

    $refundId = $refund['id'] ?? null;

    if (!$refundId) {
        throw new Exception('Razorpay refund ID is missing.');
    }

    $pdo->beginTransaction();

    try {
        $st = $pdo->prepare("
            SELECT *
            FROM bookings
            WHERE id = ?
            FOR UPDATE
        ");

        $st->execute([$bookingId]);
        $booking = $st->fetch();

        if (!$booking) {
            throw new Exception('Booking not found.');
        }

        if (
            !empty($booking['razorpay_refund_id']) &&
            $booking['razorpay_refund_id'] !== $refundId
        ) {
            throw new Exception('Refund ID does not match this booking.');
        }

        if (
            $status === 'processed' &&
            (int)$refund['amount'] !== (int)round((float)$booking['amount'] * 100)
        ) {
            throw new Exception('Refund amount does not match the booking amount.');
        }

        if ($status === 'processed') {
            $st = $pdo->prepare("
                UPDATE bookings
                SET
                    payment_status = 'refunded',
                    refund_status = 'processed',
                    razorpay_refund_id = ?,
                    razorpay_refund_status = 'processed',
                    refunded_at = NOW()
                WHERE id = ?
            ");

            $st->execute([$refundId, $bookingId]);

        } else {

            $st = $pdo->prepare("
                UPDATE bookings
                SET
                    razorpay_refund_id = ?,
                    razorpay_refund_status = ?,
                    refund_status = 'approved'
                WHERE id = ?
            ");

            $st->execute([$refundId, $status, $bookingId]);
        }

        $pdo->commit();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

/* PROCESS ADMIN ACTIONS */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        $token = $_POST['csrf_token'] ?? '';

        if (!hash_equals($_SESSION['refund_csrf'], $token)) {
            throw new Exception('Invalid security token. Refresh the page.');
        }

        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if ($bookingId <= 0) {
            throw new Exception('Invalid booking ID.');
        }

        /* APPROVE OR REJECT */

        if (in_array($action, ['approve', 'reject'], true)) {

            $pdo->beginTransaction();

            $st = $pdo->prepare("
                SELECT *
                FROM bookings
                WHERE id = ?
                FOR UPDATE
            ");

            $st->execute([$bookingId]);
            $booking = $st->fetch();

            if (
                !$booking ||
                $booking['refund_status'] !== 'requested'
            ) {
                throw new Exception('Cancellation request not found.');
            }

            if (
                $booking['payment_status'] !== 'paid' ||
                $booking['booking_status'] !== 'confirmed' ||
                !empty($booking['checked_in_at'])
            ) {
                throw new Exception('This booking cannot be cancelled.');
            }

            if ($action === 'approve') {

                $st = $pdo->prepare("
                    DELETE FROM booking_seats
                    WHERE booking_id = ?
                ");

                $st->execute([$bookingId]);

                $st = $pdo->prepare("
                    UPDATE bookings
                    SET
                        booking_status = 'cancelled',
                        refund_status = 'approved',
                        cancelled_at = NOW()
                    WHERE id = ?
                ");

                $st->execute([$bookingId]);

                $message = 'Cancellation approved. You can now initiate the Razorpay refund.';

            } else {

                $st = $pdo->prepare("
                    UPDATE bookings
                    SET refund_status = 'rejected'
                    WHERE id = ?
                ");

                $st->execute([$bookingId]);

                $message = 'Cancellation request rejected.';
            }

            $pdo->commit();
        }

        /* INITIATE ACTUAL RAZORPAY REFUND */

        elseif ($action === 'refund') {

            $pdo->beginTransaction();

            $st = $pdo->prepare("
                SELECT *
                FROM bookings
                WHERE id = ?
                FOR UPDATE
            ");

            $st->execute([$bookingId]);
            $booking = $st->fetch();

            if (!$booking) {
                throw new Exception('Booking not found.');
            }

            if (
                $booking['refund_status'] !== 'approved' ||
                $booking['booking_status'] !== 'cancelled' ||
                $booking['payment_status'] !== 'paid'
            ) {
                throw new Exception('This booking is not eligible for a refund.');
            }

            if (!empty($booking['razorpay_refund_id'])) {
                throw new Exception('A Razorpay refund has already been initiated. Use Check Refund Status.');
            }

            $st = $pdo->prepare("
                SELECT *
                FROM payment_transactions
                WHERE booking_id = ?
                  AND payment_status = 'success'
                ORDER BY id DESC
                LIMIT 1
            ");

            $st->execute([$bookingId]);
            $payment = $st->fetch();

            if (!$payment || empty($payment['razorpay_payment_id'])) {
                throw new Exception('Successful Razorpay payment record not found.');
            }

            $amountPaise = (int)round((float)$booking['amount'] * 100);

            if ($amountPaise < 100) {
                throw new Exception('Refund amount must be at least ₹1.');
            }

            if (
                abs((float)$payment['amount'] - (float)$booking['amount']) > 0.001
            ) {
                throw new Exception('Payment amount does not match booking amount.');
            }

            $idempotencyKey = $booking['refund_idempotency_key'];

            if (empty($idempotencyKey)) {
                $idempotencyKey = bin2hex(random_bytes(16));

                $st = $pdo->prepare("
                    UPDATE bookings
                    SET refund_idempotency_key = ?
                    WHERE id = ?
                ");

                $st->execute([$idempotencyKey, $bookingId]);
            }

            $paymentId = $payment['razorpay_payment_id'];
            $bookingCode = $booking['booking_code'];

            $pdo->commit();

            $refund = razorpayRefundRequest(
                'POST',
                'payments/' . rawurlencode($paymentId) . '/refund',
                [
                    'amount' => $amountPaise,
                    'speed' => 'normal',
                    'receipt' => $bookingCode,
                    'notes' => [
                        'booking_code' => $bookingCode,
                        'reason' => 'EventEase booking cancellation'
                    ]
                ],
                $idempotencyKey
            );

            updateRefundStatus($pdo, $bookingId, $refund);

            $message = 'Razorpay refund initiated successfully. Refund status: '
                . htmlspecialchars($refund['status'] ?? 'unknown');
        }

        /* CHECK REFUND STATUS */

        elseif ($action === 'check_refund') {

            $st = $pdo->prepare("
                SELECT *
                FROM bookings
                WHERE id = ?
            ");

            $st->execute([$bookingId]);
            $booking = $st->fetch();

            if (!$booking || empty($booking['razorpay_refund_id'])) {
                throw new Exception('Razorpay refund ID not found.');
            }

            $refund = razorpayRefundRequest(
                'GET',
                'refunds/' . rawurlencode($booking['razorpay_refund_id'])
            );

            updateRefundStatus($pdo, $bookingId, $refund);

            $message = 'Razorpay refund status updated: '
                . htmlspecialchars($refund['status'] ?? 'unknown');
        }

        else {
            throw new Exception('Invalid action.');
        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}

/* LOAD CANCELLATION REQUESTS */

$requests = $pdo->query("
    SELECT
        b.*,
        u.name AS customer_name,
        u.email AS customer_email,
        e.title AS event_title,
        e.event_date,
        e.venue,
        e.city
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN events e ON e.id = b.event_id
    WHERE b.refund_status IN (
        'requested',
        'approved',
        'rejected',
        'processed'
    )
    ORDER BY b.cancellation_requested_at DESC, b.id DESC
")->fetchAll();

$pendingCount = 0;
$approvedCount = 0;
$processedCount = 0;

foreach ($requests as $request) {
    if ($request['refund_status'] === 'requested') {
        $pendingCount++;
    }

    if ($request['refund_status'] === 'approved') {
        $approvedCount++;
    }

    if ($request['refund_status'] === 'processed') {
        $processedCount++;
    }
}

$pageTitle = 'Cancellation Management';

require __DIR__ . '/../includes/header.php';
?>

<div class="container">

    <section class="hero">
        <h1>Cancellation & Refund Management</h1>
        <p>Manage cancellation requests and process Razorpay refunds.</p>
    </section>

    <?php if ($message): ?>
        <div class="card">
            <strong><?= htmlspecialchars($message) ?></strong>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="card">
            <strong>Error:</strong>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <section class="section">

        <div class="grid">

            <div class="card">
                <h3>Pending Requests</h3>
                <h2><?= $pendingCount ?></h2>
            </div>

            <div class="card">
                <h3>Approved / Awaiting Refund</h3>
                <h2><?= $approvedCount ?></h2>
            </div>

            <div class="card">
                <h3>Refunds Completed</h3>
                <h2><?= $processedCount ?></h2>
            </div>

        </div>

    </section>

    <section class="section">

        <h2>Cancellation Requests</h2>

        <?php if (!$requests): ?>

            <div class="card">
                No cancellation requests found.
            </div>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table">

                    <thead>
                        <tr>
                            <th>Booking</th>
                            <th>Customer</th>
                            <th>Event</th>
                            <th>Amount</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Razorpay</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($requests as $r): ?>

                        <tr>

                            <td>
                                <strong>
                                    <?= htmlspecialchars($r['booking_code']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= htmlspecialchars($r['customer_name']) ?>
                                <br>
                                <small>
                                    <?= htmlspecialchars($r['customer_email']) ?>
                                </small>
                            </td>

                            <td>
                                <?= htmlspecialchars($r['event_title']) ?>
                                <br>
                                <small>
                                    <?= htmlspecialchars($r['event_date']) ?>
                                </small>
                            </td>

                            <td>
                                ₹<?= number_format((float)$r['amount'], 2) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($r['cancellation_reason'] ?? 'Not provided') ?>
                            </td>

                            <td>
                                <strong>
                                    <?= htmlspecialchars(ucfirst($r['refund_status'])) ?>
                                </strong>
                            </td>

                            <td>
                                <?php if (!empty($r['razorpay_refund_id'])): ?>

                                    <?= htmlspecialchars($r['razorpay_refund_id']) ?>

                                    <br>

                                    <?= htmlspecialchars($r['razorpay_refund_status'] ?? 'unknown') ?>

                                <?php else: ?>

                                    Not initiated

                                <?php endif; ?>
                            </td>

                            <td>

                                <?php if ($r['refund_status'] === 'requested'): ?>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION['refund_csrf']) ?>">
                                        <input type="hidden" name="booking_id"
                                               value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="action" value="approve">

                                        <button type="submit" class="btn"
                                                onclick="return confirm('Approve cancellation and release seats?')">
                                            Approve
                                        </button>
                                    </form>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION['refund_csrf']) ?>">
                                        <input type="hidden" name="booking_id"
                                               value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="action" value="reject">

                                        <button type="submit" class="btn btn-outline"
                                                onclick="return confirm('Reject this cancellation?')">
                                            Reject
                                        </button>
                                    </form>

                                <?php elseif (
                                    $r['refund_status'] === 'approved' &&
                                    empty($r['razorpay_refund_id'])
                                ): ?>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION['refund_csrf']) ?>">
                                        <input type="hidden" name="booking_id"
                                               value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="action" value="refund">

                                        <button type="submit" class="btn"
                                                onclick="return confirm('Initiate the full Razorpay refund for this booking?')">
                                            Issue Refund
                                        </button>
                                    </form>

                                <?php elseif (
                                    !empty($r['razorpay_refund_id']) &&
                                    $r['refund_status'] !== 'processed'
                                ): ?>

                                    <form method="POST">
                                        <input type="hidden" name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION['refund_csrf']) ?>">
                                        <input type="hidden" name="booking_id"
                                               value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="action" value="check_refund">

                                        <button type="submit" class="btn">
                                            Check Refund Status
                                        </button>
                                    </form>

                                <?php elseif ($r['refund_status'] === 'processed'): ?>

                                    <strong>Refund Completed</strong>

                                <?php elseif ($r['refund_status'] === 'rejected'): ?>

                                    <strong>Request Rejected</strong>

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
