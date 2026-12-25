
<?php

require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: sign-up.html');
    exit;
}

// Get form data
$fullName = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm-password'] ?? '';

// Validate required fields
if ($fullName === '' || $email === '' ||
    $password === '' || $confirmPassword === '') {
    exit("Please complete all required fields.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Please enter a valid email address.");
}

if ($password !== $confirmPassword) {
    exit("Passwords do not match.");
}

// Check whether email already exists
$sql = "SELECT user_id FROM users WHERE email = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $stmt->close();
    exit("This email address is already registered.");
}

$stmt->close();

// Hash password before storing it
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

// Assign customer role on the server
$role = "CUSTOMER";

// Insert new customer
$sql = "INSERT INTO users
        (full_name, email, password_hash, role)
        VALUES (?, ?, ?, ?)";

$stmt = $conn->prepare($sql);
$stmt->bind_param(
    "ssss",
    $fullName,
    $email,
    $passwordHash,
    $role
);

if ($stmt->execute()) {
    $stmt->close();
    header("Location: login.php?registered=1");
    exit;
}

$stmt->close();

http_response_code(500);
exit("Registration failed. Please try again.");

?>
