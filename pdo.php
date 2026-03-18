<?php
$host = 'localhost';
$dbname='expense_tracker';
$port = '5432';
$dbuser='postgres';
$dbpassword='okcijt';

try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname;",  $dbuser, $dbpassword);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>