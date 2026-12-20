
<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_login();

$currentUser = user();

if (($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Admin access required.');
}

$message = '';
$error = '';

if (empty($_SESSION['admin_event_csrf'])) {
    $_SESSION['admin_event_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['admin_event_csrf'], $token)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {

        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $venue = trim($_POST['venue'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $eventDate = $_POST['event_date'] ?? '';
        $eventTime = $_POST['event_time'] ?? '';
        $price = (float)($_POST['price'] ?? 0);
        $totalSeats = (int)($_POST['total_seats'] ?? 0);

        if (
            $title === '' ||
            $category === '' ||
            $city === '' ||
            $venue === '' ||
            $eventDate === '' ||
            $eventTime === '' ||
            $price < 0 ||
            $totalSeats < 1
        ) {
            $error = 'Please complete all required fields correctly.';
        } else {

            $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title), '-'));
            $slug .= '-' . bin2hex(random_bytes(3));

            try {
                $st = $pdo->prepare("
                    INSERT INTO events
                    (
                        title,
                        slug,
                        category,
                        city,
                        venue,
                        description,
                        event_date,
                        event_time,
                        price,
                        total_seats,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published')
                ");

                $st->execute([
                    $title,
                    $slug,
                    $category,
                    $city,
                    $venue,
                    $description,
                    $eventDate,
                    $eventTime,
                    $price,
                    $totalSeats
                ]);

                $message = 'Event published successfully!';

            } catch (PDOException $e) {
                $error = 'Could not publish event. Please check the entered details.';
            }
        }
    }
}

$totalEvents = (int)$pdo->query("
    SELECT COUNT(*) FROM events
")->fetchColumn();

$totalUsers = (int)$pdo->query("
    SELECT COUNT(*) FROM users
")->fetchColumn();

$totalBookings = (int)$pdo->query("
    SELECT COUNT(*) FROM bookings
")->fetchColumn();

$totalRevenue = (float)$pdo->query("
    SELECT COALESCE(SUM(amount), 0)
    FROM bookings
    WHERE payment_status = 'paid'
      AND booking_status = 'confirmed'
")->fetchColumn();

$pendingCancellations = (int)$pdo->query("
    SELECT COUNT(*)
    FROM bookings
    WHERE refund_status = 'requested'
")->fetchColumn();

$recentEvents = $pdo->query("
    SELECT *
    FROM events
    ORDER BY id DESC
    LIMIT 8
")->fetchAll();

$recentBookings = $pdo->query("
    SELECT
        b.*,
        u.name AS customer_name,
        e.title AS event_title
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN events e ON e.id = b.event_id
    ORDER BY b.id DESC
    LIMIT 8
")->fetchAll();

$pageTitle = 'Admin Dashboard';

require __DIR__ . '/../includes/header.php';
?>

<div class="container">

    <section class="hero">
        <h1>EventEase PRO Admin Dashboard</h1>
        <p>Manage events, bookings, payments and customer cancellations.</p>
    </section>

    <section class="section">

        <h2>Administration</h2>

        <div class="admin-navigation">

            <a class="btn" href="<?= url('admin/index.php') ?>">
                Dashboard
            </a>

            <a class="btn" href="<?= url('admin/payments.php') ?>">
                Payment Management
            </a>

            <a class="btn" href="<?= url('admin/bookings.php') ?>">
                Booking Management
            </a>

            <a class="btn" href="<?= url('admin/verify-ticket.php') ?>">
                QR Ticket Scanner
            </a>

            <a class="btn" href="<?= url('admin/cancellations.php') ?>">
                Cancellation Management
                (<?= $pendingCancellations ?>)
            </a>

        </div>

    </section>

    <section class="section">

        <h2>Platform Overview</h2>

        <div class="grid">

            <div class="card">
                <h3>Total Events</h3>
                <h2><?= $totalEvents ?></h2>
            </div>

            <div class="card">
                <h3>Registered Users</h3>
                <h2><?= $totalUsers ?></h2>
            </div>

            <div class="card">
                <h3>Total Bookings</h3>
                <h2><?= $totalBookings ?></h2>
            </div>

            <div class="card">
                <h3>Confirmed Revenue</h3>
                <h2>₹<?= number_format($totalRevenue, 2) ?></h2>
            </div>

            <div class="card">
                <h3>Pending Cancellations</h3>
                <h2><?= $pendingCancellations ?></h2>
            </div>

        </div>

    </section>

    <section class="section">

        <h2>Publish New Event</h2>

        <?php if ($message): ?>
            <div class="card">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="card">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="card">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['admin_event_csrf']) ?>">

            <label>Event Title</label>
            <input type="text" name="title" required>

            <label>Category</label>
            <input type="text" name="category" required>

            <label>City</label>
            <input type="text" name="city" required>

            <label>Venue</label>
            <input type="text" name="venue" required>

            <label>Description</label>
            <textarea name="description" rows="4"></textarea>

            <label>Event Date</label>
            <input type="date" name="event_date" required>

            <label>Event Time</label>
            <input type="time" name="event_time" required>

            <label>Ticket Price (₹)</label>
            <input type="number" name="price" min="0" step="0.01" required>

            <label>Total Seats</label>
            <input type="number" name="total_seats" min="1" required>

            <button type="submit" class="btn">
                Publish Event
            </button>

        </form>

    </section>

    <section class="section">

        <h2>Recent Events</h2>

        <div class="table-responsive">
            <table class="table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Event</th>
                        <th>Category</th>
                        <th>City</th>
                        <th>Date</th>
                        <th>Price</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($recentEvents as $event): ?>
                    <tr>
                        <td><?= (int)$event['id'] ?></td>
                        <td><?= htmlspecialchars($event['title']) ?></td>
                        <td><?= htmlspecialchars($event['category']) ?></td>
                        <td><?= htmlspecialchars($event['city']) ?></td>
                        <td><?= htmlspecialchars($event['event_date']) ?></td>
                        <td>₹<?= number_format((float)$event['price'], 2) ?></td>
                        <td><?= htmlspecialchars($event['status']) ?></td>
                    </tr>
                <?php endforeach; ?>

                </tbody>

            </table>
        </div>

    </section>

    <section class="section">

        <h2>Recent Bookings</h2>

        <div class="table-responsive">
            <table class="table">

                <thead>
                    <tr>
                        <th>Booking Code</th>
                        <th>Customer</th>
                        <th>Event</th>
                        <th>Amount</th>
                        <th>Payment</th>
                        <th>Booking Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($recentBookings as $booking): ?>
                    <tr>
                        <td><?= htmlspecialchars($booking['booking_code']) ?></td>
                        <td><?= htmlspecialchars($booking['customer_name']) ?></td>
                        <td><?= htmlspecialchars($booking['event_title']) ?></td>
                        <td>₹<?= number_format((float)$booking['amount'], 2) ?></td>
                        <td><?= htmlspecialchars($booking['payment_status']) ?></td>
                        <td><?= htmlspecialchars($booking['booking_status']) ?></td>
                    </tr>
                <?php endforeach; ?>

                </tbody>

            </table>
        </div>

    </section>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
