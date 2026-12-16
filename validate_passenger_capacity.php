
<?php

include 'db.php';

function validatePassengerCapacity($conn, $packageId, $departureDate, $adults, $children) {

    // Validate input
    $date = DateTime::createFromFormat('!Y-m-d', $departureDate);

    if (
        $packageId <= 0 ||
        $adults < 1 ||
        $children < 0 ||
        !$date ||
        $date->format('Y-m-d') !== $departureDate
    ) {
        return "Invalid package, date or passenger information.";
    }

    // Start database transaction
    $conn->begin_transaction();

    try {

        // Lock the selected package row
        $packageSql = "SELECT max_passengers_per_day
                       FROM tour_packages
                       WHERE package_id = ?
                       AND is_active = 1
                       FOR UPDATE";

        $stmt = $conn->prepare($packageSql);
        $stmt->bind_param("i", $packageId);
        $stmt->execute();

        $packageResult = $stmt->get_result();
        $package = $packageResult->fetch_assoc();
        $stmt->close();

        if (!$package) {
            throw new Exception("Package not found or inactive.");
        }

        $dailyCapacity = (int)$package['max_passengers_per_day'];

        // Count existing confirmed passengers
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

        $remainingCapacity = $dailyCapacity - $passengersBooked;
        $requestedPassengers = $adults + $children;

        if ($requestedPassengers > $remainingCapacity) {
            throw new Exception(
                "Booking rejected. Only " . $remainingCapacity .
                " passenger spaces remaining."
            );
        }

        // End this validation transaction
        $conn->commit();

        return "Booking capacity is available. " .
               $remainingCapacity . " spaces were available before this request.";

    } catch (Throwable $e) {

        // Undo transaction if validation fails
        $conn->rollback();

        return $e->getMessage();
    }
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
