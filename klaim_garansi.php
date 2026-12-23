<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Kelola Klaim Garansi Ikan Mati';
$activePage = 'klaim_garansi.php';
$kategori = 'Garansi';

// Proses keputusan admin
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $idKlaim = (int)($_POST['idKlaim'] ?? 0);

    if ($aksi === 'minta_ulang' && $idKlaim > 0) {
        $pdo->prepare("UPDATE klaim_garansi SET statusKlaim='menunggu bukti', statusValidasiVideo='Tidak valid', hasilValidasi='Mohon unggah ulang video unboxing yang lebih jelas tanpa jeda.' WHERE idKlaim=?")
            ->execute([$idKlaim]);
        set_flash('warning', 'Status klaim diubah ke Menunggu bukti agar pelanggan mengunggah ulang video.');
        header('Location: klaim_garansi.php?id=' . $idKlaim);
        exit;
    }

    if ($aksi === 'simpan' && $idKlaim > 0) {
        $statusKlaim = $_POST['statusKlaim'] ?? 'menunggu validasi';
        $tindakLanjut = $_POST['tindakLanjut'] ?? '-';
        $hasilValidasi = trim($_POST['hasilValidasi'] ?? '');

        if (!in_array($statusKlaim, ['menunggu validasi', 'layak', 'tidak layak', 'menunggu bukti'], true)) {
            $statusKlaim = 'menunggu validasi';
        }
        if (!in_array($tindakLanjut, ['Pengembalian dana', 'Penggantian ikan', '-'], true)) {
            $tindakLanjut = '-';
        }
        if ($statusKlaim === 'tidak layak' && $hasilValidasi === '') {
            set_flash('danger', 'Catatan/alasan penolakan wajib diisi untuk klaim Tidak layak.');
            header('Location: klaim_garansi.php?id=' . $idKlaim);
            exit;
        }

        // Ambil nominal harga ikan otomatis dari detail transaksi
        $stTrx = $pdo->prepare('SELECT idTransaksi FROM klaim_garansi WHERE idKlaim = ?');
        $stTrx->execute([$idKlaim]);
        $idTransaksi = (int)$stTrx->fetchColumn();
        $nominalOtomatis = get_subtotal_ikan($pdo, $idTransaksi);

        $upd = $pdo->prepare("UPDATE klaim_garansi SET statusKlaim=?, tindakLanjut=?, hasilValidasi=?, nominalPengembalian=? WHERE idKlaim=?");
        $upd->execute([$statusKlaim, $tindakLanjut, $hasilValidasi !== '' ? $hasilValidasi : null, $nominalOtomatis, $idKlaim]);

        set_flash('success', 'Keputusan klaim garansi berhasil disimpan.');
        header('Location: klaim_garansi.php?id=' . $idKlaim);
        exit;
    }
}

