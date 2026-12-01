<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLibrarian();

if (!isset($_SESSION['librarian_books_csrf'])) {
    $_SESSION['librarian_books_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$message = '';

$genresStatement = $pdo->query(
    'SELECT id, name FROM genres ORDER BY name ASC'
);

$genres = $genresStatement->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken)
        || !hash_equals($_SESSION['librarian_books_csrf'], $csrfToken)
    ) {
        $errors[] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';
    }

    /*
    * Dodawanie nowego gatunku.
    */
    if ($action === 'add_genre' && $errors === []) {
        $genreName = trim($_POST['genre_name'] ?? '');

        if ($genreName === '') {
            $errors[] = 'Nazwa gatunku jest wymagana.';
        }

        if ($errors === []) {
            $genreCheck = $pdo->prepare(
                '
                SELECT id
                FROM genres
                WHERE name = :name
                LIMIT 1
                '
            );

            $genreCheck->execute([
                'name' => $genreName,
            ]);

            if ($genreCheck->fetch()) {
                $errors[] = 'Taki gatunek już istnieje.';
            }
        }

        if ($errors === []) {
            $createGenre = $pdo->prepare(
                'INSERT INTO genres (name) VALUES (:name)'
            );

            $createGenre->execute([
                'name' => $genreName,
            ]);

            header(
                'Location: /library/librarian/books.php?message=genre_created'
            );

            exit;
        }
}
    /*
     * Dodawanie książki, autora oraz powiązania książki z autorem.
     */
    
    if ($action === 'add_book' && $errors === []) {
        $title = trim($_POST['title'] ?? '');
        $isbn = trim($_POST['isbn'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $publishedYear = filter_input(
            INPUT_POST,
            'published_year',
            FILTER_VALIDATE_INT
        );

        $genreId = filter_input(INPUT_POST, 'genre_id', FILTER_VALIDATE_INT);

        $authorFirstName = trim($_POST['author_first_name'] ?? '');
        $authorLastName = trim($_POST['author_last_name'] ?? '');

        if ($title === '') {
            $errors[] = 'Tytuł książki jest wymagany.';
        }

        if ($authorFirstName === '') {
            $errors[] = 'Imię autora jest wymagane.';
        }

        if ($authorLastName === '') {
            $errors[] = 'Nazwisko autora jest wymagane.';
        }

        if ($publishedYear !== false && $publishedYear !== null) {
            if ($publishedYear < 1000 || $publishedYear > (int) date('Y')) {
                $errors[] = 'Podaj poprawny rok wydania.';
            }
        }

        if ($genreId) {
            $genreCheck = $pdo->prepare(
                'SELECT id FROM genres WHERE id = :genre_id'
            );

            $genreCheck->execute(['genre_id' => $genreId]);

            if (!$genreCheck->fetch()) {
                $errors[] = 'Wybrany gatunek nie istnieje.';
            }
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $findAuthor = $pdo->prepare(
                    '
                    SELECT id
                    FROM authors
                    WHERE first_name = :first_name
                      AND last_name = :last_name
                    LIMIT 1
                    '
                );

                $findAuthor->execute([
                    'first_name' => $authorFirstName,
                    'last_name' => $authorLastName,
                ]);

                $author = $findAuthor->fetch();

                if ($author) {
                    $authorId = (int) $author['id'];
                } else {
                    $createAuthor = $pdo->prepare(
                        '
                        INSERT INTO authors (first_name, last_name)
                        VALUES (:first_name, :last_name)
                        '
                    );

                    $createAuthor->execute([
                        'first_name' => $authorFirstName,
                        'last_name' => $authorLastName,
                    ]);

                    $authorId = (int) $pdo->lastInsertId();
                }

                $createBook = $pdo->prepare(
                    '
                    INSERT INTO books (
                        title,
                        isbn,
                        genre_id,
                        description,
                        published_year
                    ) VALUES (
                        :title,
                        :isbn,
                        :genre_id,
                        :description,
                        :published_year
                    )
                    '
                );

                $createBook->execute([
                    'title' => $title,
                    'isbn' => $isbn !== '' ? $isbn : null,
                    'genre_id' => $genreId ?: null,
                    'description' => $description !== '' ? $description : null,
                    'published_year' => $publishedYear ?: null,
                ]);

                $bookId = (int) $pdo->lastInsertId();

                $linkBookAndAuthor = $pdo->prepare(
                    '
                    INSERT INTO book_authors (book_id, author_id)
                    VALUES (:book_id, :author_id)
                    '
                );

                $linkBookAndAuthor->execute([
                    'book_id' => $bookId,
                    'author_id' => $authorId,
                ]);

                $pdo->commit();

                header(
                    'Location: /library/librarian/books.php?message=book_created'
                );

                exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $errors[] = 'Nie udało się dodać książki.';
            }
        }
    }

    /*
     * Dodawanie fizycznego egzemplarza do istniejącej książki.
     */
    if ($action === 'add_copy' && $errors === []) {
        $bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);
        $inventoryNumber = trim($_POST['inventory_number'] ?? '');

        if (!$bookId) {
            $errors[] = 'Wybierz książkę.';
        }

        if ($inventoryNumber === '') {
            $errors[] = 'Numer inwentarzowy jest wymagany.';
        }

        if ($errors === []) {
            $bookCheck = $pdo->prepare(
                'SELECT id FROM books WHERE id = :book_id'
            );

            $bookCheck->execute(['book_id' => $bookId]);

            if (!$bookCheck->fetch()) {
                $errors[] = 'Wybrana książka nie istnieje.';
            }
        }

        if ($errors === []) {
            $copyCheck = $pdo->prepare(
                '
                SELECT id
                FROM copies
                WHERE inventory_number = :inventory_number
                LIMIT 1
                '
            );

            $copyCheck->execute([
                'inventory_number' => $inventoryNumber,
            ]);

            if ($copyCheck->fetch()) {
                $errors[] = 'Egzemplarz o tym numerze inwentarzowym już istnieje.';
            }
        }

        if ($errors === []) {
            $createCopy = $pdo->prepare(
                '
                INSERT INTO copies (
                    book_id,
                    inventory_number,
                    status
                ) VALUES (
                    :book_id,
                    :inventory_number,
                    "available"
                )
                '
            );

            $createCopy->execute([
                'book_id' => $bookId,
                'inventory_number' => $inventoryNumber,
            ]);

            header(
                'Location: /library/librarian/books.php?message=copy_created'
            );

            exit;
        }
    }
}

