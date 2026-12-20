
<?php
require_once __DIR__ . '/../../app/bootstrap.php';

require_login();

$id = (int)($_GET['id'] ?? $_POST['booking_id'] ?? 0);

if ($id <= 0) {
    exit('Invalid booking ID.');
}

$st = $pdo->prepare("
    SELECT b.*, e.title
    FROM bookings b
    JOIN events e ON e.id = b.event_id
    WHERE b.id = ? AND b.user_id = ?
");
$st->execute([$id, user()['id']]);
$b = $st->fetch();

if (!$b) {
    exit('Booking not found.');
}

if ($b['payment_status'] === 'paid') {
    flash('This booking has already been paid.');
    go('dashboard/index.php');
}

if ($b['payment_status'] !== 'pending') {
    exit('This booking is not available for payment.');
}

$error = '';
$checkoutOrder = null;

/* ==========================================
   STEP 1: CREATE RAZORPAY ORDER
========================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'create_order'
) {
    csrf_check();

    if (!function_exists('curl_init')) {
        $error = 'PHP cURL extension is not enabled.';
    } elseif (
        !defined('RAZORPAY_KEY_ID') ||
        !defined('RAZORPAY_KEY_SECRET') ||
        !RAZORPAY_KEY_ID ||
        !RAZORPAY_KEY_SECRET
    ) {
        $error = 'Razorpay credentials are missing.';
    } else {

        $amount = (int) round((float)$b['amount'] * 100);

        if ($amount <= 0) {
            $error = 'Invalid booking amount.';
        } else {

            $payload = [
                'amount' => $amount,
                'currency' => 'INR',
                'receipt' => 'eventease_' . $id,
                'notes' => [
                    'booking_id' => (string)$id
                ]
            ];

            $ch = curl_init(
                'https://api.razorpay.com/v1/orders'
            );

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_USERPWD =>
                    RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json'
                ],
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_TIMEOUT => 30
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo(
                $ch,
                CURLINFO_HTTP_CODE
            );
            $curlError = curl_error($ch);

            curl_close($ch);

            $result = json_decode(
                $response ?: '',
                true
            );

            if ($response === false) {
                $error = 'Connection error: ' . $curlError;

            } elseif (
                $httpCode !== 200 ||
                empty($result['id'])
            ) {
                $error =
                    $result['error']['description']
                    ?? 'Unable to create Razorpay order.';

            } else {

                $checkoutOrder = $result;

                $_SESSION['razorpay_orders'][$id] = [
                    'order_id' => $result['id'],
                    'amount' => $amount
                ];
            }
        }
    }
}

/* ==========================================
   STEP 2: VERIFY PAYMENT
========================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'verify_payment'
) {
    csrf_check();

    $paymentId = trim(
        $_POST['razorpay_payment_id'] ?? ''
    );

    $orderId = trim(
        $_POST['razorpay_order_id'] ?? ''
    );

    $signature = trim(
        $_POST['razorpay_signature'] ?? ''
    );

    $savedOrder =
        $_SESSION['razorpay_orders'][$id] ?? null;

    if (
        !$savedOrder ||
        $orderId !== $savedOrder['order_id'] ||
        !$paymentId ||
        !$signature
    ) {
        $error = 'Invalid payment verification details.';

    } else {

        $expectedSignature = hash_hmac(
            'sha256',
            $orderId . '|' . $paymentId,
            RAZORPAY_KEY_SECRET
        );

        if (
            !hash_equals(
                $expectedSignature,
                $signature
            )
        ) {
            $error = 'Payment signature verification failed.';

        } else {

            try {

                $pdo->beginTransaction();

                // Lock booking.
                $st = $pdo->prepare("
                    SELECT id, amount, payment_status
                    FROM bookings
                    WHERE id = ? AND user_id = ?
                    FOR UPDATE
                ");

                $st->execute([
                    $id,
                    user()['id']
                ]);

                $lockedBooking = $st->fetch();

                if (
                    !$lockedBooking ||
                    $lockedBooking['payment_status'] !== 'pending'
                ) {
                    throw new Exception(
                        'Booking already paid or unavailable.'
                    );
                }

                // Check payment amount against booking.
                $expectedAmount = (int) round(
                    (float)$lockedBooking['amount'] * 100
                );

                if ($expectedAmount !== (int)$savedOrder['amount']) {
                    throw new Exception(
                        'Booking amount mismatch.'
                    );
                }

                // Save transaction.
                $insert = $pdo->prepare("
                    INSERT INTO payment_transactions (
                        booking_id,
                        user_id,
                        razorpay_order_id,
                        razorpay_payment_id,
                        amount,
                        currency,
                        payment_status
                    )
                    VALUES (?, ?, ?, ?, ?, 'INR', 'success')
                ");

                $insert->execute([
                    $id,
                    user()['id'],
                    $orderId,
                    $paymentId,
                    $savedOrder['amount'] / 100
                ]);

                // Update booking.
                $update = $pdo->prepare("
                    UPDATE bookings
                    SET payment_status = 'paid',
                        booking_status = 'confirmed'
                    WHERE id = ?
                      AND user_id = ?
                      AND payment_status = 'pending'
                ");

                $update->execute([
                    $id,
                    user()['id']
                ]);

                if ($update->rowCount() !== 1) {
                    throw new Exception(
                        'Booking confirmation failed.'
                    );
                }

                $pdo->commit();

                unset(
                    $_SESSION['razorpay_orders'][$id]
                );

                flash(
                    'Payment successful! Transaction saved and booking confirmed.'
                );

                go('dashboard/index.php');

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'EventEase payment error: ' .
                    $e->getMessage()
                );

                $error =
                    'Payment record could not be saved. Please contact the administrator.';
            }
        }
    }
}

/* ==========================================
   STEP 3: PAGE DISPLAY
========================================== */

$pageTitle = 'Secure Razorpay Checkout';

require __DIR__ . '/../includes/header.php';
?>

<div class="panel form">

    <div class="eyebrow" style="color:#7655ff">
        EVENTEASE PRO · SECURE PAYMENT
    </div>

    <h2>Complete your booking</h2>

    <p><?= e($b['title']) ?></p>

    <p class="muted">
        Seats:
        <?= e(
            implode(
                ', ',
                json_decode($b['seats_json'], true) ?: []
            )
        ) ?>
    </p>

    <h2><?= money((float)$b['amount']) ?></h2>

    <?php if ($error): ?>
        <p style="color:#dc2626">
            <?= e($error) ?>
        </p>
    <?php endif; ?>

    <?php if ($checkoutOrder): ?>

        <p>Opening secure Razorpay checkout...</p>

        <script src="https://checkout.razorpay.com/v1/checkout.js"></script>

        <form id="verifyForm" method="post">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="booking_id"
                value="<?= $id ?>"
            >

            <input
                type="hidden"
                name="action"
                value="verify_payment"
            >

            <input
                type="hidden"
                name="razorpay_payment_id"
                id="razorpay_payment_id"
            >

            <input
                type="hidden"
                name="razorpay_order_id"
                id="razorpay_order_id"
            >

            <input
                type="hidden"
                name="razorpay_signature"
                id="razorpay_signature"
            >

        </form>

        <script>
        const options = {

            key: <?= json_encode(RAZORPAY_KEY_ID) ?>,

            amount: <?= (int)$checkoutOrder['amount'] ?>,

            currency: "INR",

            name: "EventEase PRO",

            description: <?= json_encode($b['title']) ?>,

            order_id: <?= json_encode($checkoutOrder['id']) ?>,

            handler: function (response) {

                document.getElementById(
                    'razorpay_payment_id'
                ).value = response.razorpay_payment_id;

                document.getElementById(
                    'razorpay_order_id'
                ).value = response.razorpay_order_id;

                document.getElementById(
                    'razorpay_signature'
                ).value = response.razorpay_signature;

                document.getElementById(
                    'verifyForm'
                ).submit();

            },

            theme: {
                color: "#7655ff"
            }

        };

        const rzp = new Razorpay(options);

        rzp.on('payment.failed', function (response) {

            alert(
                response.error.description ||
                "Payment failed. Please try again."
            );

        });

        rzp.open();
        </script>

    <?php else: ?>

        <p class="muted">
            You will be redirected to Razorpay's secure payment window.
        </p>

        <form method="post">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="booking_id"
                value="<?= $id ?>"
            >

            <input
                type="hidden"
                name="action"
                value="create_order"
            >

            <button
                class="btn full"
                type="submit"
            >
                Pay with Razorpay
            </button>

        </form>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
