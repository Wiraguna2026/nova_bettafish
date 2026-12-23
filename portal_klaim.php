<?php
declare(strict_types=1);

require_once __DIR__ . '/config/koneksi.php';

$pageTitle = 'Ajukan Klaim Garansi Ikan Mati';
$activePortal = 'klaim';

$uploadDir = __DIR__ . '/uploads/unboxing/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Proses pengajuan klaim baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'ajukan') {
    $idTransaksi = (int)($_POST['idTransaksi'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($idTransaksi <= 0 || $keterangan === '') {
        set_flash('danger', 'Pilih transaksi dan isi keterangan klaim dengan jelas.');
        header('Location: portal_klaim.php');
        exit;
    }

    $videoPath = null;
    if (!empty($_FILES['videoUnboxing']['name']) && $_FILES['videoUnboxing']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['videoUnboxing']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'webm', 'mov'], true)) {
            set_flash('danger', 'Format video harus .mp4, .webm, atau .mov.');
            header('Location: portal_klaim.php?id=' . $idTransaksi);
            exit;
        }
        $vname = sanitize_upload_name('unboxing', $ext);
        if (move_uploaded_file($_FILES['videoUnboxing']['tmp_name'], $uploadDir . $vname)) {
            $videoPath = 'uploads/unboxing/' . $vname;
        }
    }

    $hargaIkan = get_subtotal_ikan($pdo, $idTransaksi);

    $lastNo = $pdo->query('SELECT noKlaim FROM klaim_garansi ORDER BY idKlaim DESC LIMIT 1')->fetchColumn();
    $urut = 1;
    if ($lastNo && preg_match('/(\d+)$/', $lastNo, $m)) {
        $urut = (int)$m[1] + 1;
    }
    $noKlaim = 'KLM-' . date('Y') . '-' . str_pad((string)$urut, 3, '0', STR_PAD_LEFT);

    $ins = $pdo->prepare("
        INSERT INTO klaim_garansi (noKlaim, idTransaksi, tglKlaim, keterangan, videoUnboxing, statusValidasiVideo, statusKlaim, tindakLanjut, hasilValidasi, nominalPengembalian)
        VALUES (?, ?, CURDATE(), ?, ?, 'Belum diperiksa', 'menunggu validasi', '-', NULL, ?)
    ");
    $ins->execute([$noKlaim, $idTransaksi, $keterangan, $videoPath, $hargaIkan]);

    set_flash('success', 'Pengajuan klaim ' . $noKlaim . ' berhasil dikirim dan menunggu validasi admin.');
    header('Location: portal_klaim.php?id=' . $idTransaksi);
    exit;
}

