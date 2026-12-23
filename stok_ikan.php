<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Kelola Stok Ikan';
$activePage = 'stok_ikan.php';
$kategori = 'Operasional';

// Proses perbarui stok
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update') {
    $idIkan = (int)($_POST['idIkan'] ?? 0);
    $jumlahStokRaw = $_POST['jumlahStok'] ?? '';
    $status = $_POST['status'] ?? 'siap dijual';

    if ($idIkan <= 0 || !is_numeric($jumlahStokRaw) || (int)$jumlahStokRaw < 0) {
        set_flash('danger', 'Pilih ikan dan masukkan jumlah stok berupa bilangan bulat >= 0.');
        header('Location: stok_ikan.php');
        exit;
    }

    if (!in_array($status, ['siap dijual', 'dipesan', 'terjual'], true)) {
        $status = 'siap dijual';
    }

    $jumlahStok = (int)$jumlahStokRaw;
    $upd = $pdo->prepare('UPDATE ikan SET jumlahStok = ?, status = ? WHERE idIkan = ?');
    $upd->execute([$jumlahStok, $status, $idIkan]);

    set_flash('success', 'Stok dan status ketersediaan ikan berhasil diperbarui.');
    header('Location: stok_ikan.php?pilih=' . $idIkan);
    exit;
}

$q = trim($_GET['q'] ?? '');
$params = [];
$sql = 'SELECT * FROM ikan';
if ($q !== '') {
    $sql .= ' WHERE kodeIkan LIKE ? OR jenis LIKE ?';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$sql .= ' ORDER BY kodeIkan ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ikanList = $stmt->fetchAll();

$pilihId = (int)($_GET['pilih'] ?? ($ikanList[0]['idIkan'] ?? 0));
$selectedIkan = null;
foreach ($ikanList as $ik) {
    if ((int)$ik['idIkan'] === $pilihId) {
        $selectedIkan = $ik;
        break;
    }
}
if (!$selectedIkan && !empty($ikanList)) {
    $selectedIkan = $ikanList[0];
    $pilihId = (int)$selectedIkan['idIkan'];
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-07 / UC-07 / FR-06 / SEQ-07</div>
    <h1 class="page-title">Kelola Stok Ikan</h1>
    <p class="page-subtitle">Pantau ketersediaan stok dan perbarui jumlah maupun status penjualan ikan.</p>
  </div>
</div>

<div class="grid-2-form">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Daftar Stok Ikan</h2>
        <p class="card-desc">Ikan dengan stok 0–1 ekor ditandai sebagai stok menipis.</p>
      </div>
      <form method="get" class="search-bar">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari kode atau jenis...">
        <button type="submit" class="btn btn-outline btn-sm">Cari</button>
      </form>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Kode</th>
            <th>Jenis Ikan</th>
            <th class="text-right">Jumlah Stok</th>
            <th>Status Ketersediaan</th>
            <th class="text-center">Pilih</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($ikanList)): ?>
            <tr><td colspan="5" class="text-center text-muted">Data stok tidak ditemukan.</td></tr>
          <?php else: ?>
            <?php foreach ($ikanList as $row): ?>
              <tr class="<?= ((int)$row['idIkan'] === $pilihId) ? 'row-selected' : '' ?>">
                <td class="fw-600"><?= e($row['kodeIkan']) ?></td>
                <td><?= e($row['jenis']) ?></td>
                <td class="text-right fw-700">
                  <?= (int)$row['jumlahStok'] ?>
                  <?php if ((int)$row['jumlahStok'] <= 1): ?>
                    <span class="badge badge-danger" style="margin-left:6px;">Stok menipis</span>
                  <?php endif; ?>
                </td>
                <td><?= badge_status($row['status']) ?></td>
                <td class="text-center">
                  <a href="stok_ikan.php?pilih=<?= (int)$row['idIkan'] ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="btn btn-outline btn-sm">Pilih</a>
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
        <h2 class="card-title">Perbarui stok</h2>
        <p class="card-desc">Ubah jumlah stok (bilangan bulat &ge; 0) dan status ketersediaan.</p>
      </div>
    </div>

    <form method="post">
      <input type="hidden" name="aksi" value="update">

      <div class="form-group">
        <label for="idIkan">Pilih kode ikan</label>
        <select id="idIkan" name="idIkan" onchange="window.location='stok_ikan.php?pilih='+this.value;">
          <?php foreach ($pdo->query('SELECT idIkan, kodeIkan, jenis, jumlahStok, status FROM ikan ORDER BY kodeIkan ASC')->fetchAll() as $opt): ?>
            <option value="<?= (int)$opt['idIkan'] ?>" <?= ((int)$opt['idIkan'] === $pilihId) ? 'selected' : '' ?>>
              <?= e($opt['kodeIkan']) ?> — <?= e($opt['jenis']) ?> (Stok: <?= (int)$opt['jumlahStok'] ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="jumlahStok">Jumlah stok</label>
        <input type="number" id="jumlahStok" name="jumlahStok" min="0" step="1" value="<?= (int)($selectedIkan['jumlahStok'] ?? 0) ?>" required>
      </div>

      <div class="form-group">
        <label for="status">Status ketersediaan</label>
        <select id="status" name="status">
          <?php foreach (['siap dijual', 'dipesan', 'terjual'] as $st): ?>
            <option value="<?= e($st) ?>" <?= (($selectedIkan['status'] ?? 'siap dijual') === $st) ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <button type="submit" class="btn btn-primary btn-block mt-2">Simpan pembaruan stok</button>
    </form>
  </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
