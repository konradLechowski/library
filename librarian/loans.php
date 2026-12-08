<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLibrarian();

if (!isset($_SESSION['loans_csrf_token'])) {
    $_SESSION['loans_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken)
        || !hash_equals($_SESSION['loans_csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';
    }

    /*
     * Wydanie książki użytkownikowi.
     */
    if ($action === 'issue_loan' && $errors === []) {
        $reservationId = filter_input(
            INPUT_POST,
            'reservation_id',
            FILTER_VALIDATE_INT
        );

        $dueAt = $_POST['due_at'] ?? '';
        $dueDate = DateTimeImmutable::createFromFormat('Y-m-d', $dueAt);
        $today = new DateTimeImmutable('today');

        if (!$reservationId) {
            $errors[] = 'Nie wybrano rezerwacji.';
        }

        if (
            !$dueDate
            || $dueDate->format('Y-m-d') !== $dueAt
            || $dueDate < $today
        ) {
            $errors[] = 'Podaj poprawny termin zwrotu.';
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $reservationStatement = $pdo->prepare(
                    '
                    SELECT
                        id,
                        user_id,
                        copy_id,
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

                if ($reservation['status'] !== 'approved') {
                    throw new RuntimeException(
                        'Ta rezerwacja nie oczekuje na wydanie książki.'
                    );
                }

                if (!$reservation['copy_id']) {
                    throw new RuntimeException(
                        'Rezerwacja nie ma przypisanego egzemplarza.'
                    );
                }

                $pickupDeadline = new DateTimeImmutable(
                    $reservation['pickup_deadline']
                );

                if ($pickupDeadline < $today) {
                    throw new RuntimeException(
                        'Termin odbioru rezerwacji już minął.'
                    );
                }

                $copyStatement = $pdo->prepare(
                    '
                    SELECT id, status
                    FROM copies
                    WHERE id = :copy_id
                    FOR UPDATE
                    '
                );

                $copyStatement->execute([
                    'copy_id' => $reservation['copy_id'],
                ]);

                $copy = $copyStatement->fetch();

                if (!$copy || $copy['status'] !== 'reserved') {
                    throw new RuntimeException(
                        'Przypisany egzemplarz nie jest zarezerwowany.'
                    );
                }

                $createLoanStatement = $pdo->prepare(
                    '
                    INSERT INTO loans (
                        reservation_id,
                        copy_id,
                        user_id,
                        due_at,
                        issued_by
                    ) VALUES (
                        :reservation_id,
                        :copy_id,
                        :user_id,
                        :due_at,
                        :issued_by
                    )
                    '
                );

                $createLoanStatement->execute([
                    'reservation_id' => $reservation['id'],
                    'copy_id' => $reservation['copy_id'],
                    'user_id' => $reservation['user_id'],
                    'due_at' => $dueAt,
                    'issued_by' => currentUser()['id'],
                ]);

                $updateCopyStatement = $pdo->prepare(
                    '
                    UPDATE copies
                    SET status = "loaned"
                    WHERE id = :copy_id
                    '
                );

                $updateCopyStatement->execute([
                    'copy_id' => $reservation['copy_id'],
                ]);

                $updateReservationStatement = $pdo->prepare(
                    '
                    UPDATE reservations
                    SET status = "fulfilled"
                    WHERE id = :reservation_id
                    '
                );

                $updateReservationStatement->execute([
                    'reservation_id' => $reservation['id'],
                ]);

                $pdo->commit();

                header(
                    'Location: /library/librarian/loans.php?message=issued'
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

    /*
    * Anulowanie rezerwacji, której termin odbioru minął.
    */
    if ($action === 'expire_reservation' && $errors === []) {
        $reservationId = filter_input(
            INPUT_POST,
            'reservation_id',
            FILTER_VALIDATE_INT
        );

        if (!$reservationId) {
            $errors[] = 'Nie wybrano rezerwacji.';
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $reservationStatement = $pdo->prepare(
                    '
                    SELECT
                        id,
                        copy_id,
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

                if ($reservation['status'] !== 'approved') {
                    throw new RuntimeException(
                        'Ta rezerwacja nie oczekuje na wydanie książki.'
                    );
                }

                $pickupDeadline = new DateTimeImmutable(
                    $reservation['pickup_deadline']
                );

                $today = new DateTimeImmutable('today');

                if ($pickupDeadline >= $today) {
                    throw new RuntimeException(
                        'Termin odbioru tej rezerwacji jeszcze nie minął.'
                    );
                }

                if (!$reservation['copy_id']) {
                    throw new RuntimeException(
                        'Rezerwacja nie ma przypisanego egzemplarza.'
                    );
                }

                $releaseCopyStatement = $pdo->prepare(
                    '
                    UPDATE copies
                    SET status = "available"
                    WHERE id = :copy_id
                    AND status = "reserved"
                    '
                );

                $releaseCopyStatement->execute([
                    'copy_id' => $reservation['copy_id'],
                ]);

                if ($releaseCopyStatement->rowCount() === 0) {
                    throw new RuntimeException(
                        'Nie można zwolnić przypisanego egzemplarza.'
                    );
                }

                $expireReservationStatement = $pdo->prepare(
                    '
                    UPDATE reservations
                    SET
                        status = "expired",
                        cancelled_at = NOW()
                    WHERE id = :reservation_id
                    '
                );

                $expireReservationStatement->execute([
                    'reservation_id' => $reservation['id'],
                ]);

                $pdo->commit();

                header(
                    'Location: /library/librarian/loans.php?message=expired'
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

    /*
     * Rejestracja zwrotu książki.
     */
    if ($action === 'return_loan' && $errors === []) {
        $loanId = filter_input(INPUT_POST, 'loan_id', FILTER_VALIDATE_INT);

        if (!$loanId) {
            $errors[] = 'Nie wybrano wypożyczenia.';
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $loanStatement = $pdo->prepare(
                    '
                    SELECT
                        id,
                        copy_id,
                        returned_at
                    FROM loans
                    WHERE id = :loan_id
                    FOR UPDATE
                    '
                );

                $loanStatement->execute([
                    'loan_id' => $loanId,
                ]);

                $loan = $loanStatement->fetch();

                if (!$loan) {
                    throw new RuntimeException(
                        'Wypożyczenie nie istnieje.'
                    );
                }

                if ($loan['returned_at'] !== null) {
                    throw new RuntimeException(
                        'Ta książka została już zwrócona.'
                    );
                }

                $returnLoanStatement = $pdo->prepare(
                    '
                    UPDATE loans
                    SET
                        returned_at = NOW(),
                        received_by = :received_by
                    WHERE id = :loan_id
                    '
                );

                $returnLoanStatement->execute([
                    'received_by' => currentUser()['id'],
                    'loan_id' => $loan['id'],
                ]);

                $makeAvailableStatement = $pdo->prepare(
                    '
                    UPDATE copies
                    SET status = "available"
                    WHERE id = :copy_id
                    '
                );

                $makeAvailableStatement->execute([
                    'copy_id' => $loan['copy_id'],
                ]);

                $pdo->commit();

                header(
                    'Location: /library/librarian/loans.php?message=returned'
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
}

if (isset($_GET['message'])) {
    if ($_GET['message'] === 'issued') {
        $message = 'Książka została wydana użytkownikowi.';
    }

    if ($_GET['message'] === 'returned') {
        $message = 'Zwrot książki został zarejestrowany.';
    }

    if ($_GET['message'] === 'expired') {
    $message = 'Rezerwacja wygasła, a egzemplarz został ponownie udostępniony.';
}
}

$approvedReservationsStatement = $pdo->query(
    '
    SELECT
        r.id,
        r.pickup_deadline,
        b.title,
        c.inventory_number,
        u.first_name,
        u.last_name
    FROM reservations r
    INNER JOIN books b ON b.id = r.book_id
    INNER JOIN copies c ON c.id = r.copy_id
    INNER JOIN users u ON u.id = r.user_id
    WHERE r.status = "approved"
    ORDER BY r.pickup_deadline ASC
    '
);

$approvedReservations = $approvedReservationsStatement->fetchAll();

$activeLoansStatement = $pdo->query(
    '
    SELECT
        l.id,
        l.loaned_at,
        l.due_at,
        b.title,
        c.inventory_number,
        u.first_name,
        u.last_name
    FROM loans l
    INNER JOIN books b ON b.id = (
        SELECT c_inner.book_id
        FROM copies c_inner
        WHERE c_inner.id = l.copy_id
    )
    INNER JOIN copies c ON c.id = l.copy_id
    INNER JOIN users u ON u.id = l.user_id
    WHERE l.returned_at IS NULL
    ORDER BY l.due_at ASC
    '
);

$activeLoans = $activeLoansStatement->fetchAll();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Wypożyczenia</title>
</head>
<body>
    <header>
        <h1>Wypożyczenia</h1>

        <nav>
            <a href="/library/librarian/dashboard.php">Panel bibliotekarza</a>
            <a href="/library/librarian/books.php">Książki</a>
            <a href="/library/librarian/copies.php">Egzemplarze</a>
            <a href="/library/librarian/reservations.php">Rezerwacje</a>
            <a href="/library/librarian/loans.php">Wypożyczenia</a>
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

        <h2>Rezerwacje oczekujące na wydanie</h2>

        <?php if ($approvedReservations === []): ?>
            <p>Brak zatwierdzonych rezerwacji oczekujących na wydanie.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Użytkownik</th>
                        <th>Książka</th>
                        <th>Egzemplarz</th>
                        <th>Termin odbioru</th>
                        <th>Obsługa rezerwacji</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($approvedReservations as $reservation): ?>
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
                                    $reservation['inventory_number'],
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
                                <?php if ($reservation['pickup_deadline'] < date('Y-m-d')): ?>
                                    <p>Termin odbioru minął.</p>

                                    <form method="post">
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="expire_reservation"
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
                                                $_SESSION['loans_csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                        >

                                        <button type="submit">
                                            Anuluj rezerwację i zwolnij egzemplarz
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <form method="post">
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="issue_loan"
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
                                                $_SESSION['loans_csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                        >

                                        <label>
                                            Termin zwrotu

                                            <input
                                                type="date"
                                                name="due_at"
                                                min="<?= date('Y-m-d') ?>"
                                                required
                                            >
                                        </label>

                                        <button type="submit">
                                            Wydaj książkę
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>

                            <td>
                                    <button type="submit">
                                        Wydaj książkę
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2>Aktywne wypożyczenia</h2>

        <?php if ($activeLoans === []): ?>
            <p>Brak aktywnych wypożyczeń.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Użytkownik</th>
                        <th>Książka</th>
                        <th>Egzemplarz</th>
                        <th>Data wydania</th>
                        <th>Termin zwrotu</th>
                        <th>Status terminu</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($activeLoans as $loan): ?>
                        <?php
                        $isOverdue = $loan['due_at'] < date('Y-m-d');
                        ?>

                        <tr>
                            <td>
                                <?= htmlspecialchars(
                                    $loan['first_name']
                                    . ' '
                                    . $loan['last_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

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

                            <td>
                                <form method="post">
                                    <input
                                        type="hidden"
                                        name="action"
                                        value="return_loan"
                                    >

                                    <input
                                        type="hidden"
                                        name="loan_id"
                                        value="<?= (int) $loan['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars(
                                            $_SESSION['loans_csrf_token'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                    >

                                    <button type="submit">
                                        Zarejestruj zwrot
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>