
<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if (is_logged_in()) {
    $user = current_user();

    if (strtoupper($user['role']) === 'ADMIN') {
        header('Location: admin-dashboard.html');
    } else {
        header('Location: index.html');
    }

    exit;
}

$errors = [];
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $emailInput = trim($_POST['email'] ?? '');
    $passwordInput = $_POST['password'] ?? '';

    // Validate email.
    if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // Validate password.
    if ($passwordInput === '') {
        $errors[] = 'Please enter your password.';
    }

    if (empty($errors)) {

        $sql = "SELECT user_id, full_name, email, password_hash, role
                FROM users
                WHERE LOWER(email) = LOWER(?)";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            error_log('Login prepare error: ' . $conn->error);
            $errors[] = 'Unable to process login at the moment.';
        } else {

            $stmt->bind_param("s", $emailInput);

            if ($stmt->execute()) {

                $result = $stmt->get_result();
                $user = $result->fetch_assoc();

                if ($user && password_verify($passwordInput, $user['password_hash'])) {

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];

                    $stmt->close();

                    if (strtoupper($user['role']) === 'ADMIN') {
    header('Location: admin-dashboard.html');
} else {
    header('Location: index.html');
}

exit;

                } else {
                    $errors[] = 'Invalid email or password.';
                }

            } else {
                error_log('Login execute error: ' . $stmt->error);
                $errors[] = 'An error occurred while processing login.';
            }

            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TravelEase - Login Account</title>
    <link rel="stylesheet" href="loginstyle.css">
</head>

<body>
    <div class="login-wrapper">
        <!-- Bahagian Kiri: Gambar Pantai & Teks -->
        <aside class="hero-panel">
            <div class="hero-top">
                <span class="hero-pill">TravelEase Curated Journeys</span>
                <span class="hero-rating">★ 4.9/5.0 Explorer Rating</span>
            </div>
            <div class="hero-bottom">
                <h1>YOUR PASSPORT TO UNFORGETTABLE JOURNEYS.</h1>
            </div>
        </aside>

        <!-- Bahagian Kanan: Borang Login -->
        <section class="form-panel">
            <header class="site-header">
                <div class="brand">
                    <img src="images/logo.png" alt="TravelEase Logo" class="brand-icon">
                    <div>
                        <a href="index.html" class="brand-logo">TravelEase</a>
                        <span class="brand-tagline">Ashiraa Vacation Tours &amp; Travel</span>
                    </div>
                </div>
            </header>

            <main>
                <h2>WELCOME BACK TRAVELER</h2>
                <p class="subtitle">Sign in to manage your bookings, itinerary details, and member discounts.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert-error" role="alert">
                        <?php foreach ($errors as $error): ?>
                            <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="post">
                    <label for="email">Email Address</label>
                    <input
                        required
                        type="email"
                        name="email"
                        id="email"
                        placeholder="name@example.com"
                        value="<?= htmlspecialchars($emailInput, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="password-row">
                        <label for="password">Password</label>
                        <a href="#" class="forgot-link">Forgot Password?</a>
                    </div>
                    <input required type="password" name="password" id="password" placeholder="Enter your password">

                    <button type="submit">Sign In to My Account →</button>
                </form>

                <div class="signup-box">
                    <h4>Havent sign up yet?</h4>
                    <a href="sign-up.html">Sign up now!</a>
                </div>
            </main>
        </section>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
        $(document).ready(function() {
            const $email = $("#email");

            // Simpan emel sahaja dalam localStorage (jangan simpan password)
            if (!$email.val() && localStorage.getItem("travelease_email")) {
                $email.val(localStorage.getItem("travelease_email"));
            }

            $email.on("input", function() {
                localStorage.setItem("travelease_email", $(this).val());
            });
        });
    </script>
</body>

</html>