<?php
declare(strict_types=1);
require_once __DIR__.'/recap.php';
require_once __DIR__.'/reports.php';

$admin = $user && $user['peran'] === 'admin';
$recap = $route === 'recap';
$staffShift = $shiftChoice ?: ((int)date('G') < 14 ? 'Pagi' : 'Sore');
$selected = null;
$reports = [];

if ($user) {
    if ($recap && !$admin) $forbidden();
    if ($route === 'report' && $id) {
        $record = query('SELECT p.id,p.tanggal,p.shift,l.versi
            FROM penugasan p LEFT JOIN laporan l ON l.penugasan_id=p.id WHERE p.id=?', [$id])->fetch();
        if (!$record || (!$record['versi'] && ($admin || $record['tanggal'] !== $today))) $forbidden();
        $date = $record['tanggal'];
        if (!$admin) $staffShift = $record['shift'];
    } elseif ($route === 'report') {
        if ($admin || !$poliFilter || !$shiftChoice) $forbidden();
        $date = $today;
    } elseif ($route !== 'home' && !$recap) {
        http_response_code(404);
        exit('Halaman tidak ditemukan.');
    }

    $reports = reportList($date);
    if ($route === 'report') {
        foreach ($reports as $report) {
            $matches = $id ? (int)$report['id'] === $id
                : (int)$report['poli_id'] === $poliFilter && $report['shift'] === $staffShift;
            if ($matches) { $selected = $report; break; }
        }
        if (!$selected) $forbidden();
    }
}

$heading = !$user ? 'Masuk Ke Dashboard' : (!$admin ? 'Laporan Shift' : ($recap ? 'Rekapitulasi' : 'Ringkasan Rawat Jalan'));
$home = $date === $today ? '/' : '/?tanggal='.rawurlencode($date);
$recapHome = recapUrl([], $date, $today);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light">
<title><?= escape($heading) ?> | RS Puri Cinere</title>
<link rel="icon" href="/assets/logo-rs-puri-cinere.webp" type="image/webp">
<link rel="stylesheet" href="/style.css">
<script src="/app.js" defer></script>
</head>
<body>
<?php if (!$user): ?>
<section class="login" aria-labelledby="login-title">
    <figure class="login-media">
        <picture>
            <source media="(max-width: 860px)" srcset="/assets/rs-puri-cinere-lanskap.webp" type="image/webp">
            <img id="login-photo" src="/assets/rs-puri-cinere-potret.webp" alt="" fetchpriority="high">
        </picture>
    </figure>
    <div class="login-card" id="login-card">
        <div class="login-inner">
            <img class="login-logo" src="/assets/logo-rs-puri-cinere.webp" alt="RS Puri Cinere">
            <p class="eyebrow">Dashboard Rawat Jalan</p>
            <h1 class="login-title" id="login-title"><?= escape($heading) ?></h1>
            <p class="login-lead">Gunakan akun internal rumah sakit.</p>
            <form class="lf" method="post" action="/">
                <?php csrf() ?>
                <input type="hidden" name="action" value="login">
                <?php if ($error): ?><p class="login-error" role="alert"><?= escape($error) ?></p><?php endif ?>
                <div class="field"><label for="l-user">Nama pengguna</label>
                    <input class="input" id="l-user" name="username" autocomplete="username" maxlength="50" required autofocus>
                </div>
                <div class="field"><label for="l-pass">Kata sandi</label>
                    <div class="pw">
                        <input class="input" id="l-pass" name="password" type="password" autocomplete="current-password" required>
                        <button class="pw-toggle" id="pw-toggle" type="button" aria-controls="l-pass" aria-pressed="false" aria-label="Tampilkan kata sandi" hidden>
                            <svg class="eye-open" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-off" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 3l18 18M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/></svg>
                        </button>
                    </div>
                </div>
                <button class="btn btn-primary btn-block" type="submit">Masuk</button>
            </form>
            <?php if (getenv('POLI_DEMO') === '1'): ?>
                <div class="demo"><p class="demo-head">Akun Demo <span class="tag">Data Simulasi</span></p>
                    <div class="demo-links">
                        <button class="demo-link" type="button" data-demo-account="admin.demo">Admin <small>Ringkasan dan rekapitulasi</small></button>
                        <button class="demo-link" type="button" data-demo-account="petugas.poli">Petugas Poli <small>Pengisian laporan shift</small></button>
                    </div>
                </div>
            <?php endif ?>
            <p class="login-foot">RS Puri Cinere · Pelaporan Rawat Jalan</p>
        </div>
    </div>
</section>
<?php else: ?>
<a class="skip" href="#main">Lewati ke konten utama</a>
<header class="topbar">
    <div class="topbar-in">
        <a class="brand" href="<?= escape($home) ?>"><img src="/assets/logo-rs-puri-cinere.webp" alt="RS Puri Cinere"><span class="brand-sub">Rawat Jalan</span></a>
        <nav class="nav" aria-label="Navigasi utama">
            <?php if ($admin): ?>
                <a href="<?= escape($home) ?>"<?= !$recap ? ' aria-current="page"' : '' ?>>Ringkasan</a>
                <a href="<?= escape($recapHome) ?>"<?= $recap ? ' aria-current="page"' : '' ?>>Rekapitulasi</a>
            <?php else: ?>
                <a href="<?= escape('/?'.http_build_query(['shift'=>$staffShift,'tanggal'=>$date])) ?>" aria-current="page">Laporan Poli</a>
            <?php endif ?>
        </nav>
        <form class="user" method="post" action="/">
            <?php csrf() ?><input type="hidden" name="action" value="logout">
            <span class="avatar" aria-hidden="true"><?= $admin ? 'AD' : 'PP' ?></span>
            <span class="user-meta"><span class="user-name"><?= escape($user['nama']) ?></span><span class="user-role"><?= $admin ? 'Admin' : 'Petugas Poli' ?></span></span>
            <button type="submit" class="btn btn-ghost btn-sm">Keluar</button>
        </form>
    </div>
</header>
<main class="main" id="main" tabindex="-1">
    <header class="page-head" data-enter>
        <div><h1 class="page-title"><?= escape($heading) ?></h1><p class="page-date"><?= escape(displayDate($date)) ?></p></div>
        <?php if (getenv('POLI_DEMO') === '1'): ?><span class="chip">Data Simulasi</span><?php endif ?>
    </header>
    <?php if ($error): ?><p class="notice notice-error" role="alert"><?= escape($error) ?></p><?php endif ?>
    <?php if ($notice): ?><p class="notice notice-success" role="status"><?= escape($notice) ?></p><?php endif ?>
    <?php if (!$admin): ?>
        <?php require __DIR__.'/staff-view.php'; ?>
    <?php elseif ($recap): ?>
        <?php recapSection(recapPeriod($_GET,$today), $date, $today); ?>
        <div class="rekap-grid daily-cards">
            <?php require __DIR__.'/daily-cards.php'; ?>
        </div>
    <?php else: ?>
        <?php require __DIR__.'/admin-view.php'; ?>
    <?php endif ?>
</main>
<?php endif ?>
</body>
</html>
