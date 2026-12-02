<?php
declare(strict_types=1);
// Calendar periods and patient totals from submitted reports.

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
    $mode = is_string($input['rekap'] ?? null) && isset(RECAP_MODES[$input['rekap']]) ? $input['rekap'] : 'minggu';
    $now = new DateTimeImmutable($today);
    $anchor = new DateTimeImmutable($pick('acuan') ?? $today);
    if ($anchor > $now) $anchor = $now;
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
    return [
        'mode'=>$mode, 'from'=>$from, 'to'=>$to, 'step'=>$step, 'label'=>$label,
        'prev'=>$move ? $from->modify('-'.$move)->format('Y-m-d') : null,
        // No stepping into periods that have not started yet.
        'next'=>$move && $from->modify('+'.$move) <= $now ? $from->modify('+'.$move)->format('Y-m-d') : null,
    ];
}

/** A dashboard link with the given recap parameters, keeping the selected report date. */
function recapUrl(array $params, string $date, string $today): string
{
    return '/?'.http_build_query(['view'=>'recap'] + ($date !== $today ? ['tanggal'=>$date] : []) + $params);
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
    foreach (query('SELECT p.tanggal,p.shift,COALESCE(sum(d.pasien),0) AS pasien
            FROM laporan l JOIN penugasan p ON p.id=l.penugasan_id
            LEFT JOIN detail_kinerja d ON d.penugasan_id=l.penugasan_id
            WHERE p.tanggal BETWEEN ? AND ? GROUP BY p.tanggal,p.shift',[$from,$to])->fetchAll() as $row) {
        $key = $byDay ? $row['tanggal'] : substr($row['tanggal'],0,7);
        if (isset($buckets[$key])) $buckets[$key][strtolower($row['shift'])] += (int)$row['pasien'];
        $days[$row['tanggal']] = true;
    }
    $morning = array_sum(array_column($buckets,'pagi'));
    $evening = array_sum(array_column($buckets,'sore'));

    return [
        'buckets'=>$buckets, 'morning'=>$morning, 'evening'=>$evening, 'total'=>$morning + $evening,
        'reportedDays'=>count($days),
    ];
}

function recapNumber(float $value, int $decimals = 0): string
{
    return number_format($value,$decimals,',','.');
}

function recapSection(array $period, string $date, string $today): void
{
    $data = recapData($period);
    $points = array_values($data['buckets']);
    $maximum = max(array_map(fn($point) => $point['pagi']+$point['sore'], $points));
    $unit = max(5,10 ** floor(log10(max(1,$maximum / 3))));
    $increment = $unit * max(1, ceil($maximum/(3*$unit)));
    $ceiling = $increment * 3;
    $average = $data['reportedDays'] ? $data['total']/$data['reportedDays'] : 0;
    $mode = $period['mode'];
    $stride = max(1,(int)ceil(count($points)/12));
?>
<section class="card trend-card" aria-labelledby="trend-title" data-enter>
    <div class="card-head">
        <div><h2 class="card-title" id="trend-title">Pasien Terlayani</h2><p class="trend-period"><?= escape($period['label']) ?></p></div>
        <nav class="seg period-nav" aria-label="Periode grafik pasien">
            <?php foreach (RECAP_MODES as $value => $label): ?>
                <a class="seg-txt" href="<?= escape(recapUrl(['rekap'=>$value],$date,$today)) ?>"<?= $mode === $value ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach ?>
        </nav>
        <?php if ($mode !== 'rentang'): ?>
            <div class="trend-pager">
                <a class="btn btn-ghost" href="<?= escape(recapUrl(['rekap'=>$mode,'acuan'=>$period['prev']],$date,$today)) ?>" aria-label="Periode sebelumnya">‹</a>
                <?php if ($period['next']): ?><a class="btn btn-ghost" href="<?= escape(recapUrl(['rekap'=>$mode,'acuan'=>$period['next']],$date,$today)) ?>" aria-label="Periode berikutnya">›</a>
                <?php else: ?><button class="btn btn-ghost" type="button" aria-label="Periode berikutnya" disabled>›</button><?php endif ?>
            </div>
        <?php endif ?>
    </div>
    <div class="card-body">
        <?php if ($mode === 'rentang'): ?>
            <form class="trend-range" method="get" action="/" data-date-range>
                <input type="hidden" name="view" value="recap"><input type="hidden" name="rekap" value="rentang">
                <input type="hidden" name="tanggal" value="<?= escape($date) ?>">
                <label>Tanggal mulai <input class="input" name="dari" type="date" value="<?= $period['from']->format('Y-m-d') ?>" max="<?= escape($today) ?>" required></label>
                <label>Tanggal akhir <input class="input" name="sampai" type="date" value="<?= $period['to']->format('Y-m-d') ?>" max="<?= escape($today) ?>" required></label>
                <button class="btn btn-primary" type="submit">Terapkan</button>
                <p data-range-error role="status" hidden>Tanggal akhir harus sama atau setelah tanggal mulai.</p>
            </form>
        <?php endif ?>
        <dl class="trend-metrics">
            <div><dt>Total Pasien</dt><dd data-count="<?= $data['total'] ?>" id="trend-total"><?= recapNumber($data['total']) ?></dd></div>
            <div><dt>Rata-Rata Per Hari</dt><dd data-count="<?= $average ?>" data-decimals="1"><?= recapNumber($average,1) ?></dd></div>
            <div><dt>Hari Dengan Laporan</dt><dd data-count="<?= $data['reportedDays'] ?>"><?= recapNumber($data['reportedDays']) ?></dd></div>
        </dl>
        <ul class="trend-legend">
            <li><i class="trend-pagi" aria-hidden="true"></i>Pagi <strong><?= recapNumber($data['morning']) ?></strong></li>
            <li><i class="trend-sore" aria-hidden="true"></i>Sore <strong><?= recapNumber($data['evening']) ?></strong></li>
        </ul>
        <?php if (!$data['reportedDays']): ?><p class="card-desc trend-empty">Belum ada laporan pada periode ini.</p><?php endif ?>
        <figure class="trend-figure" aria-hidden="true" hidden>
            <div class="trend-axis"><?php foreach ([3,2,1,0] as $tick): ?><span><?= recapNumber($tick*$increment) ?></span><?php endforeach ?></div>
            <div class="trend-scroll"><ul class="trend-plot" data-points="<?= count($points) ?>">
                <?php foreach ($points as $i => $point):
                    $sum = $point['pagi']+$point['sore'];
                    $label = $point['title'].', Pagi '.recapNumber($point['pagi']).', Sore '.recapNumber($point['sore']); ?>
                    <li class="trend-point" title="<?= escape($label) ?>">
                        <div class="trend-stack">
                            <?php if ($sum): ?><div class="trend-bar" data-height="<?= $sum/$ceiling*100 ?>" data-delay="<?= min(18*$i,180) ?>">
                                <span class="trend-pagi" data-height="<?= $point['pagi']/$sum*100 ?>"></span><span class="trend-sore" data-height="<?= $point['sore']/$sum*100 ?>"></span>
                            </div><?php endif ?>
                        </div>
                        <span class="trend-tick"><?= $i % $stride === 0 ? escape($point['tick']) : '' ?></span>
                    </li>
                <?php endforeach ?>
            </ul></div>
        </figure>
        <details class="trend-values">
            <summary>Lihat Data Sebagai Tabel</summary>
            <table><thead><tr><th scope="col">Periode</th><th scope="col">Pagi</th><th scope="col">Sore</th><th scope="col">Total</th></tr></thead>
                <tbody id="trend-data"><?php foreach ($data['buckets'] as $key => $point):
                    $available = strlen($key) === 7 ? $key <= substr($today,0,7) : $key <= $today; ?>
                    <tr><th scope="row"><?= escape($point['title']) ?></th>
                        <td><?= $available ? recapNumber($point['pagi']) : '–' ?></td>
                        <td><?= $available ? recapNumber($point['sore']) : '–' ?></td>
                        <td><?= $available ? recapNumber($point['pagi']+$point['sore']) : '–' ?></td></tr>
                <?php endforeach ?></tbody>
            </table>
        </details>
    </div>
</section>
<?php
}
