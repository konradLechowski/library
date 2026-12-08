<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLibrarian();

if (!isset($_SESSION['copies_csrf_token'])) {
    $_SESSION['copies_csrf_token'] = bin2hex(random_bytes(32));
}

$statuses = [
    'available' => 'Dostępny',
    'reserved' => 'Zarezerwowany',
    'loaned' => 'Wypożyczony',
    'lost' => 'Zagubiony',
    'damaged' => 'Uszkodzony',
];

$maintenanceStatuses = [
    'available' => 'Dostępny',
    'lost' => 'Zagubiony',
    'damaged' => 'Uszkodzony',
];

$errors = [];
$message = '';

function generateInventoryPrefix(string $title): string
{
    $asciiTitle = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title);

    if ($asciiTitle === false) {
        return 'K';
    }

    $asciiTitle = strtoupper($asciiTitle);

    if (preg_match('/[A-Z0-9]/', $asciiTitle, $match)) {
        return $match[0];
    }

    return 'K';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken)
        || !hash_equals($_SESSION['copies_csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';
    }

    /*
     * Dodawanie nowego egzemplarza.
     */
    if ($action === 'add_copy' && $errors === []) {
        $bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);


        if (!$bookId) {
            $errors[] = 'Wybierz książkę.';
        }

        if ($errors === []) {
            $bookStatement = $pdo->prepare(
                'SELECT id, title 
                FROM books 
                WHERE id = :book_id
                LIMIT 1'
            );

            $bookStatement->execute([
                'book_id' => $bookId,
            ]);

            $book = $bookStatement->fetch();

            if (!$book) {
                $errors[] = 'Wybrana książka nie istnieje.';
            }
        }

       
    if ($errors === []) {
        $prefix = generateInventoryPrefix($book['title']);

        $lastNumberStatement = $pdo->prepare(
            '
            SELECT COALESCE(
                MAX(
                    CAST(
                        SUBSTRING_INDEX(inventory_number, "-", -1)
                        AS UNSIGNED
                    )
                ),
                0
            ) AS last_number
            FROM copies
            WHERE inventory_number REGEXP :inventory_pattern
            '
        );

        $lastNumberStatement->execute([
            'inventory_pattern' => '^' . $prefix . '-[0-9]+$',
        ]);

        $lastNumber = (int) $lastNumberStatement->fetch()['last_number'];
        $nextNumber = $lastNumber + 1;

        $inventoryNumber = sprintf(
            '%s-%03d',
            $prefix,
            $nextNumber
        );

        $createCopyStatement = $pdo->prepare(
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

        $createCopyStatement->execute([
            'book_id' => $bookId,
            'inventory_number' => $inventoryNumber,
        ]);

        header(
            'Location: /library/librarian/copies.php?message=copy_created'
        );

        exit;
        }   
    }

    /*
     * Zmiana statusu egzemplarza.
     */
    if ($action === 'change_status' && $errors === []) {
        $copyId = filter_input(INPUT_POST, 'copy_id', FILTER_VALIDATE_INT);
        $newStatus = $_POST['status'] ?? '';

        if (!$copyId) {
            $errors[] = 'Nie wybrano egzemplarza.';
        }

        if (!array_key_exists($newStatus, $maintenanceStatuses)) {
            $errors[] = 'Wybrano niepoprawny status.';
        }

        if ($errors === []) {
            $copyStatement = $pdo->prepare(
                '
                SELECT id, status
                FROM copies
                WHERE id = :copy_id
                LIMIT 1
                '
            );

            $copyStatement->execute([
                'copy_id' => $copyId,
            ]);

            $copy = $copyStatement->fetch();

            if (!$copy) {
                $errors[] = 'Egzemplarz nie istnieje.';
            } elseif (
                $copy['status'] === 'reserved'
                || $copy['status'] === 'loaned'
            ) {
                $errors[] = 'Nie można ręcznie zmienić statusu zarezerwowanego lub wypożyczonego egzemplarza.';
            }
        }

        if ($errors === []) {
            $updateStatement = $pdo->prepare(
                '
                UPDATE copies
                SET status = :status
                WHERE id = :copy_id
                '
            );

            $updateStatement->execute([
                'status' => $newStatus,
                'copy_id' => $copyId,
            ]);

            header(
                'Location: /library/librarian/copies.php?message=status_changed'
            );

            exit;
        }
    }
}

if (isset($_GET['message'])) {
    if ($_GET['message'] === 'copy_created') {
        $message = 'Nowy egzemplarz został dodany.';
    }

    if ($_GET['message'] === 'status_changed') {
        $message = 'Status egzemplarza został zmieniony.';
    }
}

