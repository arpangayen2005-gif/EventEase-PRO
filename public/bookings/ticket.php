
<?php
require_once __DIR__.'/../../app/bootstrap.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$currentUser = user();

if ($id <= 0) {
    exit('Invalid booking ID.');
}

// Fetch booking belonging to logged-in user
$st = $pdo->prepare("
    SELECT
        b.*,
        u.name AS customer_name,
        u.email AS customer_email,
        e.title AS event_title,
        e.category,
        e.city,
        e.venue,
        e.event_date,
        e.event_time
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN events e ON e.id = b.event_id
    WHERE b.id = ? AND b.user_id = ?
    LIMIT 1
");

$st->execute([$id, $currentUser['id']]);
$ticket = $st->fetch();

if (!$ticket) {
    http_response_code(404);
    exit('Ticket not found. Check the booking ID or login account.');
}

// Only confirmed and paid bookings can receive tickets
if (
    $ticket['payment_status'] !== 'paid' ||
    $ticket['booking_status'] !== 'confirmed'
) {
    exit('Ticket unavailable. Your booking must be confirmed and paid.');
}

// Decode seats
$seatData = json_decode($ticket['seats_json'], true);
$seats = is_array($seatData)
    ? implode(', ', $seatData)
    : $ticket['seats_json'];

$qrData = 'EVENTEASE-TICKET:' . $ticket['booking_code'];

$pageTitle = 'Digital Event Ticket';
require __DIR__.'/../includes/header.php';
?>

<style>
.ticket-wrapper {
    max-width:850px;
    margin:35px auto;
}
.ticket-card {
    background:white;
    border:1px solid #e9e5f5;
    border-radius:22px;
    overflow:hidden;
    box-shadow:0 15px 45px rgba(30,20,70,.08);
}
.ticket-top {
    background:linear-gradient(120deg,#25164f,#7655ff);
    color:white;
    padding:35px;
}
.ticket-top h1 {
    margin:12px 0;
    font-size:30px;
}
.ticket-body {
    padding:30px;
}
.ticket-grid {
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:25px;
}
.ticket-info {
    padding:14px 0;
    border-bottom:1px solid #eee;
}
.ticket-info span {
    display:block;
    color:#85818f;
    font-size:12px;
    margin-bottom:5px;
}
.ticket-info strong {
    font-size:15px;
    overflow-wrap:anywhere;
}
.ticket-qr {
    background:#f8f6ff;
    border:1px dashed #c9bdfc;
    border-radius:18px;
    padding:25px;
    text-align:center;
}
#ticketQR {
    display:flex;
    justify-content:center;
    margin:15px auto;
}
.ticket-code {
    color:#7655ff;
    font-weight:bold;
    overflow-wrap:anywhere;
}
.ticket-actions {
    display:flex;
    gap:12px;
    flex-wrap:wrap;
    margin-top:25px;
}
@media(max-width:650px) {
    .ticket-grid {grid-template-columns:1fr;}
}
@media print {
    header,footer,.ticket-actions {display:none!important;}
    body {background:white!important;}
    .ticket-wrapper {margin:0;max-width:100%;}
    .ticket-card {box-shadow:none;}
}
</style>

<div class="ticket-wrapper">

<div class="ticket-card">

    <div class="ticket-top">
        <div style="letter-spacing:2px;font-size:13px">
            EVENTEASE PRO · DIGITAL ADMISSION PASS
        </div>

        <h1><?= e($ticket['event_title']) ?></h1>

        <p>
            <?= e($ticket['category']) ?> ·
            <?= e($ticket['city']) ?>
        </p>

        <strong>✓ PAYMENT CONFIRMED</strong>
    </div>

    <div class="ticket-body">

        <div class="ticket-grid">

            <div>
                <h2>Ticket Details</h2>

                <div class="ticket-info">
                    <span>BOOKING ID</span>
                    <strong><?= e($ticket['booking_code']) ?></strong>
                </div>

                <div class="ticket-info">
                    <span>ATTENDEE</span>
                    <strong><?= e($ticket['customer_name']) ?></strong>
                </div>

                <div class="ticket-info">
                    <span>EMAIL</span>
                    <strong><?= e($ticket['customer_email']) ?></strong>
                </div>

                <div class="ticket-info">
                    <span>EVENT DATE</span>
                    <strong><?= e($ticket['event_date']) ?></strong>
                </div>

                <div class="ticket-info">
                    <span>EVENT TIME</span>
                    <strong><?= e($ticket['event_time']) ?></strong>
                </div>

                <div class="ticket-info">
                    <span>VENUE</span>
                    <strong><?= e($ticket['venue']) ?></strong>
                </div>

                <div class="ticket-info">
                    <span>SELECTED SEATS</span>
                    <strong><?= e($seats) ?></strong>
                </div>

                <div class="ticket-info">
                    <span>AMOUNT PAID</span>
                    <strong><?= money((float)$ticket['amount']) ?></strong>
                </div>
            </div>

            <div class="ticket-qr">
                <h2>Your QR Ticket</h2>
                <p class="muted">Your unique booking code</p>

                <div id="ticketQR"></div>

                <div class="ticket-code">
                    <?= e($ticket['booking_code']) ?>
                </div>

                <p class="muted" style="font-size:12px">
                    Keep this ticket ready for event entry.
                </p>
            </div>

        </div>

        <div style="border-top:1px dashed #ddd;margin-top:25px;padding-top:20px">
            <strong>Important Information</strong>
            <p class="muted">
                Carry this digital ticket when attending the event.
                Keep your booking ID safe.
            </p>
        </div>

        <div class="ticket-actions">
            <button class="btn" onclick="window.print()">
                Print / Save PDF
            </button>

            <a class="btn" href="../dashboard/index.php">
                My Bookings
            </a>
        </div>

    </div>
</div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<script>
const qrContainer = document.getElementById('ticketQR');

if (typeof QRCode !== 'undefined') {
    new QRCode(qrContainer, {
        text: <?= json_encode($qrData) ?>,
        width: 190,
        height: 190,
        colorDark: '#24154d',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.H
    });
} else {
    qrContainer.innerHTML = 'QR code library unavailable.';
}
</script>

<?php require __DIR__.'/../includes/footer.php'; ?>
