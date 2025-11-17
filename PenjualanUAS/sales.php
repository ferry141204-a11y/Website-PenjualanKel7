<?php
// sales.php - versi lengkap & perbaikan: highlight entry baru, robust fetch list, safer sold_at handling
ob_start();
ini_set('display_errors',1);
error_reporting(E_ALL);

require 'config.php';

// helper
function mysql_last_error($mysqli) {
    return $mysqli->error ?: '';
}

$error = '';
$success = '';
$highlight_id = null;

// ambil lists (produk & pelanggan)
function fetch_products($mysqli){
    return $mysqli->query("SELECT id, name, price, stock FROM products ORDER BY name");
}
function fetch_customers($mysqli){
    return $mysqli->query("SELECT id, name FROM customers ORDER BY name");
}

$productsRes = fetch_products($mysqli);
$customersRes = fetch_customers($mysqli);

// ====== ADD (ambil insert_id dan redirect ke form edit dengan highlight) ======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $product_id = intval($_POST['product_id']);
    $customer_id = intval($_POST['customer_id']);
    $quantity = intval($_POST['quantity']);

    if ($product_id <= 0) $error = "Pilih produk.";
    if ($customer_id <= 0) $error = $error ? $error : "Pilih pelanggan.";

    if (!$error) {
        $stmt = $mysqli->prepare("SELECT price, stock FROM products WHERE id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $stmt->bind_result($price_now, $stock_now);
        if (!$stmt->fetch()) { $error = "Produk tidak ditemukan."; }
        $stmt->close();
    }

    if (!$error) {
        if ($quantity <= 0) $error = "Kuantitas harus > 0.";
        elseif ($quantity > $stock_now) $error = "Stok tidak mencukupi. Stok: $stock_now";
        else {
            $total = $price_now * $quantity;
            $mysqli->begin_transaction();
            try {
                $ins = $mysqli->prepare("INSERT INTO sales (product_id, customer_id, quantity, price, total) VALUES (?, ?, ?, ?, ?)");
                if (!$ins) throw new Exception("Prepare insert gagal: " . mysql_last_error($mysqli));
                $ins->bind_param("iiidd", $product_id, $customer_id, $quantity, $price_now, $total);
                $ins->execute();
                if ($ins->affected_rows === 0) throw new Exception("Gagal insert sale. ". mysql_last_error($mysqli));
                $insert_id = $mysqli->insert_id;
                $ins->close();

                $upd = $mysqli->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
                if (!$upd) throw new Exception("Prepare update stock gagal: " . mysql_last_error($mysqli));
                $upd->bind_param("ii", $quantity, $product_id);
                $upd->execute();
                if ($upd->affected_rows === 0) throw new Exception("Gagal update stok. ". mysql_last_error($mysqli));
                $upd->close();

                $mysqli->commit();
                $success = "Transaksi tersimpan (ID: $insert_id).";
                // redirect ke sales.php dengan edit dan highlight agar terlihat di riwayat
               header("Location: sales.php?highlight=" . $insert_id);
               exit;
            } catch (Exception $e) {
                $mysqli->rollback();
                $error = "Gagal menyimpan transaksi: " . $e->getMessage();
            }
        }
    }
}

// ====== EDIT: tampilkan form bila GET edit=ID ======
$editSale = null;
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT id, product_id, customer_id, quantity, price, total, sold_at FROM sales WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $editSale = $res->fetch_assoc();
        $stmt->close();
        if (!$editSale) $error = "Transaksi tidak ditemukan untuk edit.";
    }
}

// highlight id jika ada (dipakai untuk scroll + styling)
if (isset($_GET['highlight'])) {
    $highlight_id = intval($_GET['highlight']);
}

