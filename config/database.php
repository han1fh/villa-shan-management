<?php

$host = "localhost";
$port = "5431";
$dbname = "db_penyewaan_villa";
$username = "postgres"; 
$password = "H@n11fh";

try {
    $pdo = new PDO(
        "pgsql:host=$host;port=$port;dbname=$dbname",
        $username,
        $password
    );

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

} catch (PDOException $e) {
    die("Koneksi database gagal.");
}

?>