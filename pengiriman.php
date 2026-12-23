<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Entry Pengiriman';
$activePage = 'pengiriman.php';
$kategori = 'Operasional';

$idDipilih = (int)($_GET['id'] ?? 0);

// Proses simpan pengiriman
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $idTransaksi = (int)($_POST['idTransaksi'] ?? 0);
    $alamatTujuan = trim($_POST['alamatTujuan'] ?? '');
    $jasaPengiriman = trim($_POST['jasaPengiriman'] ?? '');
    $statusPengiriman = $_POST['statusPengiriman'] ?? 'dikemas';
    $biayaOngkir = max(0, (float)($_POST['biayaOngkir'] ?? 0));
    $biayaPacking = max(0, (float)($_POST['biayaPacking'] ?? 0));
    $nomorResi = trim($_POST['nomorResi'] ?? '');

    if (!in_array($statusPengiriman, ['dikemas', 'dikirim', 'diterima'], true)) {
        $statusPengiriman = 'dikemas';
    }

    if ($idTransaksi <= 0 || $alamatTujuan === '' || $jasaPengiriman === '') {
        set_flash('danger', 'Transaksi, alamat tujuan, dan jasa pengiriman wajib diisi.');
        header('Location: pengiriman.php?id=' . $idTransaksi);
        exit;
    }

    if ($statusPengiriman === 'dikirim' && $nomorResi === '') {
        set_flash('danger', 'Nomor resi wajib diisi saat status pengiriman Dikirim.');
        header('Location: pengiriman.php?id=' . $idTransaksi);
        exit;
    }

    $subtotalIkan = get_subtotal_ikan($pdo, $idTransaksi);
    $totalBaru = $subtotalIkan + $biayaOngkir + $biayaPacking;

    try {
        $pdo->beginTransaction();

        $cek = $pdo->prepare('SELECT idPengiriman FROM pengiriman WHERE idTransaksi = ?');
        $cek->execute([$idTransaksi]);
        $existing = $cek->fetchColumn();

        if ($existing) {
            $upd = $pdo->prepare('UPDATE pengiriman SET alamatTujuan=?, jasaPengiriman=?, biayaOngkir=?, biayaPacking=?, nomorResi=?, statusPengiriman=? WHERE idTransaksi=?');
            $upd->execute([$alamatTujuan, $jasaPengiriman, $biayaOngkir, $biayaPacking, $nomorResi !== '' ? $nomorResi : null, $statusPengiriman, $idTransaksi]);
        } else {
            $ins = $pdo->prepare('INSERT INTO pengiriman (idTransaksi, alamatTujuan, jasaPengiriman, biayaOngkir, biayaPacking, nomorResi, statusPengiriman) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$idTransaksi, $alamatTujuan, $jasaPengiriman, $biayaOngkir, $biayaPacking, $nomorResi !== '' ? $nomorResi : null, $statusPengiriman]);
        }

        // Sinkronisasi total transaksi & tagihan pembayaran
        $pdo->prepare("UPDATE transaksi SET penyerahan='Dikirim', totalPembayaran=? WHERE idTransaksi=?")->execute([$totalBaru, $idTransaksi]);
        $pdo->prepare("UPDATE pembayaran SET jumlah=? WHERE idTransaksi=?")->execute([$totalBaru, $idTransaksi]);

        $pdo->commit();
        set_flash('success', 'Data pengiriman berhasil disimpan. Total pesanan diperbarui menjadi ' . rupiah($totalBaru) . '.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        set_flash('danger', 'Gagal menyimpan pengiriman: ' . $e->getMessage());
    }

    header('Location: pengiriman.php?id=' . $idTransaksi);
    exit;
}

$transaksiList = $pdo->query("
    SELECT t.*, p.nama AS namaPelanggan, p.alamat AS alamatPelanggan,
           pg.alamatTujuan, pg.jasaPengiriman, pg.biayaOngkir, pg.biayaPacking, pg.nomorResi, pg.statusPengiriman
    FROM transaksi t
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    LEFT JOIN pengiriman pg ON pg.idTransaksi = t.idTransaksi
    ORDER BY t.idTransaksi DESC
")->fetchAll();

if ($idDipilih === 0 && !empty($transaksiList)) {
    // Prioritaskan TRX-2026-018 jika ada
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

$subtotalIkan = $selected ? get_subtotal_ikan($pdo, (int)$selected['idTransaksi']) : 0;
$ongkirVal = (float)($selected['biayaOngkir'] ?? 0);
$packingVal = (float)($selected['biayaPacking'] ?? 0);

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-03 / UC-03 / FR-05 / SEQ-03</div>
    <h1 class="page-title">Entry Pengiriman</h1>
    <p class="page-subtitle">Atur jasa kirim, ongkos kirim, biaya packing, status pengiriman, dan nomor resi.</p>
  </div>
</div>

<div class="grid-2-form">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Form Pengiriman</h2>
        <p class="card-desc">Pilih nomor transaksi yang akan diperbarui.</p>
      </div>
    </div>

    <div class="alert alert-danger" style="font-size:12.5px;">
      <strong>Perhatian:</strong> Nomor resi wajib diisi saat status pengiriman <strong>Dikirim</strong>.
    </div>

    <form method="get" class="form-group">
      <label for="pilihTrx">Pilih transaksi</label>
      <select id="pilihTrx" name="id" onchange="this.form.submit()">
        <?php foreach ($transaksiList as $tr): ?>
          <option value="<?= (int)$tr['idTransaksi'] ?>" <?= (int)$tr['idTransaksi'] === $idDipilih ? 'selected' : '' ?>>
            <?= e($tr['noTransaksi']) ?> — <?= e($tr['namaPelanggan']) ?> (<?= e($tr['penyerahan']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>

    <?php if ($selected): ?>
      <form method="post" id="formKirim">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">

        <div class="form-group">
          <label for="alamatTujuan">Alamat tujuan</label>
          <textarea id="alamatTujuan" name="alamatTujuan" required><?= e($selected['alamatTujuan'] ?: $selected['alamatPelanggan']) ?></textarea>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label for="jasaPengiriman">Jasa pengiriman</label>
            <input type="text" id="jasaPengiriman" name="jasaPengiriman" list="kurirList" value="<?= e($selected['jasaPengiriman'] ?: 'JNE YES') ?>" required>
            <datalist id="kurirList">
              <option value="JNE YES">
              <option value="JNE REG">
              <option value="TIKI ONS">
              <option value="GoSend Instant">
              <option value="GrabExpress">
            </datalist>
          </div>
          <div class="form-group">
            <label for="statusPengiriman">Status pengiriman</label>
            <select id="statusPengiriman" name="statusPengiriman">
              <?php foreach (['dikemas', 'dikirim', 'diterima'] as $st): ?>
                <option value="<?= e($st) ?>" <?= (($selected['statusPengiriman'] ?? 'dikemas') === $st) ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label for="biayaOngkir">Biaya ongkir (Rp)</label>
            <input type="number" id="biayaOngkir" name="biayaOngkir" min="0" step="1000" value="<?= (int)$ongkirVal ?>" required>
          </div>
          <div class="form-group">
            <label for="biayaPacking">Biaya packing (Rp)</label>
            <input type="number" id="biayaPacking" name="biayaPacking" min="0" step="1000" value="<?= (int)$packingVal ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label for="nomorResi">Nomor resi</label>
          <input type="text" id="nomorResi" name="nomorResi" value="<?= e($selected['nomorResi'] ?? '') ?>" placeholder="Wajib diisi jika status Dikirim">
        </div>

        <button type="submit" class="btn btn-primary mt-2">Simpan pengiriman</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Informasi pesanan</h2>
        <p class="card-desc">Total otomatis menggabungkan harga ikan, ongkir, dan packing.</p>
      </div>
    </div>

    <?php if ($selected): ?>
      <div class="summary-list">
        <div class="summary-row">
          <span class="text-muted">No. Transaksi</span>
          <span class="fw-600"><?= e($selected['noTransaksi']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Pembeli</span>
          <span class="fw-600"><?= e($selected['namaPelanggan']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Status saat ini</span>
          <span><?= badge_status($selected['statusPengiriman'] ?? 'belum diatur') ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Subtotal ikan</span>
          <span id="infoSubtotal"><?= rupiah($subtotalIkan) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Biaya ongkir</span>
          <span id="infoOngkir"><?= rupiah($ongkirVal) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Biaya packing</span>
          <span id="infoPacking"><?= rupiah($packingVal) ?></span>
        </div>
        <div class="summary-row total">
          <span>Total keseluruhan</span>
          <span id="infoTotal"><?= rupiah($subtotalIkan + $ongkirVal + $packingVal) ?></span>
        </div>
      </div>

      <script>
      (function () {
        var subtotal = <?= json_encode($subtotalIkan) ?>;
        var inpOngkir = document.getElementById('biayaOngkir');
        var inpPacking = document.getElementById('biayaPacking');
        function hitung() {
          var o = Number(inpOngkir.value) || 0;
          var p = Number(inpPacking.value) || 0;
          document.getElementById('infoOngkir').textContent = formatRupiah(o);
          document.getElementById('infoPacking').textContent = formatRupiah(p);
          document.getElementById('infoTotal').textContent = formatRupiah(subtotal + o + p);
        }
        if (inpOngkir && inpPacking) {
          inpOngkir.addEventListener('input', hitung);
          inpPacking.addEventListener('input', hitung);
        }
      })();
      </script>
    <?php endif; ?>
  </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