// ====== EDIT: proses update (POST) ======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $sale_id = intval($_POST['id']);
    $new_product_id = intval($_POST['product_id']);
    $new_customer_id = intval($_POST['customer_id']);
    $new_qty = intval($_POST['quantity']);
    $new_sold_at = isset($_POST['sold_at']) && $_POST['sold_at'] !== '' ? $_POST['sold_at'] : null;

    // konversi sold_at dari datetime-local (YYYY-MM-DDTHH:MM) -> MySQL DATETIME
    if ($new_sold_at) {
        $new_sold_at = str_replace('T', ' ', $new_sold_at);
        if (strlen($new_sold_at) == 16) $new_sold_at .= ':00';
    }

    // ambil existing sale (product_id & qty)
    $stmt = $mysqli->prepare("SELECT product_id, quantity FROM sales WHERE id = ?");
    $stmt->bind_param("i", $sale_id);
    $stmt->execute();
    $stmt->bind_result($old_product_id, $old_qty);
    if (!$stmt->fetch()) { $stmt->close(); $error = "Transaksi tidak ditemukan."; }
    else $stmt->close();

    if (!$error) {
        $mysqli->begin_transaction();
        try {
            // restore stok lama
            $r = $mysqli->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
            if (!$r) throw new Exception("Prepare restore stok gagal: " . mysql_last_error($mysqli));
            $r->bind_param("ii", $old_qty, $old_product_id);
            $r->execute();
            // tidak memaksa error jika affected_rows == 0 karena kemungkinan product hilang
            $r->close();

            // ambil stok & price produk baru (setelah restore)
            $stmt2 = $mysqli->prepare("SELECT price, stock FROM products WHERE id = ?");
            $stmt2->bind_param("i", $new_product_id);
            $stmt2->execute();
            $stmt2->bind_result($new_price, $new_stock);
            if (!$stmt2->fetch()) { $stmt2->close(); throw new Exception("Produk baru tidak ditemukan."); }
            $stmt2->close();

            if ($new_qty <= 0) throw new Exception("Kuantitas harus > 0.");
            if ($new_qty > $new_stock) throw new Exception("Stok produk baru tidak mencukupi. Stok: $new_stock");

            // kurangi stok produk baru
            $d = $mysqli->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
            if (!$d) throw new Exception("Prepare kurangi stok gagal: " . mysql_last_error($mysqli));
            $d->bind_param("ii", $new_qty, $new_product_id);
            $d->execute();
            if ($d->affected_rows === 0) throw new Exception("Gagal mengurangi stok produk baru. ". mysql_last_error($mysqli));
            $d->close();

            // update sales record; update sold_at jika diberikan
            $new_total = $new_price * $new_qty;
            if ($new_sold_at) {
                $updSale = $mysqli->prepare("UPDATE sales SET product_id=?, customer_id=?, quantity=?, price=?, total=?, sold_at=? WHERE id=?");
                if (!$updSale) throw new Exception("Prepare update sale gagal: " . mysql_last_error($mysqli));
                $updSale->bind_param("iiiddsi", $new_product_id, $new_customer_id, $new_qty, $new_price, $new_total, $new_sold_at, $sale_id);
            } else {
                $updSale = $mysqli->prepare("UPDATE sales SET product_id=?, customer_id=?, quantity=?, price=?, total=? WHERE id=?");
                if (!$updSale) throw new Exception("Prepare update sale (no sold_at) gagal: " . mysql_last_error($mysqli));
                $updSale->bind_param("iiiddi", $new_product_id, $new_customer_id, $new_qty, $new_price, $new_total, $sale_id);
            }
            $updSale->execute();
            if ($updSale->affected_rows === 0 && $mysqli->errno) throw new Exception("Gagal update sale. MySQL: " . mysql_last_error($mysqli));
            $updSale->close();

            $mysqli->commit();
            $success = "Transaksi berhasil diperbarui.";
            // redirect kembali ke edit view agar user tetap melihat entri yang diedit + highlight
            header("Location: sales.php?edit=" . $sale_id . "&highlight=" . $sale_id);
            exit;
        } catch (Exception $e) {
            $mysqli->rollback();
            $error = "Gagal update transaksi: " . $e->getMessage();
        }
    }
}