$booksStatement = $pdo->query(
    '
    SELECT id, title
    FROM books
    ORDER BY title ASC
    '
);

$books = $booksStatement->fetchAll();

$selectedBookId = filter_input(INPUT_GET, 'book_id', FILTER_VALIDATE_INT) ?: 0;
$selectedStatus = $_GET['status'] ?? '';

if (!array_key_exists($selectedStatus, $statuses)) {
    $selectedStatus = '';
}

$sql = '
    SELECT
        c.id,
        c.inventory_number,
        c.status,
        c.created_at,
        b.id AS book_id,
        b.title,

        (
            SELECT GROUP_CONCAT(
                CONCAT(a.first_name, " ", a.last_name)
                ORDER BY a.last_name, a.first_name
                SEPARATOR ", "
            )
            FROM authors a
            INNER JOIN book_authors ba ON ba.author_id = a.id
            WHERE ba.book_id = b.id
        ) AS authors

    FROM copies c
    INNER JOIN books b ON b.id = c.book_id
    WHERE 1 = 1
';

$params = [];

if ($selectedBookId > 0) {
    $sql .= ' AND c.book_id = :book_id';
    $params['book_id'] = $selectedBookId;
}

if ($selectedStatus !== '') {
    $sql .= ' AND c.status = :status';
    $params['status'] = $selectedStatus;
}

$sql .= ' ORDER BY b.title ASC, c.inventory_number ASC';

$copiesStatement = $pdo->prepare($sql);
$copiesStatement->execute($params);

$copies = $copiesStatement->fetchAll();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Zarządzanie egzemplarzami</title>
</head>
<body>
    <header>
        <h1>Zarządzanie egzemplarzami</h1>

        <nav>
            <a href="/library/librarian/dashboard.php">Panel bibliotekarza</a>
            <a href="/library/librarian/books.php">Książki</a>
            <a href="/library/librarian/copies.php">Egzemplarze</a>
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

        <h2>Dodaj egzemplarz</h2>

        <form method="post">
            <input type="hidden" name="action" value="add_copy">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['copies_csrf_token'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label for="book_id">Książka *</label>

            <select id="book_id" name="book_id" required>
                <option value="">Wybierz książkę</option>

                <?php foreach ($books as $book): ?>
                    <option value="<?= (int) $book['id'] ?>">
                        <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <br><br>
            <p>
                Numer inwentarzowy zostanie utworzony automatycznie,
                np. <strong>W-003</strong>.
            </p>
            <br><br>

            <button type="submit">Dodaj egzemplarz</button>
        </form>

        <hr>

        <h2>Filtruj egzemplarze</h2>

        <form method="get">
            <label for="filter_book_id">Książka</label>

            <select id="filter_book_id" name="book_id">
                <option value="">Wszystkie książki</option>

                <?php foreach ($books as $book): ?>
                    <option
                        value="<?= (int) $book['id'] ?>"
                        <?= $selectedBookId === (int) $book['id'] ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="filter_status">Status</label>

            <select id="filter_status" name="status">
                <option value="">Wszystkie statusy</option>

                <?php foreach ($statuses as $statusValue => $statusLabel): ?>
                    <option
                        value="<?= htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8') ?>"
                        <?= $selectedStatus === $statusValue ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Filtruj</button>
            <a href="/library/librarian/copies.php">Wyczyść</a>
        </form>

        <hr>

        <h2>Lista egzemplarzy</h2>

        <?php if ($copies === []): ?>
            <p>Nie znaleziono egzemplarzy.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Numer inwentarzowy</th>
                        <th>Książka</th>
                        <th>Autor</th>
                        <th>Status</th>
                        <th>Zmień status</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($copies as $copy): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $copy['inventory_number'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $copy['title'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $copy['authors'] ?? 'Brak autora',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $statuses[$copy['status']],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?php if (
                                    $copy['status'] === 'reserved'
                                    || $copy['status'] === 'loaned'
                                ): ?>
                                    Zmiana statusu przez obsługę rezerwacji lub zwrotu.
                                <?php else: ?>
                                    <form method="post">
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="change_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="copy_id"
                                            value="<?= (int) $copy['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars(
                                                $_SESSION['copies_csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                        >

                                        <select name="status">
                                            <?php foreach (
                                                $maintenanceStatuses as $statusValue => $statusLabel
                                            ): ?>
                                                <option
                                                    value="<?= htmlspecialchars(
                                                        $statusValue,
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>"
                                                    <?= $copy['status'] === $statusValue
                                                        ? 'selected'
                                                        : '' ?>
                                                >
                                                    <?= htmlspecialchars(
                                                        $statusLabel,
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button type="submit">Zapisz</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>