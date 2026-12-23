<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Kelola Data Ikan';
$activePage = 'data_ikan.php';
$kategori = 'Operasional';

$uploadDir = __DIR__ . '/uploads/ikan/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Proses tambah / ubah / hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'hapus') {
        $idHapus = (int)($_POST['idIkan'] ?? 0);
        // Cek apakah sudah terkait dengan transaksi
        $cek = $pdo->prepare('SELECT COUNT(*) FROM detail_transaksi WHERE idIkan = ?');
        $cek->execute([$idHapus]);
        if ((int)$cek->fetchColumn() > 0) {
            set_flash('danger', 'Data ikan tidak dapat dihapus karena sudah terkait dengan transaksi.');
        } else {
            $stmt = $pdo->prepare('SELECT foto, video FROM ikan WHERE idIkan = ?');
            $stmt->execute([$idHapus]);
            $old = $stmt->fetch();
            if ($old) {
                if (!empty($old['foto']) && is_file(__DIR__ . '/' . $old['foto'])) {
                    @unlink(__DIR__ . '/' . $old['foto']);
                }
                if (!empty($old['video']) && is_file(__DIR__ . '/' . $old['video'])) {
                    @unlink(__DIR__ . '/' . $old['video']);
                }
            }
            $del = $pdo->prepare('DELETE FROM ikan WHERE idIkan = ?');
            $del->execute([$idHapus]);
            set_flash('success', 'Data ikan berhasil dihapus.');
        }
        header('Location: data_ikan.php');
        exit;
    }

    if ($aksi === 'simpan') {
        $idIkan = (int)($_POST['idIkan'] ?? 0);
        $kodeIkan = strtoupper(trim($_POST['kodeIkan'] ?? ''));
        $jenis = trim($_POST['jenis'] ?? '');
        $ukuran = (int)($_POST['ukuran'] ?? 0);
        $harga = (float)($_POST['harga'] ?? 0);
        $hargaModal = (float)($_POST['hargaModal'] ?? 0);
        $jumlahStok = (int)($_POST['jumlahStok'] ?? 0);
        $status = $_POST['status'] ?? 'siap dijual';

        if (!in_array($status, ['siap dijual', 'dipesan', 'terjual'], true)) {
            $status = 'siap dijual';
        }

        if ($kodeIkan === '' || $jenis === '' || $ukuran <= 0 || $harga <= 0) {
            set_flash('danger', 'Kode ikan, jenis, ukuran, dan harga jual wajib diisi dengan benar.');
            header('Location: data_ikan.php' . ($idIkan ? '?edit=' . $idIkan : ''));
            exit;
        }

        // Cek kode unik
        $cekKode = $pdo->prepare('SELECT idIkan FROM ikan WHERE kodeIkan = ? AND idIkan <> ?');
        $cekKode->execute([$kodeIkan, $idIkan]);
        if ($cekKode->fetch()) {
            set_flash('danger', 'Kode ikan ' . $kodeIkan . ' sudah dipakai. Gunakan kode lain.');
            header('Location: data_ikan.php' . ($idIkan ? '?edit=' . $idIkan : ''));
            exit;
        }

        $fotoPath = null;
        $videoPath = null;

        if ($idIkan > 0) {
            $oldStmt = $pdo->prepare('SELECT foto, video FROM ikan WHERE idIkan = ?');
            $oldStmt->execute([$idIkan]);
            $oldData = $oldStmt->fetch();
            $fotoPath = $oldData['foto'] ?? null;
            $videoPath = $oldData['video'] ?? null;
        }

        // Upload foto
        if (!empty($_FILES['foto']['name']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $fname = sanitize_upload_name('foto', $ext);
                if (move_uploaded_file($_FILES['foto']['tmp_name'], $uploadDir . $fname)) {
                    $fotoPath = 'uploads/ikan/' . $fname;
                }
            } else {
                set_flash('warning', 'Format foto tidak didukung. Gunakan jpg, jpeg, png, atau webp.');
            }
        }

        // Upload video
        if (!empty($_FILES['video']['name']) && $_FILES['video']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['video']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['mp4', 'webm', 'mov'], true)) {
                $vname = sanitize_upload_name('video', $ext);
                if (move_uploaded_file($_FILES['video']['tmp_name'], $uploadDir . $vname)) {
                    $videoPath = 'uploads/ikan/' . $vname;
                }
            } else {
                set_flash('warning', 'Format video tidak didukung. Gunakan mp4, webm, atau mov.');
            }
        }

        if ($idIkan > 0) {
            $stmt = $pdo->prepare('UPDATE ikan SET kodeIkan=?, jenis=?, ukuran=?, harga=?, hargaModal=?, jumlahStok=?, status=?, foto=?, video=? WHERE idIkan=?');
            $stmt->execute([$kodeIkan, $jenis, $ukuran, $harga, $hargaModal, $jumlahStok, $status, $fotoPath, $videoPath, $idIkan]);
            set_flash('success', 'Data ikan ' . $kodeIkan . ' berhasil diperbarui.');
        } else {
            $stmt = $pdo->prepare('INSERT INTO ikan (kodeIkan, jenis, ukuran, harga, hargaModal, jumlahStok, status, foto, video) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$kodeIkan, $jenis, $ukuran, $harga, $hargaModal, $jumlahStok, $status, $fotoPath, $videoPath]);
            set_flash('success', 'Data ikan ' . $kodeIkan . ' berhasil ditambahkan.');
        }

        header('Location: data_ikan.php');
        exit;
    }
}

