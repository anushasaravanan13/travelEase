
<?php

date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/booking_capacity.php';
require_once __DIR__ . '/auth.php';

// Customer must be logged in.
require_login();

$user = current_user();
$userId = (int)$user['user_id'];

// Accept POST requests only.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Invalid request method.");
}

// Get submitted form data.
$packageId = filter_input(INPUT_POST, 'package_id', FILTER_VALIDATE_INT);
$adults = filter_input(INPUT_POST, 'adult_count', FILTER_VALIDATE_INT);
$children = filter_input(INPUT_POST, 'child_count', FILTER_VALIDATE_INT);

$departureDate = trim($_POST['booking_date'] ?? '');
$customerName = trim($_POST['customer_name'] ?? '');
$customerEmail = trim($_POST['customer_email'] ?? '');
$customerPhone = trim($_POST['customer_phone'] ?? '');
$specialRequests = trim($_POST['special_requests'] ?? '');

// Validate required information.
if (
    !$packageId ||
    $adults === false || $adults === null ||
    $children === false || $children === null ||
    $adults < 1 ||
    $children < 0 ||
    $departureDate === '' ||
    $customerName === '' ||
    $customerEmail === '' ||
    $customerPhone === ''
) {
    exit("Please provide valid booking information.");
}

// Validate contact information.
if (
    strlen($customerName) > 100 ||
    strlen($customerEmail) > 150 ||
    strlen($customerPhone) > 25 ||
    !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)
) {
    exit("Please check your contact information.");
}

// Special requests cannot be saved because the current
// bookings table does not have a special_requests column.
if ($specialRequests !== '') {
    exit("Special requests cannot currently be saved. Please leave this field blank.");
}

// Validate departure date.
$date = DateTime::createFromFormat('!Y-m-d', $departureDate);
$dateErrors = DateTime::getLastErrors();

if (
    !$date ||
    ($dateErrors !== false &&
    ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
    $date->format('Y-m-d') !== $departureDate
) {
    exit("Invalid booking date format.");
}

$today = new DateTime('today');
$oneYearLater = (clone $today)->modify('+1 year');

if ($date < $today) {
    exit("Booking date cannot be earlier than today.");
}

if ($date > $oneYearLater) {
    exit("Booking date cannot be more than one year ahead.");
}

try {

    // Start transaction before checking capacity.
    $conn->begin_transaction();

    // Check passenger capacity and lock the package row.
    validatePassengerCapacity(
        $conn,
        $packageId,
        $departureDate,
        $adults,
        $children
    );

    // Get active package prices and duration.
    $packageSql = "SELECT adult_price, child_price, duration_nights
                   FROM tour_packages
                   WHERE package_id = ?
                   AND is_active = 1";

    $stmt = $conn->prepare($packageSql);
    $stmt->bind_param("i", $packageId);
    $stmt->execute();

    $package = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$package) {
        throw new Exception("Package not found or inactive.");
    }

    // Calculate return date.
    $returnDate = (clone $date)
        ->modify('+' . (int)$package['duration_nights'] . ' days')
        ->format('Y-m-d');

    // Calculate total using database prices.
    $totalAmount =
        ($adults * (float)$package['adult_price']) +
        ($children * (float)$package['child_price']);

    // Generate a booking reference.
    $bookingReference = 'TE' . date('Ymd') . strtoupper(bin2hex(random_bytes(4)));

    // transport_id is omitted because transport_options is empty.
    // Its database default is NULL.
    $bookingSql = "INSERT INTO bookings (
                       booking_reference,
                       user_id,
                       package_id,
                       primary_traveler_name,
                       primary_traveler_email,
                       primary_traveler_phone,
                       departure_date,
                       return_date,
                       adult_count,
                       child_count,
                       total_amount,
                       booking_status
                   )
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING')";

    $stmt = $conn->prepare($bookingSql);

    $stmt->bind_param(
        "siisssssiid",
        $bookingReference,
        $userId,
        $packageId,
        $customerName,
        $customerEmail,
        $customerPhone,
        $departureDate,
        $returnDate,
        $adults,
        $children,
        $totalAmount
    );

    $stmt->execute();
    $stmt->close();

    // Save the booking.
    $conn->commit();

    // Display successful booking message.
    echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <title>Booking Successful - TravelEase</title>
    </head>
    <body>
        <h1>Booking Submitted Successfully!</h1>
        <p>Your booking has been saved as PENDING.</p>
        <p>Booking Reference: " . htmlspecialchars($bookingReference) . "</p>
        <p>Total Amount: RM " . number_format($totalAmount, 2) . "</p>
        <p>Your booking is awaiting confirmation by Ashiraa Vacation Tours &amp; Travel.</p>
        <a href='index.html'>Return to Home</a>
    </body>
    </html>";

} catch (Throwable $e) {

    // Undo database changes if anything fails.
    $conn->rollback();

    http_response_code(400);
    exit("Booking failed: " . htmlspecialchars($e->getMessage()));
}

?>
