<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: /library/index.php');
    exit;
}

$errors = [];
$firstName = '';
$lastName = '';
$email = '';
$registerAsLibrarian = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirmation = $_POST['password_confirmation'] ?? '';
    $registerAsLibrarian = isset($_POST['register_as_librarian'])
    && $_POST['register_as_librarian'] === '1';

    if ($firstName === '') {
        $errors[] = 'Imię jest wymagane.';
    }

    if ($lastName === '') {
        $errors[] = 'Nazwisko jest wymagane.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Podaj poprawny adres e-mail.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Hasło musi mieć co najmniej 8 znaków.';
    }

    if ($password !== $passwordConfirmation) {
        $errors[] = 'Hasła nie są takie same.';
    }

    if ($errors === []) {
        $checkUser = $pdo->prepare(
            'SELECT id FROM users WHERE email = :email LIMIT 1'
        );

        $checkUser->execute(['email' => $email]);

        if ($checkUser->fetch()) {
            $errors[] = 'Konto z tym adresem e-mail już istnieje.';
        }
    }

    if ($errors === []) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $createUser = $pdo->prepare(
            'INSERT INTO users (first_name, last_name, email, password_hash, role)
             VALUES (:first_name, :last_name, :email, :password_hash, :role)'
        );

        $createUser->execute([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $registerAsLibrarian ? 'librarian' : 'user',
        ]);

        header('Location: /library/login.php?registered=1');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Rejestracja</title>
</head>
<body>
    <h1>Załóż konto</h1>

    <?php if ($errors !== []): ?>
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post">
        <label>
            Imię
            <input
                type="text"
                name="first_name"
                value="<?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </label>

        <br><br>

        <label>
            Nazwisko
            <input
                type="text"
                name="last_name"
                value="<?= htmlspecialchars($lastName, ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </label>

        <br><br>

        <label>
            E-mail
            <input
                type="email"
                name="email"
                value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </label>

        <br><br>

        <label>
            Hasło
            <input type="password" name="password" minlength="8" required>
        </label>

        <br><br>

        <label>
            Powtórz hasło
            <input type="password" name="password_confirmation" minlength="8" required>
        </label>

        <br><br>

        <label>
            <input
                type="checkbox"
                name="register_as_librarian"
                value="1"
                <?= $registerAsLibrarian ? 'checked' : '' ?>
            >
        Zarejestruj konto jako bibliotekarz
    </label>

<br><br>

        <button type="submit">Zarejestruj się</button>
    </form>

    <p><a href="/library/login.php">Mam już konto</a></p>
</body>
</html>