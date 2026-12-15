<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$search = trim($_GET['search'] ?? '');

$filter = $_GET['filter'] ?? 'title';
$value = trim($_GET['value'] ?? '');

$allowedFilters = ['title', 'author', 'genre'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'title';
}

$filterConditions = [
    'title' => 'b.title LIKE :value',
    'author' => '
        EXISTS (
            SELECT 1
            FROM book_authors ba_filter
            INNER JOIN authors a_filter
                ON a_filter.id = ba_filter.author_id
            WHERE ba_filter.book_id = b.id
              AND (
                    a_filter.first_name LIKE :author_first_name
                    OR a_filter.last_name LIKE :author_last_name
                  )
        )
    ',
    'genre' => 'g.name LIKE :value',
];

$sql = '
    SELECT
        b.id,
        b.title,
        b.isbn,
        b.description,
        b.published_year,
        g.name AS genre_name,

        (
            SELECT GROUP_CONCAT(
                CONCAT(a.first_name, " ", a.last_name)
                ORDER BY a.last_name, a.first_name
                SEPARATOR ", "
            )
            FROM authors a
            INNER JOIN book_authors ba
                ON ba.author_id = a.id
            WHERE ba.book_id = b.id
        ) AS authors,

        (
            SELECT COUNT(*)
            FROM copies c_available
            WHERE c_available.book_id = b.id
              AND c_available.status = "available"
        ) AS available_copies,

        (
            SELECT COUNT(*)
            FROM copies c_all
            WHERE c_all.book_id = b.id
        ) AS all_copies

    FROM books b
    LEFT JOIN genres g ON g.id = b.genre_id
';

$params = [];

if ($value !== '') {
    $sql .= ' WHERE ' . $filterConditions[$filter];

    $likeValue = '%' . $value . '%';

    if ($filter === 'author') {
        $params['author_first_name'] = $likeValue;
        $params['author_last_name'] = $likeValue;
    } else {
        $params['value'] = $likeValue;
    }
}

$sql .= ' ORDER BY b.title ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$books = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Katalog książek</title>
</head>
<body>
    <header>
        <h1>Katalog książek</h1>

        <p>
            Zalogowano jako:
            <?= htmlspecialchars(currentUser()['first_name'], ENT_QUOTES, 'UTF-8') ?>
        </p>

        <nav>
            <?php if (
    currentUser()['role'] === 'user'
            ): ?>
                <a href="/library/user/UserDashboard.php">Strona główna</a>
            <?php endif; ?>

            <?php if (isLibrarian()): ?>
                <a href="/library/librarian/dashboard.php">Panel bibliotekarza</a>
            <?php endif; ?>

            <a href="/library/logout.php">Wyloguj się</a>
        </nav>
    </header>

    <main>
        <h2>Wyszukaj książkę</h2>

        <form method="get">
            <label for="filter">Filtruj po</label>
            
            <select id="filter" name="filter">
                <option value="title" <?= $filter === 'title' ? 'selected' : '' ?>>
                    Tytule
                </option>
                <option value="author" <?= $filter === 'author' ? 'selected' : '' ?>>
                    Autorze
                </option>
                <option value="genre" <?= $filter === 'genre' ? 'selected' : '' ?>>
                    Gatunku
                </option>
            </select>

            <label for="value">Szukana wartość</label>
                    <input
                        id="value"
                        type="search"
                        name="value"
                        value="<?= htmlspecialchars($value  , ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Wpisz szukaną wartość"
                    >

            <button type="submit">Szukaj</button>

            <?php if ($search !== ''): ?>
                <a href="/library/books.php">Wyczyść</a>
            <?php endif; ?>
        </form>

        <h2>Dostępne pozycje</h2>

        <?php if ($books === []): ?>
            <p>Nie znaleziono żadnych książek.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Tytuł</th>
                        <th>Autor</th>
                        <th>Gatunek</th>
                        <th>Dostępność</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($books as $book): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $book['authors'] ?? 'Autor nieuzupełniony',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $book['genre_name'] ?? 'Brak gatunku',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= (int) $book['available_copies'] ?>
                                /
                                <?= (int) $book['all_copies'] ?>
                            </td>

                            <td>
                                <a href="/library/user/book.php?id=<?= (int) $book['id'] ?>">
                                    Szczegóły
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>