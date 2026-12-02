<?php
$daily = dailyCounts($reports);
$planned = array_sum(array_column($daily, 'scheduled'));
$complete = array_sum(array_column($daily, 'submitted'));
$percentage = $planned ? (int)round(100*$complete/$planned) : 0;
$attendance = attendanceList($date);
$attendanceCounts = ['Hadir'=>0,'Terlambat'=>0,'Izin'=>0,'Sakit'=>0,'Alpa'=>0,'Cuti'=>0];
foreach ($attendance as &$item) {
    $item['label'] = $item['status'] === 'Hadir' && (int)$item['terlambat'] > 0 ? 'Terlambat' : $item['status'];
    $attendanceCounts[$item['label']]++;
}
unset($item);
?>
<section class="card" aria-labelledby="coverage-title" data-enter>
    <div class="card-head"><div><h2 class="card-title" id="coverage-title">Kelengkapan Laporan</h2><p class="card-desc">Cakupan shift <?= escape(recapDate(new DateTimeImmutable($date))) ?></p></div></div>
    <div class="card-body sx-cov coverage-content">
        <div class="sx-donut">
            <svg viewBox="0 0 100 100" width="116" height="116" aria-hidden="true">
                <circle cx="50" cy="50" r="40" fill="none" stroke="#e4ede8" stroke-width="11"/>
                <circle cx="50" cy="50" r="40" fill="none" stroke="#2f7d5b" stroke-width="11" pathLength="100" stroke-dasharray="<?= $percentage ?> 100" transform="rotate(-90 50 50)"/>
            </svg>
            <p class="sx-donut-num"><strong data-count="<?= $percentage ?>" data-count-suffix="%"><?= $percentage ?>%</strong><small><?= $complete ?> dari <?= $planned ?> shift</small></p>
        </div>
        <ul class="sx-prog" aria-label="Cakupan laporan per shift">
            <?php foreach ($daily as $shift => $items): ?>
                <li><div class="sx-prog-top"><span><?= $shift ?></span><span><strong><?= $items['submitted'] ?></strong> dari <?= $items['scheduled'] ?> shift</span></div>
                    <progress class="shift-progress <?= $shift === 'Sore' ? 'is-evening' : '' ?>" value="<?= $items['submitted'] ?>" max="<?= max(1,$items['scheduled']) ?>" aria-label="Laporan masuk shift <?= $shift ?>"></progress>
                </li>
            <?php endforeach ?>
        </ul>
        <ul class="sx-legend"><li><i class="sx-dot" aria-hidden="true"></i>Laporan Masuk <strong><?= $complete ?></strong></li>
            <li><i class="sx-dot sx-dot-empty" aria-hidden="true"></i>Belum Melapor <strong><?= $planned-$complete ?></strong></li></ul>
    </div>
</section>
<section class="card attendance-card" aria-labelledby="attendance-title" data-enter>
    <div class="card-head"><div><h2 class="card-title" id="attendance-title">Status Kehadiran Dokter</h2><p class="card-desc">Sesi dari laporan <?= escape(recapDate(new DateTimeImmutable($date))) ?></p></div></div>
    <div class="card-body">
        <?php if ($attendance): ?>
            <div class="sx-stack" aria-hidden="true">
                <?php foreach ($attendanceCounts as $label => $count): if (!$count) continue; ?>
                    <span class="<?= $label === 'Hadir' ? 'sx-s-ok' : ($label === 'Terlambat' ? 'sx-s-warn' : 'sx-s-mute') ?>" data-flex="<?= $count ?>"></span>
                <?php endforeach ?>
            </div>
            <ul class="sx-legend shift-legend">
                <?php foreach ($attendanceCounts as $label => $count): if (!$count) continue; ?>
                    <li><i class="sx-dot<?= $label === 'Hadir' ? '' : ($label === 'Terlambat' ? ' sx-dot-warn' : ' sx-dot-mute') ?>" aria-hidden="true"></i><?= escape($label) ?> <strong><?= $count ?></strong></li>
                <?php endforeach ?>
            </ul>
            <ul class="sx-doclist">
                <?php foreach ($attendance as $item): ?>
                    <li><div><b><?= escape($item['nama']) ?></b><small><?= escape($item['poli'].', '.$item['shift']) ?></small></div>
                        <span class="sx-badge <?= $item['label'] === 'Hadir' ? '' : ($item['label'] === 'Terlambat' ? 'sx-warn' : 'sx-muted') ?>"><?= escape($item['label']) ?></span></li>
                <?php endforeach ?>
            </ul>
        <?php else: ?><p class="card-desc">Belum ada rincian kehadiran untuk tanggal ini.</p><?php endif ?>
    </div>
</section>
