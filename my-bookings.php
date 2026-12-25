
<?php
require_once 'auth.php';
require_once 'db.php';

require_login();

$user = current_user();
$userId = (int) $user['user_id'];

// Retrieve only bookings belonging to the logged-in customer.
$sql = "SELECT
            b.booking_reference,
            b.departure_date,
            b.return_date,
            b.adult_count,
            b.child_count,
            b.total_amount,
            b.booking_status,
            p.title,
            p.adult_price,
            p.child_price
        FROM bookings b
        INNER JOIN tour_packages p
            ON b.package_id = p.package_id
        WHERE b.user_id = ?
        ORDER BY b.created_at DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database query error.");
}

$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings — TravelEase</title>
    <link rel="stylesheet" href="styles.css">
</head>

<body>

<header class="site-header">
    <div class="brand">
        <a href="index.html" class="brand-logo">TravelEase</a>
        <span class="brand-tagline">
            Ashiraa Vacation Tours &amp; Travel
        </span>
    </div>

    <nav aria-label="Main Navigation">
        <ul class="nav-links">
            <li><a href="index.html">Home</a></li>
            <li><a href="packages.html">Destinations &amp; Packages</a></li>
            <li><a href="cost-estimator.html">Cost Estimator</a></li>
            <li>
                <a href="my-bookings.php" aria-current="page">
                    My Bookings
                </a>
            </li>
        </ul>
    </nav>

    <div class="header-actions">
        <span class="role-badge">Role: Customer</span>
        <a href="logout.php" class="btn-secondary">Logout</a>
    </div>
</header>

<main>

    <nav aria-label="Breadcrumb">
        <ol class="breadcrumb">
            <li><a href="index.html">Home</a></li>
            <li aria-current="page">My Bookings</li>
        </ol>
    </nav>

    <section class="page-header">
        <h1>My Bookings</h1>
        <p>View your reservation details and booking status.</p>
    </section>

    <section class="table-section" aria-label="Customer Bookings Table">

        <div class="table-responsive">

            <table>
                <thead>
                    <tr>
                        <th>Booking Ref</th>
                        <th>Tour Package</th>
                        <th>Travel Date</th>
                        <th>Passengers (Adult / Child)</th>
                        <th>Ticket Rates</th>
                        <th>Total Cost</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($result->num_rows > 0): ?>

                    <?php while ($booking = $result->fetch_assoc()): ?>

                        <?php
                        $status = strtoupper($booking['booking_status']);

                        $statusClass = 'status-pending';

                        if ($status === 'CONFIRMED') {
                            $statusClass = 'status-confirmed';
                        } elseif ($status === 'REJECTED' || $status === 'CANCELLED') {
                            $statusClass = 'status-rejected';
                        }
                        ?>

                        <tr>
                            <td>
                                <?= htmlspecialchars($booking['booking_reference']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($booking['title']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($booking['departure_date']) ?>
                            </td>

                            <td>
                                <?= (int) $booking['adult_count'] ?> Adults,
                                <?= (int) $booking['child_count'] ?> Children
                            </td>

                            <td>
                                Adult: RM <?= number_format((float) $booking['adult_price'], 2) ?>
                                <br>
                                Child: RM <?= number_format((float) $booking['child_price'], 2) ?>
                            </td>

                            <td>
                                RM <?= number_format((float) $booking['total_amount'], 2) ?>
                            </td>

                            <td>
                                <span class="<?= $statusClass ?>">
                                    <?= htmlspecialchars($status) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7">
                            You have no bookings yet.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>
    </section>

</main>

<footer class="site-footer">
    <p>
        &copy; 2026 TravelEase —
        Payment is settled offline directly with
        Ashiraa Vacation Tours &amp; Travel.
    </p>
</footer>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
