<?php
    $kata = ''; $galat = '';
    if (($_SERVER['REQUEST_METHOD'] === 'POST' && input('aksi') === 'lacak') || $lacakAuto !== null) {
        $kata = $lacakAuto !== null ? $lacakAuto : input('kata');
        $sql = 'SELECT p.id_permohonan, p.status, p.tgl_ajuan, p.tgl_selesai, d.nama_lengkap, j.nama_layanan, j.estimasi_hari, t.nama_petugas
                FROM permohonan_layanan p JOIN penduduk d USING(nik) JOIN jenis_layanan j USING(id_layanan) JOIN petugas_verifikator t USING(id_petugas) WHERE ';
        if (preg_match('/^\d{16}$/D', $kata)) $lacak = semua($sql . 'p.nik = ? ORDER BY p.id_permohonan DESC', [$kata]);
        elseif (preg_match('/^#?(\d{1,9})$/D', $kata, $m)) $lacak = semua($sql . 'p.id_permohonan = ?', [$m[1]]);
        else $galat = 'Masukkan NIK 16 digit atau ID Permohonan (angka).';
    }

    $berkasLacak = [];
    if ($lacak) {
        foreach ($lacak as $itemLacak) {
            $idP = (int) $itemLacak['id_permohonan'];
            $berkasLacak[$idP] = semua("SELECT pb.id_berkas, pb.status_verifikasi, pb.tgl_upload, b.nama_berkas
                                        FROM permohonan_berkas pb JOIN berkas_syarat b USING(id_berkas)
                                        WHERE pb.id_permohonan = ? ORDER BY pb.id_berkas ASC", [$idP]);
        }
    }

    $tiketDetail = null;
    $tiketBerkas = [];
    if ($tiket) {
        $tiketDetail = satu("SELECT p.id_permohonan, p.nik, p.tgl_ajuan, p.status,
                             d.nama_lengkap, j.nama_layanan, j.estimasi_hari, t.nama_petugas, t.jabatan
                             FROM permohonan_layanan p
                             JOIN penduduk d USING(nik)
                             JOIN jenis_layanan j USING(id_layanan)
                             JOIN petugas_verifikator t USING(id_petugas)
                             WHERE p.id_permohonan = ?", [(int)$tiket]);
        if ($tiketDetail) {
            $tiketBerkas = semua("SELECT b.nama_berkas, pb.tgl_upload
                                  FROM permohonan_berkas pb JOIN berkas_syarat b USING(id_berkas)
                                  WHERE pb.id_permohonan = ? ORDER BY pb.id_berkas ASC", [(int)$tiket]);
        }
    }

    $layanan = semua('SELECT id_layanan, nama_layanan, estimasi_hari FROM jenis_layanan ORDER BY id_layanan');
    $syarat = [];
    foreach (semua('SELECT s.id_layanan, b.id_berkas, b.nama_berkas FROM syarat_layanan s JOIN berkas_syarat b USING(id_berkas) ORDER BY b.id_berkas') as $s) {
        $syarat[$s['id_layanan']][] = $s;
    }
    $angka = satu("SELECT (SELECT COUNT(*) FROM permohonan_layanan) total,
        (SELECT COUNT(*) FROM permohonan_layanan WHERE status='Dicetak') selesai,
        (SELECT COUNT(*) FROM jenis_layanan) layanan, (SELECT COUNT(*) FROM wilayah) wilayah");
    $gaya = [['🪪', 'from-blue-500 to-indigo-600'], ['👶', 'from-pink-500 to-rose-600'], ['🚚', 'from-emerald-500 to-teal-600'],
             ['📜', 'from-amber-500 to-orange-600'], ['💍', 'from-violet-500 to-purple-600'], ['🗂️', 'from-cyan-500 to-sky-600']];
?>
    <main>
        <section class="latar-gerak relative overflow-hidden text-white">
            <span class="gelembung -left-10 top-10 h-56 w-56 bg-emas"></span>
            <span class="gelembung right-0 top-0 h-72 w-72 bg-fuchsia-500" style="animation-delay:-3s"></span>
            <span class="gelembung bottom-0 left-1/3 h-64 w-64 bg-emerald-400" style="animation-delay:-6s"></span>

            <div class="relative mx-auto max-w-3xl px-4 py-14 text-center sm:py-20">
                <p class="inline-block rounded-full border border-white/25 bg-white/10 px-4 py-1.5 text-xs font-semibold backdrop-blur">
                    👋 <span data-sapaan>Halo</span>, Arek Suroboyo! &middot; <span data-jam></span></p>
                <h1 class="mt-5 text-3xl font-extrabold leading-tight sm:text-5xl">Urus
                    <span class="text-emas" data-ganti="<?= e(json_encode(array_column($layanan, 'nama_layanan') ?: ['Dokumen'])) ?>"><?= e($layanan[0]['nama_layanan'] ?? 'Dokumen') ?></span><br>tanpa ribet dari rumah</h1>
                <p class="mt-3 text-slate-200">Ajukan layanan secara mandiri dan pantau prosesnya secara langsung.</p>
                <form id="form-lacak" method="post" action="index.php?page=beranda#hasil" class="mt-8 flex flex-col gap-2 rounded-3xl bg-white p-2 shadow-2xl sm:flex-row dark:bg-slate-900">
                    <?= csrf_field() ?>
                    <input name="kata" value="<?= e($kata) ?>" required inputmode="numeric" aria-label="NIK atau ID Permohonan"
                           placeholder="🔎  Masukkan NIK (16 digit) atau ID Tiket (contoh: 47)" class="min-w-0 flex-1 rounded-2xl bg-transparent px-4 py-3 text-slate-900 focus:outline-none focus:ring-2 focus:ring-emas dark:text-white">
                    <button name="aksi" value="lacak" class="rounded-2xl bg-gradient-to-r from-emas to-amber-400 px-5 py-3 font-bold text-navy transition hover:scale-105 disabled:opacity-60">Lacak Status Permohonan</button>
                </form>
            </div>
        </section>

        <!-- Hasil Pelacakan Interaktif + Upload Ulang Berkas Tidak Valid + Output Cetak Dokumen -->
        <div id="hasil" class="mx-auto max-w-3xl scroll-mt-24 space-y-4 px-4" aria-live="polite">
        <?php if ($galat || $lacak !== null): ?><div class="h-3"></div>
            <?php if ($galat): ?>
                <p class="masuk rounded-2xl bg-red-50 p-4 text-red-800 dark:bg-red-950 dark:text-red-200">⚠️ <?= e($galat) ?></p>
            <?php elseif (!$lacak): ?>
                <div class="masuk rounded-3xl border border-slate-200 bg-white p-8 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div class="melayang text-5xl">🕵️</div>
                    <h2 class="mt-3 text-base font-extrabold">Permohonan Tidak Ditemukan</h2>
                    <p class="mt-1 text-xs text-slate-500">Pastikan NIK 16 digit atau ID Tiket yang Anda masukkan sudah benar.</p>
                </div>
            <?php else: foreach ($lacak as $i => $r):
                $idP        = (int) $r['id_permohonan'];
                $tolak      = $r['status'] === 'Ditolak';
                $selesai    = $r['status'] === 'Dicetak';
                $tahap      = ['Diajukan' => 1, 'Diverifikasi' => 2, 'Ditolak' => 2, 'Dicetak' => 3][$r['status']];
                $persen     = $tolak ? 50 : ($tahap === 1 ? 20 : ($tahap === 2 ? 62 : 100));
                $daftarDok  = $berkasLacak[$idP] ?? [];
                $adaRevisi  = !$tolak && !$selesai && count(array_filter($daftarDok, fn($d) => $d['status_verifikasi'] === 'Tidak Valid')) > 0;
                $langkah    = [
                    ['📨', 'Diajukan', 'Berkas diterima sistem'],
                    $tolak ? ['✖️', 'Ditolak', 'Permohonan tidak disetujui'] : ['🔍', 'Diverifikasi', 'Pemeriksaan oleh petugas'],
                    ['🎉', 'Dicetak', 'Dokumen siap dicetak']
                ];
                $borderKartu = $tolak ? 'border-rose-300/80 dark:border-rose-800/70' : ($adaRevisi ? 'border-amber-400 dark:border-amber-500/60' : ($selesai ? 'border-emerald-300 dark:border-emerald-700/70' : 'border-slate-200/90 dark:border-slate-800'));
            ?>
                <article class="masuk overflow-hidden rounded-3xl border-2 <?= $borderKartu ?> bg-white shadow-xl transition-all duration-300 hover:-translate-y-0.5 dark:bg-slate-900" style="animation-delay:<?= $i * 110 ?>ms">
                    <!-- Header Kartu Pelacakan -->
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/80 px-6 py-4 dark:border-slate-800 dark:bg-slate-800/40">
                        <div class="flex items-center gap-3">
                            <span class="grid h-11 w-11 place-items-center rounded-2xl bg-navy text-sm font-extrabold text-emas shadow-sm">
                                #<?= $idP ?>
                            </span>
                            <div>
                                <h2 class="text-base font-extrabold text-slate-900 dark:text-white"><?= e($r['nama_layanan']) ?></h2>
                                <p class="text-xs text-slate-500">Pemohon: <b><?= e(samarkan($r['nama_lengkap'])) ?></b> &middot; Verifikator: <b><?= e($r['nama_petugas']) ?></b></p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <?= badge($r['status']) ?>
                            <button type="button" data-salin="<?= $idP ?>" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300" title="Salin Nomor Tiket">📋</button>
                        </div>
                    </div>

                    <div class="space-y-5 p-6">
                        <!-- Stepper & Bilah Progres Animasi -->
                        <div>
                            <div class="mb-3 flex items-center justify-between text-xs font-bold">
                                <span class="text-slate-500 dark:text-slate-400">Progres Pemrosesan</span>
                                <span class="<?= $tolak ? 'text-rose-600' : 'text-emerald-600 dark:text-emerald-400' ?>"><?= $persen ?>%</span>
                            </div>
                            <div class="mb-5 h-2.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div class="batang h-full rounded-full transition-all duration-700 <?= $tolak ? 'bg-gradient-to-r from-amber-500 to-rose-600' : ($selesai ? 'bg-gradient-to-r from-emerald-500 to-teal-500' : 'kilau-progres bg-gradient-to-r from-navy via-blue-600 to-emerald-500') ?>" style="width:<?= $persen ?>%"></div>
                            </div>

                            <ol class="grid grid-cols-3 gap-2 text-center text-xs">
                                <?php foreach ($langkah as $n => [$ikon, $nama, $ket]):
                                    $aktif  = $n < $tahap;
                                    $sedang = !$tolak && !$selesai && ($n === $tahap - 1);
                                    $merah  = $tolak && $n === 1;
                                ?>
                                <li class="relative rounded-2xl p-2 transition-all <?= $sedang ? 'bg-emerald-50/80 ring-1 ring-emerald-500/30 dark:bg-emerald-950/30' : ($aktif ? '' : 'opacity-45') ?>">
                                    <span class="relative mx-auto grid h-11 w-11 place-items-center rounded-full text-lg text-white shadow-md transition-transform duration-300 hover:scale-110 <?= $merah ? 'bg-rose-500' : ($aktif ? 'bg-emerald-500 ' . ($sedang ? 'tahap-aktif' : '') : 'bg-slate-300 text-slate-600 dark:bg-slate-700 dark:text-slate-300') ?>">
                                        <?= $ikon ?>
                                    </span>
                                    <span class="mt-2 block font-extrabold text-slate-800 dark:text-slate-100"><?= e($nama) ?></span>
                                    <span class="mt-0.5 hidden text-[11px] text-slate-500 sm:block"><?= e($ket) ?></span>
                                </li>
                                <?php endforeach ?>
                            </ol>
                        </div>

                        <!-- Metadata Waktu -->
                        <dl class="grid grid-cols-3 gap-2 rounded-2xl bg-slate-50 p-3.5 text-xs dark:bg-slate-800/70">
                            <div><dt class="text-slate-400">Tanggal Ajuan</dt><dd class="mt-0.5 font-bold text-slate-800 dark:text-slate-100"><?= e($r['tgl_ajuan']) ?></dd></div>
                            <div><dt class="text-slate-400">Estimasi Waktu</dt><dd class="mt-0.5 font-bold text-slate-800 dark:text-slate-100"><?= e($r['estimasi_hari']) ?> hari kerja</dd></div>
                            <div><dt class="text-slate-400">Tanggal Selesai</dt><dd class="mt-0.5 font-bold text-slate-800 dark:text-slate-100"><?= e($r['tgl_selesai'] ?? 'Dalam proses') ?></dd></div>
                        </dl>

                        <!-- Output Cetak Dokumen Jika Status Sudah Dicetak -->
                        <?php if ($selesai): ?>
                        <div class="rounded-2xl border-2 border-emerald-400/70 bg-emerald-50/80 p-4 dark:border-emerald-700 dark:bg-emerald-950/30">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">🎉 Dokumen Layanan Telah Terbit</p>
                                    <p class="mt-0.5 text-xs text-slate-700 dark:text-slate-300">Output <b><?= e($r['nama_layanan']) ?></b> siap dicetak mandiri atau disimpan sebagai PDF.</p>
                                </div>
                                <?php if ($admin || !empty($_SESSION['izin_cetak'][$idP])): ?>
                                    <a href="index.php?cetak_dokumen=<?= $idP ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-extrabold text-white shadow-md transition hover:bg-emerald-700">
                                        🖨️ Cetak <?= e($r['nama_layanan']) ?>
                                    </a>
                                <?php endif ?>
                            </div>

                            <?php if (!$admin && empty($_SESSION['izin_cetak'][$idP])): ?>
                            <form method="post" action="index.php?page=beranda#hasil" target="_blank" class="mt-3 grid gap-2 sm:grid-cols-3">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="otorisasi_cetak">
                                <input type="hidden" name="id_permohonan" value="<?= $idP ?>">
                                <input type="hidden" name="kata_lacak" value="<?= e($kata) ?>">
                                <input type="text" name="nik" required inputmode="numeric" pattern="\d{16}" maxlength="16" placeholder="Konfirmasi NIK (16 digit)"
                                       class="rounded-xl border border-emerald-300 bg-white px-3 py-2 text-xs dark:border-emerald-700 dark:bg-slate-900">
                                <input type="date" name="tgl_lahir" required title="Konfirmasi Tanggal Lahir"
                                       class="rounded-xl border border-emerald-300 bg-white px-3 py-2 text-xs dark:border-emerald-700 dark:bg-slate-900">
                                <button class="rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2 text-xs font-extrabold text-white shadow-sm transition hover:brightness-105">
                                    🖨️ Buka &amp; Cetak Dokumen
                                </button>
                            </form>
                            <?php endif ?>
                        </div>
                        <?php endif ?>

                        <!-- Status Kelengkapan Dokumen + Upload Ulang Berkas Tidak Valid Tanpa Ajukan Ulang -->
                        <?php if ($daftarDok): ?>
                        <div class="rounded-2xl border border-slate-200/80 p-4 dark:border-slate-800">
                            <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">📂 Status Pemeriksaan Berkas</h3>
                                <?php if ($adaRevisi): ?>
                                    <span class="animate-pulse rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-bold text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">
                                        ⚠️ Perlu Upload Ulang Dokumen
                                    </span>
                                <?php endif ?>
                            </div>

                            <div class="space-y-2.5">
                                <?php foreach ($daftarDok as $dok):
                                    $perluRevisi = !$tolak && !$selesai && $dok['status_verifikasi'] === 'Tidak Valid';
                                ?>
                                <div class="rounded-xl <?= $perluRevisi ? 'border border-rose-300 bg-rose-50/60 p-3.5 dark:border-rose-800 dark:bg-rose-950/30' : 'bg-slate-50/80 px-3.5 py-2.5 dark:bg-slate-800/50' ?>">
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <span class="font-semibold text-slate-800 dark:text-slate-100">📄 <?= e($dok['nama_berkas']) ?></span>
                                        <?= badge($dok['status_verifikasi']) ?>
                                    </div>

                                    <?php if ($perluRevisi): ?>
                                        <p class="mt-1.5 text-[11px] leading-relaxed text-rose-800 dark:text-rose-200">
                                            Berkas ini dinyatakan <b>Tidak Valid</b> oleh petugas. Silakan unggah ulang dokumen pengganti di bawah ini <b>tanpa perlu mengajukan permohonan ulang dari awal</b>:
                                        </p>
                                        <form method="post" action="index.php?page=beranda#hasil" enctype="multipart/form-data" class="mt-2.5 grid gap-2 sm:grid-cols-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="aksi" value="revisi_berkas">
                                            <input type="hidden" name="id_permohonan" value="<?= $idP ?>">
                                            <input type="hidden" name="id_berkas" value="<?= (int)$dok['id_berkas'] ?>">
                                            <input type="hidden" name="kata_lacak" value="<?= e($kata) ?>">

                                            <div class="sm:col-span-2">
                                                <input type="file" name="berkas_revisi" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required
                                                       class="block w-full rounded-xl border border-rose-300 bg-white p-1.5 text-xs file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-navy file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white dark:border-rose-700 dark:bg-slate-900 dark:file:bg-emas dark:file:text-navy">
                                            </div>
                                            <input type="text" name="nik" required inputmode="numeric" pattern="\d{16}" maxlength="16" placeholder="Konfirmasi NIK (16 digit)"
                                                   class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                            <input type="date" name="tgl_lahir" required title="Konfirmasi Tanggal Lahir"
                                                   class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                            <button class="sm:col-span-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 py-2 text-xs font-bold text-white shadow-sm transition hover:brightness-105">
                                                📤 Upload Ulang Dokumen Revisi
                                            </button>
                                        </form>
                                    <?php endif ?>
                                </div>
                                <?php endforeach ?>
                            </div>
                        </div>
                        <?php endif ?>
                    </div>
                </article>
            <?php endforeach; endif ?>
        <?php endif ?>
        </div>

        <!-- Tiket Bukti Pengajuan (Desain Boarding-Pass & Print-Ready 1 Halaman) -->
        <?php if ($tiketDetail):
            $estimasiTgl = date('d M Y', strtotime($tiketDetail['tgl_ajuan'] . ' + ' . (int)$tiketDetail['estimasi_hari'] . ' days'));
        ?>
        <section id="tiket" class="mx-auto max-w-2xl scroll-mt-24 px-4 pt-8">
            <div id="tiket-cetak" class="masuk overflow-hidden rounded-3xl border-2 border-navy/15 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                <div class="latar-gerak flex flex-wrap items-center justify-between gap-3 border-b-4 border-emas px-6 py-5 text-white">
                    <div class="flex items-center gap-3">
                        <div class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/15 p-1.5 ring-1 ring-white/25">
                            <?php if ($srcLogo): ?>
                                <img src="<?= e($srcLogo) ?>" alt="Logo Pemkot Surabaya" class="h-full w-full object-contain">
                            <?php else: ?>
                                <span class="text-xs font-extrabold text-emas">SBY</span>
                            <?php endif ?>
                        </div>
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wider text-emas-light">Bukti Registrasi Layanan Daring</p>
                            <h2 class="text-base font-extrabold sm:text-lg">Dispendukcapil Kota Surabaya</h2>
                        </div>
                    </div>
                    <div class="rounded-2xl bg-white/15 px-4 py-2 text-right ring-1 ring-white/25">
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-emas-light">Nomor Tiket</span>
                        <span class="font-mono text-2xl font-extrabold tracking-tight text-white">#<?= (int)$tiketDetail['id_permohonan'] ?></span>
                    </div>
                </div>

                <div class="space-y-5 p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Jenis Layanan Diajukan</p>
                            <p class="mt-0.5 text-lg font-extrabold text-slate-900 dark:text-white"><?= e($tiketDetail['nama_layanan']) ?></p>
                        </div>
                        <div class="text-right">
                            <?= badge($tiketDetail['status']) ?>
                            <p class="mt-1 text-[11px] font-medium text-slate-500 dark:text-slate-400">Estimasi Selesai: <b><?= e($estimasiTgl) ?></b> (<?= (int)$tiketDetail['estimasi_hari'] ?> hari)</p>
                        </div>
                    </div>

                    <dl class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
                        <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                            <dt class="text-slate-400">Nama Lengkap Pemohon</dt>
                            <dd class="mt-0.5 text-sm font-bold text-slate-900 dark:text-white"><?= e($tiketDetail['nama_lengkap']) ?></dd>
                        </div>
                        <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                            <dt class="text-slate-400">Nomor Induk Kependudukan (NIK)</dt>
                            <dd class="mt-0.5 font-mono text-sm font-bold text-slate-900 dark:text-white"><?= e(samarkan_nik($tiketDetail['nik'])) ?></dd>
                        </div>
                        <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                            <dt class="text-slate-400">Tanggal Pengajuan</dt>
                            <dd class="mt-0.5 text-sm font-bold text-slate-900 dark:text-white"><?= e(date('d F Y', strtotime($tiketDetail['tgl_ajuan']))) ?></dd>
                        </div>
                        <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                            <dt class="text-slate-400">Petugas Verifikator Ditugaskan</dt>
                            <dd class="mt-0.5 text-sm font-bold text-slate-900 dark:text-white"><?= e($tiketDetail['nama_petugas']) ?></dd>
                        </div>
                    </dl>

                    <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-800/60">
                        <p class="mb-2 text-xs font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">📎 Berkas Persyaratan Terunggah (<?= count($tiketBerkas) ?> Dokumen)</p>
                        <?php if ($tiketBerkas): ?>
                            <ul class="grid gap-1.5 text-xs sm:grid-cols-2">
                                <?php foreach ($tiketBerkas as $tb): ?>
                                    <li class="flex items-center gap-2 rounded-lg bg-white px-3 py-2 font-medium text-slate-700 shadow-2xs dark:bg-slate-900 dark:text-slate-200">
                                        <span class="text-emerald-500">✔</span>
                                        <span class="truncate"><?= e($tb['nama_berkas']) ?></span>
                                    </li>
                                <?php endforeach ?>
                            </ul>
                        <?php else: ?>
                            <p class="text-xs text-slate-500">Tidak ada berkas lampiran khusus untuk layanan ini.</p>
                        <?php endif ?>
                    </div>

                    <div class="border-t-2 border-dashed border-slate-300 pt-4 dark:border-slate-700">
                        <div class="rounded-2xl bg-amber-50/90 p-3.5 text-xs leading-relaxed text-amber-950 ring-1 ring-inset ring-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
                            <p class="font-bold">📌 Informasi Penting Layanan:</p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-4">
                                <li>Simpan <b>Nomor Tiket #<?= (int)$tiketDetail['id_permohonan'] ?></b> atau gunakan <b>NIK</b> untuk memantau progres verifikasi maupun mengunggah ulang dokumen jika diminta revisi.</li>
                                <li>Setelah status berubah menjadi <b>Dicetak</b>, Anda dapat langsung mencetak output dokumen layanan atau mengambil fisiknya di loket <b>Kelurahan / MPP Siola</b>.</li>
                            </ul>
                        </div>
                    </div>

                    <div class="no-print flex flex-wrap items-center justify-between gap-2 pt-1">
                        <span class="text-[11px] text-slate-400">Dicetak pada <?= date('d/m/Y H:i') ?> WIB</span>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" data-salin="<?= (int)$tiketDetail['id_permohonan'] ?>" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                📋 Salin Nomor Tiket
                            </button>
                            <button type="button" onclick="window.print()" class="rounded-xl bg-gradient-to-r from-navy to-blue-700 px-5 py-2 text-xs font-bold text-white shadow-md transition hover:scale-105">
                                🖨️ Cetak / Simpan PDF
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <?php endif ?>

        <!-- Statistik Publik -->
        <section class="mx-auto grid max-w-5xl grid-cols-2 gap-3 px-4 pt-10 md:grid-cols-4">
            <?php foreach ([['📨', 'Permohonan masuk', $angka['total']], ['🎉', 'Dokumen dicetak', $angka['selesai']], ['🧩', 'Jenis layanan', $angka['layanan']], ['🗺️', 'Wilayah terdata', $angka['wilayah']]] as [$ikon, $label, $n]): ?>
                <div class="muncul rounded-2xl bg-white p-4 text-center shadow-sm dark:bg-slate-900">
                    <div class="text-3xl" aria-hidden="true"><?= $ikon ?></div>
                    <p class="text-3xl font-extrabold text-navy dark:text-emas" data-hitung="<?= (int) $n ?>"><?= (int) $n ?></p>
                    <p class="text-xs text-slate-500"><?= e($label) ?></p>
                </div>
            <?php endforeach ?>
        </section>

        <!-- Katalog Layanan -->
        <section class="mx-auto max-w-7xl px-4 py-12">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
                <div><h2 class="text-2xl font-extrabold">✨ Katalog Layanan</h2><p class="text-sm text-slate-500">Pilih layanan, siapkan berkas, lalu ajukan.</p></div>
                <div class="flex w-full gap-2 sm:w-auto">
                    <input id="cari-layanan" type="search" placeholder="Cari layanan atau berkas..." aria-label="Cari layanan" class="<?= $input ?>">
                    <select id="urut-layanan" aria-label="Urutkan" class="<?= $input ?> !w-auto"><option value="id">Standar</option><option value="cepat">Tercepat</option><option value="nama">A-Z</option></select>
                </div>
            </div>
            <div id="katalog" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($layanan as $i => $l): [$ikon, $warna] = $gaya[$i % count($gaya)]; ?>
                <article data-layanan="<?= (int) $l['id_layanan'] ?>" data-nama="<?= e($l['nama_layanan']) ?>" data-hari="<?= (int) $l['estimasi_hari'] ?>"
                         class="kartu flex flex-col overflow-hidden rounded-3xl bg-white shadow-sm dark:bg-slate-900">
                    <div class="bg-gradient-to-br <?= $warna ?> p-5 text-white">
                        <div class="text-5xl" aria-hidden="true"><?= $ikon ?></div>
                        <h3 class="mt-2 text-xl font-extrabold"><?= e($l['nama_layanan']) ?></h3>
                        <p class="mt-1 inline-block rounded-full bg-white/20 px-3 py-0.5 text-xs font-bold">⚡ Estimasi <?= e($l['estimasi_hari']) ?> hari</p>
                    </div>
                    <ul class="flex-1 space-y-1.5 p-5 text-sm text-slate-600 dark:text-slate-300">
                        <?php foreach ($syarat[$l['id_layanan']] ?? [] as $b): ?><li class="flex gap-2"><span class="text-emerald-500">✔</span><?= e($b['nama_berkas']) ?></li><?php endforeach ?>
                    </ul>
                    <button type="button" data-ajukan="<?= (int) $l['id_layanan'] ?>" class="mx-5 mb-5 rounded-xl bg-navy py-2.5 text-sm font-bold text-white transition hover:scale-[1.03] dark:bg-emas dark:text-navy">Ajukan Layanan →</button>
                </article>
                <?php endforeach ?>
            </div>
            <p id="kosong" class="<?= $layanan ? 'sembunyi' : '' ?> py-10 text-center text-slate-500">🙈 Layanan tidak ditemukan.</p>
        </section>

        <!-- Cara Mengajukan -->
        <section class="mx-auto max-w-5xl px-4 pb-12">
            <h2 class="mb-5 text-center text-2xl font-extrabold">🚀 Cara Mengajukan</h2>
            <div class="grid gap-4 md:grid-cols-4">
                <?php foreach ([['🖱️', 'Pilih layanan', 'Klik Ajukan pada katalog.'], ['📂', 'Unggah berkas', 'Foto atau PDF persyaratan.'], ['✍️', 'Isi identitas', 'NIK dan tanggal lahir.'], ['🔎', 'Pantau & Cetak', 'Lacak progres & cetak hasil.']] as $n => [$ikon, $judul, $isi]): ?>
                <div class="muncul kartu rounded-2xl bg-white p-5 text-center shadow-sm dark:bg-slate-900" style="transition-delay:<?= $n * 80 ?>ms">
                    <span class="inline-block rounded-full bg-emas px-3 text-xs font-bold text-navy">Langkah <?= $n + 1 ?></span>
                    <div class="my-2 text-4xl" aria-hidden="true"><?= $ikon ?></div>
                    <h3 class="font-bold"><?= $judul ?></h3><p class="text-sm text-slate-500"><?= $isi ?></p>
                </div>
                <?php endforeach ?>
            </div>
        </section>

        <!-- FAQ -->
        <section class="mx-auto max-w-3xl px-4 pb-8">
            <h2 class="mb-4 text-center text-2xl font-extrabold">💬 Sering Ditanyakan</h2>
            <?php foreach ([
                'NIK saya ditolak saat mengajukan, kenapa?' => 'NIK dan tanggal lahir harus sama dengan data kependudukan yang tercatat. Jika sudah benar tetapi tetap ditolak, hubungi petugas.',
                'Bagaimana jika salah satu berkas saya ditolak verifikator?' => 'Anda tidak perlu mengajukan permohonan baru dari awal. Cukup masukkan NIK atau ID Tiket pada kolom Lacak Status Permohonan, lalu unggah ulang dokumen yang ditandai Tidak Valid.',
                'Bagaimana cara mencetak dokumen layanan yang sudah selesai?' => 'Lacak permohonan Anda menggunakan NIK atau ID Tiket. Jika status sudah Dicetak, masukkan konfirmasi NIK dan tanggal lahir untuk membuka halaman cetak resmi sesuai layanan.',
            ] as $tanya => $jawab): ?>
            <details class="muncul group mb-2 rounded-2xl bg-white p-4 shadow-sm dark:bg-slate-900">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-semibold"><?= e($tanya) ?><span class="text-xl text-emas transition group-open:rotate-45">＋</span></summary>
                <p class="masuk mt-2 text-sm text-slate-500 dark:text-slate-400"><?= e($jawab) ?></p>
            </details>
            <?php endforeach ?>
        </section>

        <!-- Peta Wilayah Kota Surabaya -->
        <section id="peta-surabaya" class="mx-auto mt-10 max-w-7xl px-4 pb-6">
            <div class="overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-col justify-between gap-4 border-b border-slate-100 bg-slate-50/80 px-6 py-5 sm:flex-row sm:items-center dark:border-slate-800 dark:bg-slate-800/40">
                    <div class="flex items-start gap-3.5">
                        <div class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-navy text-xl text-emas shadow-sm">🗺️</div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Peta Wilayah &amp; Pusat Layanan Kota Surabaya</h2>
                                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300">31 Kecamatan • 154 Kelurahan</span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-500 sm:text-sm dark:text-slate-400">Cakupan wilayah administrasi kependudukan Kota Surabaya dan lokasi Mal Pelayanan Publik (Gedung Siola).</p>
                        </div>
                    </div>
                    <a href="https://maps.google.com/?q=Dispendukcapil+Kota+Surabaya+Gedung+Siola" target="_blank" rel="noopener noreferrer" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-navy shadow-xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-emas-light dark:hover:bg-slate-700">
                        <span>Buka di Google Maps</span><span aria-hidden="true">↗</span>
                    </a>
                </div>
                <div class="grid lg:grid-cols-3">
                    <div class="flex flex-col justify-between gap-5 border-b border-slate-100 p-6 lg:border-b-0 lg:border-r dark:border-slate-800">
                        <div class="space-y-4">
                            <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-800/60">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-navy dark:text-emas-light">Kantor Pusat &amp; MPP</p>
                                <p class="mt-1 text-sm font-bold text-slate-900 dark:text-white">Mal Pelayanan Publik Siola</p>
                                <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">Jl. Tunjungan No. 1-3, Genteng, Kec. Genteng, Kota Surabaya, Jawa Timur 60275</p>
                            </div>
                            <div class="space-y-2 text-xs">
                                <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 px-3.5 py-2.5 dark:border-slate-800"><span class="text-slate-500 dark:text-slate-400">Pembagian Wilayah</span><span class="text-right font-bold text-slate-800 dark:text-slate-200">Pusat, Timur, Barat, Utara, Selatan</span></div>
                                <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 px-3.5 py-2.5 dark:border-slate-800"><span class="text-slate-500 dark:text-slate-400">Luas Daratan</span><span class="font-bold text-slate-800 dark:text-slate-200">± 335,28 km²</span></div>
                                <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 px-3.5 py-2.5 dark:border-slate-800"><span class="text-slate-500 dark:text-slate-400">Kanal Layanan</span><span class="font-bold text-emerald-600 dark:text-emerald-400">Terintegrasi Kalimasada</span></div>
                            </div>
                        </div>
                        <div class="rounded-xl bg-amber-50/90 p-3.5 text-xs leading-relaxed text-amber-900 ring-1 ring-inset ring-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
                            <strong>Info Warga:</strong> Dokumen yang berstatus <em>Dicetak</em> dapat dicetak mandiri melalui portal ini atau diambil fisiknya di loket Kelurahan / MPP Siola.
                        </div>
                    </div>
                    <div class="relative min-h-[340px] bg-slate-100 lg:col-span-2 dark:bg-slate-800">
                        <iframe title="Peta Wilayah Kota Surabaya" src="https://maps.google.com/maps?q=Kota%20Surabaya%2C%20Jawa%20Timur&t=&z=12&ie=UTF8&iwloc=&output=embed" class="h-full min-h-[340px] w-full border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                </div>
            </div>
        </section>

        <!-- Tombol Mengambang & Dialog Wizard Pengajuan -->
        <button type="button" data-ajukan="" class="fixed bottom-4 left-4 z-20 rounded-full bg-gradient-to-r from-emerald-500 to-teal-600 px-5 py-3 text-sm font-bold text-white shadow-2xl transition hover:scale-110">✍️ Ajukan</button>

        <dialog id="wizard" class="w-[min(32rem,calc(100%-2rem))] rounded-3xl bg-white p-0 shadow-2xl backdrop:bg-navy/70 backdrop:backdrop-blur-sm dark:bg-slate-900 dark:text-slate-100">
            <form method="post" action="index.php?page=beranda" enctype="multipart/form-data">
                <div class="latar-gerak p-5 text-white">
                    <div class="flex items-center justify-between"><h2 class="text-lg font-extrabold">Pengajuan Layanan Mandiri</h2>
                        <button type="button" onclick="this.closest('dialog').close()" aria-label="Tutup" class="text-xl">✕</button></div>
                    <div class="mt-3 flex gap-2"><?php for ($i = 1; $i <= 3; $i++): ?><span data-titik="<?= $i ?>" class="h-1.5 flex-1 rounded-full bg-white/30 transition-colors"></span><?php endfor ?></div>
                </div>
                <?= csrf_field() ?>
                <div class="p-5">
                    <fieldset data-langkah="1" class="space-y-2">
                        <legend class="mb-2 font-bold">1. Pilih layanan</legend>
                        <?php foreach ($layanan as $i => $l): ?>
                        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-slate-200 p-3 transition hover:border-emas has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50 dark:border-slate-700 dark:has-[:checked]:bg-emerald-950">
                            <input type="radio" name="id_layanan" value="<?= (int) $l['id_layanan'] ?>" data-nama="<?= e($l['nama_layanan']) ?>" data-hari="<?= (int) $l['estimasi_hari'] ?>" required class="accent-emerald-600">
                            <span class="text-2xl"><?= $gaya[$i % count($gaya)][0] ?></span>
                            <span class="font-semibold"><?= e($l['nama_layanan']) ?></span>
                            <span class="ml-auto text-xs text-slate-500"><?= e($l['estimasi_hari']) ?> hari</span>
                        </label>
                        <?php endforeach ?>
                    </fieldset>
                    <div data-langkah="2" class="sembunyi">
                        <p class="mb-2 font-bold">2. Unggah berkas</p>
                        <div class="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"><div id="progres" class="h-full w-0 bg-gradient-to-r from-emas to-emerald-500 transition-all duration-500"></div></div>
                        <p id="siap" class="my-2 text-xs text-slate-500"></p>
                        <?php foreach ($layanan as $l): ?>
                        <div data-syarat="<?= (int) $l['id_layanan'] ?>" class="sembunyi space-y-2">
                            <?php foreach ($syarat[$l['id_layanan']] ?? [] as $b): ?>
                            <label class="block rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-3 text-sm transition hover:border-emas has-[:valid]:border-emerald-500 has-[:valid]:bg-emerald-50 dark:border-slate-600 dark:bg-slate-800 dark:has-[:valid]:bg-emerald-950">
                                <span class="mb-1 block font-semibold"><?= e($b['nama_berkas']) ?></span>
                                <input type="file" name="berkas[<?= (int) $b['id_berkas'] ?>]" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required
                                       class="block w-full text-xs file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-navy file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white dark:file:bg-emas dark:file:text-navy">
                            </label>
                            <?php endforeach ?>
                            <?php if (empty($syarat[$l['id_layanan']])): ?><p class="text-sm">Tidak ada berkas khusus. Lanjutkan saja. 👍</p><?php endif ?>
                        </div>
                        <?php endforeach ?>
                        <p class="mt-3 text-xs text-slate-500">Format PDF, JPG, atau PNG. Maksimal 2 MB per berkas.</p>
                    </div>
                    <div data-langkah="3" class="sembunyi space-y-3">
                        <p class="font-bold">3. Isi identitas</p>
                        <p id="ringkas" class="rounded-xl bg-amber-50 p-3 text-sm font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200"></p>
                        <label class="block text-sm font-medium">NIK<input name="nik" required inputmode="numeric" pattern="\d{16}" maxlength="16" placeholder="16 digit" class="mt-1 <?= $input ?>"></label>
                        <label class="block text-sm font-medium">Tanggal Lahir<input type="date" name="tgl_lahir" required class="mt-1 <?= $input ?>"></label>
                        <p class="text-xs text-slate-500">Tanggal lahir dipakai untuk mencocokkan identitas Anda.</p>
                    </div>
                    <div class="mt-5 flex justify-between gap-2">
                        <button type="button" id="mundur" class="rounded-xl border px-4 py-2 text-sm dark:border-slate-600">← Kembali</button>
                        <button type="button" id="maju" class="ml-auto rounded-xl bg-navy px-5 py-2 text-sm font-bold text-white dark:bg-emas dark:text-navy">Lanjut →</button>
                        <button id="kirim" name="aksi" value="ajukan" class="sembunyi ml-auto rounded-xl bg-emerald-600 px-5 py-2 text-sm font-bold text-white">🚀 Kirim Permohonan</button>
                    </div>
                </div>
            </form>
        </dialog>
    </main>
<?php endif ?>
</div>

<!-- Dialog Konfirmasi Global -->
<dialog id="konfirmasi" class="w-[min(24rem,calc(100%-2rem))] rounded-2xl bg-white p-6 text-center shadow-2xl backdrop:bg-navy/70 dark:bg-slate-900 dark:text-slate-100">
    <form method="dialog">
        <div class="text-4xl" aria-hidden="true">🤔</div>
        <h2 class="mt-2 text-lg font-bold">Anda yakin?</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400"></p>
        <div class="mt-5 flex justify-center gap-2">
            <button value="batal" class="rounded-xl border px-5 py-2 text-sm dark:border-slate-600">Batal</button>
            <button value="ya" class="rounded-xl bg-navy px-5 py-2 text-sm font-semibold text-white dark:bg-emas dark:text-navy">Ya, lanjutkan</button>
