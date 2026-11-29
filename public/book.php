<?php

require_once __DIR__ . '/config/database.php';

$stmt = $pdo->query('SELECT id, title, isbn FROM books ORDER BY title');
$books = $stmt->fetchAll();