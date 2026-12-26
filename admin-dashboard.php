
<?php
require_once 'auth.php';

// Make sure the user is logged in.
require_login();

// Check administrator role.
$user = current_user();

if (strtoupper($user['role']) !== 'ADMIN') {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

require_once 'db.php';

$capacityMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_capacity'])) {

    $packageId = (int)($_POST['package_id'] ?? 0);
    $newCapacity = filter_var(
        $_POST['new_capacity'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($packageId < 1 || $newCapacity === false ||
        $newCapacity === null || $newCapacity < 1 ||
        $newCapacity > 9999) {

        $capacityMessage = "Please enter a valid capacity between 1 and 9999.";

    } else {
        // Check existing bookings before reducing capacity.
        $check = $conn->prepare("
            SELECT departure_date
            FROM bookings
            WHERE package_id = ?
              AND booking_status IN ('PENDING', 'CONFIRMED')
            GROUP BY departure_date
            HAVING SUM(adult_count + child_count) > ?
            LIMIT 1
        ");

        $check->bind_param("ii", $packageId, $newCapacity);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $capacityMessage =
                "Cannot reduce capacity below the number of existing passengers.";
        } else {
            $update = $conn->prepare("
                UPDATE tour_packages
                SET max_passengers_per_day = ?
                WHERE package_id = ?
            ");

            $update->bind_param("ii", $newCapacity, $packageId);

            if ($update->execute() && $update->affected_rows >= 0) {
                $capacityMessage = "Capacity updated successfully!";
            } else {
                $capacityMessage = "Unable to update capacity.";
            }

            $update->close();
        }

        $check->close();
    }
}

// Handle booking status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_booking_status'])) {

    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $newStatus = strtoupper(trim($_POST['new_status'] ?? ''));

    $allowedStatuses = ['PENDING', 'CONFIRMED', 'CANCELLED'];

    if ($bookingId < 1 || !in_array($newStatus, $allowedStatuses, true)) {
        $bookingMessage = "Invalid booking or status.";
    } else {
        try {
            $conn->begin_transaction();

            // Find the booking details.
            $stmt = $conn->prepare("
                SELECT package_id
                FROM bookings
                WHERE booking_id = ?
            ");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();
            $bookingInfo = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$bookingInfo) {
                throw new Exception("Booking not found.");
            }

            $packageId = (int)$bookingInfo['package_id'];

            // Lock the package to prevent simultaneous capacity changes.
            $stmt = $conn->prepare("
                SELECT max_passengers_per_day
                FROM tour_packages
                WHERE package_id = ?
                AND is_active = 1
                FOR UPDATE
            ");
            $stmt->bind_param("i", $packageId);
            $stmt->execute();
            $package = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$package) {
                throw new Exception("Package not found or inactive.");
            }

            // Get the latest booking details.
            $stmt = $conn->prepare("
                SELECT package_id, departure_date, adult_count,
                       child_count, booking_status
                FROM bookings
                WHERE booking_id = ?
                FOR UPDATE
            ");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();
            $booking = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$booking || (int)$booking['package_id'] !== $packageId) {
                throw new Exception("Booking details could not be verified.");
            }

            // Check capacity when activating a booking.
            if (in_array($newStatus, ['PENDING', 'CONFIRMED'], true)) {

                $stmt = $conn->prepare("
                    SELECT COALESCE(SUM(adult_count + child_count), 0)
                    AS passengers_booked
                    FROM bookings
                    WHERE package_id = ?
                    AND departure_date = ?
                    AND booking_status IN ('PENDING', 'CONFIRMED')
                    AND booking_id <> ?
                ");

                $stmt->bind_param(
                    "isi",
                    $packageId,
                    $booking['departure_date'],
                    $bookingId
                );

                $stmt->execute();
                $result = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $alreadyBooked = (int)$result['passengers_booked'];
                $requested = (int)$booking['adult_count']
                           + (int)$booking['child_count'];

                if ($alreadyBooked + $requested >
                    (int)$package['max_passengers_per_day']) {

                    throw new Exception(
                        "Cannot activate booking. Daily passenger capacity would be exceeded."
                    );
                }
            }

            // Update the booking status.
            $stmt = $conn->prepare("
                UPDATE bookings
                SET booking_status = ?
                WHERE booking_id = ?
            ");
            $stmt->bind_param("si", $newStatus, $bookingId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $bookingMessage = "Booking status updated successfully!";

        } catch (Exception $e) {
            $conn->rollback();
            $bookingMessage = $e->getMessage();
        }
    }
}

// Dashboard statistics
$totalBookings = $conn->query(
    "SELECT COUNT(*) AS total FROM bookings"
)->fetch_assoc()['total'];

$pendingBookings = $conn->query(
    "SELECT COUNT(*) AS total FROM bookings WHERE booking_status = 'PENDING'"
)->fetch_assoc()['total'];

$confirmedBookings = $conn->query(
    "SELECT COUNT(*) AS total FROM bookings WHERE booking_status = 'CONFIRMED'"
)->fetch_assoc()['total'];

$totalCustomers = $conn->query(
    "SELECT COUNT(*) AS total FROM users WHERE role = 'CUSTOMER'"
)->fetch_assoc()['total'];

// All customer bookings
$bookings = $conn->query("
    SELECT
        b.booking_id,
        b.booking_reference,
        u.full_name,
        p.title,
        b.departure_date,
        b.adult_count,
        b.child_count,
        b.total_amount,
        b.booking_status
    FROM bookings b
    INNER JOIN users u ON b.user_id = u.user_id
    INNER JOIN tour_packages p ON b.package_id = p.package_id
    ORDER BY b.created_at DESC
");
// Get tour package capacities
$capacities = $conn->query("
    SELECT package_id, title, max_passengers_per_day
    FROM tour_packages
    ORDER BY package_id ASC
");
// Package popularity
$popularity = $conn->query("
    SELECT
        p.package_id,
        p.title,
        p.category_badge,
        COUNT(b.booking_id) AS confirmed_bookings
    FROM tour_packages p
    LEFT JOIN bookings b
        ON p.package_id = b.package_id
        AND b.booking_status = 'CONFIRMED'
    GROUP BY p.package_id, p.title, p.category_badge
    ORDER BY confirmed_bookings DESC, p.title ASC
");

$popularPackages = [];
$lessPopularPackages = [];

while ($package = $popularity->fetch_assoc()) {
    $popularPackages[] = $package;
}

$lessPopularPackages = array_reverse($popularPackages);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Dashboard — TravelEase</title>
  <link rel="stylesheet" href="styles.css" />
</head>
<body>
  <div class="app-shell">
    <!-- Sidebar Navigation -->
    <aside class="sidebar" aria-label="Admin Sidebar">
      <div class="brand">
        <span class="brand-logo">TravelEase</span>
        <span class="brand-tagline">Agency Admin Portal</span>
      </div>
      <nav>
        <ul class="sidebar-nav">
          <li><a href="admin-dashboard.php" aria-current="page">Dashboard Overview</a></li>
          <li><a href="packages.html">Manage Destinations &amp; Packages</a></li>
          <li><a href="#package-popularity">Package Popularity</a></li>
          <li><a href="#bookings-table">All Customer Bookings</a></li>
          <li><a href="#capacity-management"> Maximum Passenger Capacity</a></li>
          <li><a href="index.html">Public Site View</a></li>
        </ul>
      </nav>
    </aside>

    <!-- Main Workspace -->
    <div class="main-wrapper">
      <header class="topbar">
        <div class="topbar-left">
          <button type="button" id="menuToggle" aria-label="Toggle Sidebar">☰</button>
          <nav aria-label="Breadcrumb">
            <ol class="breadcrumb">
              <li><a href="admin-dashboard.php">Admin</a></li>
              <li aria-current="page">Operations &amp; Bookings Overview</li>
            </ol>
          </nav>
        </div>
        <div class="topbar-right">
          <span class="role-badge">Role: Administrator</span>
          <button type="button" class="btn-primary">Export PDF Report</button>
          <a href="logout.php" class="btn-secondary">Logout</a>
        </div>
      </header>

      <main class="content">
        <section class="page-header">
          <h1>Operations &amp; Bookings Overview</h1>
          <p>Monitor bookings, update reservation statuses, and manage catalog records.</p>
        </section>

        <!-- KPI Metric Cards -->
       
<section class="cards-grid" aria-label="System KPI Cards">

    <article class="card">
        <h2>Total Bookings</h2>
        <p class="metric">
            <?= number_format((int)$totalBookings) ?>
        </p>
    </article>

    <article class="card">
        <h2>Pending Bookings</h2>
        <p class="metric">
            <?= number_format((int)$pendingBookings) ?>
        </p>
    </article>

    <article class="card">
        <h2>Confirmed Bookings</h2>
        <p class="metric">
            <?= number_format((int)$confirmedBookings) ?>
        </p>
    </article>

    <article class="card">
        <h2>Registered Customers</h2>
        <p class="metric">
            <?= number_format((int)$totalCustomers) ?>
        </p>
    </article>

</section>


        <!-- Package Popularity Section (Requirement 4) -->
        <section id="package-popularity" class="popularity-section" aria-label="Package Popularity Overview">
          <h2>Package Popularity Overview</h2>
          <p>Dynamic ranking based on confirmed customer bookings.</p>

          <div class="cards-grid popularity-grid">
            <!-- Most Popular Packages -->
            <article class="card popularity-card popular-packages-card">
              <h3>Most Popular Packages</h3>
              <div class="table-responsive">
                <table>
                  <thead>
                    <tr>
                      <th>Rank</th>
                      <th>Package Name</th>
                      <th>Confirmed Bookings</th>
                      <th>Category</th>
                    </tr>
                  </thead>
               
<tbody id="popularPackagesList">
    <?php if (!empty($popularPackages)): ?>
        <?php foreach (array_slice($popularPackages, 0, 3) as $index => $package): ?>
            <tr>
                <td>#<?= $index + 1 ?></td>
                <td><?= htmlspecialchars($package['title']) ?></td>
                <td><?= (int)$package['confirmed_bookings'] ?></td>
                <td>
                    <span class="badge-popular">
                        <?= $index === 0 ? 'Most Popular' : 'Popular' ?>
                    </span>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php else: ?>
        <tr>
            <td colspan="4">No packages found.</td>
        </tr>
    <?php endif; ?>
</tbody>

                </table>
              </div>
            </article>

            <!-- Least Popular Packages -->
            <article class="card popularity-card less-popular-card">
              <h3>Least Popular Packages</h3>
              <div class="table-responsive">
                <table>
                  <thead>
                    <tr>
                      <th>Rank</th>
                      <th>Package Name</th>
                      <th>Confirmed Bookings</th>
                      <th>Category</th>
                    </tr>
                  </thead>
<tbody id="lessPopularPackagesList">
    <?php if (!empty($lessPopularPackages)): ?>
        <?php foreach (array_slice($lessPopularPackages, 0, 3) as $index => $package): ?>
            <tr>
                <td>#<?= count($lessPopularPackages) - $index ?></td>
                <td><?= htmlspecialchars($package['title']) ?></td>
                <td><?= (int)$package['confirmed_bookings'] ?></td>
                <td>
                    <span class="badge-less-popular">
                        <?= (int)$package['confirmed_bookings'] === 0
                            ? 'No Bookings Yet'
                            : 'Less Popular' ?>
                    </span>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php else: ?>
        <tr>
            <td colspan="4">No packages found.</td>
        </tr>
    <?php endif; ?>
</tbody>

                </table>
              </div>
            </article>
          </div>
        </section>
<!-- Maximum Passengers Per Day Management -->
<section id="capacity-management" class="table-section">
  <h2>Maximum Passengers Per Day Management</h2>
  <p>View and update the maximum number of passengers allowed for each tour package per day.</p>

  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Package Name</th>
          <th>Maximum Passengers Per Day</th>
          <th>Update Capacity</th>
        </tr>
      </thead>
<tbody id="capacityTable">
    <?php if ($capacities && $capacities->num_rows > 0): ?>
        <?php while ($package = $capacities->fetch_assoc()): ?>
            <tr>
                <td>
                    <?= htmlspecialchars($package['title']) ?>
                </td>
                <td class="capacity-value">
                    <?= (int)$package['max_passengers_per_day'] ?>
                </td>
                <td>
                    <form method="POST" action="admin-dashboard.php#capacity-management">

                        <input  type="hidden" name="update_capacity"  value="1" >
                        <input type="hidden" name="package_id" value="<?= (int)$package['package_id'] ?>" >
                        <input type="number" name="new_capacity"   class="capacity-input" min="1" max="9999"   value="<?= (int)$package['max_passengers_per_day'] ?>" required >
                        <button type="submit"> Update </button>
                    </form>
                </td>
            </tr>
        <?php endwhile; ?>
    <?php else: ?>
        <tr>
            <td colspan="3">No packages found.</td>
        </tr>
    <?php endif; ?>
</tbody>
    </table>
  </div>

  <p id="capacityMessage" role="status" aria-live="polite">
    <?= htmlspecialchars($capacityMessage) ?>
</p>
</section>

<p id="bookingMessage" role="status" aria-live="polite">
    <?= htmlspecialchars($bookingMessage ?? '') ?>
</p>
        <!-- All Bookings Management Table -->
        <section id="bookings-table" class="table-section" aria-label="Recent Customer Bookings">
          <h2>Recent Customer Bookings</h2>
          <div class="table-responsive">
            <table>
              <thead>
                <tr>
                  <th>Booking Ref</th>
                  <th>Customer</th>
                  <th>Package</th>
                  <th>Travel Date</th>
                  <th>Passengers</th>
                  <th>Total (MYR)</th>
                  <th>Status</th>
                  <th>Admin Action</th>
                </tr>
              </thead>
<tbody>
    <?php if ($bookings && $bookings->num_rows > 0): ?>
        <?php while ($booking = $bookings->fetch_assoc()): ?>
            <tr>
                <td>
                    <?= htmlspecialchars($booking['booking_reference']) ?>
                </td>
                <td>
                    <?= htmlspecialchars($booking['full_name']) ?>
                </td>
                <td>
                    <?= htmlspecialchars($booking['title']) ?>
                </td>
                <td>
                    <?= htmlspecialchars($booking['departure_date']) ?>
                </td>
                <td>
                    <?= (int)$booking['adult_count'] ?> Adults,
                    <?= (int)$booking['child_count'] ?> Children
                </td>
                <td>
                    RM <?= number_format((float)$booking['total_amount'], 2) ?>
                </td>
                <td>
                    <?= htmlspecialchars($booking['booking_status']) ?>
              </td>
<td>
    <form method="POST" action="admin-dashboard.php#bookings-table">

        <input type="hidden" name="update_booking_status" value="1" >

        <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>" >

        <select name="new_status" required>
            <option value="PENDING"
                <?= $booking['booking_status'] === 'PENDING' ? 'selected' : '' ?>>
                Pending
            </option>

            <option value="CONFIRMED"
                <?= $booking['booking_status'] === 'CONFIRMED' ? 'selected' : '' ?>>
                Confirmed
            </option>

            <option value="CANCELLED"
                <?= $booking['booking_status'] === 'CANCELLED' ? 'selected' : '' ?>>
                Cancelled
            </option>
        </select>

        <button type="submit">Update</button>

    </form>
</td>

            </tr>
        <?php endwhile; ?>
    <?php else: ?>
        <tr>
            <td colspan="8">No bookings found.</td>
        </tr>
    <?php endif; ?>
</tbody>

            </table>
          </div>
        </section>
      </main>

      <footer class="site-footer">
        <p>TravelEase Admin Portal — Ashiraa Vacation Tours &amp; Travel</p>
      </footer>
    </div>
  
  </div>
</body>
</html>
