
<?php

include 'db.php';

// Get sorting option from URL
$sort = $_GET['sort'] ?? 'popular';

// Choose sorting order
if ($sort === 'least') {
    $order = "ASC";
    $heading = "Least Popular Packages";
} else {
    $order = "DESC";
    $heading = "Most Popular Packages";
}

// Count confirmed bookings for each package
$sql = "SELECT
            tp.package_id,
            tp.title,
            COUNT(b.booking_id) AS total_bookings
        FROM tour_packages tp
        LEFT JOIN bookings b
            ON tp.package_id = b.package_id
            AND b.booking_status = 'CONFIRMED'
        GROUP BY tp.package_id, tp.title
        ORDER BY total_bookings $order";

$result = $conn->query($sql);

if (!$result) {
    die("Query failed: " . $conn->error);
}

echo '<a href="package_popularity.php?sort=popular">Most Popular</a> | ';
echo '<a href="package_popularity.php?sort=least">Least Popular</a>';
echo "<br><br>";

echo "<h2>" . htmlspecialchars($heading) . "</h2>";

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
