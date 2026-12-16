
<?php

include 'db.php';

function validatePassengerCapacity($conn, $packageId, $departureDate, $adults, $children) {

    // Check the requested passenger numbers
    if ($packageId <= 0 || $adults < 1 || $children < 0) {
        return "Invalid package or passenger information.";
    }

    // Get the package's daily passenger capacity
    $packageSql = "SELECT max_passengers_per_day
                   FROM tour_packages
                   WHERE package_id = ? AND is_active = 1";

    $stmt = $conn->prepare($packageSql);
    $stmt->bind_param("i", $packageId);
    $stmt->execute();

    $packageResult = $stmt->get_result();
    $package = $packageResult->fetch_assoc();
    $stmt->close();

    if (!$package) {
        return "Package not found or inactive.";
    }

    $dailyCapacity = (int)$package['max_passengers_per_day'];

    // Count existing confirmed passengers for this package and date
    $bookingSql = "SELECT COALESCE(SUM(adult_count + child_count), 0)
                   AS passengers_booked
                   FROM bookings
                   WHERE package_id = ?
                   AND departure_date = ?
                   AND booking_status = 'CONFIRMED'";

    $stmt = $conn->prepare($bookingSql);
    $stmt->bind_param("is", $packageId, $departureDate);
    $stmt->execute();

    $bookingResult = $stmt->get_result();
    $booking = $bookingResult->fetch_assoc();
    $stmt->close();

    $passengersBooked = (int)$booking['passengers_booked'];

    // Calculate remaining capacity
    $remainingCapacity = $dailyCapacity - $passengersBooked;

    // Count requested passengers
    $requestedPassengers = $adults + $children;

    if ($requestedPassengers > $remainingCapacity) {
        return "Booking rejected. Only " . $remainingCapacity .
               " passenger spaces remaining.";
    }

    return "Booking capacity is available. " .
           $remainingCapacity . " spaces were available before this request.";
}

// Temporary test using URL parameters
$packageId = (int)($_GET['package_id'] ?? 0);
$departureDate = $_GET['departure_date'] ?? '';
$adults = (int)($_GET['adults'] ?? 0);
$children = (int)($_GET['children'] ?? 0);

if ($packageId > 0 && $departureDate !== '') {
    echo validatePassengerCapacity(
        $conn,
        $packageId,
        $departureDate,
        $adults,
        $children
    );
} else {
    echo "Please provide package ID, departure date, adults and children.";
}

$conn->close();

?>
