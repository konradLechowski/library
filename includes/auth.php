<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user']);
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: /library/login.php');
        exit;
    }
}

function isLibrarian(): bool
{
    return isLoggedIn()
        && ($_SESSION['user']['role'] ?? '') === 'librarian';
}

function requireLibrarian(): void
{
    if (!isLibrarian()) {
        http_response_code(403);
        exit('Brak uprawnień do tej strony.');
    }
}