<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$pageTitle = 'Update Status Pembayaran';
$activePage = 'status_pembayaran.php';
$kategori = 'Operasional';

$idDipilih = (int)($_GET['id'] ?? 0);

// Proses koreksi manual / simulasi webhook
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $idTransaksi = (int)($_POST['idTransaksi'] ?? 0);

    if ($aksi === 'webhook' && $idTransaksi > 0) {
        $sumber = $_POST['sumber'] ?? 'GoPay Gateway';
        $ref = strtoupper(substr($sumber, 0, 3)) . '-' . date('YmdHis') . '-' . $idTransaksi;

        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE pembayaran SET status='lunas', tglPembayaran=NOW() WHERE idTransaksi=?")->execute([$idTransaksi]);
            $pdo->prepare("INSERT INTO notifikasi_pembayaran (idTransaksi, tglDiterima, sumber, referensiGateway, keterangan, status) VALUES (?, NOW(), ?, ?, ?, 'lunas')")
                ->execute([$idTransaksi, $sumber, $ref, 'Simulasi notifikasi webhook diterima: pembayaran terverifikasi lunas.']);
            $pdo->commit();
            set_flash('success', 'Notifikasi webhook ' . $sumber . ' berhasil diproses. Status berubah menjadi Lunas.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Gagal memproses webhook: ' . $e->getMessage());
        }
        header('Location: status_pembayaran.php?id=' . $idTransaksi);
        exit;
    }

    if ($aksi === 'koreksi' && $idTransaksi > 0) {
        $statusBaru = $_POST['statusBaru'] ?? 'menunggu';
        $alasan = trim($_POST['alasan'] ?? '');

        if (!in_array($statusBaru, ['menunggu', 'lunas', 'gagal'], true)) {
            set_flash('danger', 'Status baru tidak valid.');
            header('Location: status_pembayaran.php?id=' . $idTransaksi);
            exit;
        }
        if ($alasan === '') {
            set_flash('danger', 'Alasan koreksi wajib diisi.');
            header('Location: status_pembayaran.php?id=' . $idTransaksi);
            exit;
        }

        try {
            $pdo->beginTransaction();

            $oldSt = $pdo->prepare('SELECT status FROM pembayaran WHERE idTransaksi = ?');
            $oldSt->execute([$idTransaksi]);
            $statusLama = $oldSt->fetchColumn() ?: 'menunggu';

            if ($statusBaru === 'lunas') {
                $pdo->prepare("UPDATE pembayaran SET status='lunas', tglPembayaran=NOW() WHERE idTransaksi=?")->execute([$idTransaksi]);
            } else {
                $pdo->prepare("UPDATE pembayaran SET status=? WHERE idTransaksi=?")->execute([$statusBaru, $idTransaksi]);
            }

            // Jika diubah ke gagal dari selain gagal, kembalikan stok ikan menjadi siap dijual
            if ($statusBaru === 'gagal' && $statusLama !== 'gagal') {
                $det = $pdo->prepare('SELECT idIkan, jumlah FROM detail_transaksi WHERE idTransaksi = ?');
                $det->execute([$idTransaksi]);
                foreach ($det->fetchAll() as $d) {
                    $pdo->prepare("UPDATE ikan SET jumlahStok = jumlahStok + ?, status = 'siap dijual' WHERE idIkan = ?")
                        ->execute([(int)$d['jumlah'], (int)$d['idIkan']]);
                }
            }

            $ref = 'KOR-' . date('YmdHis') . '-' . $idTransaksi;
            $pdo->prepare("INSERT INTO notifikasi_pembayaran (idTransaksi, tglDiterima, sumber, referensiGateway, keterangan, status) VALUES (?, NOW(), 'Koreksi Manual Admin', ?, ?, ?)")
                ->execute([$idTransaksi, $ref, 'Koreksi dari ' . $statusLama . ' ke ' . $statusBaru . '. Alasan: ' . $alasan, $statusBaru]);

            $pdo->commit();
            set_flash('success', 'Status pembayaran berhasil dikoreksi menjadi ' . ucfirst($statusBaru) . ($statusBaru === 'gagal' ? ' dan stok ikan dikembalikan.' : '.'));
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Gagal menyimpan koreksi: ' . $e->getMessage());
        }

        header('Location: status_pembayaran.php?id=' . $idTransaksi);
        exit;
    }
}

