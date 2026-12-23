<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Informasi Best Seller';
$activePage = 'best_seller.php';
$kategori = 'Pelaporan';

$tglAwal = $_GET['tgl_awal'] ?? '2026-12-01';
$tglAkhir = $_GET['tgl_akhir'] ?? '2026-12-31';

$st = $pdo->prepare("
    SELECT i.idIkan, i.kodeIkan, i.jenis, i.ukuran, i.harga,
           COALESCE(SUM(CASE WHEN pb.status = 'lunas' THEN d.jumlah ELSE 0 END), 0) AS qtyTerjual,
           COALESCE(SUM(CASE WHEN pb.status = 'lunas' THEN d.subtotal ELSE 0 END), 0) AS omzet
    FROM ikan i
    LEFT JOIN detail_transaksi d ON d.idIkan = i.idIkan
    LEFT JOIN transaksi t ON t.idTransaksi = d.idTransaksi AND t.tglTransaksi BETWEEN ? AND ?
    LEFT JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    GROUP BY i.idIkan
    ORDER BY qtyTerjual DESC, omzet DESC, i.kodeIkan ASC
");
$st->execute([$tglAwal, $tglAkhir]);
$rows = $st->fetchAll();

$maxQty = 1;
foreach ($rows as $r) {
    if ((int)$r['qtyTerjual'] > $maxQty) {
        $maxQty = (int)$r['qtyTerjual'];
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-11 / UC-11 / FR-07 / SEQ-11</div>
    <h1 class="page-title">Informasi Best Seller</h1>
    <p class="page-subtitle">Peringkat ikan cupang terlaris berdasarkan transaksi yang sudah lunas.</p>
  </div>
</div>

<section class="card">
  <form method="get" class="inline-filter">
    <div class="form-group">
      <label for="tgl_awal">Tanggal awal</label>
      <input type="date" id="tgl_awal" name="tgl_awal" value="<?= e($tglAwal) ?>">
    </div>
    <div class="form-group">
      <label for="tgl_akhir">Tanggal akhir</label>
      <input type="date" id="tgl_akhir" name="tgl_akhir" value="<?= e($tglAkhir) ?>">
    </div>
    <button type="submit" class="btn btn-primary">Terapkan filter</button>
  </form>
</section>

<div class="grid-2">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Peringkat ikan terlaris</h2>
        <p class="card-desc">Periode <?= tgl_id($tglAwal) ?> s.d. <?= tgl_id($tglAkhir) ?></p>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th class="text-center">#</th>
            <th>Kode</th>
            <th>Jenis Ikan</th>
            <th class="text-right">Terjual</th>
            <th class="text-right">Pemasukan</th>
          </tr>
        </thead>
        <tbody>
          <?php $no = 1; foreach ($rows as $r): ?>
            <tr>
              <td class="text-center fw-700"><?= $no++ ?></td>
              <td class="fw-600"><?= e($r['kodeIkan']) ?></td>
              <td>
                <div class="fw-600"><?= e($r['jenis']) ?></div>
                <div class="small text-muted"><?= (int)$r['ukuran'] ?> cm &bull; <?= rupiah($r['harga']) ?></div>
              </td>
              <td class="text-right fw-700"><?= (int)$r['qtyTerjual'] ?> ekor</td>
              <td class="text-right fw-600"><?= rupiah($r['omzet']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Volume terjual</h2>
        <p class="card-desc">Perbandingan jumlah ekor terjual per jenis ikan.</p>
      </div>
    </div>

    <?php foreach ($rows as $r): ?>
      <?php
        $qty = (int)$r['qtyTerjual'];
        $persen = $qty > 0 ? max(8, round(($qty / $maxQty) * 100)) : 0;
      ?>
      <div class="bar-item">
        <div class="bar-head">
          <span class="fw-600"><?= e($r['jenis']) ?></span>
          <span class="text-muted"><?= $qty ?> ekor</span>
        </div>
        <div class="bar-track">
          <div class="bar-fill" style="width:<?= $persen ?>%;"></div>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
