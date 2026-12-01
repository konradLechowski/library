<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireLogin();

$user = currentUser();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Biblioteka</title>
</head>
<body>
    <h1>
        Witaj,
        <?= htmlspecialchars($user['first_name'], ENT_QUOTES, 'UTF-8') ?>
    </h1>

    <p>Twoja rola: <?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?></p>

    <a href="/library/books.php">Przeglądaj katalog książek</a>
    <a href="/library/logout.php">Wyloguj się</a>
</body>
</html>