<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Entry Transaksi Penjualan';
$activePage = 'transaksi.php';
$kategori = 'Operasional';

// Proses simpan transaksi baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $tglTransaksi = $_POST['tglTransaksi'] ?? date('Y-m-d');
    $idPelanggan = (int)($_POST['idPelanggan'] ?? 0);
    $idIkan = (int)($_POST['idIkan'] ?? 0);
    $jumlah = (int)($_POST['jumlah'] ?? 0);
    $penyerahan = $_POST['penyerahan'] ?? 'Ambil di tempat';

    if (!in_array($penyerahan, ['Ambil di tempat', 'Dikirim'], true)) {
        $penyerahan = 'Ambil di tempat';
    }

    if ($idPelanggan <= 0 || $idIkan <= 0 || $jumlah <= 0) {
        set_flash('danger', 'Pembeli, produk ikan, dan jumlah wajib diisi dengan benar.');
        header('Location: transaksi.php');
        exit;
    }

    // Validasi stok ikan
    $stIkan = $pdo->prepare('SELECT * FROM ikan WHERE idIkan = ?');
    $stIkan->execute([$idIkan]);
    $ikan = $stIkan->fetch();

    if (!$ikan || $ikan['status'] !== 'siap dijual') {
        set_flash('danger', 'Produk ikan tidak tersedia atau tidak berstatus siap dijual.');
        header('Location: transaksi.php');
        exit;
    }

    if ($jumlah > (int)$ikan['jumlahStok']) {
        set_flash('danger', 'Jumlah melebihi stok tersedia (' . (int)$ikan['jumlahStok'] . ' ekor).');
        header('Location: transaksi.php');
        exit;
    }

    $hargaSatuan = (float)$ikan['harga'];
    $subtotal = $hargaSatuan * $jumlah;

    // Buat nomor transaksi otomatis TRX-YYYY-XXX
    $tahun = date('Y', strtotime($tglTransaksi));
    $lastNo = $pdo->query("SELECT noTransaksi FROM transaksi ORDER BY idTransaksi DESC LIMIT 1")->fetchColumn();
    $urut = 1;
    if ($lastNo && preg_match('/(\d+)$/', $lastNo, $m)) {
        $urut = (int)$m[1] + 1;
    }
    $noTransaksi = 'TRX-' . $tahun . '-' . str_pad((string)$urut, 3, '0', STR_PAD_LEFT);

    try {
        $pdo->beginTransaction();

        $insTrx = $pdo->prepare('INSERT INTO transaksi (noTransaksi, idPelanggan, tglTransaksi, penyerahan, totalPembayaran) VALUES (?, ?, ?, ?, ?)');
        $insTrx->execute([$noTransaksi, $idPelanggan, $tglTransaksi, $penyerahan, $subtotal]);
        $idTransaksi = (int)$pdo->lastInsertId();

        $insDet = $pdo->prepare('INSERT INTO detail_transaksi (idTransaksi, idIkan, jumlah, hargaSatuan, subtotal) VALUES (?, ?, ?, ?, ?)');
        $insDet->execute([$idTransaksi, $idIkan, $jumlah, $hargaSatuan, $subtotal]);

        // Kurangi stok & ubah status jika 0
        $stokBaru = (int)$ikan['jumlahStok'] - $jumlah;
        $statusBaru = $stokBaru <= 0 ? 'terjual' : $ikan['status'];
        $updIkan = $pdo->prepare('UPDATE ikan SET jumlahStok = ?, status = ? WHERE idIkan = ?');
        $updIkan->execute([$stokBaru, $statusBaru, $idIkan]);

        // Buat tagihan status menunggu
        $batasWaktu = date('Y-m-d H:i:s', strtotime('+2 days'));
        $insPay = $pdo->prepare('INSERT INTO pembayaran (idTransaksi, tglPembayaran, metode, jumlah, status, batasWaktu) VALUES (?, NULL, ?, ?, ?, ?)');
        $insPay->execute([$idTransaksi, 'GoPay', $subtotal, 'menunggu', $batasWaktu]);

        // Log notifikasi awal
        $insNotif = $pdo->prepare('INSERT INTO notifikasi_pembayaran (idTransaksi, tglDiterima, sumber, referensiGateway, keterangan, status) VALUES (?, NOW(), ?, ?, ?, ?)');
        $insNotif->execute([$idTransaksi, 'Sistem', 'INV-' . date('Ymd') . '-' . str_pad((string)$idTransaksi, 4, '0', STR_PAD_LEFT), 'Tagihan dibuat, menunggu pembayaran pelanggan.', 'menunggu']);

        $pdo->commit();
        set_flash('success', 'Transaksi ' . $noTransaksi . ' berhasil disimpan. Tagihan dibuat dengan status Menunggu.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        set_flash('danger', 'Gagal menyimpan transaksi: ' . $e->getMessage());
    }

    header('Location: transaksi.php');
    exit;
}

