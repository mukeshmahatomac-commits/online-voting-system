<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['user_role']);
}

function currentUserId(): ?int
{
    return isLoggedIn() ? (int) $_SESSION['user_id'] : null;
}

function currentUserRole(): ?string
{
    return isLoggedIn() ? (string) $_SESSION['user_role'] : null;
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: ../admin/login.php');
        exit;
    }
}

function requireRole(string $role): void
{
    requireLogin();

    if (currentUserRole() !== $role) {
        http_response_code(403);
        exit('Access denied. You are not authorized to access this page.');
    }
}