<?php
// config.php
session_start();
$host = '127.0.0.1:3307';
$user = 'root';
$pass = ''; // default XAMPP biasanya kosong
$db   = 'Shopuas1db';

$mysqli = new mysqli($host, $user, $pass, $db);
if ($mysqli->connect_errno) {
    die("Koneksi gagal: (" . $mysqli->connect_errno . ") " . $mysqli->connect_error);
}
$mysqli->set_charset("utf8mb4");
?>