if (isset($_GET['message'])) {

    if ($_GET['message'] === 'genre_created') {
        $message = 'Gatunek został dodany.';
    }
    
    if ($_GET['message'] === 'book_created') {
        $message = 'Książka została dodana.';
    }

    if ($_GET['message'] === 'copy_created') {
        $message = 'Egzemplarz został dodany.';
    }
}

$booksStatement = $pdo->query(
    '
    SELECT
        b.id,
        b.title,
        b.isbn,
        g.name AS genre_name,

        (
            SELECT GROUP_CONCAT(
                CONCAT(a.first_name, " ", a.last_name)
                ORDER BY a.last_name, a.first_name
                SEPARATOR ", "
            )
            FROM authors a
            INNER JOIN book_authors ba ON ba.author_id = a.id
            WHERE ba.book_id = b.id
        ) AS authors,

        (
            SELECT COUNT(*)
            FROM copies c
            WHERE c.book_id = b.id
        ) AS all_copies,

        (
            SELECT COUNT(*)
            FROM copies c
            WHERE c.book_id = b.id
              AND c.status = "available"
        ) AS available_copies

    FROM books b
    LEFT JOIN genres g ON g.id = b.genre_id
    ORDER BY b.title ASC
    '
);

$books = $booksStatement->fetchAll();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Zarządzanie książkami</title>
</head>
<body>
    <header>
        <h1>Zarządzanie książkami</h1>

        <nav>
            <a href="/library/librarian/dashboard.php">Panel bibliotekarza</a>
            <a href="/library/books.php">Katalog użytkownika</a>
            <a href="/library/logout.php">Wyloguj się</a>
        </nav>
    </header>

    <main>
        <?php if ($message !== ''): ?>
            <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if ($errors !== []): ?>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h2>Dodaj gatunek</h2>

        <form method="post">
            <input type="hidden" name="action" value="add_genre">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['librarian_books_csrf'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label for="genre_name">Nazwa gatunku *</label>

            <input
                id="genre_name"
                type="text"
                name="genre_name"
                placeholder="np. Biografia"
                required
            >

            <button type="submit">Dodaj gatunek</button>
        </form>

        <hr>

        <h2>Dodaj książkę</h2>

        <form method="post">
            <input type="hidden" name="action" value="add_book">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['librarian_books_csrf'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label for="title">Tytuł *</label>
            <input id="title" type="text" name="title" required>

            <br><br>

            <label for="author_first_name">Imię autora *</label>
            <input
                id="author_first_name"
                type="text"
                name="author_first_name"
                required
            >

            <br><br>

            <label for="author_last_name">Nazwisko autora *</label>
            <input
                id="author_last_name"
                type="text"
                name="author_last_name"
                required
            >

            <br><br>

            <label for="genre_id">Gatunek</label>

            <select id="genre_id" name="genre_id">
                <option value="">Wybierz gatunek</option>

                <?php foreach ($genres as $genre): ?>
                    <option value="<?= (int) $genre['id'] ?>">
                        <?= htmlspecialchars($genre['name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <br><br>

            <label for="isbn">ISBN</label>
            <input id="isbn" type="text" name="isbn">

            <br><br>

            <label for="published_year">Rok wydania</label>
            <input
                id="published_year"
                type="number"
                name="published_year"
                min="1000"
                max="<?= (int) date('Y') ?>"
            >

            <br><br>

            <label for="description">Opis</label>

            <br>

            <textarea
                id="description"
                name="description"
                rows="5"
                cols="50"
            ></textarea>

            <br><br>

            <button type="submit">Dodaj książkę</button>
        </form>

        <hr>

        <h2>Dodaj egzemplarz</h2>

        <form method="post">
            <input type="hidden" name="action" value="add_copy">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['librarian_books_csrf'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label for="book_id">Książka *</label>

            <select id="book_id" name="book_id" required>
                <option value="">Wybierz książkę</option>

                <?php foreach ($books as $book): ?>
                    <option value="<?= (int) $book['id'] ?>">
                        <?= htmlspecialchars(
                            $book['title'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <br><br>

            <label for="inventory_number">Numer inwentarzowy *</label>

            <input
                id="inventory_number"
                type="text"
                name="inventory_number"
                placeholder="np. W-003"
                required
            >

            <br><br>

            <button type="submit">Dodaj egzemplarz</button>
        </form>

        <hr>

        <h2>Lista książek</h2>

        <?php if ($books === []): ?>
            <p>Brak książek w bazie.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Tytuł</th>
                        <th>Autor</th>
                        <th>Gatunek</th>
                        <th>ISBN</th>
                        <th>Dostępne egzemplarze</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($books as $book): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $book['title'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $book['authors'] ?? 'Brak autora',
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
                                <?= htmlspecialchars(
                                    $book['isbn'] ?? 'Brak ISBN',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= (int) $book['available_copies'] ?>
                                /
                                <?= (int) $book['all_copies'] ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>