<?php
declare(strict_types=1);

require_once __DIR__ . '/config/koneksi.php';

$pageTitle = 'Entry Pembayaran Online';
$activePortal = 'pembayaran';

$step = $_GET['step'] ?? 'pilih';
$idDipilih = (int)($_GET['id'] ?? 0);
$metodeDipilih = $_GET['metode'] ?? 'GoPay';
if (!in_array($metodeDipilih, ['GoPay', 'BRImo'], true)) {
    $metodeDipilih = 'GoPay';
}

// Proses aksi di halaman instruksi (UI-05B)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $idTransaksi = (int)($_POST['idTransaksi'] ?? 0);
    $metode = $_POST['metode'] ?? 'GoPay';
    if (!in_array($metode, ['GoPay', 'BRImo'], true)) {
        $metode = 'GoPay';
    }

    if ($aksi === 'instruksi' && $idTransaksi > 0) {
        $pdo->prepare('UPDATE pembayaran SET metode = ? WHERE idTransaksi = ?')->execute([$metode, $idTransaksi]);
        header('Location: portal_pembayaran.php?step=instruksi&id=' . $idTransaksi . '&metode=' . urlencode($metode));
        exit;
    }

    if ($aksi === 'bayar' && $idTransaksi > 0) {
        $ref = ($metode === 'BRImo' ? 'BRI-' : 'GP-') . date('YmdHis') . '-' . $idTransaksi;
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE pembayaran SET metode=?, status='lunas', tglPembayaran=NOW() WHERE idTransaksi=?")
                ->execute([$metode, $idTransaksi]);
            $pdo->prepare("INSERT INTO notifikasi_pembayaran (idTransaksi, tglDiterima, sumber, referensiGateway, keterangan, status) VALUES (?, NOW(), ?, ?, ?, 'lunas')")
                ->execute([$idTransaksi, $metode . ' Portal', $ref, 'Pembayaran online pelanggan berhasil diselesaikan melalui ' . $metode . '.']);
            $pdo->commit();
            set_flash('success', 'Pembayaran melalui ' . $metode . ' berhasil! Status tagihan sekarang Lunas.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Terjadi kesalahan saat memproses pembayaran: ' . $e->getMessage());
        }
        header('Location: portal_pembayaran.php');
        exit;
    }

    if ($aksi === 'batal' && $idTransaksi > 0) {
        $ref = 'BTL-' . date('YmdHis') . '-' . $idTransaksi;
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE pembayaran SET status='gagal' WHERE idTransaksi=?")->execute([$idTransaksi]);
            $det = $pdo->prepare('SELECT idIkan, jumlah FROM detail_transaksi WHERE idTransaksi = ?');
            $det->execute([$idTransaksi]);
            foreach ($det->fetchAll() as $d) {
                $pdo->prepare("UPDATE ikan SET jumlahStok = jumlahStok + ?, status = 'siap dijual' WHERE idIkan = ?")
                    ->execute([(int)$d['jumlah'], (int)$d['idIkan']]);
            }
            $pdo->prepare("INSERT INTO notifikasi_pembayaran (idTransaksi, tglDiterima, sumber, referensiGateway, keterangan, status) VALUES (?, NOW(), 'Portal Pelanggan', ?, 'Pembayaran dibatalkan oleh pelanggan.', 'gagal')")
                ->execute([$idTransaksi, $ref]);
            $pdo->commit();
            set_flash('warning', 'Pembayaran dibatalkan. Status tagihan diubah ke Gagal dan stok ikan dikembalikan.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Gagal membatalkan pembayaran: ' . $e->getMessage());
        }
        header('Location: portal_pembayaran.php');
        exit;
    }
}

