<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Laporan Pembayaran';
$activePage = 'laporan_pembayaran.php';
$kategori = 'Pelaporan';

$bulan = $_GET['bulan'] ?? '2026-12';
$metode = $_GET['metode'] ?? '';
$status = $_GET['status'] ?? '';

$startDate = $bulan . '-01';
$endDate = date('Y-m-t', strtotime($startDate));

$where = ['t.tglTransaksi BETWEEN ? AND ?'];
$params = [$startDate, $endDate];

if (in_array($metode, ['GoPay', 'BRImo'], true)) {
    $where[] = 'pb.metode = ?';
    $params[] = $metode;
}
if (in_array($status, ['lunas', 'menunggu', 'gagal'], true)) {
    $where[] = 'pb.status = ?';
    $params[] = $status;
}

$sql = "
    SELECT pb.*, t.noTransaksi, t.tglTransaksi, p.nama AS namaPelanggan
    FROM pembayaran pb
    JOIN transaksi t ON t.idTransaksi = pb.idTransaksi
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    WHERE " . implode(' AND ', $where) . "
    ORDER BY t.tglTransaksi DESC, pb.idPembayaran DESC
";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Hitung ringkasan tanpa filter status supaya 3 kartu tetap jelas
$stSum = $pdo->prepare("
    SELECT pb.status, COALESCE(SUM(pb.jumlah), 0) AS total, COUNT(*) AS jml
    FROM pembayaran pb
    JOIN transaksi t ON t.idTransaksi = pb.idTransaksi
    WHERE t.tglTransaksi BETWEEN ? AND ?
    " . (in_array($metode, ['GoPay', 'BRImo'], true) ? 'AND pb.metode = ?' : '') . "
    GROUP BY pb.status
");
$sumParams = [$startDate, $endDate];
if (in_array($metode, ['GoPay', 'BRImo'], true)) {
    $sumParams[] = $metode;
}
$stSum->execute($sumParams);
$sumMap = ['lunas' => ['total' => 0, 'jml' => 0], 'menunggu' => ['total' => 0, 'jml' => 0], 'gagal' => ['total' => 0, 'jml' => 0]];
foreach ($stSum->fetchAll() as $s) {
    $sumMap[$s['status']] = ['total' => (float)$s['total'], 'jml' => (int)$s['jml']];
}

// Ekspor CSV
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_pembayaran_' . $bulan . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No Transaksi', 'Tanggal Transaksi', 'Pelanggan', 'Metode', 'Nominal', 'Tgl Pembayaran', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['noTransaksi'], $r['tglTransaksi'], $r['namaPelanggan'], $r['metode'], (int)$r['jumlah'], $r['tglPembayaran'] ?: '-', $r['status']]);
    }
    fclose($out);
    exit;
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-13 / UC-13 / FR-14 / SEQ-13</div>
    <h1 class="page-title">Laporan Pembayaran</h1>
    <p class="page-subtitle">Pantau rekap pembayaran masuk berdasarkan metode dan status verifikasi.</p>
  </div>
  <div class="btn-group no-print">
    <a href="?bulan=<?= e($bulan) ?>&metode=<?= e($metode) ?>&status=<?= e($status) ?>&export=csv" class="btn btn-outline">Ekspor laporan (CSV)</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Cetak</button>
  </div>
</div>

<section class="card no-print">
  <form method="get" class="inline-filter">
    <div class="form-group">
      <label for="bulan">Periode bulan</label>
      <input type="month" id="bulan" name="bulan" value="<?= e($bulan) ?>">
    </div>
    <div class="form-group">
      <label for="metode">Metode</label>
      <select id="metode" name="metode">
        <option value="">Semua metode</option>
        <option value="GoPay" <?= $metode === 'GoPay' ? 'selected' : '' ?>>GoPay</option>
        <option value="BRImo" <?= $metode === 'BRImo' ? 'selected' : '' ?>>BRImo</option>
      </select>
    </div>
    <div class="form-group">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="">Semua status</option>
        <option value="lunas" <?= $status === 'lunas' ? 'selected' : '' ?>>Lunas</option>
        <option value="menunggu" <?= $status === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
        <option value="gagal" <?= $status === 'gagal' ? 'selected' : '' ?>>Gagal</option>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Filter</button>
  </form>
</section>

<div class="grid-3">
  <div class="kpi-card">
    <div class="kpi-label">Lunas</div>
    <div class="kpi-value accent"><?= rupiah($sumMap['lunas']['total']) ?></div>
    <div class="kpi-note"><?= $sumMap['lunas']['jml'] ?> transaksi</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Menunggu</div>
    <div class="kpi-value warning"><?= rupiah($sumMap['menunggu']['total']) ?></div>
    <div class="kpi-note"><?= $sumMap['menunggu']['jml'] ?> transaksi</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Gagal</div>
    <div class="kpi-value danger"><?= rupiah($sumMap['gagal']['total']) ?></div>
    <div class="kpi-note"><?= $sumMap['gagal']['jml'] ?> transaksi</div>
  </div>
</div>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Rincian pembayaran</h2>
      <p class="card-desc">Menampilkan <?= count($rows) ?> baris sesuai filter.</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tgl Transaksi</th>
          <th>Pelanggan</th>
          <th>Metode</th>
          <th class="text-right">Nominal</th>
          <th>Waktu Bayar</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="7" class="text-center text-muted">Tidak ada data pembayaran untuk filter ini.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-600"><?= e($r['noTransaksi']) ?></td>
              <td><?= tgl_id($r['tglTransaksi']) ?></td>
              <td><?= e($r['namaPelanggan']) ?></td>
              <td><?= e($r['metode']) ?></td>
              <td class="text-right fw-600"><?= rupiah($r['jumlah']) ?></td>
              <td><?= $r['tglPembayaran'] ? tgl_id($r['tglPembayaran'], true) : '-' ?></td>
              <td><?= badge_status($r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
