<?php
            $def = $TABEL[$page];
            $cari = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
            $hal = max(1, (int) ($_GET['hal'] ?? 1));

            $perRaw = $_GET['per'] ?? '15';
            $perOpsi = ['15' => '15 baris', '50' => '50 baris', '100' => '100 baris', 'all' => 'Semua Data'];
            if (!isset($perOpsi[$perRaw])) $perRaw = '15';
            $tampilSemua = ($perRaw === 'all');
            $per = $tampilSemua ? 999999 : (int) $perRaw;

            $filter = $page === 'permohonan_layanan' && in_array($_GET['status'] ?? '', $def['kolom']['status']['enum'], true) ? $_GET['status'] : '';
            $filterPetugas = ($page === 'permohonan_layanan' && ($_GET['saya'] ?? '') === '1' && !empty($_SESSION['id_petugas'])) ? (int) $_SESSION['id_petugas'] : 0;
            $sort = isset($def['daftar'][$_GET['sort'] ?? '']) ? $_GET['sort'] : '';
            $arah = ($_GET['arah'] ?? '') === 'desc' ? 'desc' : 'asc';
            $urut = $sort ? "`$sort` $arah" : $def['urut'];

            $url = fn(array $ubah = []) => 'index.php?' . http_build_query(array_filter(array_merge([
                'page' => $page,
                'q' => $cari,
                'per' => $perRaw !== '15' ? $perRaw : '',
                'status' => $filter,
                'saya' => $filterPetugas ? '1' : '',
                'sort' => $sort,
                'arah' => $sort ? $arah : '',
                'peta' => $_GET['peta'] ?? '',
            ], $ubah), fn($v) => $v !== '' && $v !== null));

            $dari = "FROM ({$def['sql']}) x"; $param = [];
            $where = [];
            if ($cari !== '') {
                $kolomCari = array_merge(array_keys($def['daftar']), $def['cari_ekstra'] ?? []);
                $where[] = '(' . implode(' OR ', array_map(fn($c) => "`$c` LIKE ?", $kolomCari)) . ')';
                $param = array_merge($param, array_fill(0, count($kolomCari), '%' . addcslashes($cari, '%_\\') . '%'));
            }
            if ($filter) {
                $where[] = 'status = ?';
                $param[] = $filter;
            }
            if ($filterPetugas) {
                $where[] = 'id_petugas = ?';
                $param[] = $filterPetugas;
            }
            if ($where) $dari .= ' WHERE ' . implode(' AND ', $where);

            $total = (int) satu("SELECT COUNT(*) n $dari", $param)['n'];
            $jumlahHal = $tampilSemua ? 1 : max(1, (int) ceil($total / $per));
            $hal = min($hal, $jumlahHal);
            $limitSql = $tampilSemua ? '' : "LIMIT $per OFFSET " . (($hal - 1) * $per);
            $baris = semua("SELECT * $dari ORDER BY $urut $limitSql", $param);

            $edit = null;
            if (is_array($_GET['ubah'] ?? null)) {
                $w = []; $p = [];
                foreach ($def['pk'] as $pk) { $w[] = "`$pk` = ?"; $p[] = is_string($_GET['ubah'][$pk] ?? null) ? $_GET['ubah'][$pk] : ''; }
                $edit = satu("SELECT * FROM `$page` WHERE " . implode(' AND ', $w), $p);
            }
            $buka = $edit || isset($_GET['tambah']);

            $permohonanDetail = null;
            $berkasPermohonan = [];
            if ($page === 'permohonan_layanan' && !empty($_GET['berkas'])) {
                $idReq = (int) $_GET['berkas'];
                $permohonanDetail = satu("SELECT p.*, d.nama_lengkap, j.nama_layanan, t.nama_petugas
                    FROM permohonan_layanan p JOIN penduduk d USING(nik)
                    JOIN jenis_layanan j USING(id_layanan) JOIN petugas_verifikator t USING(id_petugas)
                    WHERE p.id_permohonan = ?", [$idReq]);
                if ($permohonanDetail) {
                    $berkasPermohonan = semua("SELECT pb.*, b.nama_berkas
                        FROM permohonan_berkas pb JOIN berkas_syarat b USING(id_berkas)
                        WHERE pb.id_permohonan = ? ORDER BY pb.id_berkas ASC", [$idReq]);
                }
            }

            $kkDetail = null;
            $anggotaKK = [];
            if ($page === 'kartu_keluarga' && is_string($_GET['anggota'] ?? null) && $_GET['anggota'] !== '') {
                $noKkReq = trim($_GET['anggota']);
                $kkDetail = satu('SELECT k.*, w.kecamatan, w.desa FROM kartu_keluarga k JOIN wilayah w USING(id_wilayah) WHERE k.no_kk = ?', [$noKkReq]);
                if ($kkDetail) {
                    $anggotaKK = semua("SELECT * FROM penduduk WHERE no_kk = ?
                        ORDER BY FIELD(status_hubungan, 'Kepala Keluarga', 'Istri', 'Anak', 'Famili Lain'), tgl_lahir ASC", [$noKkReq]);
                }
            }

            $petaKecamatan = null;
            if ($page === 'wilayah') {
                if (!empty($_GET['peta'])) {
                    $petaKecamatan = satu('SELECT * FROM wilayah WHERE id_wilayah = ?', [(int) $_GET['peta']]);
                }
                if (!$petaKecamatan && !empty($baris)) {
                    $petaKecamatan = $baris[0];
                }
            }

            $cascade = [
                'permohonan_layanan' => ' Berkas permohonan terkait ikut terhapus.',
                'jenis_layanan'      => ' Daftar syarat layanan ini ikut terhapus.',
                'berkas_syarat'      => ' Berkas ini ikut hilang dari syarat layanan.',
            ][$page] ?? '';
        ?>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-2xl font-extrabold"><?= $ikonTabel[$page] ?> <?= e($def['label']) ?></h1>
                <div class="flex gap-2">
                    <a href="index.php?page=<?= e($page) ?>&amp;export=csv" class="rounded-xl border bg-white px-4 py-2 text-sm font-semibold dark:border-slate-700 dark:bg-slate-900">⬇️ CSV</a>
                    <a href="index.php?page=<?= e($page) ?>&amp;tambah=1" class="rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 px-4 py-2 text-sm font-bold text-white shadow transition hover:scale-105">+ Tambah Data</a>
                </div>
            </div>

            <?php if ($page === 'permohonan_layanan'): ?>
            <nav class="mb-3 flex flex-wrap items-center gap-2 text-sm font-semibold">
                <?php foreach (['' => 'Semua', 'Diajukan' => 'Diajukan', 'Diverifikasi' => 'Diverifikasi', 'Dicetak' => 'Dicetak', 'Ditolak' => 'Ditolak'] as $v => $t): ?>
                    <a href="<?= e($url(['status' => $v, 'hal' => 1])) ?>" class="rounded-full px-4 py-1.5 transition hover:scale-105 <?= $filter === $v ? 'bg-navy text-white dark:bg-emas dark:text-navy' : 'bg-white dark:bg-slate-900' ?>"><?= $t ?></a>
                <?php endforeach ?>
                <?php if (!empty($_SESSION['id_petugas'])): ?>
                    <a href="<?= e($url(['saya' => $filterPetugas ? '' : '1', 'hal' => 1])) ?>" class="ml-auto rounded-full border px-4 py-1.5 transition hover:scale-105 <?= $filterPetugas ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900' ?>">
                        🧑‍💼 Tugas Saya
                    </a>
                <?php endif ?>
            </nav>
            <?php endif ?>

            <!-- Form Pencarian + Filter Jumlah Baris -->
            <form id="form-cari" method="get" class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-1 flex-wrap items-center gap-2">
                    <input type="hidden" name="page" value="<?= e($page) ?>">
                    <?php foreach (['status' => $filter, 'saya' => $filterPetugas ? '1' : '', 'sort' => $sort, 'arah' => $sort ? $arah : '', 'peta' => $_GET['peta'] ?? ''] as $n => $v): if ($v !== ''): ?><input type="hidden" name="<?= $n ?>" value="<?= e($v) ?>"><?php endif; endforeach ?>
                    <input type="search" name="q" value="<?= e($cari) ?>"
                           placeholder="<?= $page === 'kartu_keluarga' ? 'Cari No. KK, Kepala KK, Istri, Anak, atau NIK... (/)' : 'Ketik untuk mencari... (tekan /)' ?>"
                           aria-label="Cari data" autocomplete="off" class="max-w-md <?= $input ?>">
                    <noscript><button class="rounded-xl bg-navy px-4 py-2.5 text-sm font-semibold text-white">Cari</button></noscript>
                </div>

                <div class="flex items-center gap-2 text-sm">
                    <label for="pilih-per" class="whitespace-nowrap font-medium text-slate-600 dark:text-slate-400">Tampilkan:</label>
                    <select id="pilih-per" name="per" onchange="this.form.submit()" class="rounded-xl border border-slate-300/90 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm focus:border-navy focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                        <?php foreach ($perOpsi as $valOpsi => $labelOpsi): ?>
                            <option value="<?= e($valOpsi) ?>" <?= $perRaw === $valOpsi ? 'selected' : '' ?>><?= e($labelOpsi) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
            </form>

            <!-- Khusus Halaman Wilayah: Grid Peta Kecamatan Surabaya -->
            <?php if ($page === 'wilayah'): ?>
            <div class="mb-5 grid gap-4 lg:grid-cols-5">
                <div class="lg:col-span-3">
            <?php endif ?>

            <div id="daftar">
                <div class="overflow-x-auto lg:overflow-visible rounded-2xl bg-white shadow-sm dark:bg-slate-900">
                    <table class="w-full table-auto text-left text-xs">
                        <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                            <tr><?php foreach ($def['daftar'] as $c => $judul): ?>
                                <th class="px-2.5 py-2.5"><a class="hover:text-blue-600" href="<?= e($url(['sort' => $c, 'arah' => $sort === $c && $arah === 'asc' ? 'desc' : 'asc'])) ?>"><?= e($judul) ?> <?= $sort === $c ? ($arah === 'asc' ? '▲' : '▼') : '↕' ?></a></th>
                            <?php endforeach ?><th class="px-2.5 py-2.5 text-right">Aksi</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($baris as $i => $r):
                            $kunci = []; foreach ($def['pk'] as $pk) $kunci[$pk] = $r[$pk];
                            $isAktifPeta = ($page === 'wilayah' && $petaKecamatan && (int)$petaKecamatan['id_wilayah'] === (int)$r['id_wilayah']);
                        ?>
                            <tr class="baris-mulus border-t transition-colors duration-150 <?= $isAktifPeta ? 'bg-amber-50/90 dark:bg-slate-800/90' : 'hover:bg-amber-50 dark:hover:bg-slate-800' ?> dark:border-slate-800" style="animation-delay:<?= min($i, 15) * 12 ?>ms">
                                <?php foreach (array_keys($def['daftar']) as $c): ?>
                                    <td class="px-2.5 py-2.5 align-middle break-words">
                                        <?php if (in_array($c, ['status', 'status_verifikasi', 'status_hubungan'], true)): ?>
                                            <?= badge((string)$r[$c]) ?>
                                            <?php if ($page === 'permohonan_layanan' && $c === 'status' && (int)($r['jml_tolak_berkas'] ?? 0) > 0 && in_array($r['status'], ['Diajukan', 'Diverifikasi'], true)): ?>
                                                <span class="mt-1 block text-[10px] font-bold text-rose-600 dark:text-rose-400">⚠️ <?= (int)$r['jml_tolak_berkas'] ?> berkas menunggu revisi</span>
                                            <?php endif ?>
                                        <?php elseif (in_array($c, ['nik', 'no_kk', 'nip'], true)): ?>
                                            <span class="font-mono text-[11px] tracking-tight"><?= e($r[$c]) ?></span>
                                        <?php elseif ($page === 'kartu_keluarga' && $c === 'jml_anggota'): ?>
                                            <span class="inline-flex items-center whitespace-nowrap rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-bold text-blue-700 dark:bg-blue-500/20 dark:text-blue-300"><?= (int)$r[$c] ?> org</span>
                                        <?php elseif ($page === 'kartu_keluarga' && $c === 'kepala_keluarga'): ?>
                                            <span class="font-bold text-slate-900 dark:text-white">👨 <?= e($r[$c] ?: '(Belum ada Kepala KK)') ?></span>
                                        <?php elseif ($page === 'kartu_keluarga' && $c === 'alamat'): ?>
                                            <span class="block leading-snug"><?= e($r['alamat']) ?></span>
                                            <span class="text-[11px] text-slate-400">RT <?= e($r['rt']) ?>/RW <?= e($r['rw']) ?></span>
                                        <?php elseif ($page === 'kartu_keluarga' && $c === 'kecamatan'): ?>
                                            <span class="block font-semibold"><?= e($r['kecamatan']) ?></span>
                                            <span class="text-[11px] text-slate-400">Kel. <?= e($r['desa']) ?></span>
                                        <?php else: ?>
                                            <?= e($r[$c] ?? '-') ?>
                                        <?php endif ?>
                                    </td>
                                <?php endforeach ?>
                                <td class="whitespace-nowrap px-2.5 py-2.5 text-right align-middle">
                                    <?php if ($page === 'permohonan_layanan'): ?>
                                        <a href="<?= e($url(['hal' => $hal, 'berkas' => $r['id_permohonan']])) ?>" class="mr-1 inline-flex items-center gap-1 rounded-lg bg-amber-50 px-2 py-1 text-[11px] font-bold text-amber-800 ring-1 ring-inset ring-amber-500/30 transition hover:bg-amber-100 dark:bg-amber-500/20 dark:text-amber-300" title="Lihat & Verifikasi Berkas">
                                            📎 Berkas (<?= (int)($r['jml_berkas'] ?? 0) ?>)
                                        </a>
                                        <?php aksi_cepat($r); ?>
                                    <?php endif ?>
                                    <?php if ($page === 'permohonan_berkas'): ?>
                                        <a href="index.php?unduh=<?= e($r['id_permohonan'] . '-' . $r['id_berkas']) ?>" target="_blank" rel="noopener" class="inline-block rounded-lg bg-slate-100 px-2 py-1 text-xs font-semibold hover:bg-slate-200 dark:bg-slate-800">👁️</a>
                                    <?php endif ?>
                                    <?php if ($page === 'kartu_keluarga'): ?>
                                        <a href="<?= e($url(['hal' => $hal, 'anggota' => $r['no_kk']])) ?>" class="inline-flex items-center gap-1 rounded-lg bg-indigo-50 px-2 py-1 text-[11px] font-bold text-indigo-700 transition hover:bg-indigo-100 dark:bg-indigo-500/20 dark:text-indigo-300" title="Lihat Struktur Keluarga">👨‍👩‍👧‍👦 Struktur</a>
                                    <?php endif ?>
                                    <?php if ($page === 'wilayah'): ?>
                                        <a href="<?= e($url(['peta' => $r['id_wilayah']])) ?>" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-bold transition <?= $isAktifPeta ? 'bg-navy text-emas' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-500/20 dark:text-emerald-300' ?>">🗺️ Peta</a>
                                    <?php endif ?>
                                    <a href="<?= e($url(['hal' => $hal, 'ubah' => $kunci])) ?>" class="inline-block rounded-lg px-1.5 py-1 hover:bg-blue-100 dark:hover:bg-blue-950" title="Ubah" aria-label="Ubah">✏️</a>
                                    <form method="post" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="tabel" value="<?= e($page) ?>">
                                        <?php foreach ($kunci as $k => $v): ?><input type="hidden" name="kunci[<?= e($k) ?>]" value="<?= e($v) ?>"><?php endforeach ?>
                                        <button name="aksi" value="delete" data-konfirmasi="<?= e('Hapus data ini? Tindakan tidak bisa dibatalkan.' . $cascade) ?>" class="rounded-lg px-1.5 py-1 hover:bg-red-100 dark:hover:bg-red-950" title="Hapus" aria-label="Hapus">🗑️</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach ?>
                        <?php if (!$baris): ?><tr><td colspan="<?= count($def['daftar']) + 1 ?>" class="px-3 py-10 text-center text-slate-500">🙈 Data tidak ditemukan.</td></tr><?php endif ?>
                        </tbody>
                    </table>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span>Menampilkan <b><?= count($baris) ?></b> dari <b><?= $total ?></b> data <?= $tampilSemua ? '(Semua Data)' : "&middot; halaman $hal/$jumlahHal" ?></span>
                    <?php if (!$tampilSemua): ?>
                    <span class="flex gap-2">
                        <?php foreach ([['← Sebelumnya', $hal - 1], ['Berikutnya →', $hal + 1]] as [$teks, $n]): if ($n >= 1 && $n <= $jumlahHal): ?>
                            <a class="rounded-xl bg-white px-3 py-1.5 shadow-sm transition hover:scale-105 dark:bg-slate-900" href="<?= e($url(['hal' => $n])) ?>"><?= $teks ?></a>
                        <?php endif; endforeach ?>
                    </span>
                    <?php endif ?>
                </div>
            </div>

            <!-- Kolom Kanan Khusus Halaman Wilayah -->
            <?php if ($page === 'wilayah'): ?>
                </div>
                <div class="lg:col-span-2">
                    <div class="sticky top-24 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div class="border-b border-slate-100 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Peta Wilayah Kecamatan</span>
                                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">
                                        <?= $petaKecamatan ? 'Kec. ' . e($petaKecamatan['kecamatan']) . ' – Kel. ' . e($petaKecamatan['desa']) : 'Kota Surabaya' ?>
                                    </h2>
                                </div>
                                <?php if ($petaKecamatan):
                                    $qMap = urlencode('Kecamatan ' . $petaKecamatan['kecamatan'] . ', ' . $petaKecamatan['desa'] . ', Kota Surabaya, Jawa Timur');
                                ?>
                                <a href="https://www.google.com/maps/search/?api=1&query=<?= $qMap ?>" target="_blank" rel="noopener" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-navy hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-emas-light">
                                    Maps ↗
                                </a>
                                <?php endif ?>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <?php foreach ($baris as $wItem):
                                    $aktifBtn = $petaKecamatan && (int)$petaKecamatan['id_wilayah'] === (int)$wItem['id_wilayah'];
                                ?>
                                    <a href="<?= e($url(['peta' => $wItem['id_wilayah']])) ?>" class="rounded-full px-2.5 py-1 text-[11px] font-semibold transition <?= $aktifBtn ? 'bg-navy text-emas shadow-xs' : 'bg-slate-200/80 text-slate-700 hover:bg-slate-300 dark:bg-slate-800 dark:text-slate-300' ?>">
                                        <?= e($wItem['kecamatan']) ?>
                                    </a>
                                <?php endforeach ?>
                            </div>
                        </div>

                        <div class="relative h-[420px] w-full bg-slate-100 dark:bg-slate-800">
                            <?php
                                $lokasiEmbed = $petaKecamatan
                                    ? urlencode('Kecamatan ' . $petaKecamatan['kecamatan'] . ', ' . $petaKecamatan['desa'] . ', Surabaya')
                                    : urlencode('Kota Surabaya, Jawa Timur');
                            ?>
                            <iframe
                                title="Peta Kecamatan Surabaya"
                                src="https://maps.google.com/maps?q=<?= $lokasiEmbed ?>&t=&z=14&ie=UTF8&iwloc=&output=embed"
                                class="h-full w-full border-0"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade">
                            </iframe>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif ?>

            <!-- Dialog Verifikasi & Lihat Berkas Permohonan -->
            <?php if ($permohonanDetail): ?>
            <dialog open class="fixed inset-0 z-50 m-auto max-h-[90vh] w-[min(46rem,calc(100%-2rem))] overflow-y-auto rounded-3xl bg-white p-0 shadow-2xl ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700">
                <div class="latar-gerak flex items-center justify-between p-5 text-white">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-emas">Pemeriksaan Berkas Persyaratan</p>
                        <h2 class="text-xl font-extrabold">Permohonan #<?= (int)$permohonanDetail['id_permohonan'] ?> &middot; <?= e($permohonanDetail['nama_layanan']) ?></h2>
                        <p class="mt-0.5 text-xs text-slate-200">
                            Pemohon: <b><?= e($permohonanDetail['nama_lengkap']) ?></b> (NIK: <?= e($permohonanDetail['nik']) ?>) &middot; Diajukan: <?= e($permohonanDetail['tgl_ajuan']) ?>
                        </p>
                    </div>
                    <a href="<?= e($url(['hal' => $hal, 'berkas' => ''])) ?>" class="grid h-9 w-9 place-items-center rounded-full bg-white/15 text-lg font-bold hover:bg-white/25" aria-label="Tutup">✕</a>
                </div>

                <div class="space-y-4 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-slate-50 px-4 py-3 text-xs dark:bg-slate-800/70">
                        <div>Status Permohonan: <?= badge($permohonanDetail['status']) ?></div>
                        <div>Verifikator: <b><?= e($permohonanDetail['nama_petugas']) ?></b></div>
                    </div>

                    <div class="rounded-xl bg-sky-50/80 px-3.5 py-2.5 text-xs text-sky-900 ring-1 ring-inset ring-sky-500/20 dark:bg-sky-500/10 dark:text-sky-200">
                        💡 <b>Alur Revisi Berkas:</b> Klik <b>✖ Tolak</b> pada dokumen yang bermasalah saja (tanpa menolak pengajuan utama). Warga dapat langsung mengunggah ulang dokumen pengganti lewat fitur <i>Lacak Status</i> tanpa mengajukan permohonan baru.
                    </div>

                    <?php if ($berkasPermohonan): ?>
                        <div class="space-y-3">
                            <?php foreach ($berkasPermohonan as $bp):
                                $urlBalik = $url(['hal' => $hal, 'berkas' => $permohonanDetail['id_permohonan']]);
                            ?>
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                                <div class="min-w-48 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">📄 <?= e($bp['nama_berkas']) ?></h3>
                                        <?= badge($bp['status_verifikasi']) ?>
                                    </div>
                                    <p class="mt-1 text-xs text-slate-500">Diunggah: <?= e($bp['tgl_upload']) ?> &middot; <span class="font-mono text-[11px]"><?= e(basename($bp['file_path'])) ?></span></p>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    <a href="index.php?unduh=<?= e($bp['id_permohonan'] . '-' . $bp['id_berkas']) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 rounded-xl bg-navy px-3 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-navy-800 dark:bg-emas dark:text-navy">
                                        👁️ Lihat File
                                    </a>
                                    <form method="post" class="inline-flex items-center gap-1">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="verifikasi_berkas">
                                        <input type="hidden" name="id_permohonan" value="<?= (int)$bp['id_permohonan'] ?>">
                                        <input type="hidden" name="id_berkas" value="<?= (int)$bp['id_berkas'] ?>">
                                        <input type="hidden" name="balik" value="<?= e($urlBalik) ?>">
                                        <button name="status_verifikasi" value="Valid" class="rounded-xl bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700" title="Tandai Valid">✔ Valid</button>
                                        <button name="status_verifikasi" value="Tidak Valid" class="rounded-xl bg-rose-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-rose-700" title="Tandai Tidak Valid (Minta Upload Ulang)">✖ Tolak</button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach ?>
                        </div>
                    <?php else: ?>
                        <p class="rounded-2xl border border-dashed border-slate-300 py-8 text-center text-sm text-slate-500 dark:border-slate-700">
                            Belum ada berkas yang diunggah untuk permohonan ini.
                        </p>
                    <?php endif ?>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-3 dark:border-slate-800">
                        <div><?php aksi_cepat($permohonanDetail, 'dashboard'); ?></div>
                        <a href="<?= e($url(['hal' => $hal, 'berkas' => ''])) ?>" class="rounded-xl border border-slate-300 px-5 py-2 text-sm font-bold dark:border-slate-700">Tutup</a>
                    </div>
                </div>
            </dialog>
            <?php endif ?>

            <!-- Dialog Struktur Anggota Kartu Keluarga -->
            <?php if ($kkDetail):
                $kepala = null; $istri = []; $anak = []; $famili = [];
                foreach ($anggotaKK as $a) {
                    if ($a['status_hubungan'] === 'Kepala Keluarga') $kepala = $a;
                    elseif ($a['status_hubungan'] === 'Istri') $istri[] = $a;
                    elseif ($a['status_hubungan'] === 'Anak') $anak[] = $a;
                    else $famili[] = $a;
                }
            ?>
            <dialog open class="fixed inset-0 z-50 m-auto max-h-[90vh] w-[min(48rem,calc(100%-2rem))] overflow-y-auto rounded-3xl bg-white p-0 shadow-2xl ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700">
                <div class="latar-gerak flex items-center justify-between p-5 text-white">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-emas">Struktur &amp; Silsilah Kartu Keluarga</p>
                        <h2 class="text-xl font-extrabold">No. KK: <?= e($kkDetail['no_kk']) ?></h2>
                        <p class="mt-0.5 text-xs text-slate-200">
                            <?= e($kkDetail['alamat']) ?>, RT <?= e($kkDetail['rt']) ?>/RW <?= e($kkDetail['rw']) ?>, Kel. <?= e($kkDetail['desa']) ?>, Kec. <?= e($kkDetail['kecamatan']) ?>
                        </p>
                    </div>
                    <a href="<?= e($url(['hal' => $hal, 'anggota' => ''])) ?>" class="grid h-9 w-9 place-items-center rounded-full bg-white/15 text-lg font-bold hover:bg-white/25" aria-label="Tutup">✕</a>
                </div>

                <div class="space-y-4 p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3.5 dark:border-emerald-800/60 dark:bg-emerald-950/40">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">👨 Kepala Keluarga (Suami)</p>
                            <?php if ($kepala): ?>
                                <p class="mt-1 text-base font-extrabold text-slate-900 dark:text-white"><?= e($kepala['nama_lengkap']) ?></p>
                                <p class="text-xs text-slate-600 dark:text-slate-400">NIK: <?= e($kepala['nik']) ?> &middot; <?= e($kepala['pekerjaan'] ?: '-') ?></p>
                            <?php else: ?>
                                <p class="mt-1 text-sm italic text-slate-500">Belum terdaftar di data penduduk</p>
                            <?php endif ?>
                        </div>

                        <div class="rounded-2xl border border-pink-200 bg-pink-50/70 p-3.5 dark:border-pink-800/60 dark:bg-pink-950/40">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-pink-700 dark:text-pink-400">👩 Istri <?= $kepala ? 'dari ' . e($kepala['nama_lengkap']) : '' ?></p>
                            <?php if ($istri): foreach ($istri as $ist): ?>
                                <p class="mt-1 text-base font-extrabold text-slate-900 dark:text-white"><?= e($ist['nama_lengkap']) ?></p>
                                <p class="text-xs text-slate-600 dark:text-slate-400">NIK: <?= e($ist['nik']) ?> &middot; <?= e($ist['pekerjaan'] ?: '-') ?></p>
                            <?php endforeach; else: ?>
                                <p class="mt-1 text-sm italic text-slate-500">Tidak ada data istri pada KK ini</p>
                            <?php endif ?>
                        </div>
                    </div>

                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <h3 class="text-sm font-extrabold text-slate-800 dark:text-slate-200">📋 Susunan Anggota Keluarga (<?= count($anggotaKK) ?> Orang)</h3>
                            <a href="index.php?page=penduduk&amp;tambah=1" class="text-xs font-bold text-emerald-600 hover:underline">+ Tambah Anggota</a>
                        </div>

                        <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-800">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                    <tr>
                                        <th class="px-3 py-2.5">Status Hubungan</th>
                                        <th class="px-3 py-2.5">Nama Lengkap &amp; Relasi</th>
                                        <th class="px-3 py-2.5">NIK</th>
                                        <th class="px-3 py-2.5">L/P</th>
                                        <th class="px-3 py-2.5">TTL</th>
                                        <th class="px-3 py-2.5">Pekerjaan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($anggotaKK as $a):
                                    $keteranganRelasi = match ($a['status_hubungan']) {
                                        'Kepala Keluarga' => 'Kepala Rumah Tangga (Suami)',
                                        'Istri'           => $kepala ? 'Istri dari ' . $kepala['nama_lengkap'] : 'Istri',
                                        'Anak'            => ($kepala && $istri)
                                            ? 'Anak dari ' . $kepala['nama_lengkap'] . ' & ' . $istri[0]['nama_lengkap']
                                            : ($kepala ? 'Anak dari ' . $kepala['nama_lengkap'] : 'Anak'),
                                        default           => 'Anggota Famili Lain',
                                    };
                                ?>
                                    <tr class="border-t dark:border-slate-800">
                                        <td class="px-3 py-2.5"><?= badge($a['status_hubungan']) ?></td>
                                        <td class="px-3 py-2.5">
                                            <b class="block text-slate-900 dark:text-white"><?= e($a['nama_lengkap']) ?></b>
                                            <span class="text-[11px] text-slate-500"><?= e($keteranganRelasi) ?></span>
                                        </td>
                                        <td class="px-3 py-2.5 font-mono text-xs"><?= e($a['nik']) ?></td>
                                        <td class="px-3 py-2.5"><?= e($a['jenis_kelamin']) ?></td>
                                        <td class="px-3 py-2.5"><?= e($a['tempat_lahir']) ?>, <?= e($a['tgl_lahir']) ?></td>
                                        <td class="px-3 py-2.5"><?= e($a['pekerjaan'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach ?>
                                <?php if (!$anggotaKK): ?>
                                    <tr><td colspan="6" class="px-3 py-8 text-center text-slate-500">Belum ada anggota keluarga yang terdaftar di No. KK ini.</td></tr>
                                <?php endif ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="flex justify-end pt-2">
                        <a href="<?= e($url(['hal' => $hal, 'anggota' => ''])) ?>" class="rounded-xl bg-navy px-5 py-2 text-sm font-bold text-white dark:bg-emas dark:text-navy">Tutup</a>
                    </div>
                </div>
            </dialog>
            <?php endif ?>

            <!-- Dialog Form Tambah / Ubah Data -->
            <?php if ($buka): ?>
            <dialog id="form" open data-batal="index.php?page=<?= e($page) ?>" class="fixed inset-0 z-40 m-auto w-[min(36rem,calc(100%-2rem))] rounded-3xl bg-white p-0 shadow-2xl backdrop:bg-navy/70 backdrop:backdrop-blur-sm dark:bg-slate-900 dark:text-slate-100">
                <form method="post" class="p-5">
                    <h2 class="mb-4 text-lg font-extrabold"><?= $edit ? 'Ubah' : 'Tambah' ?> <?= e($def['label']) ?></h2>
                    <?php if ($flash && $flash['tipe'] === 'gagal'): ?><p class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-800"><?= e($flash['pesan']) ?></p><?php endif ?>
                    <?= csrf_field() ?>
                    <input type="hidden" name="tabel" value="<?= e($page) ?>">
                    <?php if ($edit): foreach ($def['pk'] as $pk): ?><input type="hidden" name="kunci[<?= e($pk) ?>]" value="<?= e($edit[$pk]) ?>"><?php endforeach; endif ?>
                    <div class="grid gap-3 sm:grid-cols-2">
                    <?php foreach ($def['kolom'] as $nama => $k):
                        $nilai = ($nama === 'password_hash') ? '' : (string) ($lama[$nama] ?? $edit[$nama] ?? ($nama === 'tgl_ajuan' || $nama === 'tgl_upload' ? date('Y-m-d') : ''));
                        $kunciTetap = $edit && !$def['auto'] && $def['pk'] === [$nama];
                        $wajib = (empty($k['opsional']) && !($edit && $nama === 'password_hash')) ? 'required' : '';
                    ?>
                        <label class="block text-sm font-medium"><?= e($k['label']) ?>
                        <?php if (isset($k['ref']) || isset($k['enum'])):
                            $opsi = isset($k['ref']) ? semua($k['ref']) : array_map(fn($v) => ['v' => $v, 't' => $v], $k['enum']); ?>
                            <select name="<?= e($nama) ?>" <?= $wajib ?> class="mt-1 <?= $input ?>">
                                <option value="">- pilih -</option>
                                <?php foreach ($opsi as $o): ?><option value="<?= e($o['v']) ?>" <?= (string) $o['v'] === $nilai ? 'selected' : '' ?>><?= e($o['t']) ?></option><?php endforeach ?>
                            </select>
                        <?php else: ?>
                            <input name="<?= e($nama) ?>" type="<?= e($k['tipe'] ?? 'text') ?>" value="<?= e($nilai) ?>" <?= $wajib ?>
                                <?= isset($k['digit']) ? 'inputmode="numeric" pattern="\d{' . (int) $k['digit'] . '}" maxlength="' . (int) $k['digit'] . '"' : '' ?>
                                <?= isset($k['max']) ? 'maxlength="' . (int) $k['max'] . '"' : '' ?>
                                <?= ($k['tipe'] ?? '') === 'number' ? 'min="1" max="365"' : '' ?>
                                <?= $kunciTetap ? 'readonly' : '' ?> class="mt-1 <?= $input ?> <?= $kunciTetap ? '!bg-slate-100 dark:!bg-slate-700' : '' ?>">
                        <?php endif ?>
                        </label>
                    <?php endforeach ?>
                    </div>
                    <div class="mt-5 flex justify-end gap-2">
                        <a href="index.php?page=<?= e($page) ?>" class="rounded-xl border px-4 py-2 text-sm dark:border-slate-600">Batal</a>
                        <button name="aksi" value="<?= $edit ? 'update' : 'create' ?>" class="rounded-lg bg-navy px-4 py-2 text-sm font-semibold text-white">Simpan</button>
                    </div>
                </form>
            </dialog>
            <?php endif ?>
        <?php endif ?>