$menungguList = $pdo->query("
    SELECT t.*, p.nama AS namaPelanggan, pb.metode, pb.jumlah AS nominalTagihan, pb.status AS statusBayar, pb.batasWaktu,
           GROUP_CONCAT(CONCAT(d.jumlah, 'x ', i.jenis) SEPARATOR ', ') AS itemIkan
    FROM transaksi t
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    LEFT JOIN detail_transaksi d ON d.idTransaksi = t.idTransaksi
    LEFT JOIN ikan i ON i.idIkan = d.idIkan
    WHERE pb.status = 'menunggu'
    GROUP BY t.idTransaksi
    ORDER BY t.idTransaksi DESC
")->fetchAll();

if ($idDipilih === 0 && !empty($menungguList)) {
    $idDipilih = (int)$menungguList[0]['idTransaksi'];
}

$selected = null;
foreach ($menungguList as $m) {
    if ((int)$m['idTransaksi'] === $idDipilih) {
        $selected = $m;
        break;
    }
}

if ($selected && !isset($_GET['metode'])) {
    $metodeDipilih = $selected['metode'] ?: 'GoPay';
}

include __DIR__ . '/includes/portal_header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code"><?= $step === 'instruksi' ? 'UI-05B / INSTRUKSI PEMBAYARAN' : 'UI-05 / UC-05 / FR-03 / SEQ-05' ?></div>
    <h1 class="page-title"><?= $step === 'instruksi' ? 'Instruksi Pembayaran' : 'Entry Pembayaran Online' ?></h1>
    <p class="page-subtitle">
      <?= $step === 'instruksi'
          ? 'Selesaikan pembayaran sebelum batas waktu berakhir agar pesanan segera diproses.'
          : 'Pilih transaksi berstatus Menunggu dan tentukan metode pembayaran online.' ?>
    </p>
  </div>
</div>

<?php if (!$selected): ?>
  <section class="card text-center" style="padding:36px 20px;">
    <h3 class="mt-0 mb-2">Tidak ada tagihan yang menunggu pembayaran</h3>
    <p class="text-muted mb-3">Semua transaksi saat ini sudah lunas atau dibatalkan. Silakan buat transaksi baru dari panel admin jika ingin menguji pembayaran online.</p>
    <a href="login.php" class="btn btn-primary">Kembali ke Login Admin</a>
  </section>
<?php elseif ($step === 'instruksi'): ?>
  <div class="grid-2-eq">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Ringkasan Tagihan</h2>
          <p class="card-desc">No. Transaksi: <strong><?= e($selected['noTransaksi']) ?></strong></p>
        </div>
        <?= badge_status('menunggu') ?>
      </div>

      <div class="summary-list">
        <div class="summary-row">
          <span class="text-muted">Pelanggan</span>
          <span class="fw-600"><?= e($selected['namaPelanggan']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Item pesanan</span>
          <span><?= e($selected['itemIkan'] ?: '-') ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Metode dipilih</span>
          <span class="fw-700"><?= e($metodeDipilih) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Batas waktu</span>
          <span class="fw-600" style="color:#92400e;"><?= tgl_id($selected['batasWaktu'], true) ?> WIB</span>
        </div>
        <div class="summary-row total">
          <span>Total dibayar</span>
          <span><?= rupiah($selected['nominalTagihan']) ?></span>
        </div>
      </div>
    </section>

    <section class="card">
      <h2 class="card-title mb-2">Pembayaran via <?= e($metodeDipilih) ?></h2>
      <div class="alert alert-warning small">
        Selesaikan pembayaran sebelum <strong><?= tgl_id($selected['batasWaktu'], true) ?> WIB</strong>.
      </div>

      <?php if ($metodeDipilih === 'BRImo'): ?>
        <div style="background:#f6faf8;border:1px solid #d5e2db;border-radius:10px;padding:14px;margin-bottom:14px;">
          <div class="small text-muted">Nomor Virtual Account BRImo</div>
          <div style="font-size:20px;font-weight:700;letter-spacing:1px;color:#0f3229;">88810 0812 0000 <?= str_pad((string)$selected['idTransaksi'], 4, '0', STR_PAD_LEFT) ?></div>
          <div class="small text-muted mt-2">Atas nama: Sistem Cupang &bull; Nominal tepat <?= rupiah($selected['nominalTagihan']) ?></div>
        </div>
      <?php else: ?>
        <div style="background:#f6faf8;border:1px solid #d5e2db;border-radius:10px;padding:14px;margin-bottom:14px;">
          <div class="small text-muted">Nomor Merchant / Kode GoPay</div>
          <div style="font-size:20px;font-weight:700;letter-spacing:1px;color:#0f3229;">GP-CUPANG-<?= str_pad((string)$selected['idTransaksi'], 4, '0', STR_PAD_LEFT) ?></div>
          <div class="small text-muted mt-2">Buka aplikasi GoPay lalu konfirmasi nominal <?= rupiah($selected['nominalTagihan']) ?></div>
        </div>
      <?php endif; ?>

      <form method="post" class="mb-2">
        <input type="hidden" name="aksi" value="bayar">
        <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">
        <input type="hidden" name="metode" value="<?= e($metodeDipilih) ?>">
        <button type="submit" class="btn btn-primary btn-block">Lanjut ke <?= e($metodeDipilih) ?> (Simulasi Bayar Lunas)</button>
      </form>

      <div class="btn-group mt-2">
        <a href="portal_pembayaran.php?id=<?= (int)$selected['idTransaksi'] ?>&metode=<?= urlencode($metodeDipilih) ?>" class="btn btn-outline" style="flex:1;">Ganti metode</a>
        <form method="post" onsubmit="return confirm('Batalkan pembayaran transaksi <?= e($selected['noTransaksi']) ?>?');" style="flex:1;">
          <input type="hidden" name="aksi" value="batal">
          <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">
          <button type="submit" class="btn btn-danger-outline btn-block">Batalkan pembayaran</button>
        </form>
      </div>
    </section>
  </div>
<?php else: ?>
  <div class="grid-2-eq">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Tagihan pesanan</h2>
          <p class="card-desc">Pilih nomor transaksi yang masih berstatus Menunggu.</p>
        </div>
      </div>

      <form method="get" class="form-group">
        <label for="id">Nomor transaksi</label>
        <select id="id" name="id" onchange="this.form.submit()">
          <?php foreach ($menungguList as $m): ?>
            <option value="<?= (int)$m['idTransaksi'] ?>" <?= (int)$m['idTransaksi'] === $idDipilih ? 'selected' : '' ?>>
              <?= e($m['noTransaksi']) ?> — <?= e($m['namaPelanggan']) ?> (<?= rupiah($m['nominalTagihan']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </form>

      <div class="summary-list">
        <div class="summary-row">
          <span class="text-muted">Pembeli</span>
          <span class="fw-600"><?= e($selected['namaPelanggan']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Produk</span>
          <span><?= e($selected['itemIkan'] ?: '-') ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Penyerahan</span>
          <span><?= e($selected['penyerahan']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Status saat ini</span>
          <span><?= badge_status('menunggu') ?></span>
        </div>
        <div class="summary-row total">
          <span>Total tagihan</span>
          <span><?= rupiah($selected['nominalTagihan']) ?></span>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Metode pembayaran</h2>
          <p class="card-desc">Pilih salah satu saluran pembayaran online berikut.</p>
        </div>
      </div>

      <form method="post">
        <input type="hidden" name="aksi" value="instruksi">
        <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">

        <label class="method-option <?= $metodeDipilih === 'GoPay' ? 'selected' : '' ?>">
          <input type="radio" name="metode" value="GoPay" <?= $metodeDipilih === 'GoPay' ? 'checked' : '' ?>>
          <div>
            <div class="fw-700">GoPay</div>
            <div class="small text-muted">Pembayaran instan lewat dompet digital GoPay.</div>
          </div>
        </label>

        <label class="method-option <?= $metodeDipilih === 'BRImo' ? 'selected' : '' ?>">
          <input type="radio" name="metode" value="BRImo" <?= $metodeDipilih === 'BRImo' ? 'checked' : '' ?>>
          <div>
            <div class="fw-700">BRImo</div>
            <div class="small text-muted">Transfer Virtual Account melalui aplikasi BRImo.</div>
          </div>
        </label>

        <button type="submit" class="btn btn-primary btn-block mt-3">Tampilkan instruksi bayar</button>
      </form>
    </section>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/portal_footer.php'; ?>
