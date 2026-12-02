<?php
$counts = dailyCounts($reports);
$scheduled = array_sum(array_column($counts, 'scheduled'));
$submitted = array_sum(array_column($counts, 'submitted'));
$patients = array_sum(array_column($counts, 'patients'));
$visible = $shiftChoice ? array_values(array_filter($reports, fn($row) => $row['shift'] === $shiftChoice)) : $reports;
$metrics = [
    ['Shift Terjadwal',$scheduled,'▥',$counts['Pagi']['scheduled'].' Pagi, '.$counts['Sore']['scheduled'].' Sore'],
    ['Laporan Masuk',$submitted,'✓',$counts['Pagi']['submitted'].' Pagi, '.$counts['Sore']['submitted'].' Sore'],
    ['Belum Melapor',$scheduled-$submitted,'◷','Penyelesaian '.($scheduled ? round(100*$submitted/$scheduled) : 0).'%'],
    ['Pasien Terlayani',$patients,'+',$counts['Pagi']['patients'].' Pagi, '.$counts['Sore']['patients'].' Sore'],
];
?>
<section class="metrics" aria-label="Angka utama laporan">
    <?php foreach ($metrics as $i => [$label,$value,$icon,$description]): ?>
        <article class="metric" data-enter>
            <span class="metric-ico<?= $i === 2 ? ' warn' : '' ?>" aria-hidden="true"><?= escape($icon) ?></span>
            <div class="metric-text">
                <p class="metric-label"><?= escape($label) ?></p>
                <p class="metric-value" data-count="<?= $value ?>"><?= recapNumber($value) ?></p>
                <p class="metric-sub"><?= escape($description) ?></p>
            </div>
        </article>
    <?php endforeach ?>
</section>
<section class="card" aria-labelledby="report-title" data-enter>
    <div class="card-head">
        <div><h2 class="card-title" id="report-title">Laporan Shift <?= $date === $today ? 'Hari Ini' : '' ?></h2>
            <p class="card-desc"><?= count($visible) ?> shift pada tanggal yang dipilih</p>
        </div>
        <form class="report-filters" method="get" action="/">
            <label class="field"><span class="sr-only">Tanggal laporan</span><input class="input" name="tanggal" type="date" value="<?= escape($date) ?>" max="<?= escape($today) ?>" required></label>
            <fieldset class="seg">
                <legend class="sr-only">Saring menurut shift</legend>
                <?php foreach ([''=>'Semua','Pagi'=>'Pagi','Sore'=>'Sore'] as $value => $label): ?>
                    <label><input type="radio" name="shift" value="<?= escape($value) ?>"<?= $shiftChoice === $value ? ' checked' : '' ?> data-submit-on-change><span class="seg-txt"><?= $label ?></span></label>
                <?php endforeach ?>
            </fieldset>
            <button class="btn btn-ghost btn-sm" type="submit">Terapkan</button>
        </form>
    </div>
    <?php if (!$visible): ?>
        <p class="card-body muted">Tidak ada jadwal atau laporan untuk pilihan ini.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="rt" role="table">
            <caption class="sr-only">Laporan shift poliklinik</caption>
            <thead><tr role="row"><th scope="col">Shift</th><th scope="col">Poliklinik dan dokter</th><th scope="col">Status</th>
                <th scope="col" class="num">Pasien</th><th scope="col" class="c-aksi"><span class="sr-only">Detail</span></th></tr></thead>
            <tbody>
            <?php foreach ($visible as $row):
                $key = reportKey($row);
                $open = $selected && $key === reportKey($selected);
            ?>
                <tr class="row<?= $open ? ' is-open' : '' ?>" id="<?= escape($key) ?>" role="row">
                    <td class="c-shift"><span class="badge <?= $row['shift'] === 'Pagi' ? 'b-pagi' : 'b-sore' ?>"><?= escape($row['shift']) ?></span></td>
                    <td class="c-poli"><strong class="sx-strong"><?= escape($row['poli']) ?></strong><small class="sx-sub"><?= escape($row['dokter'] ?? 'Jadwal dokter belum tersedia') ?></small></td>
                    <td class="c-status"><?php reportBadge($row) ?></td>
                    <td class="c-pasien num"><?= $row['pasien'] === null ? '–' : recapNumber((int)$row['pasien']) ?></td>
                    <td class="c-aksi">
                        <?php if ($row['versi']): ?>
                            <a class="btn btn-ghost btn-sm btn-detail" href="<?= escape(reportUrl($row)) ?>" data-report-toggle aria-controls="<?= escape($key) ?>-isi" aria-expanded="<?= $open ? 'true' : 'false' ?>"><?= $open ? 'Tutup Detail' : 'Lihat Detail' ?></a>
                        <?php else: ?><span class="muted">Belum tersedia</span><?php endif ?>
                    </td>
                </tr>
                <?php if ($row['versi']): ?>
                    <tr class="detail-row sx-detail-row" id="<?= escape($key) ?>-isi"<?= $open ? '' : ' hidden' ?>>
                        <td colspan="5"><div class="admin-detail"><?php renderDoctors(savedDoctors((int)$row['id']), (string)$row['catatan']); ?></div></td>
                    </tr>
                <?php endif ?>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php endif ?>
</section>
<div class="chart-grid" data-enter>
    <section class="card" aria-labelledby="clinic-chart-title">
        <div class="card-head"><div><h2 class="card-title" id="clinic-chart-title">Pasien Per Poliklinik</h2><p class="card-desc">Jumlah pasien dari laporan terkirim</p></div></div>
        <div class="card-body">
            <p class="sx-total"><strong><?= recapNumber($patients) ?></strong> pasien terlayani</p>
            <ul class="sx-legend shift-legend">
                <li><i class="sx-dot" aria-hidden="true"></i>Pagi <strong><?= recapNumber($counts['Pagi']['patients']) ?></strong></li>
                <li><i class="sx-dot sx-dot-sore" aria-hidden="true"></i>Sore <strong><?= recapNumber($counts['Sore']['patients']) ?></strong></li>
            </ul>
            <?php if ($submitted): ?>
                <ul class="sx-prog">
                    <?php foreach ($reports as $row): if (!$row['versi']) continue; ?>
                        <li><div class="sx-prog-top"><span><?= escape($row['poli']) ?> <small><?= escape($row['shift']) ?></small></span><strong><?= recapNumber((int)$row['pasien']) ?> pasien</strong></div>
                            <progress class="shift-progress <?= $row['shift'] === 'Sore' ? 'is-evening' : '' ?>" value="<?= (int)$row['pasien'] ?>" max="<?= max(1,$patients) ?>" aria-label="<?= escape($row['poli'].' shift '.$row['shift']) ?>"></progress>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php else: ?><p class="card-desc">Belum ada laporan terkirim.</p><?php endif ?>
        </div>
    </section>
    <?php require __DIR__.'/daily-cards.php'; ?>
</div>
