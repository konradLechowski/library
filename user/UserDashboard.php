<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$user = currentUser();

if ($user['role'] !== 'user') {
    http_response_code(403);
    exit('Ta strona jest dostępna tylko dla użytkowników.');
}

if (!isset($_SESSION['user_dashboard_csrf_token'])) {
    $_SESSION['user_dashboard_csrf_token'] = bin2hex(random_bytes(32));
}

$reservationStatuses = [
    'pending' => 'Oczekuje na zatwierdzenie',
    'approved' => 'Zatwierdzona — oczekuje na odbiór',
    'cancelled' => 'Anulowana',
    'expired' => 'Wygasła',
    'fulfilled' => 'Zrealizowana',
];

$errors = [];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken)
        || !hash_equals($_SESSION['user_dashboard_csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';
    }

    if ($action === 'cancel_reservation' && $errors === []) {
        $reservationId = filter_input(
            INPUT_POST,
            'reservation_id',
            FILTER_VALIDATE_INT
        );

        if (!$reservationId) {
            $errors[] = 'Nie wybrano rezerwacji.';
        }

        if ($errors === []) {
            $cancelStatement = $pdo->prepare(
                '
                UPDATE reservations
                SET
                    status = "cancelled",
                    cancelled_at = NOW()
                WHERE id = :reservation_id
                  AND user_id = :user_id
                  AND status = "pending"
                '
            );

            $cancelStatement->execute([
                'reservation_id' => $reservationId,
                'user_id' => $user['id'],
            ]);

            if ($cancelStatement->rowCount() === 0) {
                $errors[] = 'Nie można anulować tej rezerwacji.';
            } else {
                header(
                    'Location: /library/user/dashboard.php?message=reservation_cancelled'
                );

                exit;
            }
        }
    }
}

if (isset($_GET['message'])) {
    if ($_GET['message'] === 'reservation_cancelled') {
        $message = 'Rezerwacja została anulowana.';
    }
}

$activeReservationsStatement = $pdo->prepare(
    '
    SELECT
        r.id,
        r.status,
        r.pickup_deadline,
        r.created_at,
        b.title,
        c.inventory_number
    FROM reservations r
    INNER JOIN books b ON b.id = r.book_id
    LEFT JOIN copies c ON c.id = r.copy_id
    WHERE r.user_id = :user_id
      AND r.status IN ("pending", "approved")
    ORDER BY r.pickup_deadline ASC
    '
);

$activeReservationsStatement->execute([
    'user_id' => $user['id'],
]);

$activeReservations = $activeReservationsStatement->fetchAll();

$activeLoansStatement = $pdo->prepare(
    '
    SELECT
        l.id,
        l.loaned_at,
        l.due_at,
        b.title,
        c.inventory_number
    FROM loans l
    INNER JOIN copies c ON c.id = l.copy_id
    INNER JOIN books b ON b.id = c.book_id
    WHERE l.user_id = :user_id
      AND l.returned_at IS NULL
    ORDER BY l.due_at ASC
    '
);

$activeLoansStatement->execute([
    'user_id' => $user['id'],
]);

$activeLoans = $activeLoansStatement->fetchAll();

$finishedReservationsStatement = $pdo->prepare(
    '
    SELECT
        r.status,
        r.pickup_deadline,
        r.created_at,
        b.title
    FROM reservations r
    INNER JOIN books b ON b.id = r.book_id
    WHERE r.user_id = :user_id
      AND r.status IN ("cancelled", "expired")
    ORDER BY r.created_at DESC
    LIMIT 10
    '
);

$finishedReservationsStatement->execute([
    'user_id' => $user['id'],
]);

$finishedReservations = $finishedReservationsStatement->fetchAll();

$loanHistoryStatement = $pdo->prepare(
    '
    SELECT
        l.loaned_at,
        l.due_at,
        l.returned_at,
        b.title,
        c.inventory_number
    FROM loans l
    INNER JOIN copies c ON c.id = l.copy_id
    INNER JOIN books b ON b.id = c.book_id
    WHERE l.user_id = :user_id
      AND l.returned_at IS NOT NULL
    ORDER BY l.returned_at DESC
    LIMIT 10
    '
);

$loanHistoryStatement->execute([
    'user_id' => $user['id'],
]);

$loanHistory = $loanHistoryStatement->fetchAll();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Moje konto</title>
</head>
<body>
    <header>
        <h1>Moje konto</h1>

        <p>
            Zalogowano jako:
            <?= htmlspecialchars(
                $user['first_name'] . ' ' . $user['last_name'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </p>

        <nav>
            <a href="/library/user/books.php">Katalog książek</a>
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

        <h2>Moje aktywne rezerwacje</h2>

        <?php if ($activeReservations === []): ?>
            <p>Nie masz aktywnych rezerwacji.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Książka</th>
                        <th>Termin odbioru</th>
                        <th>Egzemplarz</th>
                        <th>Status</th>
                        <th>Akcje</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($activeReservations as $reservation): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $reservation['title'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $reservation['pickup_deadline'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $reservation['inventory_number']
                                    ?? 'Jeszcze nieprzypisany',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $reservationStatuses[$reservation['status']],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?php if ($reservation['status'] === 'pending'): ?>
                                    <form method="post">
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="cancel_reservation"
                                        >

                                        <input
                                            type="hidden"
                                            name="reservation_id"
                                            value="<?= (int) $reservation['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars(
                                                $_SESSION['user_dashboard_csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                        >

                                        <button type="submit">
                                            Anuluj rezerwację
                                        </button>
                                    </form>
                                <?php else: ?>
                                    Oczekuje na odbiór.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2>Moje aktywne wypożyczenia</h2>

        <?php if ($activeLoans === []): ?>
            <p>Nie masz aktywnych wypożyczeń.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Książka</th>
                        <th>Egzemplarz</th>
                        <th>Data wypożyczenia</th>
                        <th>Termin zwrotu</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($activeLoans as $loan): ?>
                        <?php $isOverdue = $loan['due_at'] < date('Y-m-d'); ?>

                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $loan['title'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $loan['inventory_number'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $loan['loaned_at'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $loan['due_at'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= $isOverdue ? 'Po terminie' : 'W terminie' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2>Historia zwróconych książek</h2>

        <?php if ($loanHistory === []): ?>
            <p>Brak historii wypożyczeń.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Książka</th>
                        <th>Egzemplarz</th>
                        <th>Wypożyczono</th>
                        <th>Zwrócono</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($loanHistory as $loan): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $loan['title'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $loan['inventory_number'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $loan['loaned_at'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $loan['returned_at'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2>Historia anulowanych rezerwacji</h2>

        <?php if ($finishedReservations === []): ?>
            <p>Brak anulowanych lub wygasłych rezerwacji.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Książka</th>
                        <th>Termin odbioru</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($finishedReservations as $reservation): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $reservation['title'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $reservation['pickup_deadline'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $reservationStatuses[$reservation['status']],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>