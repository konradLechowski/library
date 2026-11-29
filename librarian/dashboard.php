<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

requireLibrarian();

$user = currentUser();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Panel bibliotekarza</title>
</head>
<body>
    <h1>Panel bibliotekarza</h1>

    <p>
        Zalogowano jako:
        <?= htmlspecialchars(
            $user['first_name'] . ' ' . $user['last_name'],
            ENT_QUOTES,
            'UTF-8'
        ) ?>
    </p>

    <nav>
        <a href="/library/librarian/books.php">Zarządzaj książkami</a>
        <a href="/library/librarian/reservations.php">Rezerwacje</a>
        <a href="/library/librarian/loans.php">Wypożyczenia</a>
        <a href="/library/logout.php">Wyloguj się</a>
    </nav>
</body>
</html>