// ====== DELETE ======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $sale_id = intval($_POST['id']);
    if ($sale_id > 0) {
        $mysqli->begin_transaction();
        try {
            // ambil detail
            $stmt = $mysqli->prepare("SELECT product_id, quantity FROM sales WHERE id = ?");
            $stmt->bind_param("i", $sale_id);
            $stmt->execute();
            $stmt->bind_result($product_id_del, $qty_del);
            if (!$stmt->fetch()) { $stmt->close(); throw new Exception("Transaksi tidak ditemukan."); }
            $stmt->close();

            // hapus
            $del = $mysqli->prepare("DELETE FROM sales WHERE id = ?");
            $del->bind_param("i", $sale_id);
            $del->execute();
            if ($del->affected_rows === 0) throw new Exception("Gagal menghapus transaksi. ". mysql_last_error($mysqli));
            $del->close();

            // restore stok
            $upd = $mysqli->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
            $upd->bind_param("ii", $qty_del, $product_id_del);
            $upd->execute();
            $upd->close();

            $mysqli->commit();
            $success = "Transaksi berhasil dihapus dan stok dikembalikan.";
            header("Location: sales.php");
            exit;
        } catch (Exception $e) {
            $mysqli->rollback();
            $error = "Gagal hapus transaksi: " . $e->getMessage();
        }
    } else $error = "ID transaksi tidak valid.";
}

// ====== fetch sales list (tangani kemungkinan nama tabel/kolom berbeda) ======
$salesRes = false;
$salesError = '';

// 1) coba tabel "sales"
$q1 = "
  SELECT s.id, s.product_id, s.customer_id, s.quantity, s.price, s.total, s.sold_at,
         p.name AS product_name, c.name AS customer_name
  FROM sales s
  JOIN products p ON s.product_id = p.id
  JOIN customers c ON s.customer_id = c.id
  ORDER BY s.id ASC
";
$salesRes = $mysqli->query($q1);
if (!$salesRes) {
    // 2) coba tabel "penjualan" (bahasa lokal)
    $q2 = "
      SELECT p.id, p.product_id, p.customer_id,
             p.qty AS quantity, p.price, p.total, p.tanggal AS sold_at,
             pr.name AS product_name, c.name AS customer_name
      FROM penjualan p
      JOIN products pr ON p.product_id = pr.id
      JOIN customers c ON p.customer_id = c.id
      ORDER BY p.tanggal DESC, p.id DESC
    ";
    $salesRes = $mysqli->query($q2);
    if (!$salesRes) {
        // kedua query gagal: tampilkan pesan error yang jelas
        $salesError = "Query list penjualan gagal. Coba cek nama tabel/kolom. MySQL error: " . mysql_last_error($mysqli);
        $salesRes = false;
    }
}