$transaksiList = $pdo->query("
    SELECT t.*, p.nama AS namaPelanggan,
           COALESCE((SELECT SUM(d.subtotal) FROM detail_transaksi d WHERE d.idTransaksi = t.idTransaksi), 0) AS hargaIkan,
           COALESCE(pg.biayaOngkir, 0) AS biayaOngkir,
           COALESCE(pg.biayaPacking, 0) AS biayaPacking,
           GROUP_CONCAT(CONCAT(d.jumlah, 'x ', i.jenis) SEPARATOR ', ') AS itemIkan
    FROM transaksi t
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    LEFT JOIN pengiriman pg ON pg.idTransaksi = t.idTransaksi
    LEFT JOIN detail_transaksi d ON d.idTransaksi = t.idTransaksi
    LEFT JOIN ikan i ON i.idIkan = d.idIkan
    GROUP BY t.idTransaksi
    ORDER BY t.idTransaksi DESC
")->fetchAll();

$idDipilih = (int)($_GET['id'] ?? 0);
if ($idDipilih === 0 && !empty($transaksiList)) {
    foreach ($transaksiList as $tr) {
        if ($tr['noTransaksi'] === 'TRX-2026-018') {
            $idDipilih = (int)$tr['idTransaksi'];
            break;
        }
    }
    if ($idDipilih === 0) {
        $idDipilih = (int)$transaksiList[0]['idTransaksi'];
    }
}

$selected = null;
foreach ($transaksiList as $tr) {
    if ((int)$tr['idTransaksi'] === $idDipilih) {
        $selected = $tr;
        break;
    }
}

$klaimTerkait = [];
if ($selected) {
    $stK = $pdo->prepare('SELECT * FROM klaim_garansi WHERE idTransaksi = ? ORDER BY idKlaim DESC');
    $stK->execute([(int)$selected['idTransaksi']]);
    $klaimTerkait = $stK->fetchAll();
}

include __DIR__ . '/includes/portal_header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-09 / UC-09 / FR-08 / SEQ-09</div>
    <h1 class="page-title">Ajukan Klaim Garansi Ikan Mati</h1>
    <p class="page-subtitle">Sertakan keterangan kondisi ikan dan video unboxing tanpa jeda untuk proses validasi.</p>
  </div>
</div>

<div class="grid-2-form">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Form Pengajuan Klaim</h2>
        <p class="card-desc">Nominal garansi hanya menghitung harga ikan (tidak termasuk ongkir dan packing).</p>
      </div>
    </div>

    <form method="get" class="form-group">
      <label for="id">Pilih transaksi</label>
      <select id="id" name="id" onchange="this.form.submit()">
        <?php foreach ($transaksiList as $tr): ?>
          <option value="<?= (int)$tr['idTransaksi'] ?>" <?= (int)$tr['idTransaksi'] === $idDipilih ? 'selected' : '' ?>>
            <?= e($tr['noTransaksi']) ?> — <?= e($tr['namaPelanggan']) ?> (<?= tgl_id($tr['tglTransaksi']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>

    <?php if ($selected): ?>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="aksi" value="ajukan">
        <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">

        <div class="form-group">
          <label for="keterangan">Keterangan klaim</label>
          <textarea id="keterangan" name="keterangan" placeholder="Jelaskan kondisi ikan saat paket dibuka..." required></textarea>
        </div>

        <div class="form-group">
          <label for="videoUnboxing">Unggah video unboxing (.mp4 / .webm)</label>
          <input type="file" id="videoUnboxing" name="videoUnboxing" accept=".mp4,.webm,.mov">
          <div class="form-hint">Pastikan paket direkam utuh dari awal sebelum segel dibuka sampai ikan terlihat jelas.</div>
        </div>

        <button type="submit" class="btn btn-primary mt-2">Kirim pengajuan klaim</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Pesanan dan status klaim</h2>
        <p class="card-desc">Rincian nilai klaim otomatis dari transaksi yang dipilih.</p>
      </div>
    </div>

    <?php if ($selected): ?>
      <div class="summary-list mb-3">
        <div class="summary-row">
          <span class="text-muted">No. Transaksi</span>
          <span class="fw-600"><?= e($selected['noTransaksi']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Pembeli</span>
          <span class="fw-600"><?= e($selected['namaPelanggan']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Item ikan</span>
          <span><?= e($selected['itemIkan'] ?: '-') ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Ongkir &amp; packing (tidak diklaim)</span>
          <span class="text-muted"><?= rupiah((float)$selected['biayaOngkir'] + (float)$selected['biayaPacking']) ?></span>
        </div>
        <div class="summary-row total">
          <span>Harga ikan yang diklaim</span>
          <span><?= rupiah($selected['hargaIkan']) ?></span>
        </div>
      </div>

      <h3 style="font-size:13.5px;margin:14px 0 8px;">Riwayat klaim pada pesanan ini</h3>
      <?php if (empty($klaimTerkait)): ?>
        <div class="small text-muted">Belum ada klaim yang diajukan untuk transaksi ini.</div>
      <?php else: ?>
        <?php foreach ($klaimTerkait as $kl): ?>
          <div style="border:1px solid #dfe6e2;border-radius:10px;padding:10px 12px;margin-bottom:8px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
              <strong><?= e($kl['noKlaim']) ?></strong>
              <?= badge_status($kl['statusKlaim']) ?>
            </div>
            <div class="small text-muted mb-2"><?= tgl_id($kl['tglKlaim']) ?> &bull; Video: <?= e($kl['statusValidasiVideo']) ?></div>
            <div class="small"><?= e($kl['keterangan']) ?></div>
            <?php if (!empty($kl['hasilValidasi'])): ?>
              <div class="small mt-2" style="color:#166534;"><strong>Catatan admin:</strong> <?= e($kl['hasilValidasi']) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<?php include __DIR__ . '/includes/portal_footer.php'; ?>
