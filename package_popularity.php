
<?php
include 'db.php';

// Get the number of confirmed bookings for each package
$sql = "SELECT 
            tp.package_id,
            tp.title,
            COUNT(b.booking_id) AS total_bookings
        FROM tour_packages tp
        LEFT JOIN bookings b
            ON tp.package_id = b.package_id
            AND b.booking_status = 'CONFIRMED'
        GROUP BY tp.package_id, tp.title
        ORDER BY total_bookings DESC";

$result = $conn->query($sql);

if (!$result) {
    die("Query failed: " . $conn->error);
}

echo "<h2>Package Popularity</h2>";

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        echo "Package: " . htmlspecialchars($row['title']);
        echo " | Confirmed Bookings: " . $row['total_bookings'];
        echo "<br>";
    }
} else {
    echo "No packages found.";
}

$conn->close();
?>