if ($salesError) {
    $error = $salesError;
}
?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>Penjualan</title>
<style>
  body{font-family:Arial, sans-serif;margin:18px;}
  nav a{margin-right:10px;}
  table{border-collapse:collapse;width:100%}
  th,td{padding:8px;border:1px solid #ddd;text-align:left}
  tr.highlight{background:#fffbdd}
</style>
</head>
<body>
<h1>Penjualan</h1>
<nav><a href="index.php">Beranda</a> | <a href="products.php">Produk</a> | <a href="customers.php">Pelanggan</a> | <a href="sales.php">Penjualan</a></nav>

<?php if($error): ?><p style="color:red;"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if($success): ?><p style="color:green;"><?= htmlspecialchars($success) ?></p><?php endif; ?>

<?php if($editSale): ?>
  <!-- Edit form -->
  <h2>Edit Transaksi (ID <?= $editSale['id'] ?>)</h2>
  <form method="post">
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="id" value="<?= $editSale['id'] ?>">
    <label>Produk<br>
      <?php $productsRes->data_seek(0); ?>
      <select name="product_id" required>
        <?php while($p=$productsRes->fetch_assoc()): ?>
          <option value="<?= $p['id'] ?>" <?= $p['id']==$editSale['product_id']?'selected':'' ?>>
            <?= htmlspecialchars($p['name']) ?> (Stok: <?= $p['stock'] ?>)
          </option>
        <?php endwhile; ?>
      </select>
    </label><br><br>

    <label>Pelanggan<br>
      <?php $customersRes->data_seek(0); ?>
      <select name="customer_id" required>
        <?php while($c=$customersRes->fetch_assoc()): ?>
          <option value="<?= $c['id'] ?>" <?= $c['id']==$editSale['customer_id']?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option>
        <?php endwhile; ?>
      </select>
    </label><br><br>

    <label>Kuantitas<br><input type="number" name="quantity" min="1" value="<?= htmlspecialchars($editSale['quantity']) ?>" required></label><br><br>

    <label>Tanggal (opsional)<br>
      <?php
        $sold_at_val = '';
        if (!empty($editSale['sold_at']) && $editSale['sold_at'] !== '0000-00-00 00:00:00') {
            $sold_at_val = date('Y-m-d\TH:i', strtotime($editSale['sold_at']));
        }
      ?>
      <input type="datetime-local" name="sold_at" value="<?= $sold_at_val ?>">
    </label><br><br>

    <button type="submit">Simpan Perubahan</button>
    <a href="sales.php">Batal</a>
  </form>
<?php else: ?>
  <!-- Add form -->
  <h2>Tambah Penjualan</h2>
  <form method="post">
    <input type="hidden" name="action" value="add">
    <label>Produk<br>
      <select name="product_id" required>
        <option value="">--Pilih--</option>
        <?php $productsRes->data_seek(0); while($p=$productsRes->fetch_assoc()): ?>
          <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (Harga: <?= number_format($p['price'],2) ?>, Stok: <?= $p['stock'] ?>)</option>
        <?php endwhile; ?>
      </select>
    </label><br><br>

    <label>Pelanggan<br>
      <select name="customer_id" required>
        <option value="">--Pilih--</option>
        <?php $customersRes->data_seek(0); while($c=$customersRes->fetch_assoc()): ?>
          <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
        <?php endwhile; ?>
      </select>
    </label><br><br>

    <label>Kuantitas<br><input type="number" name="quantity" min="1" value="1" required></label><br><br>

    <button type="submit">Simpan Transaksi</button>
  </form>
<?php endif; ?>

<h2>Riwayat Penjualan</h2>

<table id="sales-table">
  <tr>
    <th>No</th>
    <th>Produk</th>
    <th>Pelanggan</th>
    <th>Qty</th>
    <th>Harga</th>
    <th>Total</th>
    <th>Tanggal</th>
    <th>Aksi</th>
  </tr>

  <?php
  // pastikan $salesRes sudah berisi hasil query (yang Anda buat sebelumnya)
  // gunakan counter untuk menampilkan nomor urut 1,2,3...
  $no = 1;
  if ($salesRes && $salesRes->num_rows > 0):
    // Jika Anda ingin menampilkan data dengan urutan tanggal/ID tertentu,
    // ubah ORDER BY pada query SELECT sebelumnya.
    while ($s = $salesRes->fetch_assoc()):
        $id = isset($s['id']) ? $s['id'] : '';
        $product_name = $s['product_name'] ?? $s['produk'] ?? ($s['name'] ?? '');
        $customer_name = $s['customer_name'] ?? $s['pelanggan'] ?? ($s['customer'] ?? '');
        $quantity = $s['quantity'] ?? $s['qty'] ?? 0;
        $price = $s['price'] ?? 0;
        $total = $s['total'] ?? ($price * $quantity);
        $sold_at = $s['sold_at'] ?? $s['tanggal'] ?? '';
  ?>
  <tr id="sale-<?= htmlspecialchars($id) ?>" class="<?= ($highlight_id && $highlight_id == $id) ? 'highlight' : '' ?>">
    <td><?= $no ?></td>
    <td><?= htmlspecialchars($product_name) ?></td>
    <td><?= htmlspecialchars($customer_name) ?></td>
    <td><?= htmlspecialchars($quantity) ?></td>
    <td><?= number_format((float)$price,2) ?></td>
    <td><?= number_format((float)$total,2) ?></td>
    <td><?= htmlspecialchars($sold_at) ?></td>
    <td>
      <a href="sales.php?edit=<?= urlencode($id) ?>">Edit</a>
      <form method="post" style="display:inline" onsubmit="return confirm('Hapus transaksi ini? Stok akan dikembalikan.');">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= htmlspecialchars($id) ?>">
        <button type="submit">Hapus</button>
      </form>
    </td>
  </tr>
  <?php
      $no++;
    endwhile;
  else:
  ?>
    <tr><td colspan="9">Belum ada transaksi.</td></tr>
  <?php endif; ?>
</table>