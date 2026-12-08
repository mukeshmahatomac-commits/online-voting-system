
<?php
// Start the session if it is not already active.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Remove all session variables.
$_SESSION = [];

// Delete the session cookie.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the session.
session_destroy();

// Prevent the browser from displaying cached authenticated pages.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Return to the VoteSphere homepage.
header('Location: index.php');
exit;
?>
