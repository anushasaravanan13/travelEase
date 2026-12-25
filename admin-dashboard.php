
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
          <li><a href="admin-dashboard.html" aria-current="page">Dashboard Overview</a></li>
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
              <li><a href="admin-dashboard.html">Admin</a></li>
              <li aria-current="page">Operations &amp; Bookings Overview</li>
            </ol>
          </nav>
        </div>
        <div class="topbar-right">
          <span class="role-badge">Role: Administrator</span>
          <button type="button" class="btn-primary">Export PDF Report</button>
          <a href="index.html" class="btn-secondary">Logout</a>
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
        <tr>
          <td>Redang Island Expedition</td>
          <td class="capacity-value">50</td>
          <td>
            <input type="number" class="capacity-input"
                   min="1" max="50" value="50"
                   aria-label="Redang maximum passengers">
            <button type="button" onclick="updateCapacity(this)">
              Update
            </button>
          </td>
        </tr>

        <tr>
          <td>A'Famosa Heritage Tour</td>
          <td class="capacity-value">50</td>
          <td>
            <input type="number" class="capacity-input"
                   min="1" max="50" value="50"
                   aria-label="A'Famosa maximum passengers">
            <button type="button" onclick="updateCapacity(this)">
              Update
            </button>
          </td>
        </tr>

        <tr>
          <td>Batu Caves Cultural Pilgrimage</td>
          <td class="capacity-value">50</td>
          <td>
            <input type="number" class="capacity-input"
                   min="1" max="50" value="50"
                   aria-label="Batu Caves maximum passengers">
            <button type="button" onclick="updateCapacity(this)">
              Update
            </button>
          </td>
        </tr>

        <tr>
          <td>Petronas Twin Towers &amp; KL City</td>
          <td class="capacity-value">50</td>
          <td>
            <input type="number" class="capacity-input"
                   min="1" max="50" value="50"
                   aria-label="KL City maximum passengers">
            <button type="button" onclick="updateCapacity(this)">
              Update
            </button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <p id="capacityMessage" role="status" aria-live="polite"></p>
</section>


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
                <tr>
                  <td>#TE-MY-9042</td>
                  <td>Datin Aliyah Razak</td>
                  <td>Redang Island Expedition</td>
                  <td>2026-12-28</td>
                  <td>2 Adults, 1 Child</td>
                  <td>RM 1,120.00</td>
                  <td>Confirmed</td>
                  <td>
                    <select aria-label="Update status for #TE-MY-9042">
                      <option value="PENDING">Pending</option>
                      <option value="CONFIRMED" selected>Confirmed</option>
                      <option value="CANCELLED">Cancelled</option>
                    </select>
                  </td>
                </tr>
                <tr>
                  <td>#TE-MY-8819</td>
                  <td>Kevin Chong</td>
                  <td>A'Famosa Heritage Tour</td>
                  <td>2027-01-15</td>
                  <td>1 Adult, 1 Child</td>
                  <td>RM 300.00</td>
                  <td>Pending</td>
                  <td>
                    <select aria-label="Update status for #TE-MY-8819">
                      <option value="PENDING" selected>Pending</option>
                      <option value="CONFIRMED">Confirmed</option>
                      <option value="CANCELLED">Cancelled</option>
                    </select>
                  </td>
                </tr>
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

  <!-- Maximum Passenger Capacity Function -->
  <script>
    // Update maximum passengers allowed per package per day
    function updateCapacity(button) {
        const row = button.closest("tr");

        const capacityInput = row.querySelector(".capacity-input");
        const capacityDisplay = row.querySelector(".capacity-value");

        const newCapacity = Number(capacityInput.value);
        const message = document.getElementById("capacityMessage");

        // Validate the maximum passenger capacity
        if (!Number.isInteger(newCapacity) ||
            newCapacity < 1 ||
            newCapacity > 50) {

            message.textContent =
                "Please enter a valid capacity between 1 and 9999.";

            message.style.color = "red";
            return;
        }

        // Update the displayed capacity
        capacityDisplay.textContent = newCapacity;

        message.textContent =
            "Maximum passenger capacity updated successfully!";

        message.style.color = "green";
    }
  </script>

</body>
</html>

</body>
</html>
