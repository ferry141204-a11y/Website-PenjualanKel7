<?php
require 'config.php';

// Add
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    if ($name !== '') {
        $stmt = $mysqli->prepare("INSERT INTO customers (name, phone, email) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $name, $phone, $email);
        $stmt->execute();
        $stmt->close();
        header("Location: customers.php");
        exit;
    } else $error = "Nama tidak boleh kosong.";
}

// Edit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = intval($_POST['id']);
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    if ($id>0 && $name!=='') {
        $stmt = $mysqli->prepare("UPDATE customers SET name=?, phone=?, email=? WHERE id=?");
        $stmt->bind_param("sssi", $name, $phone, $email, $id);
        $stmt->execute();
        $stmt->close();
        header("Location: customers.php");
        exit;
    } else $error = "Data edit tidak valid.";
}

// Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = intval($_POST['id']);
    if ($id>0) {
        $stmt = $mysqli->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
        header("Location: customers.php");
        exit;
    } else $error = "ID tidak valid.";
}

// If editing: fetch
$editCustomer = null;
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    if ($id>0) {
        $stmt = $mysqli->prepare("SELECT id, name, phone, email FROM customers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $editCustomer = $res->fetch_assoc();
        $stmt->close();
    }
}

$result = $mysqli->query("SELECT * FROM customers ORDER BY id ASC");
?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>Pelanggan</title><link rel="stylesheet" href="style.css"></head>
<body>
<h1>Pelanggan</h1>
<nav><a href="index.php">Beranda</a> | <a href="products.php">Produk</a> | <a href="customers.php">Pelanggan</a> | <a href="sales.php">Penjualan</a>

<?php if(!empty($error)): ?><p style="color:red;"><?=htmlspecialchars($error)?></p><?php endif; ?>

<?php if($editCustomer): ?>
  <h2>Edit Pelanggan (ID: <?= $editCustomer['id'] ?>)</h2>
  <form method="post">
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="id" value="<?= $editCustomer['id'] ?>">
    <label>Nama<br><input name="name" value="<?= htmlspecialchars($editCustomer['name']) ?>" required></label><br>
    <label>Telepon<br><input name="phone" value="<?= htmlspecialchars($editCustomer['phone']) ?>"></label><br>
    <label>Email<br><input name="email" value="<?= htmlspecialchars($editCustomer['email']) ?>"></label><br>
    <button type="submit">Simpan Perubahan</button>
    <a href="customers.php">Batal</a>
  </form>
<?php else: ?>
  <h2>Tambah Pelanggan</h2>
  <form method="post">
    <input type="hidden" name="action" value="add">
    <label>Nama<br><input name="name" required></label><br>
    <label>Telepon<br><input name="phone"></label><br>
    <label>Email<br><input name="email" type="email"></label><br>
    <button type="submit">Tambah Pelanggan</button>
  </form>
<?php endif; ?>

<h2>Daftar Pelanggan</h2>
<table border="1" cellpadding="6" cellspacing="0">
<tr><th>ID</th><th>Nama</th><th>Telepon</th><th>Email</th><th>Aksi</th></tr>
<?php while($row = $result->fetch_assoc()): ?>
  <tr>
    <td><?= $row['id'] ?></td>
    <td><?= htmlspecialchars($row['name']) ?></td>
    <td><?= htmlspecialchars($row['phone']) ?></td>
    <td><?= htmlspecialchars($row['email']) ?></td>
    <td>
      <a href="customers.php?edit=<?= $row['id'] ?>">Edit</a>
      <form method="post" style="display:inline" onsubmit="return confirm('Hapus pelanggan?');">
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
