<?php

$panel = in_array($view, ['dashboard', 'tabel'], true);
$input = 'w-full rounded-xl border border-slate-300/90 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-navy focus:outline-none focus:ring-4 focus:ring-emas/30 dark:border-slate-700 dark:bg-slate-800/90 dark:text-slate-100';
$ikonTabel = [
    'permohonan_layanan'  => '📨', 'permohonan_berkas'   => '📎', 'penduduk'            => '👥',
    'kartu_keluarga'      => '🏠', 'wilayah'             => '🗺️', 'jenis_layanan'       => '🧩',
    'berkas_syarat'       => '📄', 'syarat_layanan'      => '✅', 'petugas_verifikator' => '🧑‍💼'
];
$v = fn($f) => file_exists(ROOT_DIR . '/' . $f) ? $f . '?v=' . filemtime(ROOT_DIR . '/' . $f) : $f;
?>
<!doctype html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($panel ? 'Panel Petugas' : 'Layanan Warga') ?> | Dispendukcapil Kota Surabaya</title>
    <script>try { if (localStorage.getItem('tema') === 'gelap') document.documentElement.classList.add('dark') } catch (e) {}</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        navy: { DEFAULT: '#0b2a5b', 800: '#09224a', 900: '#061733', 950: '#030d1f' },
                        emas: { DEFAULT: '#f2b705', light: '#fcd34d', dark: '#d97706' },
                        toska: '#0d9488'
                    },
                    fontFamily: { sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'] }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="<?= e($v('assets/app.css')) ?>">
    <script defer src="<?= e($v('assets/app.js')) ?>"></script>
    <style>
        .sembunyi { display: none !important; }
        .latar-gerak { background: linear-gradient(135deg, #061733 0%, #0b2a5b 50%, #0d9488 100%); }
        
        /* Animasi Baris Tabel yang Sangat Halus (Silky Smooth) */
        @keyframes munculMulus {
            0% {
                opacity: 0;
                transform: translateY(5px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .baris-mulus {
            opacity: 0;
            animation: munculMulus 0.28s cubic-bezier(0.16, 1, 0.3, 1) forwards;
            will-change: opacity, transform;
        }
        @media (prefers-reduced-motion: reduce) {
            .baris-mulus {
                opacity: 1;
                animation: none;
            }
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        .kilau-progres { position: relative; overflow: hidden; }
        .kilau-progres::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.55), transparent);
            animation: shimmer 1.8s infinite;
        }
        @keyframes denyutCincin {
            0%, 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.45); }
            50% { box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
        }
        .tahap-aktif { animation: denyutCincin 2s infinite; }
        @media print {
            body * { visibility: hidden !important; }
            #tiket-cetak, #tiket-cetak * { visibility: visible !important; }
            #tiket-cetak {
                position: fixed !important;
                inset: 0 !important;
                margin: 0 auto !important;
                width: 100% !important;
                max-width: 100% !important;
                box-shadow: none !important;
                border: 2px solid #0b2a5b !important;
                background: #ffffff !important;
                color: #0f172a !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body class="flex min-h-screen flex-col bg-slate-100 font-sans text-slate-800 antialiased transition-colors selection:bg-emas selection:text-navy dark:bg-slate-950 dark:text-slate-200">

<!-- Top Utility Bar -->
<div class="border-b border-white/10 bg-navy-950 text-[11px] font-medium text-slate-300">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-1.5">
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 text-emerald-400">
                <span class="relative flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                </span>
                Layanan Administrasi Kependudukan Daring 24 Jam
            </span>
            <span class="hidden text-slate-600 sm:inline">|</span>
            <span class="hidden sm:inline">Surabaya Smart City • Portal Pelayanan Publik</span>
        </div>
        <div class="flex items-center gap-4">
            <span id="jam-surabaya" class="hidden font-semibold text-emas-light md:inline">Kota Surabaya, Jawa Timur</span>
            <a href="#peta-surabaya" class="transition hover:text-white">Lokasi &amp; Peta Wilayah</a>
        </div>
    </div>
</div>

<!-- Header Utama -->
<header class="sticky top-0 z-30 border-b-4 border-emas bg-navy/95 text-white shadow-xl shadow-navy-950/10 backdrop-blur-md">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-2 px-4 py-3">
        <a href="index.php" class="group flex min-w-0 items-center gap-2.5 sm:gap-3">
            <div class="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/10 p-1.5 ring-1 ring-white/20 backdrop-blur-xs transition-transform duration-300 group-hover:scale-105">
                <?php if ($srcLogo): ?>
                    <img src="<?= e($srcLogo) ?>" alt="Logo Pemerintah Kota Surabaya" class="h-full w-full object-contain drop-shadow">
                <?php else: ?>
                    <span class="grid h-full w-full place-items-center rounded-lg bg-gradient-to-br from-emas to-amber-300 text-xs font-extrabold text-navy shadow-lg">SBY</span>
                <?php endif; ?>
            </div>
            <span class="leading-tight">
                <span class="flex items-center gap-2">
                    <span class="block text-sm font-extrabold tracking-tight sm:text-base">Dispendukcapil</span>
                    <span class="hidden rounded-md bg-emas/20 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-emas-light ring-1 ring-emas/30 sm:inline-block">Kota Pahlawan</span>
                </span>
                <span class="hidden text-xs text-slate-300 sm:block">Pemerintah Kota Surabaya</span>
            </span>
        </a>

        <nav class="flex items-center gap-1 whitespace-nowrap text-sm sm:gap-2">
            <button type="button" id="tema" class="rounded-xl px-2.5 py-2 transition hover:bg-white/10" aria-label="Ganti mode terang/gelap" title="Ubah Tema">🌓</button>
            <a href="index.php?page=beranda" class="rounded-xl px-2.5 py-2 font-medium transition sm:px-3.5 <?= $view === 'beranda' ? 'bg-white/15 font-semibold text-emas-light ring-1 ring-white/20' : 'hover:bg-white/10' ?>">Warga</a>
            <?php if ($admin): ?>
                <span class="hidden rounded-xl border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-semibold text-emas-light md:inline-flex items-center gap-1.5">
                    👤 <?= e($_SESSION['nama_petugas'] ?? 'Petugas') ?>
                </span>
                <a href="index.php?page=dashboard" class="rounded-xl px-2.5 py-2 font-medium transition sm:px-3.5 <?= $panel ? 'bg-white/15 font-semibold text-emas-light ring-1 ring-white/20' : 'hover:bg-white/10' ?>">Panel</a>
                <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <button name="aksi" value="logout" class="rounded-xl bg-emas px-3.5 py-2 font-bold text-navy shadow-sm transition hover:brightness-105">Keluar</button>
                </form>
            <?php else: ?>
                <a href="index.php?page=login" class="rounded-xl bg-emas px-3.5 py-2 font-bold text-navy shadow-sm transition hover:scale-105">🔐 Petugas</a>
            <?php endif ?>
        </nav>
    </div>
</header>

<!-- Toast Notification -->
<div id="toast" class="pointer-events-none fixed bottom-4 right-4 z-50 flex w-[min(22rem,calc(100%-2rem))] flex-col gap-2"
     data-pesan="<?= e($flash['pesan'] ?? '') ?>" data-tipe="<?= e($flash['tipe'] ?? '') ?>"></div>
<?php if ($flash): ?><noscript><p class="bg-amber-100 p-3 text-center text-slate-900"><?= e($flash['pesan']) ?></p></noscript><?php endif ?>

<!-- =========================================================================
     5. KONTEN HALAMAN (VIEW ROUTING)
     ========================================================================= -->
<div class="flex-1">
<?php if ($panel):
<?php if ($panel):
    $antre = (int) satu("SELECT COUNT(*) n FROM permohonan_layanan WHERE status IN ('Diajukan','Diverifikasi')")['n']; ?>
    <div class="mx-auto flex max-w-[92rem] flex-col gap-4 px-3 py-6 lg:flex-row">
        <!-- Sidebar Petugas -->
        <aside class="shrink-0 lg:w-56">
            <details class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm lg:sticky lg:top-24 dark:border-slate-800 dark:bg-slate-900" id="menu" open>
                <summary class="cursor-pointer bg-slate-50 px-4 py-3 font-bold text-navy lg:hidden dark:bg-slate-800/50 dark:text-slate-100">☰ Menu Data</summary>
                <div class="hidden border-b border-slate-100 bg-gradient-to-r from-navy to-navy-800 px-4 py-3 text-white lg:block dark:border-slate-800">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-emas-light"><?= e($_SESSION['jabatan'] ?? 'Command Center') ?></p>
                    <p class="truncate text-sm font-bold"><?= e($_SESSION['nama_petugas'] ?? 'Panel Verifikator') ?></p>
                </div>
                <nav class="space-y-4 p-2.5 text-sm">
                    <?php $link = fn($k, $label, $ikon, $pil = '') => '<a href="index.php?page=' . e($k) . '" class="flex items-center gap-2 rounded-xl px-2.5 py-2 font-medium transition-all duration-200 ease-out '
                        . ($page === $k ? 'bg-gradient-to-r from-navy to-blue-700 font-semibold text-white shadow-md shadow-navy/20' : 'hover:bg-slate-100 dark:hover:bg-slate-800') . '"><span aria-hidden="true">' . $ikon . '</span><span class="flex-1 truncate">' . e($label) . '</span>' . $pil . '</a>'; ?>
                    <?= $link('dashboard', 'Dashboard', '📊') ?>
                    <?php $grup = []; foreach ($TABEL as $k => $d) $grup[$d['grup']][$k] = $d['label']; ?>
                    <?php foreach ($grup as $judul => $isi): ?>
                        <div>
                            <p class="px-2.5 pb-1 text-[11px] font-bold uppercase tracking-wide text-slate-400"><?= e($judul) ?></p>
                            <?php foreach ($isi as $k => $label) echo $link($k, $label, $ikonTabel[$k] ?? '📁',
                                $k === 'permohonan_layanan' && $antre ? '<span class="rounded-full bg-emas px-2 py-0.5 text-xs font-extrabold text-navy">' . $antre . '</span>' : ''); ?>
                        </div>
                    <?php endforeach ?>
                </nav>
            </details>
            <script>if (window.innerWidth < 1024) document.getElementById('menu').open = false;</script>
        </aside>

        <!-- Area Kerja Utama Panel -->
        <main class="min-w-0 flex-1">
        <?php require __DIR__ . "/{$view}.php"; ?>
        </main>
    </div>
<?php else: ?>
    <?php require __DIR__ . "/{$view}.php"; ?>
<?php endif ?>
        </div>
    </form>
</dialog>

<!-- Footer -->
<footer class="mt-12 border-t-4 border-emas bg-navy-950 text-slate-300">
    <div class="mx-auto max-w-7xl px-4 py-10">
        <div class="grid gap-8 md:grid-cols-3">
            <div>
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/10 p-1.5 ring-1 ring-white/15">
                        <?php if ($srcLogo): ?>
                            <img src="<?= e($srcLogo) ?>" alt="Logo Pemkot Surabaya" class="h-full w-full object-contain">
                        <?php else: ?>
                            <span class="grid h-full w-full place-items-center rounded-lg bg-emas text-xs font-extrabold text-navy">SBY</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-white">Dispendukcapil Kota Surabaya</p>
                        <p class="text-xs text-slate-400">Pemerintah Kota Surabaya</p>
                    </div>
                </div>
                <p class="mt-3 text-xs leading-relaxed text-slate-400">Gedung Siola Lt. 1, Jl. Tunjungan No. 1-3, Genteng, Kec. Genteng, Kota Surabaya, Jawa Timur 60275.</p>
            </div>
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-emas-light">Jam Operasional Layanan</h3>
                <ul class="mt-3 space-y-1.5 text-xs text-slate-400">
                    <li class="flex justify-between"><span>Senin – Kamis</span><span class="font-medium text-slate-200">07.30 – 16.00 WIB</span></li>
                    <li class="flex justify-between"><span>Jumat</span><span class="font-medium text-slate-200">07.30 – 15.30 WIB</span></li>
                    <li class="flex justify-between"><span>Layanan Daring</span><span class="font-semibold text-emerald-400">24 Jam Non-Stop</span></li>
                </ul>
            </div>
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-emas-light">Keterangan Sistem</h3>
                <p class="mt-3 rounded-xl border border-white/10 bg-white/5 p-3 text-xs leading-relaxed text-slate-300">
                    Proyek akademik Sistem Informasi Layanan Dispendukcapil, <strong>bukan situs resmi Pemkot Surabaya</strong>.
                </p>
            </div>
        </div>
        <div class="mt-8 flex flex-col items-center justify-between gap-2 border-t border-white/10 pt-6 text-xs text-slate-500 sm:flex-row">
            <p>&copy; <?= date('Y') ?> Sistem Informasi Layanan Dispendukcapil Kota Surabaya.</p>
            <p class="text-slate-400">Surabaya Hebat • Melayani Dengan Sepenuh Hati</p>
        </div>
    </div>
</footer>

<script>
    (function() {
        const el = document.getElementById('jam-surabaya');
        if (!el) return;
        const updateWaktu = () => {
            const now = new Date();
            const opsi = { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' };
            el.textContent = 'Surabaya • ' + now.toLocaleDateString('id-ID', opsi) + ' WIB';
        };
        updateWaktu();
        setInterval(updateWaktu, 30000);
    })();
</script>
</body>
</html>
