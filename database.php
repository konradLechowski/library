<?php

$host = '127.0.0.1';
$dbname = 'php_library'; 
$username = 'root';
$password = 'root'; // Ustaw zgodnie z konfiguracją MySQL

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    echo "Połączenie z bazą danych działa!";

} catch (PDOException $e) {
    die("Błąd połączenia: " . $e->getMessage());
}
