<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Cetak Nota Penjualan';
$activePage = 'nota.php';
$kategori = 'Operasional';

$transaksiList = $pdo->query("
    SELECT t.idTransaksi, t.noTransaksi, t.tglTransaksi, p.nama AS namaPelanggan
    FROM transaksi t
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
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

$trx = null;
$detailList = [];
$subtotalIkan = 0.0;

if ($idDipilih > 0) {
    $st = $pdo->prepare("
        SELECT t.*, p.kodePelanggan, p.nama AS namaPelanggan, p.noKontak, p.alamat AS alamatPelanggan,
               pg.alamatTujuan, pg.jasaPengiriman, pg.biayaOngkir, pg.biayaPacking, pg.nomorResi, pg.statusPengiriman,
               pb.metode AS metodeBayar, pb.status AS statusBayar, pb.tglPembayaran
        FROM transaksi t
        JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
        LEFT JOIN pengiriman pg ON pg.idTransaksi = t.idTransaksi
        LEFT JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
        WHERE t.idTransaksi = ?
    ");
    $st->execute([$idDipilih]);
    $trx = $st->fetch() ?: null;

    if ($trx) {
        $stDet = $pdo->prepare("
            SELECT d.*, i.kodeIkan, i.jenis, i.ukuran
            FROM detail_transaksi d
            JOIN ikan i ON i.idIkan = d.idIkan
            WHERE d.idTransaksi = ?
        ");
        $stDet->execute([$idDipilih]);
        $detailList = $stDet->fetchAll();
        foreach ($detailList as $d) {
            $subtotalIkan += (float)$d['subtotal'];
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-head no-print">
  <div>
    <div class="trace-code">UI-06 / UC-06 / FR-13 / SEQ-06</div>
    <h1 class="page-title">Cetak Nota / Bukti Penjualan</h1>
    <p class="page-subtitle">Pilih nomor transaksi untuk melihat pratinjau nota, simpan sebagai PDF, atau cetak langsung.</p>
  </div>
</div>

<div class="grid-2-sidebar-panel">
  <section class="card no-print">
    <h2 class="card-title mb-2">Pilih Transaksi</h2>
    <p class="card-desc mb-3">Tampilkan nota penjualan sesuai nomor transaksi.</p>

    <form method="get" class="form-group">
      <label for="id">Nomor transaksi</label>
      <select id="id" name="id" onchange="this.form.submit()">
        <?php foreach ($transaksiList as $tr): ?>
          <option value="<?= (int)$tr['idTransaksi'] ?>" <?= (int)$tr['idTransaksi'] === $idDipilih ? 'selected' : '' ?>>
            <?= e($tr['noTransaksi']) ?> — <?= e($tr['namaPelanggan']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>

    <div class="btn-group mt-3" style="flex-direction:column;">
      <button type="button" class="btn btn-primary btn-block" onclick="window.print()">Cetak nota</button>
      <button type="button" class="btn btn-outline btn-block" onclick="window.print()">Simpan PDF</button>
    </div>

    <div class="form-hint mt-3">
      Untuk menyimpan sebagai PDF, pada dialog cetak browser pilih tujuan <strong>Save as PDF</strong>.
    </div>
  </section>

  <section class="nota-paper">
    <?php if (!$trx): ?>
      <p class="text-muted text-center">Belum ada transaksi yang dipilih.</p>
    <?php else: ?>
      <div class="nota-head">
        <div>
          <div class="nota-brand">SISTEM CUPANG</div>
          <div style="font-size:13px;font-weight:700;color:#0e6b53;letter-spacing:0.6px;margin-top:2px;">BUKTI PENJUALAN</div>
          <div class="small text-muted mt-2">Toko Ikan Hias Cupang &bull; Bandung</div>
        </div>
        <div class="text-right">
          <div class="fw-700" style="font-size:15px;"><?= e($trx['noTransaksi']) ?></div>
          <div class="small text-muted">Tanggal: <?= tgl_id($trx['tglTransaksi']) ?></div>
          <div class="mt-2"><?= badge_status($trx['statusBayar'] ?? 'menunggu') ?></div>
        </div>
      </div>

      <div class="form-row mb-3">
        <div>
          <div class="small text-muted fw-600">DITUJUKAN KEPADA</div>
          <div class="fw-700"><?= e($trx['namaPelanggan']) ?> (<?= e($trx['kodePelanggan']) ?>)</div>
          <div class="small"><?= e($trx['noKontak']) ?></div>
          <div class="small text-muted"><?= e($trx['alamatTujuan'] ?: $trx['alamatPelanggan']) ?></div>
        </div>
        <div>
          <div class="small text-muted fw-600">PENYERAHAN &amp; PEMBAYARAN</div>
          <div class="small">Penyerahan: <strong><?= e($trx['penyerahan']) ?></strong></div>
          <?php if ($trx['penyerahan'] === 'Dikirim' && !empty($trx['jasaPengiriman'])): ?>
            <div class="small">Kurir: <strong><?= e($trx['jasaPengiriman']) ?></strong> <?= $trx['nomorResi'] ? '(' . e($trx['nomorResi']) . ')' : '' ?></div>
          <?php endif; ?>
          <div class="small">Metode bayar: <strong><?= e($trx['metodeBayar'] ?? 'GoPay') ?></strong></div>
          <?php if (!empty($trx['tglPembayaran'])): ?>
            <div class="small">Tgl bayar: <?= tgl_id($trx['tglPembayaran'], true) ?></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="table-wrap mb-3">
        <table>
          <thead>
            <tr>
              <th>Kode</th>
              <th>Produk Ikan</th>
              <th class="text-center">Ukuran</th>
              <th class="text-right">Harga Satuan</th>
              <th class="text-center">Jumlah</th>
              <th class="text-right">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($detailList as $d): ?>
              <tr>
                <td class="fw-600"><?= e($d['kodeIkan']) ?></td>
                <td><?= e($d['jenis']) ?></td>
                <td class="text-center"><?= (int)$d['ukuran'] ?> cm</td>
                <td class="text-right"><?= rupiah($d['hargaSatuan']) ?></td>
                <td class="text-center"><?= (int)$d['jumlah'] ?></td>
                <td class="text-right fw-600"><?= rupiah($d['subtotal']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php
        $ongkir = (float)($trx['biayaOngkir'] ?? 0);
        $packing = (float)($trx['biayaPacking'] ?? 0);
        $grandTotal = $subtotalIkan + $ongkir + $packing;
      ?>

      <div style="max-width:340px;margin-left:auto;">
        <div class="summary-list">
          <div class="summary-row">
            <span class="text-muted">Subtotal ikan</span>
            <span class="fw-600"><?= rupiah($subtotalIkan) ?></span>
          </div>
          <div class="summary-row">
            <span class="text-muted">Biaya ongkir</span>
            <span><?= rupiah($ongkir) ?></span>
          </div>
          <div class="summary-row">
            <span class="text-muted">Biaya packing</span>
            <span><?= rupiah($packing) ?></span>
          </div>
          <div class="summary-row total">
            <span>Total dibayar</span>
            <span><?= rupiah($grandTotal) ?></span>
          </div>
        </div>
      </div>

      <div style="margin-top:26px;padding-top:12px;border-top:1px dashed #d3ddd7;font-size:12px;color:#5c7068;">
        Catatan: Simpan nota ini sebagai bukti transaksi dan syarat pengajuan garansi ikan mati (wajib disertai video unboxing tanpa jeda).
      </div>
    <?php endif; ?>
  </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
