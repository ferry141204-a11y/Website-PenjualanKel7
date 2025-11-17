<?php
require 'config.php';

// Handle add product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $name = trim($_POST['name']);
    $price = floatval($_POST['price']);
    $stock = intval($_POST['stock']);
    if ($name !== '' && $price >= 0) {
        $stmt = $mysqli->prepare("INSERT INTO products (name, price, stock) VALUES (?, ?, ?)");
        $stmt->bind_param("sdi", $name, $price, $stock);
        $stmt->execute();
        $stmt->close();
        header("Location: products.php");
        exit;
    } else $error = "Nama/price tidak valid.";
}

// Handle update product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = intval($_POST['id']);
    $name = trim($_POST['name']);
    $price = floatval($_POST['price']);
    $stock = intval($_POST['stock']);
    if ($id>0 && $name!=='') {
        $stmt = $mysqli->prepare("UPDATE products SET name=?, price=?, stock=? WHERE id=?");
        $stmt->bind_param("sdii", $name, $price, $stock, $id);
        $stmt->execute();
        $stmt->close();
        header("Location: products.php");
        exit;
    } else $error = "Data edit tidak valid.";
}

// Handle delete product (POST)
// Handle delete product (POST) + reindex IDs (ONLY if no FK references)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = intval($_POST['id']);
    if ($id > 0) {
        // Mulai transaksi
        $mysqli->begin_transaction();

        try {
            // Hapus produk yang diminta
            $stmt = $mysqli->prepare("DELETE FROM products WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            // Jika Anda memiliki FOREIGN KEY di tabel lain, JANGAN matikan foreign_key_checks.
            // Jika tidak ada foreign key dan Anda ingin reindex, kita lakukan update menggunakan variable user.
            // Matikan sementara cek FK hanya jika anda yakin aman:
            $mysqli->query("SET @OLD_FOREIGN_KEY_CHECKS = @@FOREIGN_KEY_CHECKS");
            $mysqli->query("SET FOREIGN_KEY_CHECKS = 0");

            // Reindex id: set variable @n then update semua baris berurutan berdasarkan id saat ini
            $mysqli->query("SET @n := 0");
            // Important: pastikan tidak ada constraint lain; query ini akan mengubah nilai PK 'id'
            $mysqli->query("UPDATE products SET id = (@n := @n + 1) ORDER BY id ASC");

            // Set AUTO_INCREMENT supaya terus dari nilai terakhir + 1
            $mysqli->query("ALTER TABLE products AUTO_INCREMENT = 1");

            // Kembalikan FOREIGN_KEY_CHECKS ke nilai semula
            $mysqli->query("SET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS");

            // Commit transaksi
            $mysqli->commit();

            header("Location: products.php");
            exit;
        } catch (Exception $e) {
            $mysqli->rollback();
            // kembalikan FK checks bila terjadi error
            $mysqli->query("SET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS");
            $error = "Gagal menghapus/reindex: " . $mysqli->error;
        }
    } else $error = "ID tidak valid.";
}


// If editing: fetch product data to populate form
$editProduct = null;
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    if ($id>0) {
        $stmt = $mysqli->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $editProduct = $res->fetch_assoc();
        $stmt->close();
    }
}

// Fetch all products
$result = $mysqli->query("SELECT * FROM products ORDER BY id ASC");

?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>Produk</title><link rel="stylesheet" href="style.css"></head>
<body>
<h1>Produk</h1>
<nav><a href="index.php">Beranda</a> | <a href="products.php">Produk</a> | <a href="customers.php">Pelanggan</a> | <a href="sales.php">Penjualan</a>

<?php if(!empty($error)): ?><p style="color:red;"><?=htmlspecialchars($error)?></p><?php endif; ?>

<?php if($editProduct): ?>
  <h2>Edit Produk (ID: <?= $editProduct['id'] ?>)</h2>
  <form method="post">
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="id" value="<?= $editProduct['id'] ?>">
    <label>Nama<br><input name="name" value="<?= htmlspecialchars($editProduct['name']) ?>" required></label><br>
    <label>Harga<br><input type="number" step="0.01" name="price" value="<?= $editProduct['price'] ?>" required></label><br>
    <label>Stok<br><input type="number" name="stock" value="<?= $editProduct['stock'] ?>" required></label><br>
    <button type="submit">Simpan Perubahan</button>
    <a href="products.php">Batal</a>
  </form>
<?php else: ?>
  <h2>Tambah Produk</h2>
  <form method="post">
    <input type="hidden" name="action" value="add">
    <label>Nama<br><input name="name" required></label><br>
    <label>Harga<br><input type="number" step="0.01" name="price" required></label><br>
    <label>Stok<br><input type="number" name="stock" value="0" required></label><br>
    <button type="submit">Tambah Produk</button>
  </form>
<?php endif; ?>

<h2>Daftar Produk</h2>
<table border="1" cellpadding="6" cellspacing="0">
<tr><th>ID</th><th>Nama</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr>
<?php while($row = $result->fetch_assoc()): ?>
  <tr>
    <td><?= $row['id'] ?></td>
    <td><?= htmlspecialchars($row['name']) ?></td>
    <td><?= number_format($row['price'],2) ?></td>
    <td><?= $row['stock'] ?></td>
    <td>
      <a href="products.php?edit=<?= $row['id'] ?>">Edit</a>
      <!-- Delete via POST form -->
      <form method="post" style="display:inline" onsubmit="return confirm('Hapus produk ini?');">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <button type="submit">Hapus</button>
      </form>
    </td>
  </tr>
<?php endwhile; ?>
</table>
</body>
</html>
