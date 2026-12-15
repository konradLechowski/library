<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$bookId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookId) {
    http_response_code(404);
    exit('Nie wybrano poprawnej książki.');
}

$bookStatement = $pdo->prepare(
    '
    SELECT
        b.id,
        b.title,
        b.isbn,
        b.description,
        b.published_year,
        g.name AS genre_name
    FROM books b
    LEFT JOIN genres g ON g.id = b.genre_id
    WHERE b.id = :book_id
    LIMIT 1
    '
);

$bookStatement->execute(['book_id' => $bookId]);
$book = $bookStatement->fetch();

if (!$book) {
    http_response_code(404);
    exit('Nie znaleziono książki.');
}

$authorsStatement = $pdo->prepare(
    '
    SELECT a.first_name, a.last_name
    FROM authors a
    INNER JOIN book_authors ba ON ba.author_id = a.id
    WHERE ba.book_id = :book_id
    ORDER BY a.last_name, a.first_name
    '
);

$authorsStatement->execute(['book_id' => $bookId]);
$authors = $authorsStatement->fetchAll();

$copiesStatement = $pdo->prepare(
    '
    SELECT
        COUNT(*) AS all_copies,
        COUNT(CASE WHEN status = "available" THEN 1 END) AS available_copies
    FROM copies
    WHERE book_id = :book_id
    '
);

$copiesStatement->execute(['book_id' => $bookId]);
$copies = $copiesStatement->fetch();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?></title>
</head>
<body>
    <header>
        <a href="/library/user/books.php">← Wróć do katalogu</a>
        <a href="/library/logout.php">Wyloguj się</a>
    </header>

    <main>
        <h1><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?></h1>

        <p>
            <strong>Autor:</strong>

            <?php if ($authors === []): ?>
                Autor nieuzupełniony
            <?php else: ?>
                <?php foreach ($authors as $index => $author): ?>
                    <?= $index > 0 ? ', ' : '' ?>
                    <?= htmlspecialchars(
                        $author['first_name'] . ' ' . $author['last_name'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </p>

        <p>
            <strong>Gatunek:</strong>
            <?= htmlspecialchars($book['genre_name'] ?? 'Brak gatunku', ENT_QUOTES, 'UTF-8') ?>
        </p>

        <p>
            <strong>Rok wydania:</strong>
            <?= $book['published_year'] !== null ? (int) $book['published_year'] : 'Brak danych' ?>
        </p>

        <p>
            <strong>ISBN:</strong>
            <?= htmlspecialchars($book['isbn'] ?? 'Brak danych', ENT_QUOTES, 'UTF-8') ?>
        </p>

        <p>
            <strong>Opis:</strong><br>
            <?= nl2br(htmlspecialchars($book['description'] ?? 'Brak opisu.', ENT_QUOTES, 'UTF-8')) ?>
        </p>

        <h2>Dostępność</h2>

        <p>
            Dostępne egzemplarze:
            <strong><?= (int) $copies['available_copies'] ?></strong>
            z <?= (int) $copies['all_copies'] ?>.
        </p>

        <?php if (
            currentUser()['role'] === 'user'
            && (int) $copies['available_copies'] > 0
        ): ?>
            <a href="/library/user/reservation.php?book_id=<?= (int) $book['id'] ?>">
                Zarezerwuj książkę
            </a>
        <?php elseif ((int) $copies['available_copies'] === 0): ?>
            <p>Obecnie nie ma dostępnych egzemplarzy.</p>
        <?php endif; ?>
    </main>
</body>
</html>