$transaksiList = $pdo->query("
    SELECT t.idTransaksi, t.noTransaksi, t.totalPembayaran, p.nama AS namaPelanggan,
           pb.metode, pb.jumlah AS nominalTagihan, pb.status AS statusBayar, pb.tglPembayaran, pb.batasWaktu
    FROM transaksi t
    JOIN pelanggan p ON p.idPelanggan = t.idPelanggan
    LEFT JOIN pembayaran pb ON pb.idTransaksi = t.idTransaksi
    ORDER BY t.idTransaksi DESC
")->fetchAll();

if ($idDipilih === 0 && !empty($transaksiList)) {
    $idDipilih = (int)$transaksiList[0]['idTransaksi'];
}

$selected = null;
foreach ($transaksiList as $tr) {
    if ((int)$tr['idTransaksi'] === $idDipilih) {
        $selected = $tr;
        break;
    }
}

$riwayatNotif = $pdo->query("
    SELECT n.*, t.noTransaksi
    FROM notifikasi_pembayaran n
    JOIN transaksi t ON t.idTransaksi = n.idTransaksi
    ORDER BY n.idNotifikasi DESC
    LIMIT 30
")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <div>
    <div class="trace-code">UI-04 / UC-04 / FR-04 / SEQ-04</div>
    <h1 class="page-title">Update Status Pembayaran</h1>
    <p class="page-subtitle">Pantau notifikasi pembayaran gateway atau lakukan koreksi status secara manual.</p>
  </div>
</div>

<div class="grid-2-eq">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Detail Tagihan</h2>
        <p class="card-desc">Pilih transaksi untuk memeriksa status pembayaran saat ini.</p>
      </div>
    </div>

    <form method="get" class="form-group">
      <label for="pilihTrx">Pilih transaksi</label>
      <select id="pilihTrx" name="id" onchange="this.form.submit()">
        <?php foreach ($transaksiList as $tr): ?>
          <option value="<?= (int)$tr['idTransaksi'] ?>" <?= (int)$tr['idTransaksi'] === $idDipilih ? 'selected' : '' ?>>
            <?= e($tr['noTransaksi']) ?> — <?= e($tr['namaPelanggan']) ?> (<?= ucfirst($tr['statusBayar'] ?? 'menunggu') ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>

    <?php if ($selected): ?>
      <div class="summary-list">
        <div class="summary-row">
          <span class="text-muted">No. Transaksi</span>
          <span class="fw-600"><?= e($selected['noTransaksi']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Metode pembayaran</span>
          <span class="fw-600"><?= e($selected['metode'] ?? 'GoPay') ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Nominal tagihan</span>
          <span class="fw-600"><?= rupiah($selected['nominalTagihan'] ?? $selected['totalPembayaran']) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Nominal diterima</span>
          <span class="fw-600"><?= ($selected['statusBayar'] === 'lunas') ? rupiah($selected['nominalTagihan'] ?? $selected['totalPembayaran']) : 'Rp0' ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Batas waktu</span>
          <span><?= tgl_id($selected['batasWaktu'], true) ?></span>
        </div>
        <div class="summary-row">
          <span class="text-muted">Status saat ini</span>
          <span><?= badge_status($selected['statusBayar'] ?? 'menunggu') ?></span>
        </div>
      </div>

      <div class="mt-3" style="padding-top:14px;border-top:1px solid #ebf0ed;">
        <div class="small fw-600 mb-2">Simulasi notifikasi webhook:</div>
        <div class="btn-group">
          <form method="post" style="display:inline;">
            <input type="hidden" name="aksi" value="webhook">
            <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">
            <input type="hidden" name="sumber" value="GoPay Gateway">
            <button type="submit" class="btn btn-outline btn-sm">Webhook GoPay (Lunas)</button>
          </form>
          <form method="post" style="display:inline;">
            <input type="hidden" name="aksi" value="webhook">
            <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">
            <input type="hidden" name="sumber" value="BRImo Webhook">
            <button type="submit" class="btn btn-outline btn-sm">Webhook BRImo (Lunas)</button>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Koreksi manual</h2>
        <p class="card-desc">Akan meminta konfirmasi (UI-04B) sebelum perubahan disimpan.</p>
      </div>
    </div>

    <?php if ($selected): ?>
      <form method="post" id="formKoreksi">
        <input type="hidden" name="aksi" value="koreksi">
        <input type="hidden" name="idTransaksi" value="<?= (int)$selected['idTransaksi'] ?>">

        <div class="form-group">
          <label for="statusBaru">Status baru</label>
          <select id="statusBaru" name="statusBaru">
            <option value="lunas" <?= ($selected['statusBayar'] === 'lunas') ? 'selected' : '' ?>>Lunas</option>
            <option value="menunggu" <?= ($selected['statusBayar'] === 'menunggu') ? 'selected' : '' ?>>Menunggu</option>
            <option value="gagal" <?= ($selected['statusBayar'] === 'gagal') ? 'selected' : '' ?>>Gagal (kembalikan stok ikan)</option>
          </select>
        </div>

        <div class="form-group">
          <label for="alasan">Alasan koreksi</label>
          <textarea id="alasan" name="alasan" placeholder="Contoh: Bukti transfer manual sudah dicek di mutasi rekening." required></textarea>
        </div>

        <button type="button" class="btn btn-primary" onclick="bukaKonfirmasiKoreksi()">Lanjut konfirmasi (UI-04B)</button>
      </form>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Riwayat pembaruan</h2>
      <p class="card-desc">Log notifikasi gateway dan koreksi manual admin.</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Waktu</th>
          <th>No. Transaksi</th>
          <th>Sumber</th>
          <th>Referensi</th>
          <th>Keterangan</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($riwayatNotif as $n): ?>
          <tr>
            <td style="white-space:nowrap;"><?= tgl_id($n['tglDiterima'], true) ?></td>
            <td class="fw-600"><?= e($n['noTransaksi']) ?></td>
            <td><?= e($n['sumber']) ?></td>
            <td class="small text-muted"><?= e($n['referensiGateway']) ?></td>
            <td><?= e($n['keterangan']) ?></td>
            <td><?= badge_status($n['status']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Modal Konfirmasi Koreksi Pembayaran (UI-04B) -->
<?php if ($selected): ?>
<div class="modal-backdrop" id="modalKonfirmasi">
  <div class="modal-card">
    <div class="trace-code">UI-04B / KONFIRMASI</div>
    <h3 style="margin:6px 0 8px;">Konfirmasi koreksi pembayaran</h3>
    <p class="text-muted small mb-3">Pastikan perubahan status berikut sudah benar sebelum disimpan ke database.</p>

    <div class="summary-list mb-3">
      <div class="summary-row">
        <span class="text-muted">Transaksi</span>
        <span class="fw-600"><?= e($selected['noTransaksi']) ?></span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Status lama</span>
        <span><?= badge_status($selected['statusBayar'] ?? 'menunggu') ?></span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Status baru</span>
        <span class="fw-700" id="konfStatusBaru">-</span>
      </div>
      <div class="summary-row">
        <span class="text-muted">Alasan</span>
        <span id="konfAlasan" style="text-align:right;max-width:260px;">-</span>
      </div>
    </div>

    <div id="warnGagal" class="alert alert-warning small" style="display:none;">
      Mengubah status menjadi <strong>Gagal</strong> akan mengembalikan stok ikan menjadi <strong>Siap dijual</strong>.
    </div>

    <div class="btn-group" style="justify-content:flex-end;">
      <button type="button" class="btn btn-outline" onclick="closeModal('modalKonfirmasi')">Batal</button>
      <button type="button" class="btn btn-primary" onclick="document.getElementById('formKoreksi').submit()">Ya, simpan koreksi</button>
    </div>
  </div>
</div>
<script>
function bukaKonfirmasiKoreksi() {
  var alasan = document.getElementById('alasan').value.trim();
  if (!alasan) {
    alert('Alasan koreksi wajib diisi terlebih dahulu.');
    document.getElementById('alasan').focus();
    return;
  }
  var st = document.getElementById('statusBaru').value;
  document.getElementById('konfStatusBaru').textContent = st.charAt(0).toUpperCase() + st.slice(1);
  document.getElementById('konfAlasan').textContent = alasan;
  document.getElementById('warnGagal').style.display = (st === 'gagal') ? 'block' : 'none';
  openModal('modalKonfirmasi');
}
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
