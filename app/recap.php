<?php
declare(strict_types=1);
// Recap section of the admin dashboard: one period filter scoping a patients-over-time chart
// and two per-poli rollups (visits against target, doctor lateness). Figures come from submitted reports only.

const RECAP_MODES = ['minggu'=>'Minggu','bulan'=>'Bulan','tahun'=>'Tahun','rentang'=>'Rentang'];
const RECAP_MONTHS = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const RECAP_DAYS = [1=>'Sen','Sel','Rab','Kam','Jum','Sab','Min'];
const RECAP_DAY_NAMES = [1=>'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'];

function recapMonth(DateTimeImmutable $day, bool $short = false): string
{
    $name = RECAP_MONTHS[(int)$day->format('n') - 1];
    return $short ? substr($name,0,3) : $name;
}

function recapDate(DateTimeImmutable $day, bool $withYear = true): string
{
    return $day->format('j').' '.recapMonth($day).($withYear ? ' '.$day->format('Y') : '');
}

/** "1–7 Desember 2026", "30 November – 6 Desember 2026" or "28 Desember 2026 – 3 Januari 2027". */
function recapSpan(DateTimeImmutable $from, DateTimeImmutable $to): string
{
    if ($from == $to) return recapDate($from);
    if ($from->format('Y-m') === $to->format('Y-m')) return $from->format('j').'–'.recapDate($to);
    if ($from->format('Y') === $to->format('Y')) return recapDate($from,false).' – '.recapDate($to);
    return recapDate($from).' – '.recapDate($to);
}

/**
 * Reads the recap filter from the query string. Weeks run Monday to Sunday, like the clinic schedule;
 * months and years are calendar ones. A custom range is drawn per day up to 62 days, per month beyond.
 */
function recapPeriod(array $input, string $today): array
{
    $pick = static fn(string $key): ?string => is_string($input[$key] ?? null) && validDate($input[$key]) ? $input[$key] : null;
    $mode = is_string($input['rekap'] ?? null) && isset(RECAP_MODES[$input['rekap']]) ? $input['rekap'] : 'bulan';
    $now = new DateTimeImmutable($today);
    $anchor = new DateTimeImmutable($pick('acuan') ?? $today);
    $step = 'day';
    $move = null;
    switch ($mode) {
        case 'minggu':
            $from = $anchor->modify('monday this week');
            $to = $from->modify('+6 days');
            $move = '1 week';
            $label = recapSpan($from,$to);
            break;
        case 'tahun':
            $from = $anchor->modify('first day of january this year');
            $to = $anchor->modify('last day of december this year');
            $step = 'month';
            $move = '1 year';
            $label = 'Tahun '.$from->format('Y');
            break;
        case 'rentang':
            $from = new DateTimeImmutable($pick('dari') ?? $now->modify('-29 days')->format('Y-m-d'));
            $to = new DateTimeImmutable($pick('sampai') ?? $today);
            if ($from > $to) [$from,$to] = [$to,$from];
            // Keep the query bounded: at most three years back from the range's end.
            if ($from < $to->modify('-3 years')) $from = $to->modify('-3 years');
            $step = $from->diff($to)->days <= 62 ? 'day' : 'month';
            $label = recapSpan($from,$to);
            break;
        default:
            $from = $anchor->modify('first day of this month');
            $to = $anchor->modify('last day of this month');
            $move = '1 month';
            $label = recapMonth($from).' '.$from->format('Y');
    }
    // Parameters that differ from the defaults, so other links on the page can carry the recap along.
    $keep = $mode === 'bulan' ? [] : ['rekap'=>$mode];
    if ($mode === 'rentang') {
        $keep += ['dari'=>$from->format('Y-m-d'), 'sampai'=>$to->format('Y-m-d')];
    } elseif ($pick('acuan') && !($from <= $now && $now <= $to)) {
        $keep['acuan'] = $from->format('Y-m-d');
    }
    return [
        'mode'=>$mode, 'from'=>$from, 'to'=>$to, 'step'=>$step, 'label'=>$label, 'keep'=>$keep,
        'prev'=>$move ? $from->modify('-'.$move)->format('Y-m-d') : null,
        // No stepping into periods that have not started yet.
        'next'=>$move && $from->modify('+'.$move) <= $now ? $from->modify('+'.$move)->format('Y-m-d') : null,
    ];
}

