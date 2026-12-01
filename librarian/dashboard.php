<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLibrarian();

$user = currentUser();

$statisticsStatement = $pdo->query(
    '
    SELECT
        (
            SELECT COUNT(*)
            FROM reservations
            WHERE status = "pending"
        ) AS pending_reservations,

        (
            SELECT COUNT(*)
            FROM loans
            WHERE returned_at IS NULL
        ) AS active_loans,

        (
            SELECT COUNT(*)
            FROM loans
            WHERE returned_at IS NULL
              AND due_at < CURDATE()
        ) AS overdue_loans,

        (
            SELECT COUNT(*)
            FROM copies
            WHERE status = "available"
        ) AS available_copies
    '
);

$statistics = $statisticsStatement->fetch();

$pendingReservationsStatement = $pdo->query(
    '
    SELECT
        r.id,
        r.pickup_deadline,
        r.created_at,
        b.title,
        u.first_name,
        u.last_name
    FROM reservations r
    INNER JOIN books b ON b.id = r.book_id
    INNER JOIN users u ON u.id = r.user_id
    WHERE r.status = "pending"
    ORDER BY r.created_at ASC
    LIMIT 5
    '
);

$pendingReservations = $pendingReservationsStatement->fetchAll();
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Panel bibliotekarza</title>
</head>
<body>
    <header>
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
            <a href="/library/books.php">Katalog</a>
            <a href="/library/librarian/books.php">Zarządzaj książkami</a>
            <a href="/library/librarian/reservations.php">Rezerwacje</a>
            <a href="/library/librarian/loans.php">Wypożyczenia</a>
            <a href="/library/logout.php">Wyloguj się</a>
        </nav>
    </header>

    <main>
        <h2>Podsumowanie</h2>

        <ul>
            <li>
                Rezerwacje oczekujące na zatwierdzenie:
                <strong><?= (int) $statistics['pending_reservations'] ?></strong>
            </li>

            <li>
                Aktywne wypożyczenia:
                <strong><?= (int) $statistics['active_loans'] ?></strong>
            </li>

            <li>
                Zaległe wypożyczenia:
                <strong><?= (int) $statistics['overdue_loans'] ?></strong>
            </li>

            <li>
                Dostępne egzemplarze:
                <strong><?= (int) $statistics['available_copies'] ?></strong>
            </li>
        </ul>

        <h2>Najnowsze rezerwacje oczekujące</h2>

        <?php if ($pendingReservations === []): ?>
            <p>Brak rezerwacji oczekujących na zatwierdzenie.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Użytkownik</th>
                        <th>Książka</th>
                        <th>Termin odbioru</th>
                        <th>Data rezerwacji</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($pendingReservations as $reservation): ?>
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
                                    $reservation['created_at'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <a
                                    href="/library/librarian/reservations.php?id=<?= (int) $reservation['id'] ?>"
                                >
                                    Obsłuż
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