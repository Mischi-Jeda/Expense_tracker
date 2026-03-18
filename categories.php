<?php
require 'pdo.php';
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true){
    header("Location: login.php");
    exit;
}


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <?php include 'index.php'; ?>
    <h2>Categories</h2>
    <p>Logged in as <?= htmlspecialchars($_SESSION['user_id'] ?? 'guest') ?></p>
</body>
</html>