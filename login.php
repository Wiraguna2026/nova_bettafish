<?php
declare(strict_types=1);

require_once __DIR__ . '/config/koneksi.php';

if (!empty($_SESSION['user'])) {
    header('Location: data_ikan.php');
    exit;
}

$error = '';
$usernameVal = '';

// Akun lokal untuk admin / pemilik toko
$akunList = [
    'admin' => [
        'passwords' => ['password123', 'cupang2026'],
        'nama' => 'Admin Toko',
        'role' => 'ADMIN',
    ],
    'pemilik' => [
        'passwords' => ['password123', 'cupang2026'],
        'nama' => 'Pemilik Toko',
        'role' => 'PEMILIK TOKO',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameVal = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($usernameVal === '' || $password === '') {
        $error = 'Username dan kata sandi wajib diisi.';
    } elseif (isset($akunList[strtolower($usernameVal)]) && in_array($password, $akunList[strtolower($usernameVal)]['passwords'], true)) {
        $info = $akunList[strtolower($usernameVal)];
        $_SESSION['user'] = [
            'username' => strtolower($usernameVal),
            'nama' => $info['nama'],
            'role' => $info['role'],
        ];
        header('Location: data_ikan.php');
        exit;
    } else {
        $error = 'Username atau kata sandi tidak cocok.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk ke Akun — Sistem Cupang</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
  <div class="login-shell">
    <section class="login-hero">
      <div>
        <div class="login-brand-pill">
          <div class="brand-mark" style="background:#1d5c4b;">SC</div>
          <div>
            <div style="font-weight:700;font-size:15px;">Sistem Cupang</div>
            <div style="font-size:11.5px;color:#9fc0b4;">SDS Kelompok 4</div>
          </div>
        </div>
      </div>

      <div style="position:relative;z-index:2;">
        <span style="display:inline-block;font-size:11px;font-weight:700;letter-spacing:0.6px;color:#a7d5c3;margin-bottom:10px;">
          UI-00 / AUTENTIKASI
        </span>
        <h1>Kelola penjualan ikan cupang</h1>
        <p>Catat stok ikan, transaksi penjualan, pengiriman, verifikasi pembayaran, klaim garansi, dan laporan usaha dalam satu tempat.</p>
      </div>

      <div style="font-size:12px;color:#8fb3a6;position:relative;z-index:2;">
        &copy; <?= date('Y') ?> Sistem Penjualan Ikan Hias Cupang
      </div>

      <svg class="deco-arc" viewBox="0 0 320 320" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <circle cx="220" cy="220" r="180" stroke="#7ec7ac" stroke-width="1.5"/>
        <circle cx="220" cy="220" r="130" stroke="#7ec7ac" stroke-width="1.5"/>
        <circle cx="220" cy="220" r="80" stroke="#7ec7ac" stroke-width="1.5"/>
      </svg>
    </section>

    <section class="login-panel">
      <div class="trace-code" style="width:fit-content;">UI-00 / LOGIN</div>
      <h2>Masuk ke akun</h2>
      <p class="page-subtitle mb-3">Silakan masuk untuk mengakses panel admin atau pemilik toko.</p>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="login.php" autocomplete="off">
        <div class="form-group">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" value="<?= e($usernameVal) ?>" placeholder="Contoh: admin" required autofocus>
        </div>
        <div class="form-group">
          <label for="password">Kata sandi</label>
          <input type="password" id="password" name="password" placeholder="Masukkan kata sandi" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block mt-2">Masuk</button>
      </form>

      <div class="form-hint mt-3" style="background:#f5f8f6;padding:10px 12px;border-radius:8px;border:1px solid #e2e8e4;">
        Akun demo: <strong>admin</strong> (role Admin) atau <strong>pemilik</strong> (role Pemilik Toko) &bull; sandi: <code>password123</code> atau <code>cupang2026</code>
      </div>

      <div class="login-portal-box">
        <div style="font-size:12.5px;color:#5c7068;margin-bottom:8px;font-weight:600;">Akses langsung pelanggan (tanpa login):</div>
        <div class="btn-group">
          <a href="portal_pembayaran.php" class="btn btn-outline btn-sm">Bayar Online (UI-05)</a>
          <a href="portal_klaim.php" class="btn btn-outline btn-sm">Klaim Garansi (UI-09)</a>
        </div>
      </div>
    </section>
  </div>
</body>
</html>
