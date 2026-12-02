<?php
declare(strict_types=1);
require_once __DIR__.'/recap.php';
function csrf(): void { ?>
<input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
<?php }
function reportList(string $date, int $poli, string $shift): array
{
    return query("WITH selected_day AS (
            SELECT CAST(? AS date) AS tanggal
        ), shifts AS (
            SELECT DISTINCT j.poli_id,j.shift FROM jadwal_praktik j CROSS JOIN selected_day day
            WHERE j.hari=extract(isodow FROM day.tanggal)
            UNION
            SELECT p.poli_id,p.shift FROM penugasan p JOIN selected_day day USING (tanggal)
        )
        SELECT p.id,day.tanggal,s.poli_id,s.shift,po.nama AS poli,l.versi,l.catatan,k.pasien,k.terlambat
        FROM shifts s CROSS JOIN selected_day day JOIN poliklinik po ON po.id=s.poli_id
        LEFT JOIN penugasan p ON p.poli_id=s.poli_id AND p.shift=s.shift AND p.tanggal=day.tanggal
        LEFT JOIN laporan l ON l.penugasan_id=p.id
        LEFT JOIN LATERAL (SELECT sum(pasien) pasien,round(avg(terlambat),1) terlambat
                           FROM detail_kinerja WHERE penugasan_id=p.id) k ON true
        WHERE (?=0 OR s.poli_id=?) AND (?='' OR s.shift=?)
        ORDER BY s.shift,po.nama",[$date,$poli,$poli,$shift,$shift])->fetchAll();
}
// Each report row opens in place; this key names the row's panel and its URL fragment.
function reportKey(array $report): string
{
    return $report['id'] ? 'laporan-'.(int)$report['id']
        : 'laporan-'.(int)$report['poli_id'].'-'.strtolower($report['shift']);
}
function reportUrl(array $report): string
{
    return '/?view=report&'.($report['id'] ? 'id='.(int)$report['id']
        : 'poli='.(int)$report['poli_id'].'&shift='.rawurlencode($report['shift'])).'#'.reportKey($report);
}
$admin = $user && $user['peran'] === 'admin';
$staffShift = $shiftChoice ?: ((int)date('G') < 14 ? 'Pagi' : 'Sore');
$reports = [];
$open = '';
if ($user) {
    if ($route === 'report') {
        // A report link opens the dashboard for that report's day and shift with its panel expanded.
        $record = null;
        if ($id) {
            $record = query('SELECT p.id,p.poli_id,p.tanggal,p.shift,l.versi
                FROM penugasan p LEFT JOIN laporan l ON l.penugasan_id=p.id WHERE p.id=?',[$id])->fetch();
        } elseif (!$admin && $poliFilter && $shiftChoice) {
            $record = ['id'=>null,'poli_id'=>$poliFilter,'shift'=>$shiftChoice,'tanggal'=>$today,'versi'=>null];
        }
        if (!$record || (!$record['versi'] && ($admin || $record['tanggal'] !== $today))) {
            $forbidden();
        }
        $date = $record['tanggal'];
        if (!$admin) $staffShift = $record['shift'];
        $open = reportKey($record);
    } elseif ($route !== 'home') {
        http_response_code(404);
        exit('Halaman tidak ditemukan.');
    }
    $reports = reportList($date,0,$admin ? '' : $staffShift);
    if (!in_array($open,array_map('reportKey',$reports),true)) $open = '';
}
$recapPeriod = $admin ? recapPeriod($_GET,$today) : null;
$recapData = $admin ? recapData($recapPeriod) : null;
$heading = !$user ? 'Masuk ke dashboard' : ($admin ? 'Ringkasan rawat jalan' : 'Laporan poliklinik');
$initials = '';
if ($user) {
    foreach (array_slice(preg_split('/\s+/u', trim($user['nama'])),0,2) as $word) {
        if (preg_match('/^./u',$word,$letter)) $initials .= $letter[0];
    }
}
$dateLabel = static function (string $value): string {
    $day = new DateTimeImmutable($value);
    $months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    return $day->format('j').' '.$months[(int)$day->format('n') - 1].' '.$day->format('Y');
};
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= escape($heading) ?> | RS Puri Cinere</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geologica:wght,CRSV@100..900,0&amp;display=swap">
<link rel="stylesheet" href="/vendor/tabler/tabler.min.css">
<link rel="stylesheet" href="/style.css">
<script src="/app.js" defer></script>
</head>
<body>
<div class="page <?= $user ? 'workspace' : 'sign-in-page' ?>">
<?php if ($user): ?>
<div class="page-wrapper">
<header class="workspace-header">
<div class="container-xl">
<a class="hospital-brand" href="/"><span class="brand-logo"><img src="/img/rs-puri-cinere20220211.webp" alt="Rumah Sakit Puri Cinere" width="1440" height="250"></span></a>
<nav class="top-nav<?= $admin ? ' has-sections' : '' ?>" aria-label="Navigasi utama">
<?php if ($admin): ?>
<a class="active" href="#overview" data-section-link>Overview</a>
<a href="#rekap" data-section-link>Recap</a>
<?php else: ?>
<a class="active" aria-current="page" href="/">Laporan poli</a>
<?php endif ?>
</nav>
<?php // Desktop shows avatar, name and logout in a row; on phones the avatar opens a small menu holding the rest. ?>
<form method="post" action="/" class="identity"><?php csrf() ?><input type="hidden" name="action" value="logout">
<span class="avatar avatar-sm identity-avatar" aria-hidden="true"><?= escape($initials) ?></span>
<button type="button" class="avatar-toggle" aria-expanded="false" aria-controls="menu-profil" aria-label="Menu profil"><span class="avatar avatar-sm" aria-hidden="true"><?= escape($initials) ?></span></button>
<div class="profile-menu" id="menu-profil">
<span class="identity-name"><?= escape($user['nama']) ?><small><?= $admin ? 'Admin' : 'Petugas Poli' ?></small></span>
<button class="logout-button" title="Keluar"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4"/><path d="M15 17l5-5-5-5"/><path d="M20 12H9"/></svg><span class="logout-label">Keluar</span></button>
</div></form>
</div>
</header>
<?php else: ?>
<div class="sign-in-panel">
<?php endif ?>
<main class="container-xl <?= !$user ? 'login' : 'workspace-main' ?>">
<?php if (!$user): // The logo sits at the top of the sign-in card itself. ?>
<a class="hospital-brand sign-in-brand" href="/"><span class="brand-logo"><img src="/img/rs-puri-cinere20220211.webp" alt="Rumah Sakit Puri Cinere" width="1440" height="250"></span></a>
<?php endif ?>
<?php if ($user): ?><div class="overview-screen<?= $admin ? '' : ' is-staff' ?>"><?php endif ?>
<div class="page-heading"<?= $admin ? ' id="overview"' : '' ?>>
<div><?php if ($user): ?><span class="eyebrow"><?= $admin ? 'Administrasi Rawat Jalan' : 'Pelaporan Rawat Jalan' ?></span><?php endif ?>
<h1 class="page-title"><?= escape($heading) ?></h1>
<?php if ($user): ?><p class="text-secondary mt-1 mb-0"><?= escape($dateLabel($date)) ?></p><?php endif ?>
<?php if (!$user): ?><p class="text-secondary mt-1 mb-0">Silakan masukkan akun Anda untuk melanjutkan.</p><?php endif ?></div>
<?php if ($user): ?>
<form method="get" action="/" class="date-filter">
<label for="tanggal-laporan" class="visually-hidden">Tanggal laporan</label>
<input id="tanggal-laporan" class="form-control" type="date" name="tanggal" value="<?= escape($date) ?>" required>
<?php if (!$admin): ?>
<label for="shift-laporan" class="visually-hidden">Shift</label>
<select id="shift-laporan" class="form-select" name="shift">
<?php foreach (['Pagi','Sore'] as $shift): ?><option <?= $shift === $staffShift ? 'selected' : '' ?>><?= $shift ?></option><?php endforeach ?>
</select>
<?php endif ?>
<?php if ($admin): // Changing the report date keeps the recap period as it is. ?>
<?php foreach ($recapPeriod['keep'] as $name => $value): ?><input type="hidden" name="<?= escape($name) ?>" value="<?= escape($value) ?>"><?php endforeach ?>
<?php endif ?>
<?php if ($date !== $today): ?><a class="btn btn-soft" href="<?= escape($admin ? recapUrl($recapPeriod['keep'],$today,$today,'') : '/?shift='.$staffShift) ?>">Hari ini</a><?php endif ?>
</form>
<?php endif ?>
</div>
<?php $alerts = static function () use ($error, $notice): void { ?>
<?php if ($error): ?><p class="alert alert-danger" role="alert"><?= escape($error) ?></p><?php endif ?>
<?php if ($notice): ?><p class="alert alert-success" role="status"><?= escape($notice) ?></p><?php endif ?>
<?php };
// With a report open, its messages show inside that report's panel instead of up here.
if (!$open) $alerts(); ?>

<?php if (!$user): ?>
<form method="post" action="/" class="stack">
<?php csrf() ?><input type="hidden" name="action" value="login">
<label>Nama pengguna<input class="form-control" name="username" autocomplete="username" maxlength="50" placeholder="Masukkan nama pengguna" required autofocus></label>
<label>Kata sandi<input class="form-control" type="password" name="password" autocomplete="current-password" placeholder="Masukkan kata sandi" required></label>
<button class="btn btn-primary w-100">Masuk</button></form>

<?php else:
$showSummary = $admin;
$number = static fn(int $value): string => number_format($value,0,',','.');
if ($showSummary) {
    $total = count($reports);
    $reported = count(array_filter($reports,fn($r)=>$r['versi'] !== null));
    $patients = (int)array_sum(array_column($reports,'pasien'));
    $metrics = [
        ['Shift terjadwal',$total,'azure','Semua poli pada tanggal ini'],
        ['Laporan masuk',$reported,'green','Sudah dikirim petugas'],
        ['Belum melapor',$total-$reported,'orange','Menunggu pengisian'],
        ['Pasien terlayani',$patients,'yellow','Dari laporan yang masuk'],
    ];
    $byShift = ['Pagi'=>0, 'Sore'=>0];
    foreach ($reports as $assignment) {
        $byShift[$assignment['shift']] += (int)$assignment['pasien'];
    }
    $morningShare = $patients ? round(100*$byShift['Pagi']/$patients,2) : 0;
}
?>

<?php if ($showSummary): ?>
<div class="metric-grid">
<?php foreach ($metrics as [$label,$count,$tone,$description]): ?>
<div class="card metric-card"><div class="card-body">
<div class="metric-head"><div><div class="metric-label"><?= escape($label) ?></div>
<div class="metric-note"><?= escape($description) ?></div></div>
<span class="metric-icon bg-<?= $tone ?>-lt text-<?= $tone ?>" aria-hidden="true"></span></div>
<div class="metric-value" data-count="<?= (int)$count ?>"><?= $number($count) ?></div>
</div></div>
<?php endforeach ?>
</div>
<?php endif ?>

<div class="bottom-grid<?= $showSummary ? ' has-side' : '' ?>">
<section class="card report-list" id="daftar-laporan">
<div class="card-header"><h2 class="card-title"><?= $admin ? 'Laporan per poli dan shift' : 'Laporan per poli · Shift '.escape($staffShift) ?></h2>
<span class="count-pill ms-auto"><?= count($reports) ?> <?= $admin ? 'shift' : 'poli' ?></span></div>
<?php if (!$reports): ?><div class="card-body muted">Tidak ada jadwal atau laporan untuk pilihan ini.</div><?php else: ?>
<div class="table-responsive"><table class="table table-vcenter card-table fixed-columns<?= $admin ? ' is-admin' : '' ?>">
<colgroup><col><?php if ($admin): ?><col class="col-shift"><?php endif ?><col class="col-status"><col class="col-patients"><?php if ($showSummary): ?><col class="col-late"><?php endif ?><col class="col-action"></colgroup>
<thead><tr><th>Poliklinik</th><?php if ($admin): ?><th>Shift</th><?php endif ?><th>Status</th><th>Pasien</th><?php if ($showSummary): ?><th>Rerata terlambat</th><?php endif ?><th>Tindakan</th></tr></thead><tbody>
<?php foreach ($reports as $a):
$canOpen = $a['versi'] || (!$admin && $date === $today);
$key = reportKey($a);
$isOpen = $canOpen && $key === $open; ?>
<tr id="<?= $key ?>" class="report-row<?= $isOpen ? ' is-open' : '' ?>">
<td class="clinic-cell"><strong><?= escape($a['poli']) ?></strong></td><?php if ($admin): ?><td data-label="Shift"><?= escape($a['shift']) ?></td><?php endif ?>
<td><span class="status-badge <?= $a['versi'] ? 'is-done' : 'is-pending' ?>"><span class="status-dot" aria-hidden="true"></span><?= $a['versi'] ? 'Sudah dilaporkan' : 'Belum dilaporkan' ?></span></td>
<td data-label="Pasien" class="num"><?= escape($a['pasien'] ?? '-') ?></td>
<?php if ($showSummary): ?><td data-label="Rerata terlambat"><?= $a['terlambat'] === null ? '-' : escape($a['terlambat']).' mnt' ?></td><?php endif ?>
<td class="action-cell">
<?php if ($canOpen): ?>
<a class="row-action" href="<?= escape(reportUrl($a)) ?>" role="button" data-report-toggle aria-controls="<?= $key ?>-isi" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
<span class="when-closed"><?= $a['versi'] ? ($admin || $date !== $today ? 'Lihat laporan' : 'Ubah laporan') : 'Isi laporan' ?></span><span class="when-open">Tutup</span>
<svg class="chevron" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></a>
<?php else: ?><span class="empty-action">-</span><?php endif ?>
</td></tr>
<?php if ($canOpen):
$editable = !$admin && $date === $today;
$version = (int)$a['versi'];
$doctors = $version ? savedDoctors((int)$a['id']) : scheduledDoctors((int)$a['poli_id'],$today,$a['shift']);
// Only the panel whose save just failed gets the typed values back.
$posted = $isOpen && $_SERVER['REQUEST_METHOD'] === 'POST'; ?>
<tr id="<?= $key ?>-isi" class="report-detail"<?= $isOpen ? '' : ' hidden' ?>><td colspan="<?= $admin ? 6 : 4 ?>">
<div class="report-panel">
<?php if ($isOpen) $alerts() ?>
<?php if (!$doctors): ?><p class="empty mb-0">Tidak ada dokter terjadwal untuk shift ini.</p>
<?php elseif ($editable): ?>
<form method="post" action="<?= escape(reportUrl($a)) ?>" class="stack">
<?php csrf() ?>
<input type="hidden" name="action" value="report-save">
<input type="hidden" name="versi" value="<?= $version ?>">
<div class="doctor-grid">
<?php foreach ($doctors as $row):
$field = 'detail['.(int)$row['dokter_id'].']';
$attempt = $posted ? ($_POST['detail'][$row['dokter_id']] ?? []) : [];
$entry = is_array($attempt) ? array_intersect_key($attempt,array_flip(['status','datang','pulang','pasien','kendala'])) + $row : $row;
?>
<fieldset class="doctor-form">
<legend><?= escape($row['nama']) ?></legend>
<p class="muted">Rencana <?= escape(substr($row['mulai_rencana'],0,5)) ?>–<?= escape(substr($row['selesai_rencana'],0,5)) ?> · Target <?= (int)$row['target'] ?> pasien</p>
<div class="fields">
<label>Kehadiran<select class="form-select" name="<?= $field ?>[status]"><?php foreach (['Hadir','Izin','Sakit','Alpa','Cuti'] as $status): ?>
<option <?= $entry['status'] === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach ?></select></label>
<label>Jumlah pasien<input class="form-control" type="number" name="<?= $field ?>[pasien]" value="<?= escape($entry['pasien']) ?>" min="0" max="100000" required></label>
<label>Jam datang<input class="form-control" type="time" name="<?= $field ?>[datang]" value="<?= escape(substr((string)$entry['datang'],0,5)) ?>"></label>
<label>Jam pulang<input class="form-control" type="time" name="<?= $field ?>[pulang]" value="<?= escape(substr((string)$entry['pulang'],0,5)) ?>"></label>
</div>
<label>Kendala<textarea class="form-control" name="<?= $field ?>[kendala]" maxlength="500" rows="2"><?= escape($entry['kendala']) ?></textarea></label>
<?php if ($version): ?><p class="muted">Terlambat <?= escape($row['terlambat'] ?? 'n/a') ?> menit · Capaian <?= escape($row['capaian']) ?>%</p><?php endif ?>
</fieldset>
<?php endforeach ?>
</div>
<label>Catatan shift<textarea class="form-control" name="catatan" maxlength="2000" rows="2"><?= escape($posted ? ($_POST['catatan'] ?? '') : ($a['catatan'] ?? '')) ?></textarea></label>
<button class="btn btn-primary">Simpan laporan</button>
</form>
<?php if ($version): ?>
<details class="danger-zone"><summary>Hapus laporan</summary><form method="post" action="<?= escape(reportUrl($a)) ?>" class="stack">
<?php csrf() ?><input type="hidden" name="action" value="report-delete"><input type="hidden" name="versi" value="<?= $version ?>">
<p class="mb-0">Laporan dan seluruh detail dokter pada poli dan shift ini akan dihapus.</p><button class="btn btn-danger">Ya, hapus laporan</button></form></details>
<?php endif ?>
<?php else: ?>
<div class="doctor-grid">
<?php foreach ($doctors as $row): ?>
<div class="doctor-form doctor-summary">
<strong class="doctor-name"><?= escape($row['nama']) ?></strong>
<dl>
<div><dt>Kehadiran</dt><dd><?= escape($row['status']) ?></dd></div>
<div><dt>Pasien</dt><dd><?= (int)$row['pasien'] ?> / <?= (int)$row['target'] ?></dd></div>
<div><dt>Capaian</dt><dd><?= escape($row['capaian']) ?>%</dd></div>
<div><dt>Terlambat</dt><dd><?= $row['terlambat'] === null ? 'n/a' : escape($row['terlambat']).' mnt' ?></dd></div>
<div><dt>Pulang cepat</dt><dd><?= $row['pulang_cepat'] === null ? 'n/a' : escape($row['pulang_cepat']).' mnt' ?></dd></div>
</dl>
<p class="muted mb-0">Kendala: <?= escape($row['kendala'] ?: '-') ?></p>
</div>
<?php endforeach ?>
</div>
<p class="shift-note mb-0"><strong>Catatan shift</strong><?= escape($a['catatan'] ?: 'Tidak ada catatan.') ?></p>
<?php endif ?>
</div></td></tr>
<?php endif ?>
<?php endforeach ?>
</tbody></table></div><?php endif ?>
</section>
<?php if ($showSummary): ?>
<section class="card shift-card"><div class="card-body">
<h2 class="card-title">Pasien per shift</h2>
<div class="shift-stats">
<div><span><span class="legend-dot morning" aria-hidden="true"></span>Pagi</span><strong data-count="<?= $byShift['Pagi'] ?>"><?= $number($byShift['Pagi']) ?></strong></div>
<div><span><span class="legend-dot evening" aria-hidden="true"></span>Sore</span><strong data-count="<?= $byShift['Sore'] ?>"><?= $number($byShift['Sore']) ?></strong></div>
<div><span>Total</span><strong data-count="<?= $patients ?>"><?= $number($patients) ?></strong></div>
</div>
<div class="donut">
<svg viewBox="0 0 42 42" role="img" aria-label="Pasien shift Pagi <?= $byShift['Pagi'] ?>, shift Sore <?= $byShift['Sore'] ?>">
<circle class="donut-track" cx="21" cy="21" r="15.915" fill="none" stroke-width="4.2"></circle>
<?php if ($patients): ?>
<mask id="donut-reveal"><circle class="donut-sweep" cx="21" cy="21" r="15.915" fill="none" stroke="#fff" stroke-width="6" stroke-dasharray="100 0" stroke-dashoffset="25"></circle></mask>
<g mask="url(#donut-reveal)">
<circle class="donut-evening" cx="21" cy="21" r="15.915" fill="none" stroke-width="4.2"></circle>
<circle class="donut-morning" cx="21" cy="21" r="15.915" fill="none" stroke-width="4.2" stroke-dasharray="<?= $morningShare ?> <?= 100-$morningShare ?>" stroke-dashoffset="25"></circle>
</g>
<?php endif ?>
</svg>
<div class="donut-center"><span>Total pasien</span><strong data-count="<?= $patients ?>"><?= $number($patients) ?></strong></div>
</div>
</div></section>
<?php endif ?>
</div>
</div><?php /* closes .overview-screen; this branch only renders for a signed-in user */ ?>
<?php if ($showSummary) recapSection($recapPeriod,$recapData,$date,$today) ?>
<?php if ($admin): // Phone-only floating tab bar; the header links take over on wider screens. ?>
<nav class="bottom-nav" aria-label="Navigasi bagian">
<a class="active" href="#overview" data-section-link><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/></svg>Overview</a>
<a href="#rekap" data-section-link><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 20V11"/><path d="M12 20V5"/><path d="M19 20v-6"/></svg>Recap</a>
</nav>
<?php endif ?>
<?php endif ?>
</main>
</div><?php /* closes .page-wrapper or .sign-in-panel */ ?>
</div>
</body>
</html>
