<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$user = currentUser();

if ($user['role'] !== 'user') {
    http_response_code(403);
    exit('Tylko użytkownik może rezerwować książki.');
}

$bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);

if (!$bookId) {
    $bookId = filter_input(INPUT_GET, 'book_id', FILTER_VALIDATE_INT);
}

if (!$bookId) {
    http_response_code(404);
    exit('Nie wybrano poprawnej książki.');
}

$bookStatement = $pdo->prepare(
    '
    SELECT
        b.id,
        b.title,
        (
            SELECT COUNT(*)
            FROM copies c
            WHERE c.book_id = b.id
              AND c.status = "available"
        ) AS available_copies
    FROM books b
    WHERE b.id = :book_id
    LIMIT 1
    '
);

$bookStatement->execute([
    'book_id' => $bookId,
]);

$book = $bookStatement->fetch();

if (!$book) {
    http_response_code(404);
    exit('Nie znaleziono książki.');
}

if (!isset($_SESSION['reservation_csrf_token'])) {
    $_SESSION['reservation_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = isset($_GET['success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $pickupDeadline = $_POST['pickup_deadline'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['reservation_csrf_token'], $token)
    ) {
        $errors[] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d', $pickupDeadline);
    $today = new DateTimeImmutable('today');

    if (
        !$date
        || $date->format('Y-m-d') !== $pickupDeadline
        || $date < $today
    ) {
        $errors[] = 'Wybierz dzisiejszy lub przyszły termin odbioru.';
    }

    if ((int) $book['available_copies'] < 1) {
        $errors[] = 'Ta książka nie ma obecnie dostępnych egzemplarzy.';
    }

    if ($errors === []) {
        $reservationStatement = $pdo->prepare(
            '
            SELECT id
            FROM reservations
            WHERE user_id = :user_id
              AND book_id = :book_id
              AND status IN ("pending", "approved")
            LIMIT 1
            '
        );

        $reservationStatement->execute([
            'user_id' => $user['id'],
            'book_id' => $bookId,
        ]);

        if ($reservationStatement->fetch()) {
            $errors[] = 'Masz już aktywną rezerwację tej książki.';
        }
    }

    if ($errors === []) {
        $createReservation = $pdo->prepare(
            '
            INSERT INTO reservations (
                user_id,
                book_id,
                pickup_deadline,
                status
            ) VALUES (
                :user_id,
                :book_id,
                :pickup_deadline,
                "pending"
            )
            '
        );

        $createReservation->execute([
            'user_id' => $user['id'],
            'book_id' => $bookId,
            'pickup_deadline' => $pickupDeadline,
        ]);

        unset($_SESSION['reservation_csrf_token']);

        header(
            'Location: /library/user/reservation.php?book_id='
            . $bookId
            . '&success=1'
        );

        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Rezerwacja książki</title>
</head>
<body>
    <header>
        <a href="/library/user/book.php?id=<?= (int) $book['id'] ?>">
            ← Wróć do szczegółów książki
        </a>

        <a href="/library/logout.php">Wyloguj się</a>
    </header>

    <main>
        <h1>Rezerwacja książki</h1>

        <h2><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?></h2>

        <p>
            Dostępne egzemplarze:
            <?= (int) $book['available_copies'] ?>
        </p>

        <?php if ($success): ?>
            <p>
                Rezerwacja została zapisana i oczekuje na zatwierdzenie
                przez bibliotekarza.
            </p>
        <?php endif; ?>

        <?php if ($errors !== []): ?>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!$success && (int) $book['available_copies'] > 0): ?>
            <form method="post">
                <input
                    type="hidden"
                    name="book_id"
                    value="<?= (int) $book['id'] ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['reservation_csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <label for="pickup_deadline">
                    Termin odbioru książki
                </label>

                <input
                    id="pickup_deadline"
                    type="date"
                    name="pickup_deadline"
                    min="<?= date('Y-m-d') ?>"
                    required
                >

                <br><br>

                <button type="submit">Zarezerwuj książkę</button>
            </form>
        <?php elseif (!$success): ?>
            <p>Nie można utworzyć rezerwacji, ponieważ brak dostępnych egzemplarzy.</p>
        <?php endif; ?>
    </main>
</body>
</html>