$q = trim($_GET['q'] ?? '');
$params = [];
$sql = 'SELECT i.*, (SELECT COUNT(*) FROM detail_transaksi d WHERE d.idIkan = i.idIkan) AS jmlTrx FROM ikan i';
if ($q !== '') {
    $sql .= ' WHERE i.kodeIkan LIKE ? OR i.jenis LIKE ?';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$sql .= ' ORDER BY i.idIkan ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ikanList = $stmt->fetchAll();

// Mode edit
$editData = null;
if (!empty($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM ikan WHERE idIkan = ?');
    $st->execute([(int)$_GET['edit']]);
    $editData = $st->fetch() ?: null;
}

// Saran kode otomatis untuk tambah baru
$nextKode = 'CPG-' . str_pad((string)((int)$pdo->query('SELECT COALESCE(MAX(idIkan), 0) + 1 FROM ikan')->fetchColumn()), 3, '0', STR_PAD_LEFT);

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-01 / UC-01 / FR-01 / SEQ-01</div>
    <h1 class="page-title">Kelola Data Ikan</h1>
    <p class="page-subtitle">Atur katalog ikan cupang, ukuran, harga jual, harga modal, foto, dan video.</p>
  </div>
  <a href="data_ikan.php" class="btn btn-primary">+ Tambah ikan</a>
</div>

<div class="grid-2-form">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Daftar Ikan Cupang</h2>
        <p class="card-desc">Total <?= count($ikanList) ?> data ikan ditemukan</p>
      </div>
      <form method="get" class="search-bar">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari kode atau jenis...">
        <button type="submit" class="btn btn-outline btn-sm">Cari</button>
      </form>
    </div>

    <div class="alert alert-info mb-3" style="padding:8px 12px;font-size:12.5px;">
      Ikan yang sudah terkait dengan transaksi tidak dapat dihapus.
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Foto</th>
            <th>Kode</th>
            <th>Jenis</th>
            <th>Ukuran</th>
            <th class="text-right">Harga Jual</th>
            <th class="text-right">Stok</th>
            <th>Status</th>
            <th class="text-center">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($ikanList)): ?>
            <tr><td colspan="8" class="text-center text-muted">Belum ada data ikan.</td></tr>
          <?php else: ?>
            <?php foreach ($ikanList as $row): ?>
              <tr class="<?= ($editData && (int)$editData['idIkan'] === (int)$row['idIkan']) ? 'row-selected' : '' ?>">
                <td>
                  <?php if (!empty($row['foto']) && is_file(__DIR__ . '/' . $row['foto'])): ?>
                    <img src="<?= e($row['foto']) ?>" alt="<?= e($row['jenis']) ?>" class="thumb-ikan">
                  <?php else: ?>
                    <div class="thumb-placeholder">NO IMG</div>
                  <?php endif; ?>
                </td>
                <td class="fw-600"><?= e($row['kodeIkan']) ?></td>
                <td>
                  <div class="fw-600"><?= e($row['jenis']) ?></div>
                  <div class="small text-muted">Modal: <?= rupiah($row['hargaModal']) ?></div>
                </td>
                <td><?= (int)$row['ukuran'] ?> cm</td>
                <td class="text-right fw-600"><?= rupiah($row['harga']) ?></td>
                <td class="text-right"><?= (int)$row['jumlahStok'] ?></td>
                <td><?= badge_status($row['status']) ?></td>
                <td class="text-center">
                  <div class="btn-group" style="justify-content:center;">
                    <a href="data_ikan.php?edit=<?= (int)$row['idIkan'] ?>" class="btn btn-outline btn-sm">Ubah</a>
                    <?php if ((int)$row['jmlTrx'] === 0): ?>
                      <form method="post" onsubmit="return confirm('Hapus data ikan <?= e($row['kodeIkan']) ?>?');" style="display:inline;">
                        <input type="hidden" name="aksi" value="hapus">
                        <input type="hidden" name="idIkan" value="<?= (int)$row['idIkan'] ?>">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Hapus</button>
                      </form>
                    <?php else: ?>
                      <button type="button" class="btn btn-outline btn-sm" disabled title="Sudah terkait transaksi" style="opacity:0.5;cursor:not-allowed;">Terkait</button>
                    <?php endif; ?>
                  </div>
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
        <h2 class="card-title"><?= $editData ? 'Ubah data ikan' : 'Tambah data ikan' ?></h2>
        <p class="card-desc"><?= $editData ? 'Perbarui informasi ikan ' . e($editData['kodeIkan']) : 'Isi form di bawah untuk menambah ikan baru.' ?></p>
      </div>
    </div>

    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="idIkan" value="<?= (int)($editData['idIkan'] ?? 0) ?>">

      <div class="form-row">
        <div class="form-group">
          <label for="kodeIkan">Kode ikan (unik)</label>
          <input type="text" id="kodeIkan" name="kodeIkan" value="<?= e($editData['kodeIkan'] ?? $nextKode) ?>" placeholder="CPG-005" required>
        </div>
        <div class="form-group">
          <label for="ukuran">Ukuran (cm)</label>
          <input type="number" id="ukuran" name="ukuran" min="1" value="<?= e($editData['ukuran'] ?? 5) ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label for="jenis">Jenis ikan</label>
        <input type="text" id="jenis" name="jenis" value="<?= e($editData['jenis'] ?? '') ?>" placeholder="Contoh: Halfmoon Blue" required>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="harga">Harga jual (Rp)</label>
          <input type="number" id="harga" name="harga" min="0" step="1000" value="<?= e(isset($editData['harga']) ? (int)$editData['harga'] : '') ?>" placeholder="85000" required>
        </div>
        <div class="form-group">
          <label for="hargaModal">Harga modal (Rp)</label>
          <input type="number" id="hargaModal" name="hargaModal" min="0" step="1000" value="<?= e(isset($editData['hargaModal']) ? (int)$editData['hargaModal'] : '') ?>" placeholder="45000" required>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="jumlahStok">Stok awal</label>
          <input type="number" id="jumlahStok" name="jumlahStok" min="0" value="<?= e($editData['jumlahStok'] ?? 1) ?>" required>
        </div>
        <div class="form-group">
          <label for="status">Status ketersediaan</label>
          <select id="status" name="status">
            <?php foreach (['siap dijual', 'dipesan', 'terjual'] as $st): ?>
              <option value="<?= e($st) ?>" <?= (($editData['status'] ?? 'siap dijual') === $st) ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label for="foto">Upload foto ikan (JPG/PNG/WEBP)</label>
        <input type="file" id="foto" name="foto" accept=".jpg,.jpeg,.png,.webp">
        <?php if (!empty($editData['foto'])): ?>
          <div class="form-hint">Foto tersimpan: <?= e($editData['foto']) ?></div>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label for="video">Upload video ikan (MP4/WEBM)</label>
        <input type="file" id="video" name="video" accept=".mp4,.webm,.mov">
        <?php if (!empty($editData['video'])): ?>
          <div class="form-hint">Video tersimpan: <?= e($editData['video']) ?></div>
        <?php endif; ?>
      </div>

      <div class="btn-group mt-3">
        <button type="submit" class="btn btn-primary"><?= $editData ? 'Simpan perubahan' : 'Simpan data ikan' ?></button>
        <?php if ($editData): ?>
          <a href="data_ikan.php" class="btn btn-outline">Batal</a>
        <?php endif; ?>
      </div>
    </form>
  </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