$klaimList = $pdo->query("
    SELECT k.*, t.noTransaksi, t.tglTransaksi, p.nama AS namaPelanggan, p.noKontak,
           COALESCE((SELECT SUM(d.subtotal) FROM detail_transaksi d WHERE d.idTransaksi = t.idTransaksi), 0) AS hargaIkan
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
    <div class="trace-code">UI-09B / UC-09 / FR-08, FR-09 / SEQ-09</div>
    <h1 class="page-title">Kelola Klaim Garansi Ikan Mati</h1>
    <p class="page-subtitle">Tinjau pengajuan klaim dari pelanggan dan tetapkan kelayakan serta tindak lanjutnya.</p>
  </div>
</div>

<?php if (!$selected): ?>
  <section class="card text-center text-muted">Belum ada pengajuan klaim garansi.</section>
<?php else: ?>
<div class="grid-2-eq">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Detail pengajuan</h2>
        <p class="card-desc">Pilih kode klaim untuk melihat rincian pesanan.</p>
      </div>
      <?= badge_status($selected['statusKlaim']) ?>
    </div>

    <form method="get" class="form-group">
      <label for="id">Pilih kode klaim</label>
      <select id="id" name="id" onchange="this.form.submit()">
        <?php foreach ($klaimList as $kl): ?>
          <option value="<?= (int)$kl['idKlaim'] ?>" <?= (int)$kl['idKlaim'] === $idDipilih ? 'selected' : '' ?>>
            <?= e($kl['noKlaim']) ?> — <?= e($kl['noTransaksi']) ?> (<?= e($kl['namaPelanggan']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>

    <?php
      $batasGaransi = date('Y-m-d', strtotime($selected['tglTransaksi'] . ' +3 days'));
    ?>

    <div class="summary-list mb-3">
      <div class="summary-row">
        <span class="text-muted">Pelanggan</span>
        <span class="fw-600"><?= e($selected['namaPelanggan']) ?> (<?= e($selected['noKontak']) ?>)</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Pesanan</span>
        <span class="fw-600"><?= e($selected['noTransaksi']) ?> (<?= tgl_id($selected['tglTransaksi']) ?>)</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Masa garansi</span>
        <span>H+3 (s.d. <?= tgl_id($batasGaransi) ?>)</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Tanggal klaim</span>
        <span><?= tgl_id($selected['tglKlaim']) ?></span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Validasi video</span>
        <span><?= badge_status($selected['statusValidasiVideo']) ?></span>
      </div>
    </div>

    <div class="form-group">
      <label>Keterangan pelanggan</label>
      <div style="background:#f6f9f7;border:1px solid #dfe6e2;border-radius:8px;padding:10px 12px;font-size:13px;">
        <?= e($selected['keterangan']) ?>
      </div>
    </div>

    <div class="btn-group mt-3">
      <a href="validasi_unboxing.php?id=<?= (int)$selected['idKlaim'] ?>" class="btn btn-primary">Buka validasi video (UI-10)</a>
      <form method="post" onsubmit="return confirm('Minta pelanggan mengunggah ulang video unboxing?');" style="display:inline;">
        <input type="hidden" name="aksi" value="minta_ulang">
        <input type="hidden" name="idKlaim" value="<?= (int)$selected['idKlaim'] ?>">
        <button type="submit" class="btn btn-warning-outline">Minta unggah ulang</button>
      </form>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Keputusan klaim</h2>
        <p class="card-desc">Nominal pengembalian otomatis sebesar harga ikan (tanpa ongkir &amp; packing).</p>
      </div>
    </div>

    <form method="post">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="idKlaim" value="<?= (int)$selected['idKlaim'] ?>">

      <div class="form-group">
        <label for="statusKlaim">Hasil pemeriksaan</label>
        <select id="statusKlaim" name="statusKlaim">
          <option value="menunggu validasi" <?= $selected['statusKlaim'] === 'menunggu validasi' ? 'selected' : '' ?>>Menunggu validasi</option>
          <option value="layak" <?= $selected['statusKlaim'] === 'layak' ? 'selected' : '' ?>>Layak</option>
          <option value="tidak layak" <?= $selected['statusKlaim'] === 'tidak layak' ? 'selected' : '' ?>>Tidak layak</option>
          <option value="menunggu bukti" <?= $selected['statusKlaim'] === 'menunggu bukti' ? 'selected' : '' ?>>Menunggu bukti</option>
        </select>
      </div>

      <div class="form-group">
        <label for="tindakLanjut">Tindak lanjut</label>
        <select id="tindakLanjut" name="tindakLanjut">
          <option value="-" <?= $selected['tindakLanjut'] === '-' ? 'selected' : '' ?>>-</option>
          <option value="Pengembalian dana" <?= $selected['tindakLanjut'] === 'Pengembalian dana' ? 'selected' : '' ?>>Pengembalian dana</option>
          <option value="Penggantian ikan" <?= $selected['tindakLanjut'] === 'Penggantian ikan' ? 'selected' : '' ?>>Penggantian ikan</option>
        </select>
      </div>

      <div class="form-group">
        <label>Nominal pengembalian (otomatis harga ikan)</label>
        <input type="text" value="<?= e(rupiah($selected['hargaIkan'])) ?>" readonly style="background:#f3f6f4;font-weight:700;color:#0e6b53;">
      </div>

      <div class="form-group">
        <label for="hasilValidasi">Catatan / alasan penolakan</label>
        <textarea id="hasilValidasi" name="hasilValidasi" placeholder="Tuliskan hasil pemeriksaan atau alasan jika klaim ditolak..."><?= e($selected['hasilValidasi'] ?? '') ?></textarea>
      </div>

      <button type="submit" class="btn btn-primary btn-block mt-2">Simpan keputusan klaim</button>
    </form>
  </section>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
