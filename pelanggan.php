<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Kelola Data Pelanggan';
$activePage = 'pelanggan.php';
$kategori = 'Operasional';

// Proses simpan pelanggan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $idPelanggan = (int)($_POST['idPelanggan'] ?? 0);
    $kodePelanggan = strtoupper(trim($_POST['kodePelanggan'] ?? ''));
    $nama = trim($_POST['nama'] ?? '');
    $noKontak = trim($_POST['noKontak'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    if ($nama === '' || $noKontak === '' || $alamat === '') {
        set_flash('danger', 'Nama, nomor kontak, dan alamat pelanggan wajib diisi.');
        header('Location: pelanggan.php' . ($idPelanggan ? '?pilih=' . $idPelanggan : ''));
        exit;
    }

    // Cegah nomor kontak ganda
    $cekKontak = $pdo->prepare('SELECT idPelanggan FROM pelanggan WHERE noKontak = ? AND idPelanggan <> ?');
    $cekKontak->execute([$noKontak, $idPelanggan]);
    if ($cekKontak->fetch()) {
        set_flash('danger', 'Nomor kontak ' . $noKontak . ' sudah terdaftar pada pelanggan lain.');
        header('Location: pelanggan.php' . ($idPelanggan ? '?pilih=' . $idPelanggan : ''));
        exit;
    }

    if ($idPelanggan > 0) {
        $upd = $pdo->prepare('UPDATE pelanggan SET kodePelanggan=?, nama=?, noKontak=?, alamat=? WHERE idPelanggan=?');
        $upd->execute([$kodePelanggan, $nama, $noKontak, $alamat, $idPelanggan]);
        set_flash('success', 'Data pelanggan ' . $nama . ' berhasil diperbarui.');
        header('Location: pelanggan.php?pilih=' . $idPelanggan);
        exit;
    } else {
        if ($kodePelanggan === '') {
            $nextNum = (int)$pdo->query('SELECT COALESCE(MAX(idPelanggan), 0) + 1 FROM pelanggan')->fetchColumn();
            $kodePelanggan = 'PLG-' . str_pad((string)$nextNum, 3, '0', STR_PAD_LEFT);
        }
        $ins = $pdo->prepare('INSERT INTO pelanggan (kodePelanggan, nama, noKontak, alamat) VALUES (?, ?, ?, ?)');
        $ins->execute([$kodePelanggan, $nama, $noKontak, $alamat]);
        $newId = (int)$pdo->lastInsertId();
        set_flash('success', 'Pelanggan baru ' . $nama . ' berhasil ditambahkan.');
        header('Location: pelanggan.php?pilih=' . $newId);
        exit;
    }
}

$q = trim($_GET['q'] ?? '');
$params = [];
$sql = 'SELECT * FROM pelanggan';
if ($q !== '') {
    $sql .= ' WHERE nama LIKE ? OR noKontak LIKE ? OR kodePelanggan LIKE ?';
    $params = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%'];
}
$sql .= ' ORDER BY idPelanggan ASC';
$st = $pdo->prepare($sql);
$st->execute($params);
$pelangganList = $st->fetchAll();

$modeTambah = isset($_GET['tambah']);
$pilihId = $modeTambah ? 0 : (int)($_GET['pilih'] ?? ($pelangganList[0]['idPelanggan'] ?? 0));

$selected = null;
$riwayatBeli = [];
if (!$modeTambah && $pilihId > 0) {
    $stP = $pdo->prepare('SELECT * FROM pelanggan WHERE idPelanggan = ?');
    $stP->execute([$pilihId]);
    $selected = $stP->fetch() ?: null;

    if ($selected) {
        $stR = $pdo->prepare("
            SELECT t.*, GROUP_CONCAT(CONCAT(d.jumlah, 'x ', i.jenis) SEPARATOR ', ') AS itemIkan,
                   COALESCE(pb.status, 'menunggu') AS statusBayar
            FROM transaksi t
            LEFT JOIN detail_transaksi d ON d.idTransaksi = t.idTransaksi
            LEFT JOIN ikan i ON i.idIkan = d.idIkan
            LEFT JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
            WHERE t.idPelanggan = ?
            GROUP BY t.idTransaksi
            ORDER BY t.tglTransaksi DESC
        ");
        $stR->execute([$pilihId]);
        $riwayatBeli = $stR->fetchAll();
    }
}

$nextKode = 'PLG-' . str_pad((string)((int)$pdo->query('SELECT COALESCE(MAX(idPelanggan), 0) + 1 FROM pelanggan')->fetchColumn()), 3, '0', STR_PAD_LEFT);

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-08 / UC-08 / FR-10 / SEQ-08</div>
    <h1 class="page-title">Kelola Data Pelanggan</h1>
    <p class="page-subtitle">Daftar pelanggan, pembaruan kontak, dan riwayat pembelian masing-masing pelanggan.</p>
  </div>
  <a href="pelanggan.php?tambah=1" class="btn btn-primary">+ Tambah pelanggan</a>
</div>

<div class="grid-2-form">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Daftar Pelanggan</h2>
        <p class="card-desc">Total <?= count($pelangganList) ?> pelanggan ditemukan</p>
      </div>
      <form method="get" class="search-bar">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau kontak...">
        <button type="submit" class="btn btn-outline btn-sm">Cari</button>
      </form>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama Pelanggan</th>
            <th>No. Kontak</th>
            <th>Alamat</th>
            <th class="text-center">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($pelangganList)): ?>
            <tr><td colspan="5" class="text-center text-muted">Pelanggan tidak ditemukan.</td></tr>
          <?php else: ?>
            <?php foreach ($pelangganList as $plg): ?>
              <tr class="<?= ($selected && (int)$selected['idPelanggan'] === (int)$plg['idPelanggan']) ? 'row-selected' : '' ?>">
                <td class="fw-600"><?= e($plg['kodePelanggan']) ?></td>
                <td class="fw-600"><?= e($plg['nama']) ?></td>
                <td><?= e($plg['noKontak']) ?></td>
                <td class="small text-muted"><?= e($plg['alamat']) ?></td>
                <td class="text-center">
                  <a href="pelanggan.php?pilih=<?= (int)$plg['idPelanggan'] ?>" class="btn btn-outline btn-sm">Detail</a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= $selected ? 'Detail pelanggan' : 'Tambah pelanggan' ?></h2>
        <p class="card-desc">Nomor kontak harus unik untuk mencegah duplikasi data.</p>
      </div>
    </div>

    <form method="post">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="idPelanggan" value="<?= (int)($selected['idPelanggan'] ?? 0) ?>">

      <div class="form-group">
        <label for="kodePelanggan">Kode pelanggan</label>
        <input type="text" id="kodePelanggan" name="kodePelanggan" value="<?= e($selected['kodePelanggan'] ?? $nextKode) ?>" required>
      </div>

      <div class="form-group">
        <label for="nama">Nama lengkap</label>
        <input type="text" id="nama" name="nama" value="<?= e($selected['nama'] ?? '') ?>" placeholder="Contoh: Rina Wulandari" required>
      </div>

      <div class="form-group">
        <label for="noKontak">Nomor kontak (WA / HP)</label>
        <input type="text" id="noKontak" name="noKontak" value="<?= e($selected['noKontak'] ?? '') ?>" placeholder="0812xxxxxxxx" required>
      </div>

      <div class="form-group">
        <label for="alamat">Alamat</label>
        <textarea id="alamat" name="alamat" required><?= e($selected['alamat'] ?? '') ?></textarea>
      </div>

      <div class="btn-group mt-2">
        <button type="submit" class="btn btn-primary"><?= $selected ? 'Simpan perubahan' : 'Simpan pelanggan' ?></button>
        <?php if ($modeTambah): ?>
          <a href="pelanggan.php" class="btn btn-outline">Batal</a>
        <?php endif; ?>
      </div>
    </form>
  </section>
</div>

<?php if ($selected): ?>
<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Riwayat pembelian — <?= e($selected['nama']) ?></h2>
      <p class="card-desc">Daftar transaksi yang pernah dilakukan oleh pelanggan terpilih.</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Produk</th>
          <th>Penyerahan</th>
          <th class="text-right">Total</th>
          <th>Pembayaran</th>
          <th class="text-center">Nota</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($riwayatBeli)): ?>
          <tr><td colspan="7" class="text-center text-muted">Belum ada riwayat pembelian.</td></tr>
        <?php else: ?>
          <?php foreach ($riwayatBeli as $rb): ?>
            <tr>
              <td class="fw-600"><?= e($rb['noTransaksi']) ?></td>
              <td><?= tgl_id($rb['tglTransaksi']) ?></td>
              <td><?= e($rb['itemIkan'] ?: '-') ?></td>
              <td><?= e($rb['penyerahan']) ?></td>
              <td class="text-right fw-600"><?= rupiah($rb['totalPembayaran']) ?></td>
              <td><?= badge_status($rb['statusBayar']) ?></td>
              <td class="text-center">
                <a href="nota.php?id=<?= (int)$rb['idTransaksi'] ?>" class="btn btn-outline btn-sm">Lihat</a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
