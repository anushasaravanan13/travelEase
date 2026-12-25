<?php
require_once __DIR__ . '/auth.php';

if (is_logged_in()) {
    header('Location: index.html');
    exit;
}

$dbUser = 'travelease';
$dbPass = 'password_anda';
$dbConn = 'localhost/XEPDB1';

$errors = [];
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = trim($_POST['email'] ?? '');
    $passwordInput = $_POST['password'] ?? '';

    if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Sila masukkan alamat emel yang sah.';
    }
    if ($passwordInput === '') {
        $errors[] = 'Sila masukkan kata laluan anda.';
    }

    if (empty($errors)) {
        $conn = @oci_connect($dbUser, $dbPass, $dbConn, 'AL32UTF8');

        if (!$conn) {
            $e = oci_error();
            error_log('Oracle DB connection error: ' . ($e['message'] ?? 'Unknown'));
            $errors[] = 'Tidak dapat menyambung ke pangkalan data buat masa ini.';
        } else {
            // Query ikut nama lajur sebenar dalam database.sql anda
            $sql = 'SELECT user_id, full_name, email, password_hash, role
                    FROM users
                    WHERE LOWER(email) = LOWER(:email)';

            $stmt = oci_parse($conn, $sql);
            oci_bind_by_name($stmt, ':email', $emailInput);

            if (oci_execute($stmt)) {
                $user = oci_fetch_assoc($stmt);

                // Oracle mengembalikan nama lajur dalam huruf besar (USER_ID, FULL_NAME, dll.)
                if ($user && password_verify($passwordInput, $user['PASSWORD_HASH'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $user['USER_ID'];
                    $_SESSION['full_name'] = $user['FULL_NAME'];
                    $_SESSION['email']     = $user['EMAIL'];
                    $_SESSION['role']      = $user['ROLE'];

                    oci_free_statement($stmt);
                    oci_close($conn);

                    header('Location: dashboard.php');
                    exit;
                }

                $errors[] = 'Emel atau kata laluan tidak sah.';
            } else {
                $e = oci_error($stmt);
                error_log('Oracle query error: ' . ($e['message'] ?? 'Unknown'));
                $errors[] = 'Ralat semasa memproses log masuk. Sila cuba lagi.';
            }

            oci_free_statement($stmt);
            oci_close($conn);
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
