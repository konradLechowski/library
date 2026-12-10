<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: /library/user/UserDashboard.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $findUser = $pdo->prepare(
        'SELECT id, first_name, last_name, email, password_hash, role, is_active
         FROM users
         WHERE email = :email
         LIMIT 1'
    );

    $findUser->execute(['email' => $email]);
    $user = $findUser->fetch();

    $validCredentials = $user
        && (int) $user['is_active'] === 1
        && password_verify($password, $user['password_hash']);

    if (!$validCredentials) {
        $error = 'Nieprawidłowy e-mail, hasło lub konto jest nieaktywne.';
    } else {
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];

        if ($user['role'] === 'librarian') {
            header('Location: /library/librarian/dashboard.php');
        } else {
            header('Location: /library/user/UserDashboard.php');
        }

        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Logowanie</title>
</head>
<body>
    <h1>Zaloguj się</h1>

    <?php if (isset($_GET['registered'])): ?>
        <p>Konto zostało utworzone. Możesz się zalogować.</p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="post">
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
            <input type="password" name="password" required>
        </label>

        <br><br>

        <button type="submit">Zaloguj się</button>
    </form>

    <p><a href="/library/register.php">Nie mam konta</a></p>
</body>
</html>