$pelangganList = $pdo->query('SELECT * FROM pelanggan ORDER BY nama ASC')->fetchAll();
$ikanSiap = $pdo->query("SELECT * FROM ikan WHERE status = 'siap dijual' AND jumlahStok > 0 ORDER BY kodeIkan ASC")->fetchAll();

$riwayat = $pdo->query("
    SELECT t.*, p.nama AS namaPelanggan,
           GROUP_CONCAT(CONCAT(d.jumlah, 'x ', i.jenis) SEPARATOR ', ') AS itemIkan,
           COALESCE(pb.status, 'menunggu') AS statusBayar,
           pg.statusPengiriman
    FROM transaksi t
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    LEFT JOIN detail_transaksi d ON d.idTransaksi = t.idTransaksi
    LEFT JOIN ikan i ON i.idIkan = d.idIkan
    LEFT JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    LEFT JOIN pengiriman pg ON pg.idTransaksi = t.idTransaksi
    GROUP BY t.idTransaksi
    ORDER BY t.idTransaksi DESC
")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-02 / UC-02 / FR-02 / SEQ-02</div>
    <h1 class="page-title">Entry Transaksi Penjualan</h1>
    <p class="page-subtitle">Catat pesanan baru. Stok otomatis berkurang dan tagihan dibuat berstatus Menunggu.</p>
  </div>
</div>

<div class="grid-2-form">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Transaksi Baru</h2>
        <p class="card-desc">Hanya menampilkan ikan dengan status <strong>siap dijual</strong>.</p>
      </div>
    </div>

    <form method="post" id="formTransaksi">
      <input type="hidden" name="aksi" value="simpan">

      <div class="form-row">
        <div class="form-group">
          <label for="tglTransaksi">Tanggal transaksi</label>
          <input type="date" id="tglTransaksi" name="tglTransaksi" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group">
          <label for="penyerahan">Metode penyerahan</label>
          <select id="penyerahan" name="penyerahan">
            <option value="Ambil di tempat">Ambil di tempat</option>
            <option value="Dikirim">Dikirim</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label for="idPelanggan">Pilih pembeli</label>
        <select id="idPelanggan" name="idPelanggan" required>
          <option value="">-- Pilih pelanggan --</option>
          <?php foreach ($pelangganList as $plg): ?>
            <option value="<?= (int)$plg['idPelanggan'] ?>" data-nama="<?= e($plg['nama']) ?>">
              <?= e($plg['kodePelanggan']) ?> — <?= e($plg['nama']) ?> (<?= e($plg['noKontak']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="idIkan">Pilih produk (siap dijual)</label>
          <select id="idIkan" name="idIkan" required>
            <option value="">-- Pilih ikan --</option>
            <?php foreach ($ikanSiap as $ik): ?>
              <option value="<?= (int)$ik['idIkan'] ?>"
                      data-nama="<?= e($ik['kodeIkan'] . ' - ' . $ik['jenis']) ?>"
                      data-harga="<?= (float)$ik['harga'] ?>"
                      data-stok="<?= (int)$ik['jumlahStok'] ?>">
                <?= e($ik['kodeIkan']) ?> — <?= e($ik['jenis']) ?> (<?= rupiah($ik['harga']) ?>, stok <?= (int)$ik['jumlahStok'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="jumlah">Jumlah beli</label>
          <input type="number" id="jumlah" name="jumlah" min="1" value="1" required>
          <div class="form-hint" id="stokHint">Pilih produk terlebih dahulu.</div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary mt-2">Simpan transaksi</button>
    </form>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Ringkasan transaksi</h2>
        <p class="card-desc">Perhitungan otomatis sebelum transaksi disimpan.</p>
      </div>
    </div>

    <div class="summary-list">
      <div class="summary-row">
        <span class="text-muted">Pembeli</span>
        <span class="fw-600" id="sumPembeli">-</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Produk ikan</span>
        <span class="fw-600" id="sumProduk">-</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Harga satuan</span>
        <span id="sumHarga">Rp0</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Jumlah</span>
        <span id="sumQty">1 ekor</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Penyerahan</span>
        <span id="sumSerah">Ambil di tempat</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Status awal tagihan</span>
        <span><?= badge_status('menunggu') ?></span>
      </div>
      <div class="summary-row total">
        <span>Total pembayaran</span>
        <span id="sumTotal">Rp0</span>
      </div>
    </div>

    <div class="alert alert-info mt-3 mb-0" style="font-size:12.5px;">
      Jika memilih <strong>Dikirim</strong>, tambahkan biaya ongkir, packing, dan resi melalui menu <strong>03 Pengiriman</strong>.
    </div>
  </section>
</div>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Riwayat Transaksi</h2>
      <p class="card-desc">Daftar transaksi terbaru beserta status pembayaran.</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Pembeli</th>
          <th>Produk</th>
          <th>Penyerahan</th>
          <th class="text-right">Total</th>
          <th>Pembayaran</th>
          <th class="text-center">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($riwayat as $r): ?>
          <tr>
            <td class="fw-600"><?= e($r['noTransaksi']) ?></td>
            <td><?= tgl_id($r['tglTransaksi']) ?></td>
            <td><?= e($r['namaPelanggan']) ?></td>
            <td><?= e($r['itemIkan'] ?: '-') ?></td>
            <td><?= e($r['penyerahan']) ?></td>
            <td class="text-right fw-600"><?= rupiah($r['totalPembayaran']) ?></td>
            <td><?= badge_status($r['statusBayar']) ?></td>
            <td class="text-center">
              <div class="btn-group" style="justify-content:center;">
                <a href="nota.php?id=<?= (int)$r['idTransaksi'] ?>" class="btn btn-outline btn-sm">Nota</a>
                <?php if ($r['penyerahan'] === 'Dikirim'): ?>
                  <a href="pengiriman.php?id=<?= (int)$r['idTransaksi'] ?>" class="btn btn-outline btn-sm">Kirim</a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
(function () {
  var selPlg = document.getElementById('idPelanggan');
  var selIkan = document.getElementById('idIkan');
  var inpQty = document.getElementById('jumlah');
  var selSerah = document.getElementById('penyerahan');

  function updateSummary() {
    var optPlg = selPlg.options[selPlg.selectedIndex];
    var optIkan = selIkan.options[selIkan.selectedIndex];
    var harga = Number(optIkan ? optIkan.getAttribute('data-harga') : 0) || 0;
    var stok = Number(optIkan ? optIkan.getAttribute('data-stok') : 0) || 0;
    var qty = Math.max(1, Number(inpQty.value) || 1);

    if (stok > 0) {
      inpQty.max = stok;
      document.getElementById('stokHint').textContent = 'Stok tersedia: ' + stok + ' ekor';
    } else {
      document.getElementById('stokHint').textContent = 'Pilih produk terlebih dahulu.';
    }

    document.getElementById('sumPembeli').textContent = (optPlg && optPlg.value) ? optPlg.getAttribute('data-nama') : '-';
    document.getElementById('sumProduk').textContent = (optIkan && optIkan.value) ? optIkan.getAttribute('data-nama') : '-';
    document.getElementById('sumHarga').textContent = formatRupiah(harga);
    document.getElementById('sumQty').textContent = qty + ' ekor';
    document.getElementById('sumSerah').textContent = selSerah.value;
    document.getElementById('sumTotal').textContent = formatRupiah(harga * qty);
  }

  selPlg.addEventListener('change', updateSummary);
  selIkan.addEventListener('change', updateSummary);
  inpQty.addEventListener('input', updateSummary);
  selSerah.addEventListener('change', updateSummary);
  updateSummary();
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
