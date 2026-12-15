<?php
declare(strict_types=1);

if (isset($_GET['cetak_dokumen'])) {
    $idCetak = (int) $_GET['cetak_dokumen'];
    $bolehCetak = $admin || !empty($_SESSION['izin_cetak'][$idCetak]);
    if (!$bolehCetak) {
        flash('gagal', 'Silakan verifikasi NIK dan Tanggal Lahir Anda terlebih dahulu untuk mencetak dokumen.');
        alihkan('index.php?page=beranda');
    }

    $dok = satu("SELECT p.id_permohonan, p.tgl_ajuan, p.tgl_selesai, p.status,
                        d.nik, d.no_kk, d.nama_lengkap, d.tempat_lahir, d.tgl_lahir, d.jenis_kelamin, d.pekerjaan, d.status_hubungan,
                        k.alamat, k.rt, k.rw, k.kode_pos, k.tgl_terbit,
                        w.kecamatan, w.desa,
                        j.id_layanan, j.nama_layanan,
                        t.nama_petugas, t.nip AS nip_petugas, t.jabatan
                 FROM permohonan_layanan p
                 JOIN penduduk d USING(nik)
                 JOIN kartu_keluarga k USING(no_kk)
                 JOIN wilayah w USING(id_wilayah)
                 JOIN jenis_layanan j USING(id_layanan)
                 JOIN petugas_verifikator t USING(id_petugas)
                 WHERE p.id_permohonan = ? AND p.status = 'Dicetak'", [$idCetak]);

    if (!$dok) {
        http_response_code(404);
        exit('Dokumen belum berstatus Dicetak atau data tidak ditemukan.');
    }

    $namaLayLow = mb_strtolower($dok['nama_layanan']);
    $isKTP      = str_contains($namaLayLow, 'ktp') || str_contains($namaLayLow, 'identitas');
    $isKK       = str_contains($namaLayLow, 'kartu keluarga') || preg_match('/\bkk\b/i', $dok['nama_layanan']);
    $anggotaKKCetak = $isKK ? semua("SELECT * FROM penduduk WHERE no_kk = ? ORDER BY FIELD(status_hubungan, 'Kepala Keluarga', 'Istri', 'Anak', 'Famili Lain'), tgl_lahir ASC", [$dok['no_kk']]) : [];
    $tglSah     = $dok['tgl_selesai'] ?: date('Y-m-d');
    $noRegResmi = sprintf('470/%04d/436.7.11/%s', $dok['id_permohonan'], date('Y', strtotime($tglSah)));
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Output <?= e($dok['nama_layanan']) ?> - #<?= $idCetak ?> | Dispendukcapil Surabaya</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; padding: 0 !important; }
            .lembar-cetak { box-shadow: none !important; border: 2px solid #0f172a !important; margin: 0 auto !important; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }
    </style>
</head>
<body class="min-h-screen bg-slate-200 py-8 px-4 font-sans text-slate-900">
    <!-- Toolbar Atas (Non-Print) -->
    <div class="no-print mx-auto mb-5 flex max-w-4xl flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-900 px-5 py-3.5 text-white shadow-xl">
        <div class="flex items-center gap-3">
            <span class="rounded-lg bg-amber-400 px-2.5 py-1 text-xs font-extrabold text-slate-950">OUTPUT RESMI</span>
            <span class="text-sm font-bold"><?= e($dok['nama_layanan']) ?> (#<?= $idCetak ?>)</span>
        </div>
        <div class="flex items-center gap-2">
            <a href="<?= $admin ? 'index.php?page=permohonan_layanan' : 'index.php?page=beranda' ?>" class="rounded-xl border border-white/20 px-4 py-2 text-xs font-bold hover:bg-white/10">← Kembali</a>
            <button type="button" onclick="window.print()" class="rounded-xl bg-emerald-500 px-5 py-2 text-xs font-extrabold text-slate-950 shadow hover:bg-emerald-400">🖨️ Cetak / Simpan PDF</button>
        </div>
    </div>

    <?php if ($isKTP): ?>
    <!-- TEMPLATE 1: KARTU TANDA PENDUDUK ELEKTRONIK (KTP-el) -->
    <div class="lembar-cetak mx-auto max-w-2xl overflow-hidden rounded-3xl border-2 border-sky-800 bg-gradient-to-br from-sky-100 via-cyan-50 to-blue-100 p-6 shadow-2xl">
        <div class="border-b-2 border-sky-900/30 pb-3 text-center">
            <p class="text-sm font-extrabold tracking-widest text-sky-950 uppercase">Provinsi Jawa Timur</p>
            <p class="text-lg font-black tracking-wider text-sky-950 uppercase">Kota Surabaya</p>
        </div>

        <div class="mt-4 grid gap-5 sm:grid-cols-3">
            <div class="space-y-2 text-xs sm:col-span-2">
                <div class="mb-3 rounded-xl bg-white/70 px-3 py-2 ring-1 ring-sky-900/15">
                    <span class="block text-[10px] font-bold uppercase text-sky-800">NIK</span>
                    <span class="font-mono text-xl font-black tracking-widest text-slate-950"><?= e($dok['nik']) ?></span>
                </div>
                <table class="w-full text-left text-xs font-semibold text-slate-900">
                    <tr><td class="w-36 py-0.5 text-slate-600">Nama</td><td>: <b class="uppercase"><?= e($dok['nama_lengkap']) ?></b></td></tr>
                    <tr><td class="py-0.5 text-slate-600">Tempat/Tgl Lahir</td><td>: <?= e(strtoupper($dok['tempat_lahir'])) ?>, <?= e(date('d-m-Y', strtotime($dok['tgl_lahir']))) ?></td></tr>
                    <tr><td class="py-0.5 text-slate-600">Jenis Kelamin</td><td>: <?= $dok['jenis_kelamin'] === 'L' ? 'LAKI-LAKI' : 'PEREMPUAN' ?></td></tr>
                    <tr><td class="py-0.5 text-slate-600">Alamat</td><td>: <?= e(strtoupper($dok['alamat'])) ?></td></tr>
                    <tr><td class="py-0.5 pl-4 text-slate-600">RT/RW</td><td>: <?= e($dok['rt']) ?>/<?= e($dok['rw']) ?></td></tr>
                    <tr><td class="py-0.5 pl-4 text-slate-600">Kel/Desa</td><td>: <?= e(strtoupper($dok['desa'])) ?></td></tr>
                    <tr><td class="py-0.5 pl-4 text-slate-600">Kecamatan</td><td>: <?= e(strtoupper($dok['kecamatan'])) ?></td></tr>
                    <tr><td class="py-0.5 text-slate-600">Pekerjaan</td><td>: <?= e(strtoupper($dok['pekerjaan'] ?: 'BELUM/TIDAK BEKERJA')) ?></td></tr>
                    <tr><td class="py-0.5 text-slate-600">Kewarganegaraan</td><td>: WNI</td></tr>
                    <tr><td class="py-0.5 text-slate-600">Berlaku Hingga</td><td>: SEUMUR HIDUP</td></tr>
                </table>
            </div>

            <div class="flex flex-col items-center justify-between rounded-2xl bg-white/75 p-4 text-center ring-1 ring-sky-900/15">
                <div class="grid h-36 w-28 place-items-center rounded-xl bg-gradient-to-b from-rose-600 to-red-700 text-white shadow-inner">
                    <div class="text-center">
                        <span class="block text-3xl font-black"><?= e(mb_substr($dok['nama_lengkap'], 0, 1)) ?></span>
                        <span class="mt-1 block text-[9px] uppercase tracking-wider opacity-85">Pas Foto Resmi</span>
                    </div>
                </div>
                <div class="mt-3 text-[11px] font-bold text-slate-800">
                    <p>KOTA SURABAYA</p>
                    <p class="font-mono text-[10px] text-slate-600"><?= e(date('d-m-Y', strtotime($tglSah))) ?></p>
                    <div class="mt-2 border-t border-slate-400 pt-1 text-[10px] italic text-slate-600">TTD Elektronik Sah</div>
                </div>
            </div>
        </div>
        <p class="mt-4 border-t border-sky-900/20 pt-2 text-center text-[10px] font-semibold text-sky-900">
            No. Registrasi Cetak: <?= e($noRegResmi) ?> &middot; Diterbitkan oleh Dispendukcapil Kota Surabaya
        </p>
    </div>

    <?php elseif ($isKK): ?>
    <!-- TEMPLATE 2: KARTU KELUARGA (KK) LENGKAP DENGAN SUSUNAN ANGGOTA -->
    <div class="lembar-cetak mx-auto max-w-4xl rounded-2xl border-2 border-slate-900 bg-white p-8 shadow-2xl">
        <div class="flex items-center justify-between border-b-4 border-double border-slate-900 pb-4">
            <div class="flex items-center gap-3">
                <?php if ($srcLogo): ?>
                    <img src="<?= e($srcLogo) ?>" alt="Logo Surabaya" class="h-14 w-14 object-contain">
                <?php endif ?>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Pemerintah Kota Surabaya</p>
                    <h1 class="text-2xl font-black tracking-wide uppercase">Kartu Keluarga</h1>
                </div>
            </div>
            <div class="text-right">
                <span class="block text-[11px] font-bold uppercase text-slate-500">Nomor Kartu Keluarga</span>
                <span class="font-mono text-2xl font-black tracking-wider"><?= e($dok['no_kk']) ?></span>
            </div>
        </div>

        <div class="mt-4 grid gap-4 text-xs sm:grid-cols-2">
            <table class="w-full">
                <tr><td class="w-36 py-0.5 font-semibold text-slate-600">Alamat</td><td>: <b><?= e(strtoupper($dok['alamat'])) ?></b></td></tr>
                <tr><td class="py-0.5 font-semibold text-slate-600">RT / RW</td><td>: <?= e($dok['rt']) ?> / <?= e($dok['rw']) ?></td></tr>
                <tr><td class="py-0.5 font-semibold text-slate-600">Kelurahan / Desa</td><td>: <?= e(strtoupper($dok['desa'])) ?></td></tr>
            </table>
            <table class="w-full">
                <tr><td class="w-36 py-0.5 font-semibold text-slate-600">Kecamatan</td><td>: <b><?= e(strtoupper($dok['kecamatan'])) ?></b></td></tr>
                <tr><td class="py-0.5 font-semibold text-slate-600">Kota / Kode Pos</td><td>: SURABAYA / <?= e($dok['kode_pos'] ?: '60000') ?></td></tr>
                <tr><td class="py-0.5 font-semibold text-slate-600">Provinsi</td><td>: JAWA TIMUR</td></tr>
            </table>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full border-collapse border border-slate-900 text-left text-xs">
                <thead class="bg-slate-100 text-[11px] uppercase">
                    <tr>
                        <th class="border border-slate-900 px-2 py-2 text-center">No</th>
                        <th class="border border-slate-900 px-2.5 py-2">Nama Lengkap</th>
                        <th class="border border-slate-900 px-2.5 py-2">NIK</th>
                        <th class="border border-slate-900 px-2 py-2 text-center">L/P</th>
                        <th class="border border-slate-900 px-2.5 py-2">Tempat, Tgl Lahir</th>
                        <th class="border border-slate-900 px-2.5 py-2">Pekerjaan</th>
                        <th class="border border-slate-900 px-2.5 py-2">Status Hubungan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($anggotaKKCetak as $idx => $ang): ?>
                    <tr>
                        <td class="border border-slate-900 px-2 py-1.5 text-center"><?= $idx + 1 ?></td>
                        <td class="border border-slate-900 px-2.5 py-1.5 font-bold uppercase"><?= e($ang['nama_lengkap']) ?></td>
                        <td class="border border-slate-900 px-2.5 py-1.5 font-mono"><?= e($ang['nik']) ?></td>
                        <td class="border border-slate-900 px-2 py-1.5 text-center"><?= e($ang['jenis_kelamin']) ?></td>
                        <td class="border border-slate-900 px-2.5 py-1.5 uppercase"><?= e($ang['tempat_lahir']) ?>, <?= e(date('d-m-Y', strtotime($ang['tgl_lahir']))) ?></td>
                        <td class="border border-slate-900 px-2.5 py-1.5 uppercase"><?= e($ang['pekerjaan'] ?: '-') ?></td>
                        <td class="border border-slate-900 px-2.5 py-1.5 uppercase"><?= e($ang['status_hubungan']) ?></td>
                    </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <div class="mt-6 flex items-end justify-between text-xs">
            <div>
                <p class="text-slate-500">Nomor Registrasi: <b><?= e($noRegResmi) ?></b></p>
                <p class="text-slate-500">Dikeluarkan Tanggal: <b><?= e(date('d F Y', strtotime($tglSah))) ?></b></p>
            </div>
            <div class="text-center">
                <p class="font-bold">KEPALA DINAS KEPENDUDUKAN DAN<br>PENCATATAN SIPIL KOTA SURABAYA</p>
                <div class="my-3 inline-block rounded-lg border border-emerald-600 bg-emerald-50 px-3 py-1.5 text-[10px] font-bold text-emerald-800">
                    ✔ Ditandatangani Secara Elektronik
                </div>
                <p class="font-bold underline"><?= e($dok['nama_petugas']) ?></p>
                <p class="text-[11px] text-slate-600">NIP. <?= e($dok['nip_petugas']) ?></p>
            </div>
        </div>
    </div>

    <?php else: ?>
    <!-- TEMPLATE 3: AKTA PENCATATAN SIPIL / SURAT KETERANGAN RESMI SESUAI LAYANAN -->
    <div class="lembar-cetak mx-auto max-w-3xl rounded-2xl border-2 border-slate-900 bg-white p-10 shadow-2xl">
        <div class="flex items-center gap-4 border-b-4 border-double border-slate-900 pb-4">
            <?php if ($srcLogo): ?>
                <img src="<?= e($srcLogo) ?>" alt="Logo Surabaya" class="h-16 w-16 object-contain">
            <?php endif ?>
            <div class="flex-1 text-center">
                <p class="text-xs font-bold uppercase tracking-widest">Pemerintah Kota Surabaya</p>
                <p class="text-base font-extrabold uppercase">Dinas Kependudukan dan Pencatatan Sipil</p>
                <p class="text-[11px] text-slate-600">Gedung Siola Lt. 1, Jl. Tunjungan No. 1-3, Genteng, Kota Surabaya 60275</p>
            </div>
        </div>

        <div class="my-6 text-center">
            <h1 class="text-xl font-black uppercase underline"><?= e($dok['nama_layanan']) ?></h1>
            <p class="mt-1 font-mono text-xs font-semibold text-slate-600">Nomor: <?= e($noRegResmi) ?></p>
        </div>

        <p class="text-sm leading-relaxed">
            Berdasarkan database kependudukan Dinas Kependudukan dan Pencatatan Sipil Kota Surabaya serta hasil verifikasi permohonan layanan nomor <b>#<?= $idCetak ?></b>, dengan ini menerangkan bahwa:
        </p>

        <table class="my-5 w-full text-sm">
            <tr><td class="w-48 py-1.5 text-slate-600">Nama Lengkap</td><td>: <b class="uppercase"><?= e($dok['nama_lengkap']) ?></b></td></tr>
            <tr><td class="py-1.5 text-slate-600">NIK</td><td>: <span class="font-mono font-bold"><?= e($dok['nik']) ?></span></td></tr>
            <tr><td class="py-1.5 text-slate-600">Nomor Kartu Keluarga</td><td>: <span class="font-mono font-bold"><?= e($dok['no_kk']) ?></span></td></tr>
            <tr><td class="py-1.5 text-slate-600">Tempat, Tanggal Lahir</td><td>: <?= e($dok['tempat_lahir']) ?>, <?= e(date('d F Y', strtotime($dok['tgl_lahir']))) ?></td></tr>
            <tr><td class="py-1.5 text-slate-600">Jenis Kelamin</td><td>: <?= $dok['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></td></tr>
            <tr><td class="py-1.5 text-slate-600">Pekerjaan</td><td>: <?= e($dok['pekerjaan'] ?: '-') ?></td></tr>
            <tr><td class="py-1.5 text-slate-600">Alamat Domisili</td><td>: <?= e($dok['alamat']) ?>, RT <?= e($dok['rt']) ?>/RW <?= e($dok['rw']) ?>, Kel. <?= e($dok['desa']) ?>, Kec. <?= e($dok['kecamatan']) ?>, Kota Surabaya</td></tr>
            <tr><td class="py-1.5 text-slate-600">Jenis Layanan Diterbitkan</td><td>: <b><?= e($dok['nama_layanan']) ?></b></td></tr>
            <tr><td class="py-1.5 text-slate-600">Tanggal Pengesahan</td><td>: <?= e(date('d F Y', strtotime($tglSah))) ?></td></tr>
        </table>

        <p class="text-sm leading-relaxed">
            Dokumen resmi <b><?= e($dok['nama_layanan']) ?></b> ini telah dicatat dan disahkan dalam sistem administrasi kependudukan Kota Surabaya untuk dapat dipergunakan sebagaimana mestinya.
        </p>

        <div class="mt-8 flex justify-end text-xs">
            <div class="w-72 text-center">
                <p>Surabaya, <?= e(date('d F Y', strtotime($tglSah))) ?></p>
                <p class="mt-1 font-bold">Petugas Verifikator &amp; Pengesahan,</p>
                <div class="my-3 inline-block rounded-lg border border-emerald-600 bg-emerald-50 px-3 py-1.5 text-[10px] font-bold text-emerald-800">
                    ✔ Sah • Terverifikasi Sistem Dispendukcapil
                </div>
                <p class="font-bold underline"><?= e($dok['nama_petugas']) ?></p>
                <p class="text-slate-600">NIP. <?= e($dok['nip_petugas']) ?> (<?= e($dok['jabatan']) ?>)</p>
            </div>
        </div>
    </div>
    <?php endif ?>
</body>
</html>
<?php
    exit;
