<?php
$staffReports = array_values(array_filter($reports, fn($row) => $row['shift'] === $staffShift));
?>
<div class="sx-staff-grid">
    <section class="sx-pane" aria-labelledby="staff-pick-title" data-enter>
        <div class="card-head"><div><h2 class="card-title" id="staff-pick-title">Pilih Shift</h2><p class="card-desc">Pilih tanggal untuk melihat jadwal atau riwayat.</p></div></div>
        <form class="staff-filter" method="get" action="/">
            <label class="field"><span class="label">Tanggal laporan</span><input class="input" name="tanggal" type="date" value="<?= escape($date) ?>" max="<?= escape($today) ?>" required data-submit-on-change></label>
            <fieldset class="sx-seg">
                <legend class="sr-only">Shift</legend>
                <?php foreach (['Pagi','Sore'] as $shift): ?>
                    <label><input type="radio" name="shift" value="<?= $shift ?>"<?= $staffShift === $shift ? ' checked' : '' ?> data-submit-on-change><span><?= $shift ?></span></label>
                <?php endforeach ?>
            </fieldset>
            <noscript><button class="btn btn-ghost btn-sm" type="submit">Terapkan</button></noscript>
        </form>
        <h3 class="sx-h3 staff-list-title">Laporan Shift <?= escape($staffShift) ?></h3>
        <?php if (!$staffReports): ?><p class="sx-empty">Tidak ada jadwal atau laporan pada shift ini.</p><?php endif ?>
        <ul class="sx-list">
            <?php foreach ($staffReports as $row):
                $active = $selected && reportKey($selected) === reportKey($row);
                $link = $row['versi'] ? ($date === $today ? 'Ubah Laporan' : 'Lihat Laporan') : 'Isi Laporan'; ?>
                <li class="sx-item"<?= $active ? ' aria-current="true"' : '' ?>>
                    <div><b><?= escape($row['poli']) ?></b><small><?= escape($row['dokter'] ?? 'Jadwal dokter belum tersedia') ?></small><?php reportBadge($row) ?></div>
                    <?php if ($row['versi'] || $date === $today): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= escape(reportUrl($row)) ?>"><?= $link ?></a>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
    <section class="sx-pane" aria-labelledby="staff-form-title"<?= $selected ? ' id="'.escape(reportKey($selected)).'"' : '' ?> data-enter>
        <div class="card-head"><div><h2 class="card-title" id="staff-form-title"><?= $selected ? escape(($selected['versi'] ? ($date === $today ? 'Ubah Laporan ' : 'Laporan ') : 'Isi Laporan ').$selected['poli']) : 'Formulir Laporan' ?></h2>
            <p class="card-desc"><?= $selected ? escape('Shift '.$selected['shift'].' · '.recapDate(new DateTimeImmutable($date))) : 'Pilih salah satu poli untuk membuka laporan.' ?></p></div>
        </div>
        <?php if (!$selected): ?>
            <p class="sx-empty">Belum ada laporan yang dibuka.</p>
        <?php elseif ($date !== $today): ?>
            <?php renderDoctors(savedDoctors((int)$selected['id']), (string)$selected['catatan']); ?>
        <?php else:
            $version = (int)$selected['versi'];
            $doctors = $version ? savedDoctors((int)$selected['id'])
                : scheduledDoctors((int)$selected['poli_id'],$today,$staffShift);
            $posted = $_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '';
            $postedNote = $posted && is_string($_POST['catatan'] ?? null) ? $_POST['catatan'] : ($selected['catatan'] ?? '');
        ?>
            <?php if (!$doctors): ?><p class="sx-empty">Tidak ada dokter terjadwal untuk shift ini.</p><?php else: ?>
            <form method="post" action="<?= escape(reportUrl($selected)) ?>" class="live-report-form">
                <?php csrf() ?><input type="hidden" name="action" value="report-save"><input type="hidden" name="versi" value="<?= $version ?>">
                <div class="doctor-list">
                    <?php foreach ($doctors as $doctor):
                        $field = 'detail['.(int)$doctor['dokter_id'].']';
                        $attempt = $posted ? ($_POST['detail'][$doctor['dokter_id']] ?? []) : [];
                        $entry = $doctor;
                        if (is_array($attempt)) {
                            foreach (['status','datang','pulang','pasien','kendala'] as $key) {
                                if (is_string($attempt[$key] ?? null)) $entry[$key] = $attempt[$key];
                            }
                        }
                    ?>
                        <fieldset class="doctor-sheet" data-doctor-fields>
                            <legend class="sr-only"><?= escape($doctor['nama']) ?></legend>
                            <h3><?= escape($doctor['nama']) ?></h3>
                            <p class="card-desc">Jadwal <?= escape(substr($doctor['mulai_rencana'],0,5).' sampai '.substr($doctor['selesai_rencana'],0,5)) ?> · Target <?= (int)$doctor['target'] ?> pasien</p>
                            <div class="doctor-fields">
                                <label class="field"><span class="label">Kehadiran</span>
                                    <select class="input" name="<?= $field ?>[status]" data-attendance>
                                        <?php foreach (['Hadir','Izin','Sakit','Alpa','Cuti'] as $status): ?><option<?= $entry['status'] === $status ? ' selected' : '' ?>><?= $status ?></option><?php endforeach ?>
                                    </select>
                                </label>
                                <label class="field"><span class="label">Jumlah pasien</span><input class="input" type="number" min="0" max="100000" required name="<?= $field ?>[pasien]" value="<?= escape($entry['pasien']) ?>" data-patients></label>
                                <label class="field"><span class="label">Jam datang</span><input class="input" type="time" name="<?= $field ?>[datang]" value="<?= escape(substr((string)$entry['datang'],0,5)) ?>" data-attendance-time></label>
                                <label class="field"><span class="label">Jam pulang</span><input class="input" type="time" name="<?= $field ?>[pulang]" value="<?= escape(substr((string)$entry['pulang'],0,5)) ?>" data-attendance-time></label>
                                <label class="field span-all"><span class="label">Kendala</span><textarea class="input" name="<?= $field ?>[kendala]" maxlength="500" rows="2"><?= escape($entry['kendala']) ?></textarea></label>
                            </div>
                        </fieldset>
                    <?php endforeach ?>
                </div>
                <label class="field"><span class="label">Catatan shift</span><textarea class="input" name="catatan" maxlength="2000" rows="2"><?= escape($postedNote) ?></textarea></label>
                <div class="live-actions">
                    <?php if ($version): ?><button type="button" class="btn btn-danger" data-open-dialog="delete-report" hidden>Hapus Laporan</button><?php endif ?>
                    <a class="btn btn-ghost" href="<?= escape('/?'.http_build_query(['tanggal'=>$date,'shift'=>$staffShift])) ?>">Batal</a>
                    <button class="btn btn-primary" type="submit"><?= $version ? 'Simpan Perubahan' : 'Simpan Laporan' ?></button>
                </div>
            </form>
            <?php if ($version): ?>
                <dialog class="sx-dialog" id="delete-report" aria-labelledby="delete-title">
                    <form method="post" action="<?= escape(reportUrl($selected)) ?>">
                        <?php csrf() ?><input type="hidden" name="action" value="report-delete"><input type="hidden" name="versi" value="<?= $version ?>">
                        <h2 id="delete-title">Hapus Laporan?</h2><p>Laporan <?= escape($selected['poli']) ?> dan detail dokternya akan dihapus.</p>
                        <div class="sx-row"><button class="btn btn-ghost" type="button" data-close-dialog autofocus>Batal</button><button class="btn btn-danger-solid" type="submit">Ya, Hapus</button></div>
                    </form>
                </dialog>
                <details class="delete-fallback" id="delete-report-fallback"><summary>Hapus Laporan</summary>
                    <form method="post" action="<?= escape(reportUrl($selected)) ?>">
                        <?php csrf() ?><input type="hidden" name="action" value="report-delete"><input type="hidden" name="versi" value="<?= $version ?>">
                        <p>Laporan dan detail dokternya akan dihapus.</p><button class="btn btn-danger" type="submit">Ya, Hapus</button>
                    </form>
                </details>
            <?php endif ?>
            <?php endif ?>
        <?php endif ?>
    </section>
</div>
