<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Validasi Video Unboxing';
$activePage = 'validasi_unboxing.php';
$kategori = 'Garansi';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $idKlaim = (int)($_POST['idKlaim'] ?? 0);
    $statusValidasiVideo = $_POST['statusValidasiVideo'] ?? 'Belum diperiksa';
    $statusKlaim = $_POST['statusKlaim'] ?? 'menunggu validasi';
    $hasilValidasi = trim($_POST['hasilValidasi'] ?? '');

    if (!in_array($statusValidasiVideo, ['Belum diperiksa', 'Valid', 'Tidak valid'], true)) {
        $statusValidasiVideo = 'Belum diperiksa';
    }
    if (!in_array($statusKlaim, ['menunggu validasi', 'layak', 'tidak layak', 'menunggu bukti'], true)) {
        $statusKlaim = 'menunggu validasi';
    }

    if ($statusKlaim === 'tidak layak' && $hasilValidasi === '') {
        set_flash('danger', 'Catatan pemeriksaan wajib diisi jika klaim dinyatakan Tidak layak.');
        header('Location: validasi_unboxing.php?id=' . $idKlaim);
        exit;
    }

    $upd = $pdo->prepare('UPDATE klaim_garansi SET statusValidasiVideo=?, statusKlaim=?, hasilValidasi=? WHERE idKlaim=?');
    $upd->execute([$statusValidasiVideo, $statusKlaim, $hasilValidasi !== '' ? $hasilValidasi : null, $idKlaim]);

    set_flash('success', 'Hasil pemeriksaan video unboxing berhasil disimpan.');
    header('Location: validasi_unboxing.php?id=' . $idKlaim);
    exit;
}

$klaimList = $pdo->query("
    SELECT k.*, t.noTransaksi, p.nama AS namaPelanggan
    FROM klaim_garansi k
    JOIN transaksi t ON t.idTransaksi = k.idTransaksi
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    ORDER BY k.idKlaim DESC
")->fetchAll();

$idDipilih = (int)($_GET['id'] ?? ($klaimList[0]['idKlaim'] ?? 0));
$selected = null;
foreach ($klaimList as $kl) {
    if ((int)$kl['idKlaim'] === $idDipilih) {
        $selected = $kl;
        break;
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-10 / UC-10 / FR-09 / SEQ-10</div>
    <h1 class="page-title">Validasi Video Unboxing</h1>
    <p class="page-subtitle">Putar bukti video unboxing dari pelanggan dan catat hasil validasinya.</p>
  </div>
</div>

<?php if (!$selected): ?>
  <section class="card text-center text-muted">Belum ada data klaim yang perlu divalidasi.</section>
<?php else: ?>
<div class="grid-2-form">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Video Unboxing — <?= e($selected['noKlaim']) ?></h2>
        <p class="card-desc">Pesanan <?= e($selected['noTransaksi']) ?> &bull; <?= e($selected['namaPelanggan']) ?></p>
      </div>
      <?= badge_status($selected['statusValidasiVideo']) ?>
    </div>

    <form method="get" class="form-group">
      <label for="id">Pilih kode klaim</label>
      <select id="id" name="id" onchange="this.form.submit()">
        <?php foreach ($klaimList as $kl): ?>
          <option value="<?= (int)$kl['idKlaim'] ?>" <?= (int)$kl['idKlaim'] === $idDipilih ? 'selected' : '' ?>>
            <?= e($kl['noKlaim']) ?> — <?= e($kl['namaPelanggan']) ?> (<?= e($kl['statusValidasiVideo']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>

    <?php if (!empty($selected['videoUnboxing']) && is_file(__DIR__ . '/' . $selected['videoUnboxing'])): ?>
      <video class="video-player" controls>
        <source src="<?= e($selected['videoUnboxing']) ?>" type="video/mp4">
        Browser Anda tidak mendukung pemutar video HTML5.
      </video>
      <div class="form-hint mt-2">File: <?= e($selected['videoUnboxing']) ?></div>
    <?php else: ?>
      <div class="video-empty">
        <div class="fw-700 mb-2">Belum ada berkas video unboxing yang diunggah</div>
        <div class="small">Pelanggan dapat mengunggah video melalui halaman <strong>Portal Pelanggan — Klaim Garansi (UI-09)</strong>.</div>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Hasil pemeriksaan</h2>
        <p class="card-desc">Tentukan kevalidan video dan kelayakan klaim garansi.</p>
      </div>
    </div>

    <form method="post">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="idKlaim" value="<?= (int)$selected['idKlaim'] ?>">

      <div class="form-group">
        <label for="statusValidasiVideo">Validasi video</label>
        <select id="statusValidasiVideo" name="statusValidasiVideo">
          <option value="Valid" <?= $selected['statusValidasiVideo'] === 'Valid' ? 'selected' : '' ?>>Valid</option>
          <option value="Tidak valid" <?= $selected['statusValidasiVideo'] === 'Tidak valid' ? 'selected' : '' ?>>Tidak valid</option>
          <option value="Belum diperiksa" <?= $selected['statusValidasiVideo'] === 'Belum diperiksa' ? 'selected' : '' ?>>Belum diperiksa</option>
        </select>
      </div>

      <div class="form-group">
        <label for="statusKlaim">Kelayakan klaim</label>
        <select id="statusKlaim" name="statusKlaim">
          <option value="layak" <?= $selected['statusKlaim'] === 'layak' ? 'selected' : '' ?>>Layak</option>
          <option value="tidak layak" <?= $selected['statusKlaim'] === 'tidak layak' ? 'selected' : '' ?>>Tidak layak</option>
          <option value="menunggu bukti" <?= $selected['statusKlaim'] === 'menunggu bukti' ? 'selected' : '' ?>>Menunggu bukti</option>
          <option value="menunggu validasi" <?= $selected['statusKlaim'] === 'menunggu validasi' ? 'selected' : '' ?>>Menunggu validasi</option>
        </select>
      </div>

      <div class="form-group">
        <label for="hasilValidasi">Catatan pemeriksaan (wajib jika Tidak layak)</label>
        <textarea id="hasilValidasi" name="hasilValidasi" placeholder="Misal: Video utuh tanpa jeda, ikan terlihat mati saat plastik dibuka."><?= e($selected['hasilValidasi'] ?? '') ?></textarea>
      </div>

      <div class="btn-group mt-2">
        <button type="submit" class="btn btn-primary">Simpan hasil</button>
        <a href="klaim_garansi.php?id=<?= (int)$selected['idKlaim'] ?>" class="btn btn-outline">Kembali ke Klaim</a>
      </div>
    </form>
  </section>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
