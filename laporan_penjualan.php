<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Laporan Penjualan';
$activePage = 'laporan_penjualan.php';
$kategori = 'Pelaporan';

$periode = $_GET['periode'] ?? 'bulanan';
if (!in_array($periode, ['harian', 'mingguan', 'bulanan'], true)) {
    $periode = 'bulanan';
}
$bulan = $_GET['bulan'] ?? '2026-12';
$tglRef = $_GET['tanggal'] ?? date('Y-m-d');

// Tentukan rentang tanggal
if ($periode === 'harian') {
    $startDate = $tglRef;
    $endDate = $tglRef;
} elseif ($periode === 'mingguan') {
    $endDate = $tglRef;
    $startDate = date('Y-m-d', strtotime($tglRef . ' -6 days'));
} else {
    $startDate = $bulan . '-01';
    $endDate = date('Y-m-t', strtotime($startDate));
}

$st = $pdo->prepare("
    SELECT t.idTransaksi, t.noTransaksi, t.tglTransaksi, p.nama AS namaPelanggan,
           COALESCE(SUM(d.subtotal), 0) AS pemasukanIkan,
           COALESCE(SUM(d.jumlah * i.hargaModal), 0) AS totalModal,
           COALESCE(pg.biayaOngkir, 0) AS biayaOngkir,
           COALESCE(pg.biayaPacking, 0) AS biayaPacking,
           COALESCE(pb.status, 'menunggu') AS statusBayar,
           GROUP_CONCAT(CONCAT(d.jumlah, 'x ', i.jenis) SEPARATOR ', ') AS itemIkan
    FROM transaksi t
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    LEFT JOIN detail_transaksi d ON d.idTransaksi = t.idTransaksi
    LEFT JOIN ikan i ON i.idIkan = d.idIkan
    LEFT JOIN pengiriman pg ON pg.idTransaksi = t.idTransaksi
    LEFT JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    WHERE t.tglTransaksi BETWEEN ? AND ? AND COALESCE(pb.status, 'menunggu') = 'lunas'
    GROUP BY t.idTransaksi
    ORDER BY t.tglTransaksi DESC
");
$st->execute([$startDate, $endDate]);
$rincian = $st->fetchAll();

// Refund garansi yang berstatus layak + Pengembalian dana pada rentang tanggal
$stRef = $pdo->prepare("
    SELECT COALESCE(SUM(k.nominalPengembalian), 0)
    FROM klaim_garansi k
    WHERE k.statusKlaim = 'layak'
      AND k.tindakLanjut = 'Pengembalian dana'
      AND k.tglKlaim BETWEEN ? AND ?
");
$stRef->execute([$startDate, $endDate]);
$refundGaransi = (float)$stRef->fetchColumn();

$pemasukanIkan = 0.0;
$totalModal = 0.0;
foreach ($rincian as $r) {
    $pemasukanIkan += (float)$r['pemasukanIkan'];
    $totalModal += (float)$r['totalModal'];
}
$keuntungan = $pemasukanIkan - $totalModal - $refundGaransi;

// Ekspor CSV
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_penjualan_' . $startDate . '_' . $endDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No Transaksi', 'Tanggal', 'Pelanggan', 'Produk', 'Pemasukan Ikan', 'Harga Modal', 'Ongkir', 'Packing', 'Status Bayar']);
    foreach ($rincian as $r) {
        fputcsv($out, [
            $r['noTransaksi'],
            $r['tglTransaksi'],
            $r['namaPelanggan'],
            $r['itemIkan'],
            (int)$r['pemasukanIkan'],
            (int)$r['totalModal'],
            (int)$r['biayaOngkir'],
            (int)$r['biayaPacking'],
            $r['statusBayar'],
        ]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Ringkasan', '', '', '', (int)$pemasukanIkan, (int)$totalModal, 'Refund Garansi', (int)$refundGaransi, 'Keuntungan: ' . (int)$keuntungan]);
    fclose($out);
    exit;
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-12 / UC-12 / FR-11 / SEQ-12</div>
    <h1 class="page-title">Laporan Penjualan</h1>
    <p class="page-subtitle">Ringkasan pemasukan ikan, harga modal, refund garansi, dan keuntungan bersih.</p>
  </div>
  <div class="btn-group no-print">
    <a href="?periode=<?= e($periode) ?>&bulan=<?= e($bulan) ?>&tanggal=<?= e($tglRef) ?>&export=csv" class="btn btn-outline">Ekspor laporan (CSV)</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Cetak laporan</button>
  </div>
</div>

<section class="card no-print">
  <form method="get" class="inline-filter">
    <div class="form-group">
      <label for="periode">Periode</label>
      <select id="periode" name="periode">
        <option value="harian" <?= $periode === 'harian' ? 'selected' : '' ?>>Harian</option>
        <option value="mingguan" <?= $periode === 'mingguan' ? 'selected' : '' ?>>Mingguan</option>
        <option value="bulanan" <?= $periode === 'bulanan' ? 'selected' : '' ?>>Bulanan</option>
      </select>
    </div>
    <div class="form-group">
      <label for="bulan">Bulan (untuk bulanan)</label>
      <input type="month" id="bulan" name="bulan" value="<?= e($bulan) ?>">
    </div>
    <div class="form-group">
      <label for="tanggal">Tanggal acuan (harian/mingguan)</label>
      <input type="date" id="tanggal" name="tanggal" value="<?= e($tglRef) ?>">
    </div>
    <button type="submit" class="btn btn-primary">Tampilkan</button>
  </form>
</section>

<div class="grid-4">
  <div class="kpi-card">
    <div class="kpi-label">Pemasukan ikan</div>
    <div class="kpi-value"><?= rupiah($pemasukanIkan) ?></div>
    <div class="kpi-note"><?= count($rincian) ?> transaksi lunas</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Harga modal</div>
    <div class="kpi-value"><?= rupiah($totalModal) ?></div>
    <div class="kpi-note">Total HPP ikan terjual</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Refund garansi</div>
    <div class="kpi-value danger"><?= rupiah($refundGaransi) ?></div>
    <div class="kpi-note">Klaim layak (pengembalian dana)</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Keuntungan</div>
    <div class="kpi-value accent"><?= rupiah($keuntungan) ?></div>
    <div class="kpi-note">Pemasukan &minus; Modal &minus; Refund</div>
  </div>
</div>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Rincian penjualan</h2>
      <p class="card-desc">Rentang tanggal <?= tgl_id($startDate) ?> s.d. <?= tgl_id($endDate) ?></p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Pelanggan</th>
          <th>Produk</th>
          <th class="text-right">Pemasukan Ikan</th>
          <th class="text-right">Modal</th>
          <th class="text-right">Ongkir &amp; Packing</th>
          <th class="text-right">Laba Kotor</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rincian)): ?>
          <tr><td colspan="8" class="text-center text-muted">Tidak ada penjualan lunas pada periode ini.</td></tr>
        <?php else: ?>
          <?php foreach ($rincian as $r): ?>
            <?php $laba = (float)$r['pemasukanIkan'] - (float)$r['totalModal']; ?>
            <tr>
              <td class="fw-600"><?= e($r['noTransaksi']) ?></td>
              <td><?= tgl_id($r['tglTransaksi']) ?></td>
              <td><?= e($r['namaPelanggan']) ?></td>
              <td><?= e($r['itemIkan'] ?: '-') ?></td>
              <td class="text-right fw-600"><?= rupiah($r['pemasukanIkan']) ?></td>
              <td class="text-right text-muted"><?= rupiah($r['totalModal']) ?></td>
              <td class="text-right text-muted"><?= rupiah((float)$r['biayaOngkir'] + (float)$r['biayaPacking']) ?></td>
              <td class="text-right fw-700" style="color:#0e6b53;"><?= rupiah($laba) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
