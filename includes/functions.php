<?php

// Escape output to prevent HTML injection
function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Redirect to another page
function redirect(string $url): void {
    header("Location: " . $url);
    exit;
}

// Set a temporary session message
function setFlash(string $type, string $message): void {
    $_SESSION['flash'][$type] = $message;
}

// Retrieve and remove a temporary session message
function getFlash(string $type): ?string {
    if (!isset($_SESSION['flash'][$type])) {
        return null;
    }

    $message = $_SESSION['flash'][$type];
    unset($_SESSION['flash'][$type]);

    return $message;
}

// Format date and time
function formatDate($date): string {
    return date("d M Y, h:i A", strtotime($date));
}
?>
