<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
function validateBookingDate($bookingDate) {

    // Check whether the date is in the correct format
    $date = DateTime::createFromFormat('!Y-m-d', $bookingDate);
$errors = DateTime::getLastErrors();

if (
    !$date ||
    ($errors !== false &&
    ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
    $date->format('Y-m-d') !== $bookingDate
) {
    return "Invalid booking date format.";
}
   

    // Get today's date
    $today = new DateTime('today');

    // Calculate one year from today
    $oneYearLater = (clone $today)->modify('+1 year');

    // Check whether the booking date is in the past
    if ($date < $today) {
        return "Booking date cannot be earlier than today.";
    }

    // Check whether the booking date is more than one year ahead
    if ($date > $oneYearLater) {
        return "Booking date cannot be more than one year ahead.";
    }

    return "Booking date is valid.";
}

// Temporary test
$testDate = $_GET['date'] ?? '';

if ($testDate !== '') {
    echo validateBookingDate($testDate);
}

?>