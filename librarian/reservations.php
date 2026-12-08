<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLibrarian();

if (!isset($_SESSION['reservations_csrf_token'])) {
    $_SESSION['reservations_csrf_token'] = bin2hex(random_bytes(32));
}

$statuses = [
    'pending' => 'Oczekuje na zatwierdzenie',
    'approved' => 'Zatwierdzona — oczekuje na odbiór',
    'cancelled' => 'Odrzucona lub anulowana',
    'expired' => 'Wygasła',
    'fulfilled' => 'Zrealizowana',
];

$errors = [];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reservationId = filter_input(
        INPUT_POST,
        'reservation_id',
        FILTER_VALIDATE_INT
    );

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken)
        || !hash_equals($_SESSION['reservations_csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';
    }

    if (!$reservationId) {
        $errors[] = 'Nie wybrano rezerwacji.';
    }

    /*
     * Odrzucenie rezerwacji oczekującej.
     */
    if ($action === 'reject' && $errors === []) {
        $rejectStatement = $pdo->prepare(
            '
            UPDATE reservations
            SET
                status = "cancelled",
                cancelled_at = NOW()
            WHERE id = :reservation_id
              AND status = "pending"
            '
        );

        $rejectStatement->execute([
            'reservation_id' => $reservationId,
        ]);

        if ($rejectStatement->rowCount() === 0) {
            $errors[] = 'Nie można odrzucić tej rezerwacji.';
        } else {
            header(
                'Location: /library/librarian/reservations.php?message=rejected'
            );

            exit;
        }
    }

    /*
     * Zatwierdzanie rezerwacji oraz przypisanie egzemplarza.
     */
    if ($action === 'approve' && $errors === []) {
        try {
            $pdo->beginTransaction();

            $reservationStatement = $pdo->prepare(
                '
                SELECT
                    id,
                    book_id,
                    pickup_deadline,
                    status
                FROM reservations
                WHERE id = :reservation_id
                FOR UPDATE
                '
            );

            $reservationStatement->execute([
                'reservation_id' => $reservationId,
            ]);

            $reservation = $reservationStatement->fetch();

            if (!$reservation) {
                throw new RuntimeException('Rezerwacja nie istnieje.');
            }

            if ($reservation['status'] !== 'pending') {
                throw new RuntimeException(
                    'Ta rezerwacja została już obsłużona.'
                );
            }

            $pickupDeadline = new DateTimeImmutable(
                $reservation['pickup_deadline']
            );

            $today = new DateTimeImmutable('today');

            if ($pickupDeadline < $today) {
                throw new RuntimeException(
                    'Termin odbioru tej rezerwacji już minął.'
                );
            }

            $copyStatement = $pdo->prepare(
                '
                SELECT id
                FROM copies
                WHERE book_id = :book_id
                  AND status = "available"
                ORDER BY id ASC
                LIMIT 1
                FOR UPDATE
                '
            );

            $copyStatement->execute([
                'book_id' => $reservation['book_id'],
            ]);

            $copy = $copyStatement->fetch();

            if (!$copy) {
                throw new RuntimeException(
                    'Brak dostępnego egzemplarza tej książki.'
                );
            }

            $reserveCopyStatement = $pdo->prepare(
                '
                UPDATE copies
                SET status = "reserved"
                WHERE id = :copy_id
                '
            );

            $reserveCopyStatement->execute([
                'copy_id' => $copy['id'],
            ]);

            $approveReservationStatement = $pdo->prepare(
                '
                UPDATE reservations
                SET
                    copy_id = :copy_id,
                    status = "approved",
                    approved_at = NOW(),
                    approved_by = :librarian_id
                WHERE id = :reservation_id
                '
            );

            $approveReservationStatement->execute([
                'copy_id' => $copy['id'],
                'librarian_id' => currentUser()['id'],
                'reservation_id' => $reservationId,
            ]);

            $pdo->commit();

            header(
                'Location: /library/librarian/reservations.php?message=approved'
            );

            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $exception->getMessage();
        }
    }
}

if (isset($_GET['message'])) {
    if ($_GET['message'] === 'approved') {
        $message = 'Rezerwacja została zatwierdzona, a egzemplarz oznaczono jako zarezerwowany.';
    }

    if ($_GET['message'] === 'rejected') {
        $message = 'Rezerwacja została odrzucona.';
    }
}

$selectedStatus = $_GET['status'] ?? '';

if (!array_key_exists($selectedStatus, $statuses)) {
    $selectedStatus = '';
}

$sql = '
    SELECT
        r.id,
        r.status,
        r.pickup_deadline,
        r.created_at,
        r.approved_at,
        b.title,
        u.first_name,
        u.last_name,
        c.inventory_number,
        approver.first_name AS librarian_first_name,
        approver.last_name AS librarian_last_name

    FROM reservations r
    INNER JOIN books b ON b.id = r.book_id
    INNER JOIN users u ON u.id = r.user_id
    LEFT JOIN copies c ON c.id = r.copy_id
    LEFT JOIN users approver ON approver.id = r.approved_by
';

$params = [];

if ($selectedStatus !== '') {
    $sql .= ' WHERE r.status = :status';
    $params['status'] = $selectedStatus;
}

$sql .= '
    ORDER BY
        CASE r.status
            WHEN "pending" THEN 1
            WHEN "approved" THEN 2
            WHEN "expired" THEN 3
            WHEN "fulfilled" THEN 4
            WHEN "cancelled" THEN 5
        END,
        r.created_at ASC
';

$reservationsStatement = $pdo->prepare($sql);
$reservationsStatement->execute($params);

$reservations = $reservationsStatement->fetchAll();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Rezerwacje</title>
</head>
<body>
    <header>
        <h1>Rezerwacje</h1>

        <nav>
            <a href="/library/librarian/dashboard.php">Panel bibliotekarza</a>
            <a href="/library/librarian/loans.php">Wypożyczenia</a>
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

        <h2>Filtr statusu</h2>

        <form method="get">
            <label for="status">Status</label>

            <select id="status" name="status">
                <option value="">Wszystkie rezerwacje</option>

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
            <a href="/library/librarian/reservations.php">Wyczyść</a>
        </form>

        <h2>Lista rezerwacji</h2>

        <?php if ($reservations === []): ?>
            <p>Brak rezerwacji.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Użytkownik</th>
                        <th>Książka</th>
                        <th>Termin odbioru</th>
                        <th>Egzemplarz</th>
                        <th>Status</th>
                        <th>Akcje</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($reservations as $reservation): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $reservation['first_name']
                                    . ' '
                                    . $reservation['last_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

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
                                    ?? 'Nieprzypisany',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $statuses[$reservation['status']],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?php if ($reservation['status'] === 'pending'): ?>
                                    <form method="post">
                                        <input
                                            type="hidden"
                                            name="reservation_id"
                                            value="<?= (int) $reservation['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars(
                                                $_SESSION['reservations_csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="action"
                                            value="approve"
                                        >
                                            Zatwierdź
                                        </button>

                                        <button
                                            type="submit"
                                            name="action"
                                            value="reject"
                                        >
                                            Odrzuć
                                        </button>
                                    </form>
                                <?php elseif ($reservation['status'] === 'approved'): ?>
                                    Oczekuje na wydanie książki.
                                <?php else: ?>
                                    Brak dostępnych akcji.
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