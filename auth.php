<?php


if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

function is_logged_in()
{
    return !empty($_SESSION['user_id']);
}

function current_user()
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'user_id'   => $_SESSION['user_id'],
        'full_name' => isset($_SESSION['full_name']) ? $_SESSION['full_name'] : '',
        'email'     => isset($_SESSION['email']) ? $_SESSION['email'] : '',
        'role'      => strtoupper((string) (isset($_SESSION['role']) ? $_SESSION['role'] : 'CUSTOMER')),
    ];
}

function has_role($allowedRoles)
{
    $user = current_user();
    if ($user === null) {
        return false;
    }

    $normalized = [];
    foreach ((array) $allowedRoles as $role) {
        $normalized[] = strtoupper(trim((string) $role));
    }

    return in_array($user['role'], $normalized, true);
}


function require_login($redirectTo = 'login.php')
{
    if (!is_logged_in()) {
        $currentScript = basename($_SERVER['PHP_SELF'] ?? '');
        if ($currentScript !== basename($redirectTo) && !headers_sent()) {
            header('Location: ' . $redirectTo);
            exit;
        }
    }
}

/**
 * Hanya panggil di halaman admin/staff.
 */
function require_role($allowedRoles, $unauthorizedRedirect = 'index.html')
{
    require_login('login.php');

    if (!has_role($allowedRoles) && !headers_sent()) {
        http_response_code(403);
        header('Location: ' . $unauthorizedRedirect);
        exit;
    }
}

function logout_user($redirectTo = 'login.php')
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            !empty($params['secure']),
            !empty($params['httponly'])
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    if (!headers_sent()) {
        header('Location: ' . $redirectTo);
        exit;
    }
}