/** A dashboard link with the given recap parameters, keeping the selected report date. */
function recapUrl(array $params, string $date, string $today, string $fragment = 'rekap'): string
{
    $query = ($date !== $today ? ['tanggal'=>$date] : []) + $params;
    return '/'.($query ? '?'.http_build_query($query) : '').($fragment ? '#'.$fragment : '');
}

function recapData(array $period): array
{
    $from = $period['from']->format('Y-m-d');
    $to = $period['to']->format('Y-m-d');
    $byDay = $period['step'] === 'day';
    $spansYears = $period['from']->format('Y') !== $period['to']->format('Y');

    $buckets = [];
    $cursor = $byDay ? $period['from'] : $period['from']->modify('first day of this month');
    while ($cursor <= $period['to']) {
        if ($byDay) {
            $key = $cursor->format('Y-m-d');
            $tick = $period['mode'] === 'minggu' ? RECAP_DAYS[(int)$cursor->format('N')].' '.$cursor->format('j')
                : ($cursor->format('j') === '1' || !$buckets ? $cursor->format('j').' '.recapMonth($cursor,true) : $cursor->format('j'));
            $title = RECAP_DAY_NAMES[(int)$cursor->format('N')].', '.recapDate($cursor);
        } else {
            $key = $cursor->format('Y-m');
            $tick = recapMonth($cursor,true).($spansYears ? ' '.$cursor->format('y') : '');
            $title = recapMonth($cursor).' '.$cursor->format('Y');
        }
        $buckets[$key] = ['tick'=>$tick, 'title'=>$title, 'pagi'=>0, 'sore'=>0];
        $cursor = $cursor->modify($byDay ? '+1 day' : '+1 month');
    }

    $days = [];
    foreach (query('SELECT p.tanggal,p.shift,sum(d.pasien) AS pasien
            FROM penugasan p JOIN detail_kinerja d ON d.penugasan_id=p.id
            WHERE p.tanggal BETWEEN ? AND ? GROUP BY p.tanggal,p.shift',[$from,$to])->fetchAll() as $row) {
        $key = $byDay ? $row['tanggal'] : substr($row['tanggal'],0,7);
        if (isset($buckets[$key])) $buckets[$key][strtolower($row['shift'])] += (int)$row['pasien'];
        $days[$row['tanggal']] = true;
    }
    $morning = array_sum(array_column($buckets,'pagi'));
    $evening = array_sum(array_column($buckets,'sore'));

    $clinics = query('SELECT po.nama,sum(d.pasien) AS pasien,sum(d.target) AS target,
            round(avg(d.terlambat),1) AS terlambat,count(d.terlambat) AS hadir
            FROM penugasan p JOIN detail_kinerja d ON d.penugasan_id=p.id JOIN poliklinik po ON po.id=p.poli_id
            WHERE p.tanggal BETWEEN ? AND ? GROUP BY po.id,po.nama
            ORDER BY sum(d.target) DESC,po.nama',[$from,$to])->fetchAll();
    $late = array_values(array_filter($clinics, fn($c) => $c['terlambat'] !== null));
    usort($late, fn($a,$b) => (float)$b['terlambat'] <=> (float)$a['terlambat'] ?: strcmp($a['nama'],$b['nama']));

    return [
        'buckets'=>$buckets, 'morning'=>$morning, 'evening'=>$evening, 'total'=>$morning + $evening,
        'reportedDays'=>count($days), 'visits'=>$clinics, 'late'=>$late,
    ];
}

/** Status tiers: visits as a share of target, lateness in minutes. The label always travels with the colour. */
function visitStatus(float $percent): array
{
    return $percent >= 80 ? ['good','Tercapai'] : ($percent >= 50 ? ['warning','Perlu perhatian'] : ['critical','Rendah']);
}
function lateStatus(float $minutes): array
{
    return $minutes <= 5 ? ['good','Tepat waktu'] : ($minutes <= 15 ? ['warning','Terlambat ringan'] : ['critical','Terlambat berat']);
}

function recapNumber(float $value, int $decimals = 0): string
{
    return number_format($value,$decimals,',','.');
}

function recapSection(array $period, array $data, string $date, string $today): void
{
    $buckets = $data['buckets'];
    $perDay = $data['reportedDays'] ? $data['total'] / $data['reportedDays'] : 0;
    $chart = ['step'=>$period['step'], 'points'=>array_values(array_map(
        fn($b) => [$b['tick'],$b['title'],$b['pagi'],$b['sore']], $buckets))];
    $lateScale = max(30, ...array_map(fn($c) => (float)$c['terlambat'], $data['late'] ?: [['terlambat'=>0]]));
    ?>
<section class="recap" id="rekap" aria-labelledby="rekap-title">
<div class="section-heading">
<div><span class="eyebrow">Rekapitulasi</span><h2 class="page-title" id="rekap-title">Recap</h2>
<p class="text-secondary mt-1 mb-0"><?= escape($period['label']) ?></p></div>
<form method="get" action="/#rekap" class="recap-filter">
<?php if ($date !== $today): ?><input type="hidden" name="tanggal" value="<?= escape($date) ?>"><?php endif ?>
<?php // No anchor date here: picking Minggu, Bulan or Tahun always opens the current one; ‹ › step from there. ?>
<div class="segmented" role="radiogroup" aria-label="Periode rekap">
<?php foreach (RECAP_MODES as $value => $name): ?>
<input type="radio" class="visually-hidden" name="rekap" id="rekap-<?= $value ?>" value="<?= $value ?>"<?= $period['mode'] === $value ? ' checked' : '' ?>>
<label for="rekap-<?= $value ?>"><?= $name ?></label>
<?php endforeach ?>
</div>
<div class="range-fields"<?= $period['mode'] === 'rentang' ? '' : ' hidden' ?>>
<label for="rekap-dari" class="visually-hidden">Dari tanggal</label>
<input id="rekap-dari" class="form-control" type="date" name="dari" value="<?= escape($period['from']->format('Y-m-d')) ?>" max="<?= escape($today) ?>" required<?= $period['mode'] === 'rentang' ? '' : ' disabled' ?>>
<span aria-hidden="true">–</span>
<label for="rekap-sampai" class="visually-hidden">Sampai tanggal</label>
<input id="rekap-sampai" class="form-control" type="date" name="sampai" value="<?= escape($period['to']->format('Y-m-d')) ?>" max="<?= escape($today) ?>" required<?= $period['mode'] === 'rentang' ? '' : ' disabled' ?>>
</div>
<?php if ($period['mode'] !== 'rentang'): ?>
<div class="period-nav">
<a class="btn btn-soft" href="<?= escape(recapUrl(['rekap'=>$period['mode'],'acuan'=>$period['prev']],$date,$today)) ?>" aria-label="Periode sebelumnya" title="Periode sebelumnya"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
<?php if ($period['next']): ?>
<a class="btn btn-soft" href="<?= escape(recapUrl(['rekap'=>$period['mode'],'acuan'=>$period['next']],$date,$today)) ?>" aria-label="Periode berikutnya" title="Periode berikutnya"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
<?php else: ?><span class="btn btn-soft disabled" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></span><?php endif ?>
</div>
<?php endif ?>
</form>
</div>

<section class="card recap-chart"><div class="card-body">
<div class="chart-head">
<div><h3 class="card-title">Pasien terlayani</h3>
<p class="chart-note"><?= $period['step'] === 'day' ? 'Per hari' : 'Per bulan' ?>, dari laporan yang masuk</p></div>
<dl class="chart-figures">
<div><dt>Total pasien</dt><dd data-count="<?= $data['total'] ?>"><?= recapNumber($data['total']) ?></dd></div>
<div><dt>Rata-rata per hari</dt><dd><?= recapNumber($perDay,1) ?></dd></div>
<div><dt>Hari dilaporkan</dt><dd data-count="<?= $data['reportedDays'] ?>"><?= recapNumber($data['reportedDays']) ?></dd></div>
</dl>
</div>
<?php if (!$data['total']): ?>
<p class="chart-empty">Belum ada laporan pada periode ini.</p>
<?php else: ?>
<div class="chart-legend" aria-hidden="true"><span><span class="legend-dot morning"></span>Pagi</span><span><span class="legend-dot evening"></span>Sore</span></div>
<div class="column-chart" data-column-chart>
<script type="application/json"><?= json_encode($chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<div class="chart-tooltip" role="status" hidden></div>
</div>
<details class="chart-table"><summary>Lihat sebagai tabel</summary>
<div class="table-responsive"><table class="table table-sm">
<thead><tr><th><?= $period['step'] === 'day' ? 'Tanggal' : 'Bulan' ?></th><th class="text-end">Pagi</th><th class="text-end">Sore</th><th class="text-end">Total</th></tr></thead>
<tbody>
<?php foreach ($buckets as $b): ?><tr><td><?= escape($b['title']) ?></td><td class="text-end num"><?= recapNumber($b['pagi']) ?></td><td class="text-end num"><?= recapNumber($b['sore']) ?></td><td class="text-end num"><?= recapNumber($b['pagi'] + $b['sore']) ?></td></tr><?php endforeach ?>
</tbody></table></div></details>
<?php endif ?>
</div></section>

<div class="recap-grid">
<section class="card bar-card"><div class="card-body">
<div class="chart-head"><div><h3 class="card-title">Kunjungan poliklinik vs target</h3>
<p class="chart-note">Pasien terlayani dibanding target dokter</p></div></div>
<div class="status-legend"><span><span class="status-key is-good"></span>≥ 80%</span><span><span class="status-key is-warning"></span>50–79%</span><span><span class="status-key is-critical"></span>&lt; 50%</span></div>
<?php if (!$data['visits']): ?><p class="chart-empty">Belum ada laporan pada periode ini.</p><?php else: ?>
<ul class="bar-list">
<?php foreach ($data['visits'] as $c):
$percent = $c['target'] ? 100 * $c['pasien'] / $c['target'] : 0;
[$tone,$state] = visitStatus($percent); ?>
<li><span class="bar-name"><?= escape($c['nama']) ?></span>
<svg class="bar-track" aria-hidden="true"><rect class="bar-bg" width="100%" height="100%" rx="4"></rect><?php if ($percent > 0): ?><rect class="bar-fill is-<?= $tone ?>" width="<?= round(min(100,$percent),2) ?>%" height="100%" rx="4"></rect><?php endif ?></svg>
<span class="bar-value"><?= recapNumber((int)$c['pasien']) ?>/<?= recapNumber((int)$c['target']) ?> · <strong><?= recapNumber($percent) ?>%</strong><span class="visually-hidden">, <?= $state ?></span></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</div></section>

<section class="card bar-card"><div class="card-body">
<div class="chart-head"><div><h3 class="card-title">Keterlambatan dokter per poli</h3>
<p class="chart-note">Rata-rata menit terlambat dari jadwal, dokter yang hadir</p></div></div>
<div class="status-legend"><span><span class="status-key is-good"></span>≤ 5 mnt</span><span><span class="status-key is-warning"></span>6–15 mnt</span><span><span class="status-key is-critical"></span>&gt; 15 mnt</span></div>
<?php if (!$data['late']): ?><p class="chart-empty">Belum ada data kehadiran pada periode ini.</p><?php else: ?>
<ul class="bar-list">
<?php foreach ($data['late'] as $c):
$minutes = (float)$c['terlambat'];
[$tone,$state] = lateStatus($minutes); ?>
<li><span class="bar-name"><?= escape($c['nama']) ?></span>
<svg class="bar-track" aria-hidden="true"><rect class="bar-bg" width="100%" height="100%" rx="4"></rect><?php if ($minutes > 0): ?><rect class="bar-fill is-<?= $tone ?>" width="<?= round(100 * $minutes / $lateScale,2) ?>%" height="100%" rx="4"></rect><?php endif ?></svg>
<span class="bar-value"><strong><?= recapNumber($minutes,1) ?> mnt</strong> · <?= recapNumber((int)$c['hadir']) ?> hadir<span class="visually-hidden">, <?= $state ?></span></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</div></section>
</div>
</section>
<?php
}
