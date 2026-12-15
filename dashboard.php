<?php
            $status = array_column(semua('SELECT status, COUNT(*) n FROM permohonan_layanan GROUP BY status'), 'n', 'status');
            $total = array_sum($status);
            $perLayanan = semua('SELECT j.nama_layanan label, COUNT(p.id_permohonan) n FROM jenis_layanan j LEFT JOIN permohonan_layanan p USING(id_layanan) GROUP BY j.id_layanan, j.nama_layanan ORDER BY n DESC');
            $beban = semua("SELECT t.nama_petugas label, COUNT(p.id_permohonan) n FROM petugas_verifikator t
                LEFT JOIN permohonan_layanan p ON p.id_petugas = t.id_petugas AND p.status IN ('Diajukan','Diverifikasi') GROUP BY t.id_petugas, t.nama_petugas ORDER BY n DESC");
            $selesaiPerPetugas = semua("SELECT t.nama_petugas label, COUNT(p.id_permohonan) n FROM petugas_verifikator t
                LEFT JOIN permohonan_layanan p ON p.id_petugas = t.id_petugas AND p.status IN ('Diverifikasi','Dicetak','Ditolak') GROUP BY t.id_petugas, t.nama_petugas ORDER BY n DESC");
            $baru = semua($TABEL['permohonan_layanan']['sql'] . " WHERE p.status IN ('Diajukan','Diverifikasi') ORDER BY p.tgl_ajuan, p.id_permohonan LIMIT 6");

            $warna = ['Diajukan' => '#f59e0b', 'Diverifikasi' => '#3b82f6', 'Dicetak' => '#10b981', 'Ditolak' => '#ef4444'];
            $potong = []; $awal = 0;
            foreach ($warna as $s => $w) { $akhir = $awal + ($total ? ($status[$s] ?? 0) / $total * 100 : 0); $potong[] = "$w {$awal}% {$akhir}%"; $awal = $akhir; }
        ?>
            <div class="latar-gerak mb-4 rounded-3xl p-6 text-white">
                <p class="text-sm opacity-80" data-jam></p>
                <h1 class="text-2xl font-extrabold"><span data-sapaan>Halo</span>, <?= e($_SESSION['nama_petugas'] ?? 'Petugas') ?>! 👋</h1>
                <p class="text-sm">Ada <b class="text-emas"><?= (int) (($status['Diajukan'] ?? 0) + ($status['Diverifikasi'] ?? 0)) ?></b> permohonan yang menunggu diselesaikan.</p>
            </div>

            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <?php foreach (['Diajukan' => ['📨', 'from-amber-400 to-orange-500'], 'Diverifikasi' => ['🔍', 'from-blue-500 to-indigo-600'], 'Dicetak' => ['🎉', 'from-emerald-500 to-teal-600'], 'Ditolak' => ['🚫', 'from-rose-500 to-red-600']] as $s => [$ikon, $g]): ?>
                    <a href="index.php?page=permohonan_layanan&amp;status=<?= e($s) ?>" class="kartu masuk relative overflow-hidden rounded-2xl bg-gradient-to-br <?= $g ?> p-4 text-white shadow">
                        <span class="absolute -right-2 -top-2 text-6xl opacity-25" aria-hidden="true"><?= $ikon ?></span>
                        <p class="text-sm font-semibold"><?= e($s) ?></p>
                        <p class="text-4xl font-extrabold" data-hitung="<?= (int) ($status[$s] ?? 0) ?>"><?= (int) ($status[$s] ?? 0) ?></p>
                    </a>
                <?php endforeach ?>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <section class="rounded-2xl bg-white p-5 shadow-sm dark:bg-slate-900">
                    <h2 class="mb-3 font-bold">🍩 Komposisi status</h2>
                    <div class="mx-auto grid h-40 w-40 place-items-center rounded-full" style="background:conic-gradient(<?= $total ? implode(',', $potong) : '#cbd5e1 0 100%' ?>)">
                        <div class="grid h-24 w-24 place-items-center rounded-full bg-white text-center dark:bg-slate-900"><span><b class="block text-2xl" data-hitung="<?= (int) $total ?>"><?= (int) $total ?></b><span class="text-xs text-slate-500">total</span></span></div>
                    </div>
                    <ul class="mt-3 grid grid-cols-2 gap-1 text-xs">
                        <?php foreach ($warna as $s => $w): ?><li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full" style="background:<?= $w ?>"></span><?= e($s) ?> (<?= $total ? round(($status[$s] ?? 0) / $total * 100) : 0 ?>%)</li><?php endforeach ?>
                    </ul>
                </section>
                <section class="rounded-2xl bg-white p-5 shadow-sm dark:bg-slate-900"><h2 class="mb-3 font-bold">🧩 Per layanan</h2><?php grafik_batang($perLayanan, 'from-blue-500 to-fuchsia-500') ?></section>
                <section class="rounded-2xl bg-white p-5 shadow-sm dark:bg-slate-900"><h2 class="mb-3 font-bold">⏳ Antrean verifikator</h2><?php grafik_batang($beban, 'from-emas to-amber-500') ?></section>
                <section class="rounded-2xl bg-white p-5 shadow-sm dark:bg-slate-900"><h2 class="mb-3 font-bold">🏆 Kinerja diproses</h2><?php grafik_batang($selesaiPerPetugas, 'from-emerald-500 to-teal-500') ?></section>
            </div>

            <section class="mt-4 rounded-2xl bg-white p-5 shadow-sm dark:bg-slate-900">
                <h2 class="mb-2 font-bold">⏰ Antrean terlama</h2>
                <?php foreach ($baru as $r): ?>
                    <div class="flex flex-wrap items-center gap-3 border-t py-3 text-sm dark:border-slate-800">
                        <a class="font-bold text-blue-600 hover:underline" href="index.php?page=permohonan_layanan&amp;berkas=<?= (int)$r['id_permohonan'] ?>">#<?= e($r['id_permohonan']) ?></a>
                        <span class="min-w-40 flex-1"><b class="block"><?= e($r['nama_lengkap']) ?></b><span class="text-slate-500"><?= e($r['nama_layanan']) ?> &middot; <?= e($r['tgl_ajuan']) ?> &middot; Petugas: <b><?= e($r['nama_petugas']) ?></b></span></span>
                        <?= badge($r['status']) ?><?php aksi_cepat($r, 'dashboard') ?>
                    </div>
                <?php endforeach ?>
                <?php if (!$baru): ?><p class="py-6 text-center text-slate-500">🎊 Semua permohonan sudah diproses!</p><?php endif ?>
            </section>
