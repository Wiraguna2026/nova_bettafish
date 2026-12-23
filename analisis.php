<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Analisis Penjualan dan Stok';
$activePage = 'analisis.php';
$kategori = 'Pelaporan';

$periode = $_GET['periode'] ?? '2026-12';
$pembanding = $_GET['pembanding'] ?? '2026-11';

$startCur = $periode . '-01';
$endCur = date('Y-m-t', strtotime($startCur));
$startPrev = $pembanding . '-01';
$endPrev = date('Y-m-t', strtotime($startPrev));

// Total terjual periode analisis
$stCur = $pdo->prepare("
    SELECT COALESCE(SUM(d.jumlah), 0)
    FROM detail_transaksi d
    JOIN transaksi t ON t.idTransaksi = d.idTransaksi
    JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    WHERE pb.status = 'lunas' AND t.tglTransaksi BETWEEN ? AND ?
");
$stCur->execute([$startCur, $endCur]);
$ikanTerjual = (int)$stCur->fetchColumn();

// Total terjual periode pembanding
$stCur->execute([$startPrev, $endPrev]);
$ikanTerjualPrev = (int)$stCur->fetchColumn();

// Paling laris
$stTop = $pdo->prepare("
    SELECT i.jenis, SUM(d.jumlah) AS qty
    FROM detail_transaksi d
    JOIN transaksi t ON t.idTransaksi = d.idTransaksi
    JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    JOIN ikan i ON i.idIkan = d.idIkan
    WHERE pb.status = 'lunas' AND t.tglTransaksi BETWEEN ? AND ?
    GROUP BY i.idIkan
    ORDER BY qty DESC
    LIMIT 1
");
$stTop->execute([$startCur, $endCur]);
$palingLaris = $stTop->fetch();

// Kondisi stok
$stokList = $pdo->query('SELECT * FROM ikan ORDER BY jumlahStok ASC, kodeIkan ASC')->fetchAll();
$perluDitinjau = 0;
foreach ($stokList as $ik) {
    if ((int)$ik['jumlahStok'] <= 1) {
        $perluDitinjau++;
    }
}

// Tren mingguan (Minggu 1 s.d. Minggu 4)
$mingguLabels = ['Minggu 1 (1–7)', 'Minggu 2 (8–14)', 'Minggu 3 (15–21)', 'Minggu 4 (22–31)'];
$trenMinggu = [0, 0, 0, 0];

$stTren = $pdo->prepare("
    SELECT DAY(t.tglTransaksi) AS hari, SUM(d.jumlah) AS qty
    FROM detail_transaksi d
    JOIN transaksi t ON t.idTransaksi = d.idTransaksi
    JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    WHERE pb.status = 'lunas' AND t.tglTransaksi BETWEEN ? AND ?
    GROUP BY DAY(t.tglTransaksi)
");
$stTren->execute([$startCur, $endCur]);
foreach ($stTren->fetchAll() as $tr) {
    $hari = (int)$tr['hari'];
    $qty = (int)$tr['qty'];
    if ($hari <= 7) {
        $trenMinggu[0] += $qty;
    } elseif ($hari <= 14) {
        $trenMinggu[1] += $qty;
    } elseif ($hari <= 21) {
        $trenMinggu[2] += $qty;
    } else {
        $trenMinggu[3] += $qty;
    }
}
$maxMinggu = max(1, max($trenMinggu));

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-14 / UC-14 / FR-12 / SEQ-14</div>
    <h1 class="page-title">Analisis Penjualan dan Stok</h1>
    <p class="page-subtitle">Pantau tren penjualan mingguan dan deteksi dini ikan dengan stok menipis.</p>
  </div>
</div>

<section class="card">
  <form method="get" class="inline-filter">
    <div class="form-group">
      <label for="periode">Periode analisis</label>
      <input type="month" id="periode" name="periode" value="<?= e($periode) ?>">
    </div>
    <div class="form-group">
      <label for="pembanding">Periode pembanding</label>
      <input type="month" id="pembanding" name="pembanding" value="<?= e($pembanding) ?>">
    </div>
    <button type="submit" class="btn btn-primary">Analisis</button>
  </form>
</section>

<div class="grid-3">
  <div class="kpi-card">
    <div class="kpi-label">Ikan terjual</div>
    <div class="kpi-value accent"><?= $ikanTerjual ?> ekor</div>
    <div class="kpi-note">Pembanding (<?= e($pembanding) ?>): <?= $ikanTerjualPrev ?> ekor</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Paling laris</div>
    <div class="kpi-value" style="font-size:19px;"><?= $palingLaris ? e($palingLaris['jenis']) : '-' ?></div>
    <div class="kpi-note"><?= $palingLaris ? (int)$palingLaris['qty'] . ' ekor terjual' : 'Belum ada data lunas' ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Perlu ditinjau</div>
    <div class="kpi-value danger"><?= $perluDitinjau ?> jenis</div>
    <div class="kpi-note">Ikan dengan sisa stok 0–1 ekor</div>
  </div>
</div>

<div class="grid-2-eq">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Tren penjualan</h2>
        <p class="card-desc">Distribusi jumlah ikan terjual per minggu pada <?= e($periode) ?>.</p>
      </div>
    </div>

    <?php foreach ($mingguLabels as $idx => $label): ?>
      <?php
        $qty = $trenMinggu[$idx];
        $persen = $qty > 0 ? max(10, round(($qty / $maxMinggu) * 100)) : 0;
      ?>
      <div class="bar-item">
        <div class="bar-head">
          <span class="fw-600"><?= e($label) ?></span>
          <span class="text-muted"><?= $qty ?> ekor</span>
        </div>
        <div class="bar-track">
          <div class="bar-fill alt" style="width:<?= $persen ?>%;"></div>
        </div>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Kondisi stok</h2>
        <p class="card-desc">Otomatis menandai ikan dengan stok 0–1 ekor sebagai <strong>Stok menipis</strong>.</p>
      </div>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Kode</th>
            <th>Jenis Ikan</th>
            <th class="text-right">Stok</th>
            <th>Keterangan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stokList as $ik): ?>
            <tr>
              <td class="fw-600"><?= e($ik['kodeIkan']) ?></td>
              <td><?= e($ik['jenis']) ?></td>
              <td class="text-right fw-700"><?= (int)$ik['jumlahStok'] ?></td>
              <td>
                <?php if ((int)$ik['jumlahStok'] <= 1): ?>
                  <span class="badge badge-danger">Stok menipis</span>
                <?php else: ?>
                  <span class="badge badge-success">Aman</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
