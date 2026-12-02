<?php
declare(strict_types=1);

function csrf(): void
{
    echo '<input type="hidden" name="csrf" value="'.escape($_SESSION['csrf']).'">';
}

function reportList(string $date): array
{
    return query("WITH selected_day AS (SELECT CAST(? AS date) AS tanggal),
        shifts AS (
            SELECT DISTINCT j.poli_id,j.shift FROM jadwal_praktik j CROSS JOIN selected_day day
            WHERE j.hari=extract(isodow FROM day.tanggal)
            UNION
            SELECT p.poli_id,p.shift FROM penugasan p JOIN selected_day day USING (tanggal)
        )
        SELECT p.id,day.tanggal,s.poli_id,s.shift,po.nama AS poli,l.versi,l.catatan,
            k.pasien,COALESCE(k.nama,j.nama) AS dokter
        FROM shifts s CROSS JOIN selected_day day JOIN poliklinik po ON po.id=s.poli_id
        LEFT JOIN penugasan p ON p.poli_id=s.poli_id AND p.shift=s.shift AND p.tanggal=day.tanggal
        LEFT JOIN laporan l ON l.penugasan_id=p.id
        LEFT JOIN LATERAL (
            SELECT sum(d.pasien) AS pasien,string_agg(doc.nama,', ' ORDER BY doc.nama) AS nama
            FROM detail_kinerja d JOIN dokter doc ON doc.id=d.dokter_id
            WHERE d.penugasan_id=l.penugasan_id
        ) k ON true
        LEFT JOIN LATERAL (
            SELECT string_agg(doc.nama,', ' ORDER BY doc.nama) AS nama
            FROM jadwal_praktik j JOIN dokter doc ON doc.id=j.dokter_id
            WHERE j.poli_id=s.poli_id AND j.shift=s.shift AND j.hari=extract(isodow FROM day.tanggal)
        ) j ON k.nama IS NULL
        ORDER BY s.shift,po.nama", [$date])->fetchAll();
}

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

function dailyCounts(array $reports): array
{
    $shifts = [
        'Pagi'=>['scheduled'=>0,'submitted'=>0,'patients'=>0],
        'Sore'=>['scheduled'=>0,'submitted'=>0,'patients'=>0],
    ];
    foreach ($reports as $report) {
        $shift = $report['shift'];
        $shifts[$shift]['scheduled']++;
        if ($report['versi']) {
            $shifts[$shift]['submitted']++;
            $shifts[$shift]['patients'] += (int)$report['pasien'];
        }
    }
    return $shifts;
}

function attendanceList(string $date): array
{
    return query("SELECT doc.nama,po.nama AS poli,p.shift,d.status,d.terlambat
        FROM laporan l JOIN penugasan p ON p.id=l.penugasan_id
        JOIN poliklinik po ON po.id=p.poli_id
        JOIN detail_kinerja d ON d.penugasan_id=l.penugasan_id
        JOIN dokter doc ON doc.id=d.dokter_id
        WHERE p.tanggal=? ORDER BY p.shift,po.nama,doc.nama", [$date])->fetchAll();
}

function displayDate(string $date): string
{
    $day = new DateTimeImmutable($date);
    return RECAP_DAY_NAMES[(int)$day->format('N')].', '.recapDate($day);
}

function reportBadge(array $report): void
{ ?>
    <span class="badge <?= $report['versi'] ? 'b-ok' : 'b-warn' ?>">
        <?= $report['versi'] ? 'Terkirim' : 'Belum melapor' ?>
    </span>
<?php }

function renderDoctors(array $doctors, string $note): void
{ ?>
    <div class="doctor-list">
        <?php foreach ($doctors as $doctor): ?>
            <section class="doctor-sheet">
                <h3><?= escape($doctor['nama']) ?></h3>
                <dl class="doctor-read">
                    <div><dt>Kehadiran</dt><dd><?= escape($doctor['status']) ?></dd></div>
                    <div><dt>Pasien dan target</dt><dd><?= (int)$doctor['pasien'] ?> / <?= (int)$doctor['target'] ?></dd></div>
                    <div><dt>Jam datang</dt><dd><?= escape($doctor['datang'] ? substr($doctor['datang'],0,5) : '–') ?></dd></div>
                    <div><dt>Jam pulang</dt><dd><?= escape($doctor['pulang'] ? substr($doctor['pulang'],0,5) : '–') ?></dd></div>
                    <div><dt>Terlambat</dt><dd><?= $doctor['terlambat'] === null ? '–' : (int)$doctor['terlambat'].' mnt' ?></dd></div>
                    <div><dt>Pulang cepat</dt><dd><?= $doctor['pulang_cepat'] === null ? '–' : (int)$doctor['pulang_cepat'].' mnt' ?></dd></div>
                </dl>
                <?php if ($doctor['kendala'] !== ''): ?><p class="card-desc">Kendala <?= escape($doctor['kendala']) ?></p><?php endif ?>
            </section>
        <?php endforeach ?>
    </div>
    <p class="report-note"><strong>Catatan Shift</strong> <?= escape($note !== '' ? $note : 'Tidak ada catatan.') ?></p>
<?php }
