<?php
require 'config.php';

// Ambil ringkasan jumlah data dari tiap tabel
$countProducts = $mysqli->query("SELECT COUNT(*) AS total FROM products")->fetch_assoc()['total'];
$countCustomers = $mysqli->query("SELECT COUNT(*) AS total FROM customers")->fetch_assoc()['total'];
$countSales = $mysqli->query("SELECT COUNT(*) AS total FROM sales")->fetch_assoc()['total'];
?>

<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Dashboard Penjualan Toko</title>
<link rel="stylesheet" href="style.css">
<style>
body {
  font-family: Arial, sans-serif;
  background: #f6f6f6;
  margin: 40px;
}
h1 {
  text-align: center;
  color: #333;
}
.container {
  display: flex;
  justify-content: center;
  gap: 30px;
  flex-wrap: wrap;
}
.card {
  background: white;
  border-radius: 10px;
  box-shadow: 0 2px 8px rgba(0,0,0,0.1);
  padding: 20px;
  width: 250px;
  text-align: center;
  transition: transform 0.2s ease;
}
.card:hover {
  transform: translateY(-5px);
}
.card h2 {
  margin: 0;
  color: #555;
}
.card p {
  font-size: 2em;
  color: #007BFF;
}
nav {
  text-align: center;
  margin-bottom: 30px;
}
nav a {
  text-decoration: none;
  color: #007BFF;
  margin: 0 15px;
}
nav a:hover {
  text-decoration: underline;
}
footer {
  text-align: center;
  margin-top: 40px;
  font-size: 0.9em;
  color: #777;
}
</style>
</head>
<body>

<h1>📊 Dashboard Penjualan Toko</h1>

<nav>
  <a href="products.php">Produk</a> |
  <a href="customers.php">Pelanggan</a> |
  <a href="sales.php">Penjualan</a>
</nav>

<div class="container">
  <div class="card">
    <h2>Produk</h2>
    <p><?= $countProducts ?></p>
    <a href="products.php">Lihat Data</a>
  </div>
  <div class="card">
    <h2>Pelanggan</h2>
    <p><?= $countCustomers ?></p>
    <a href="customers.php">Lihat Data</a>
  </div>
  <div class="card">
    <h2>Penjualan</h2>
    <p><?= $countSales ?></p>
    <a href="sales.php">Lihat Data</a>
  </div>
</div>

<footer>
  &copy; <?= date('Y') ?> Toko Sederhana - Dibuat dengan PHP & MySQL
</footer>

</body>
</html>
