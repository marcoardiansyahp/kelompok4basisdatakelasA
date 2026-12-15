<?php
declare(strict_types=1);

/* =========================================================================
   1. KONFIGURASI DASAR & KONEKSI DATABASE
   ========================================================================= */
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$DB_HOST = getenv('DB_HOST') ?: 'localhost';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';
$DB_NAME = getenv('DB_NAME') ?: 'kelompok_4_dispendukcapil_revisi';

try {
    $koneksi = mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    mysqli_set_charset($koneksi, 'utf8mb4');
} catch (mysqli_sql_exception $ex) {
    error_log($ex->getMessage());
    http_response_code(503);
    exit('Layanan sedang tidak tersedia (koneksi database gagal). Periksa konfigurasi database.');
}

// Akun Super Admin bawaan
$ADMIN_AUTH = [
    'username'      => 'admin',
    'password_hash' => '$2y$10$BZLtlpr3vsKJxAINZDgFZOIcTPtO80Sa8P9B3r80GcBzmWgpCzzgu',
];

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

/* =========================================================================
   2. DEFINISI SKEMA 9 TABEL (MASTER & TRANSAKSI)
   ========================================================================= */
$refPetugas    = 'SELECT id_petugas v, nama_petugas t FROM petugas_verifikator ORDER BY nama_petugas';
$refLayanan    = 'SELECT id_layanan v, nama_layanan t FROM jenis_layanan ORDER BY nama_layanan';
$refBerkas     = 'SELECT id_berkas v, nama_berkas t FROM berkas_syarat ORDER BY id_berkas';
$refPenduduk   = "SELECT nik v, CONCAT(nik,' - ',nama_lengkap) t FROM penduduk ORDER BY nama_lengkap";
$refKK         = "SELECT no_kk v, CONCAT(no_kk,' - ',alamat) t FROM kartu_keluarga ORDER BY no_kk";
$refWilayah    = "SELECT id_wilayah v, CONCAT(kecamatan,' / ',desa) t FROM wilayah ORDER BY kecamatan";
$refPermohonan = "SELECT p.id_permohonan v, CONCAT('#',p.id_permohonan,' - ',d.nama_lengkap,' (',j.nama_layanan,')') t
                  FROM permohonan_layanan p JOIN penduduk d USING(nik) JOIN jenis_layanan j USING(id_layanan)
                  ORDER BY p.id_permohonan DESC";

$TABEL = [
    'permohonan_layanan' => [
        'label' => 'Permohonan Layanan', 'grup' => 'Pelayanan', 'pk' => ['id_permohonan'], 'auto' => true,
        'sql' => 'SELECT p.*, d.nama_lengkap, j.nama_layanan, t.nama_petugas,
                  (SELECT COUNT(*) FROM permohonan_berkas pb WHERE pb.id_permohonan = p.id_permohonan) AS jml_berkas,
                  (SELECT COUNT(*) FROM permohonan_berkas pb WHERE pb.id_permohonan = p.id_permohonan AND pb.status_verifikasi = \'Tidak Valid\') AS jml_tolak_berkas
                  FROM permohonan_layanan p JOIN penduduk d USING(nik)
                  JOIN jenis_layanan j USING(id_layanan) JOIN petugas_verifikator t USING(id_petugas)',
        'urut' => 'id_permohonan DESC',
        'daftar' => ['id_permohonan' => 'ID', 'nama_lengkap' => 'Pemohon', 'nik' => 'NIK', 'nama_layanan' => 'Layanan',
                     'nama_petugas' => 'Petugas', 'tgl_ajuan' => 'Diajukan', 'tgl_selesai' => 'Selesai', 'status' => 'Status'],
        'kolom' => [
            'nik'         => ['label' => 'Pemohon', 'ref' => $refPenduduk],
            'id_layanan'  => ['label' => 'Jenis Layanan', 'ref' => $refLayanan],
            'id_petugas'  => ['label' => 'Petugas', 'ref' => $refPetugas],
            'tgl_ajuan'   => ['label' => 'Tanggal Ajuan', 'tipe' => 'date'],
            'tgl_selesai' => ['label' => 'Tanggal Selesai', 'tipe' => 'date', 'opsional' => true],
            'status'      => ['label' => 'Status', 'enum' => ['Diajukan', 'Diverifikasi', 'Ditolak', 'Dicetak']],
        ],
    ],
    'permohonan_berkas' => [
        'label' => 'Berkas Permohonan', 'grup' => 'Pelayanan', 'pk' => ['id_permohonan', 'id_berkas'], 'auto' => false,
        'sql' => 'SELECT pb.*, b.nama_berkas, d.nama_lengkap FROM permohonan_berkas pb
                  JOIN berkas_syarat b USING(id_berkas) JOIN permohonan_layanan p USING(id_permohonan)
                  JOIN penduduk d USING(nik)',
        'urut' => 'id_permohonan DESC, id_berkas',
        'daftar' => ['id_permohonan' => 'ID', 'nama_lengkap' => 'Pemohon', 'nama_berkas' => 'Berkas',
                     'file_path' => 'Lokasi File', 'tgl_upload' => 'Unggah', 'status_verifikasi' => 'Verifikasi'],
        'kolom' => [
            'id_permohonan'     => ['label' => 'Permohonan', 'ref' => $refPermohonan],
            'id_berkas'         => ['label' => 'Jenis Berkas', 'ref' => $refBerkas],
            'file_path'         => ['label' => 'Lokasi File', 'max' => 150],
            'tgl_upload'        => ['label' => 'Tanggal Unggah', 'tipe' => 'date'],
            'status_verifikasi' => ['label' => 'Status Verifikasi', 'enum' => ['Menunggu', 'Valid', 'Tidak Valid']],
        ],
    ],
    'penduduk' => [
        'label' => 'Penduduk', 'grup' => 'Kependudukan', 'pk' => ['nik'], 'auto' => false,
        'sql' => "SELECT p.*, CONCAT(p.tempat_lahir, ', ', p.tgl_lahir) AS ttl FROM penduduk p",
        'urut' => 'nama_lengkap',
        'daftar' => ['nik' => 'NIK', 'nama_lengkap' => 'Nama', 'no_kk' => 'No. KK', 'ttl' => 'Tempat, Tgl Lahir',
                     'jenis_kelamin' => 'L/P', 'pekerjaan' => 'Pekerjaan', 'status_hubungan' => 'Hubungan'],
        'kolom' => [
            'nik'             => ['label' => 'NIK', 'digit' => 16],
            'no_kk'           => ['label' => 'Kartu Keluarga', 'ref' => $refKK],
            'nama_lengkap'    => ['label' => 'Nama Lengkap', 'max' => 80],
            'tempat_lahir'    => ['label' => 'Tempat Lahir', 'max' => 50],
            'tgl_lahir'       => ['label' => 'Tanggal Lahir', 'tipe' => 'date'],
            'jenis_kelamin'   => ['label' => 'Jenis Kelamin', 'enum' => ['L', 'P']],
            'pekerjaan'       => ['label' => 'Pekerjaan', 'max' => 50, 'opsional' => true],
            'status_hubungan' => ['label' => 'Status Hubungan', 'enum' => ['Kepala Keluarga', 'Istri', 'Anak', 'Famili Lain']],
        ],
    ],
    'kartu_keluarga' => [
        'label' => 'Kartu Keluarga', 'grup' => 'Kependudukan', 'pk' => ['no_kk'], 'auto' => false,
        'sql' => "SELECT k.*, w.kecamatan, w.desa,
                  (SELECT p.nama_lengkap FROM penduduk p WHERE p.no_kk = k.no_kk AND p.status_hubungan = 'Kepala Keluarga' LIMIT 1) AS kepala_keluarga,
                  (SELECT COUNT(*) FROM penduduk p WHERE p.no_kk = k.no_kk) AS jml_anggota,
                  (SELECT GROUP_CONCAT(CONCAT(p.nama_lengkap, ' ', p.nik) SEPARATOR ' ') FROM penduduk p WHERE p.no_kk = k.no_kk) AS semua_anggota
                  FROM kartu_keluarga k JOIN wilayah w USING(id_wilayah)",
        'urut' => 'no_kk',
        'daftar' => ['no_kk' => 'No. KK', 'kepala_keluarga' => 'Kepala Keluarga', 'jml_anggota' => 'Anggota',
                     'alamat' => 'Alamat', 'kecamatan' => 'Wilayah', 'tgl_terbit' => 'Terbit'],
        'cari_ekstra' => ['semua_anggota', 'desa', 'rt', 'rw'],
        'kolom' => [
            'no_kk'      => ['label' => 'Nomor KK', 'digit' => 16],
            'alamat'     => ['label' => 'Alamat', 'max' => 150],
            'rt'         => ['label' => 'RT (3 digit)', 'digit' => 3],
            'rw'         => ['label' => 'RW (3 digit)', 'digit' => 3],
            'kode_pos'   => ['label' => 'Kode Pos', 'digit' => 5, 'opsional' => true],
            'tgl_terbit' => ['label' => 'Tanggal Terbit', 'tipe' => 'date'],
            'id_wilayah' => ['label' => 'Wilayah', 'ref' => $refWilayah],
        ],
    ],
    'wilayah' => [
        'label' => 'Wilayah', 'grup' => 'Kependudukan', 'pk' => ['id_wilayah'], 'auto' => true,
        'sql' => 'SELECT * FROM wilayah', 'urut' => 'id_wilayah',
        'daftar' => ['id_wilayah' => 'ID', 'kecamatan' => 'Kecamatan', 'desa' => 'Kelurahan/Desa'],
        'kolom' => [
            'kecamatan' => ['label' => 'Kecamatan', 'max' => 50],
            'desa'      => ['label' => 'Kelurahan/Desa', 'max' => 50],
        ],
    ],
    'jenis_layanan' => [
        'label' => 'Jenis Layanan', 'grup' => 'Master Layanan', 'pk' => ['id_layanan'], 'auto' => true,
        'sql' => 'SELECT * FROM jenis_layanan', 'urut' => 'id_layanan',
        'daftar' => ['id_layanan' => 'ID', 'nama_layanan' => 'Nama Layanan', 'estimasi_hari' => 'Estimasi (hari)'],
        'kolom' => [
            'nama_layanan'  => ['label' => 'Nama Layanan', 'max' => 60],
            'estimasi_hari' => ['label' => 'Estimasi Hari', 'tipe' => 'number'],
        ],
    ],
    'berkas_syarat' => [
        'label' => 'Berkas Persyaratan', 'grup' => 'Master Layanan', 'pk' => ['id_berkas'], 'auto' => true,
        'sql' => 'SELECT * FROM berkas_syarat', 'urut' => 'id_berkas',
        'daftar' => ['id_berkas' => 'ID', 'nama_berkas' => 'Nama Berkas'],
        'kolom' => ['nama_berkas' => ['label' => 'Nama Berkas', 'max' => 80]],
    ],
    'syarat_layanan' => [
        'label' => 'Syarat Layanan', 'grup' => 'Master Layanan', 'pk' => ['id_layanan', 'id_berkas'], 'auto' => false,
        'sql' => 'SELECT s.*, j.nama_layanan, b.nama_berkas FROM syarat_layanan s
                  JOIN jenis_layanan j USING(id_layanan) JOIN berkas_syarat b USING(id_berkas)',
        'urut' => 'id_layanan, id_berkas',
        'daftar' => ['nama_layanan' => 'Layanan', 'nama_berkas' => 'Berkas Wajib'],
        'kolom' => [
            'id_layanan' => ['label' => 'Jenis Layanan', 'ref' => $refLayanan],
            'id_berkas'  => ['label' => 'Berkas Wajib', 'ref' => $refBerkas],
        ],
    ],
    'petugas_verifikator' => [
        'label' => 'Petugas Verifikator', 'grup' => 'Master Layanan', 'pk' => ['id_petugas'], 'auto' => true,
        'sql' => 'SELECT * FROM petugas_verifikator', 'urut' => 'id_petugas',
        'daftar' => ['id_petugas' => 'ID', 'nip' => 'NIP', 'nama_petugas' => 'Nama', 'jabatan' => 'Jabatan', 'username' => 'Username'],
        'kolom' => [
            'nip'           => ['label' => 'NIP (18 digit)', 'digit' => 18],
            'nama_petugas'  => ['label' => 'Nama Petugas', 'max' => 80],
            'jabatan'       => ['label' => 'Jabatan', 'max' => 50],
            'username'      => ['label' => 'Username Login', 'max' => 50],
            'password_hash' => ['label' => 'Password Baru (kosongkan jika tetap)', 'tipe' => 'password', 'opsional' => true],
        ],
    ],
];

/* =========================================================================
   3. FUNGSI PEMBANTU & HANDLER AKSI (DATABASE, KEAMANAN, CRUD, UNGGAH)
   ========================================================================= */
function e($nilai): string {
    return htmlspecialchars((string) $nilai, ENT_QUOTES, 'UTF-8');
}

function q(string $sql, array $param = []) {
    global $koneksi;
    $stmt = mysqli_prepare($koneksi, $sql);
    if ($param) {
        mysqli_stmt_bind_param($stmt, str_repeat('s', count($param)), ...array_values($param));
    }
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

function semua(string $sql, array $param = []): array {
    return mysqli_fetch_all(q($sql, $param), MYSQLI_ASSOC);
}

function satu(string $sql, array $param = []): ?array {
    return mysqli_fetch_assoc(q($sql, $param));
}

function input(string $kunci, string $default = ''): string {
    return is_string($_POST[$kunci] ?? null) ? trim($_POST[$kunci]) : $default;
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function flash(string $tipe, string $pesan): void {
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function alihkan(string $url): never {
    header("Location: $url");
    exit;
}

function samarkan(string $nama): string {
    return implode(' ', array_map(
        fn($k) => mb_substr($k, 0, 1) . str_repeat('*', max(mb_strlen($k) - 1, 0)),
        explode(' ', $nama)
    ));
}

function samarkan_nik(string $nik): string {
    return strlen($nik) === 16 ? substr($nik, 0, 6) . '••••••' . substr($nik, -4) : $nik;
}

function badge(string $status): string {
    [$warna, $ikon] = match ($status) {
        'Dicetak', 'Valid'       => ['bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30', '✔'],
        'Kepala Keluarga'        => ['bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30', '👨'],
        'Diverifikasi'           => ['bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20 dark:bg-sky-500/15 dark:text-sky-300 dark:ring-sky-500/30', '🔍'],
        'Istri'                  => ['bg-pink-50 text-pink-700 ring-1 ring-inset ring-pink-600/20 dark:bg-pink-500/15 dark:text-pink-300 dark:ring-pink-500/30', '👩'],
        'Ditolak', 'Tidak Valid' => ['bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-500/30', '✖'],
        'Anak'                   => ['bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-600/20 dark:bg-violet-500/15 dark:text-violet-300 dark:ring-violet-500/30', '🧒'],
        'Famili Lain'            => ['bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-600/20 dark:bg-slate-700/40 dark:text-slate-300 dark:ring-slate-500/30', '🧑'],
        default                  => ['bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30', '⏳'],
    };
    return '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-semibold tracking-tight ' . $warna . '"><span aria-hidden="true">' . $ikon . '</span>' . e($status) . '</span>';
}

function aksi_cepat(array $r, string $asal = ''): void {
    if ($r['status'] === 'Dicetak') {
        echo '<a href="index.php?cetak_dokumen=' . (int)$r['id_permohonan'] . '" target="_blank" rel="noopener" class="inline-flex items-center gap-1 whitespace-nowrap rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700" title="Cetak Output Dokumen Layanan">🖨️ Output</a>';
        return;
    }
    $pilihan = ['Diajukan' => ['Diverifikasi', 'Ditolak'], 'Diverifikasi' => ['Dicetak', 'Ditolak']][$r['status']] ?? [];
    if (!$pilihan) return;
    echo '<form method="post" class="inline-flex items-center gap-1">' . csrf_field()
       . '<input type="hidden" name="aksi" value="status"><input type="hidden" name="asal" value="' . e($asal) . '"><input type="hidden" name="id" value="' . e($r['id_permohonan']) . '">';
    foreach ($pilihan as $p) {
        [$teks, $warna] = [
            'Diverifikasi' => ['🔍 Verifikasi', 'bg-sky-600 hover:bg-sky-700 shadow-sky-600/20'],
            'Dicetak'      => ['🖨️ Cetak', 'bg-emerald-600 hover:bg-emerald-700 shadow-emerald-600/20'],
            'Ditolak'      => ['✖ Tolak', 'bg-rose-600 hover:bg-rose-700 shadow-rose-600/20']
        ][$p];
        echo '<button name="status" value="' . $p . '" title="' . $teks . '" aria-label="' . $teks . '" data-konfirmasi="Ubah status permohonan #' . e($r['id_permohonan']) . ' menjadi ' . $p . '?" class="whitespace-nowrap rounded-lg px-2 py-1 text-xs font-semibold text-white shadow-sm transition-all duration-150 hover:-translate-y-0.5 active:translate-y-0 ' . $warna . '">' . ($asal === 'dashboard' ? $teks : mb_substr($teks, 0, mb_strpos($teks, ' '))) . '</button>';
    }
    echo '</form>';
}

function grafik_batang(array $data, string $gradasi): void {
    $maks = max([1, ...array_column($data, 'n')]);
    foreach ($data as $i => $d) {
        echo '<div class="mb-3"><div class="mb-1 flex justify-between text-sm"><span>' . e($d['label']) . '</span><b>' . (int) $d['n'] . '</b></div>'
           . '<div class="h-3 rounded-full bg-slate-100 dark:bg-slate-800"><div class="batang h-full rounded-full bg-gradient-to-r ' . $gradasi . '" style="width:' . round($d['n'] / $maks * 100) . '%;animation-delay:' . $i * 100 . 'ms"></div></div></div>';
    }
}

/* --- Handler Login Multi-Akun Verifikator & Super Admin --- */
function handler_login(array $auth): never {
    $user = input('username');
    $pass = $_POST['password'] ?? '';

    if ($user === $auth['username'] && password_verify($pass, $auth['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin']        = true;
        $_SESSION['id_petugas']   = null;
        $_SESSION['nama_petugas'] = 'Super Admin';
        $_SESSION['jabatan']      = 'Administrator Sistem';
        flash('sukses', 'Selamat datang kembali, Super Admin!');
        alihkan('index.php?page=dashboard');
    }

    $petugas = satu('SELECT id_petugas, nama_petugas, jabatan, password_hash FROM petugas_verifikator WHERE username = ?', [$user]);
    if ($petugas && password_verify($pass, $petugas['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin']        = true;
        $_SESSION['id_petugas']   = (int) $petugas['id_petugas'];
        $_SESSION['nama_petugas'] = $petugas['nama_petugas'];
        $_SESSION['jabatan']      = $petugas['jabatan'];
        flash('sukses', 'Selamat datang, ' . $petugas['nama_petugas'] . '!');
        alihkan('index.php?page=dashboard');
    }

    flash('gagal', 'Username atau password salah.');
    alihkan('index.php?page=login');
}

/* --- Handler Pengajuan Mandiri Warga --- */
function handler_ajukan(): never {
    global $koneksi;
    $nik       = input('nik');
    $tgl_lahir = input('tgl_lahir');
    $idLayanan = (int) input('id_layanan');

    $penduduk = satu('SELECT nik FROM penduduk WHERE nik = ? AND tgl_lahir = ?', [$nik, $tgl_lahir]);
    if (!$penduduk) {
        flash('gagal', 'NIK dan Tanggal Lahir tidak cocok dengan data kependudukan.');
        alihkan('index.php?page=beranda');
    }

    $layanan = satu('SELECT id_layanan FROM jenis_layanan WHERE id_layanan = ?', [$idLayanan]);
    if (!$layanan) {
        flash('gagal', 'Jenis layanan tidak valid.');
        alihkan('index.php?page=beranda');
    }

    $aktif = satu("SELECT id_permohonan FROM permohonan_layanan WHERE nik = ? AND id_layanan = ? AND status IN ('Diajukan','Diverifikasi')", [$nik, $idLayanan]);
    if ($aktif) {
        flash('gagal', 'Anda masih memiliki permohonan aktif (#' . $aktif['id_permohonan'] . ') untuk layanan ini.');
        alihkan('index.php?page=beranda');
    }

    $petugas = satu("SELECT t.id_petugas FROM petugas_verifikator t
                     LEFT JOIN permohonan_layanan p ON p.id_petugas = t.id_petugas AND p.status IN ('Diajukan','Diverifikasi')
                     GROUP BY t.id_petugas ORDER BY COUNT(p.id_permohonan) ASC, RAND() LIMIT 1");
    if (!$petugas) {
        flash('gagal', 'Belum ada petugas verifikator yang terdaftar di sistem.');
        alihkan('index.php?page=beranda');
    }

    $syarat = semua('SELECT id_berkas FROM syarat_layanan WHERE id_layanan = ?', [$idLayanan]);
    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $berkasSiap = [];
    foreach ($syarat as $s) {
        $idB = $s['id_berkas'];
        if (empty($_FILES['berkas']['name'][$idB]) || $_FILES['berkas']['error'][$idB] !== UPLOAD_ERR_OK) {
            flash('gagal', 'Semua berkas persyaratan wajib diunggah dengan benar.');
            alihkan('index.php?page=beranda');
        }
        if ($_FILES['berkas']['size'][$idB] > 2 * 1024 * 1024) {
            flash('gagal', 'Ukuran berkas maksimal 2 MB.');
            alihkan('index.php?page=beranda');
        }
        $ext = strtolower(pathinfo($_FILES['berkas']['name'][$idB], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            flash('gagal', 'Format berkas harus PDF, JPG, atau PNG.');
            alihkan('index.php?page=beranda');
        }
        $namaFile = date('Ymd_His') . "_{$nik}_{$idB}_" . bin2hex(random_bytes(4)) . ".{$ext}";
        $berkasSiap[$idB] = ['tmp' => $_FILES['berkas']['tmp_name'][$idB], 'dest' => $uploadDir . '/' . $namaFile, 'rel' => 'uploads/' . $namaFile];
    }

    mysqli_begin_transaction($koneksi);
    try {
        q("INSERT INTO permohonan_layanan (nik, id_layanan, id_petugas, tgl_ajuan, status) VALUES (?, ?, ?, CURDATE(), 'Diajukan')",
          [$nik, $idLayanan, $petugas['id_petugas']]);
        $idPermohonan = mysqli_insert_id($koneksi);

        foreach ($berkasSiap as $idB => $f) {
            if (!move_uploaded_file($f['tmp'], $f['dest'])) {
                throw new RuntimeException('Gagal menyimpan file unggahan.');
            }
            q("INSERT INTO permohonan_berkas (id_permohonan, id_berkas, file_path, tgl_upload, status_verifikasi) VALUES (?, ?, ?, CURDATE(), 'Menunggu')",
              [$idPermohonan, $idB, $f['rel']]);
        }
        mysqli_commit($koneksi);
        $_SESSION['tiket'] = $idPermohonan;
        flash('sukses', 'Permohonan berhasil dikirim! Simpan atau cetak tiket bukti Anda.');
    } catch (Throwable $e) {
        mysqli_rollback($koneksi);
        flash('gagal', 'Gagal memproses permohonan: ' . $e->getMessage());
    }
    alihkan('index.php?page=beranda#tiket');
}

/* --- Handler Revisi Berkas Tidak Valid oleh Warga Tanpa Ajukan Ulang --- */
function handler_revisi_berkas(): never {
    $idP       = (int) input('id_permohonan');
    $idB       = (int) input('id_berkas');
    $nik       = input('nik');
    $tglLahir  = input('tgl_lahir');
    $kataLacak = input('kata_lacak') ?: (string) $idP;

    $cek = satu("SELECT pb.file_path, p.status
                 FROM permohonan_berkas pb
                 JOIN permohonan_layanan p USING(id_permohonan)
                 JOIN penduduk d USING(nik)
                 WHERE pb.id_permohonan = ? AND pb.id_berkas = ?
                   AND pb.status_verifikasi = 'Tidak Valid'
                   AND p.status IN ('Diajukan', 'Diverifikasi')
                   AND p.nik = ? AND d.tgl_lahir = ?",
                [$idP, $idB, $nik, $tglLahir]);

    if (!$cek) {
        $_SESSION['lacak_kata'] = $kataLacak;
        flash('gagal', 'Verifikasi NIK/Tanggal Lahir gagal atau berkas tersebut tidak berstatus Tidak Valid.');
        alihkan('index.php?page=beranda#hasil');
    }

    if (empty($_FILES['berkas_revisi']['name']) || $_FILES['berkas_revisi']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['lacak_kata'] = $kataLacak;
        flash('gagal', 'Pilih file dokumen pengganti terlebih dahulu.');
        alihkan('index.php?page=beranda#hasil');
    }

    if ($_FILES['berkas_revisi']['size'] > 2 * 1024 * 1024) {
        $_SESSION['lacak_kata'] = $kataLacak;
        flash('gagal', 'Ukuran berkas maksimal 2 MB.');
        alihkan('index.php?page=beranda#hasil');
    }

    $ext = strtolower(pathinfo($_FILES['berkas_revisi']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
        $_SESSION['lacak_kata'] = $kataLacak;
        flash('gagal', 'Format berkas harus PDF, JPG, atau PNG.');
        alihkan('index.php?page=beranda#hasil');
    }

    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $namaFile = date('Ymd_His') . "_{$nik}_{$idB}_rev_" . bin2hex(random_bytes(4)) . ".{$ext}";
    $dest     = $uploadDir . '/' . $namaFile;
    $relPath  = 'uploads/' . $namaFile;

    if (!move_uploaded_file($_FILES['berkas_revisi']['tmp_name'], $dest)) {
        $_SESSION['lacak_kata'] = $kataLacak;
        flash('gagal', 'Gagal menyimpan file revisi ke server.');
        alihkan('index.php?page=beranda#hasil');
    }

    $oldFull = realpath(__DIR__ . '/' . $cek['file_path']);
    if ($oldFull && str_starts_with($oldFull, realpath($uploadDir) ?: '') && is_file($oldFull)) {
        @unlink($oldFull);
    }

    q("UPDATE permohonan_berkas SET file_path = ?, tgl_upload = CURDATE(), status_verifikasi = 'Menunggu'
       WHERE id_permohonan = ? AND id_berkas = ?", [$relPath, $idP, $idB]);

    q("UPDATE permohonan_layanan SET status = 'Diajukan' WHERE id_permohonan = ?", [$idP]);

    $_SESSION['lacak_kata'] = $kataLacak;
    flash('sukses', 'Dokumen revisi berhasil diunggah ulang! Antrean Anda tetap berjalan tanpa pengajuan baru.');
    alihkan('index.php?page=beranda#hasil');
}

/* --- Handler Otorisasi Warga untuk Cetak Output Dokumen Resmi --- */
function handler_otorisasi_cetak(): never {
    $idP       = (int) input('id_permohonan');
    $nik       = input('nik');
    $tglLahir  = input('tgl_lahir');
    $kataLacak = input('kata_lacak') ?: (string) $idP;

    $cek = satu("SELECT p.id_permohonan
                 FROM permohonan_layanan p
                 JOIN penduduk d USING(nik)
                 WHERE p.id_permohonan = ? AND p.status = 'Dicetak'
                   AND p.nik = ? AND d.tgl_lahir = ?",
                [$idP, $nik, $tglLahir]);

    if (!$cek) {
        $_SESSION['lacak_kata'] = $kataLacak;
        flash('gagal', 'Verifikasi NIK dan Tanggal Lahir gagal. Pastikan data identitas sesuai.');
        alihkan('index.php?page=beranda#hasil');
    }

    $_SESSION['izin_cetak'] ??= [];
    $_SESSION['izin_cetak'][$idP] = true;
    alihkan('index.php?cetak_dokumen=' . $idP);
}

/* --- Handler CRUD 9 Tabel Admin --- */
function handler_crud(string $tabel, array $def, string $aksi): never {
    $kunci = is_array($_POST['kunci'] ?? null) ? $_POST['kunci'] : [];
    try {
        if ($aksi === 'delete') {
            $w = []; $p = [];
            foreach ($def['pk'] as $pk) { $w[] = "`$pk` = ?"; $p[] = (string) ($kunci[$pk] ?? ''); }
            q("DELETE FROM `$tabel` WHERE " . implode(' AND ', $w), $p);
            flash('sukses', 'Data berhasil dihapus.');
            alihkan("index.php?page=$tabel");
        }

        $kolom = []; $nilai = [];
        foreach ($def['kolom'] as $nama => $k) {
            if ($aksi === 'update' && !$def['auto'] && in_array($nama, $def['pk'], true)) continue;
            $val = ($nama === 'password_hash') ? ($_POST[$nama] ?? '') : input($nama);

            if ($tabel === 'petugas_verifikator' && $nama === 'password_hash') {
                if ($val === '' && $aksi === 'update') continue;
                if ($val === '' && $aksi === 'create') {
                    flash('gagal', 'Password wajib diisi untuk petugas verifikator baru.');
                    alihkan("index.php?page=$tabel&tambah=1");
                }
                $val = password_hash($val, PASSWORD_DEFAULT);
            }

            $kolom[] = $nama;
            $nilai[] = ($val === '' && !empty($k['opsional'])) ? null : $val;
        }

        if ($aksi === 'create') {
            $placeholders = implode(', ', array_fill(0, count($kolom), '?'));
            $colsSql = implode(', ', array_map(fn($c) => "`$c`", $kolom));
            q("INSERT INTO `$tabel` ($colsSql) VALUES ($placeholders)", $nilai);
            flash('sukses', 'Data baru berhasil ditambahkan.');
        } elseif ($aksi === 'update') {
            $setSql = implode(', ', array_map(fn($c) => "`$c` = ?", $kolom));
            $w = []; $p = [];
            foreach ($def['pk'] as $pk) { $w[] = "`$pk` = ?"; $p[] = (string) ($kunci[$pk] ?? ''); }
            q("UPDATE `$tabel` SET $setSql WHERE " . implode(' AND ', $w), [...$nilai, ...$p]);
            flash('sukses', 'Perubahan data berhasil disimpan.');
        }
        alihkan("index.php?page=$tabel");
    } catch (mysqli_sql_exception $ex) {
        $_SESSION['lama'] = $_POST;
        flash('gagal', 'Gagal menyimpan data (periksa duplikasi NIP/Username/Kunci atau relasi data).');
        $qEdit = $aksi === 'update' ? '&' . http_build_query(['ubah' => $kunci]) : '&tambah=1';
        alihkan("index.php?page=$tabel$qEdit");
    }
}

/* --- Handler Ubah Status Cepat Permohonan & Sinkronisasi Berkas --- */
function handler_status(): never {
    $id             = (int) input('id');
    $status         = input('status');
    $asal           = input('asal');
    $idPetugasLogin = $_SESSION['id_petugas'] ?? null;

    if (in_array($status, ['Diverifikasi', 'Dicetak', 'Ditolak'], true)) {
        $tglSelesai = in_array($status, ['Dicetak', 'Ditolak'], true) ? date('Y-m-d') : null;
        if ($idPetugasLogin) {
            q('UPDATE permohonan_layanan SET status = ?, tgl_selesai = ?, id_petugas = ? WHERE id_permohonan = ?',
              [$status, $tglSelesai, $idPetugasLogin, $id]);
        } else {
            q('UPDATE permohonan_layanan SET status = ?, tgl_selesai = ? WHERE id_permohonan = ?',
              [$status, $tglSelesai, $id]);
        }

        if ($status === 'Ditolak') {
            q("UPDATE permohonan_berkas SET status_verifikasi = 'Tidak Valid' WHERE id_permohonan = ? AND status_verifikasi = 'Menunggu'", [$id]);
        } elseif ($status === 'Dicetak') {
            q("UPDATE permohonan_berkas SET status_verifikasi = 'Valid' WHERE id_permohonan = ? AND status_verifikasi = 'Menunggu'", [$id]);
        }

        flash('sukses', "Status permohonan #$id diubah menjadi $status.");
    }
    alihkan($asal === 'dashboard' ? 'index.php?page=dashboard' : 'index.php?page=permohonan_layanan');
}

/* --- Handler Verifikasi Berkas Langsung dari Modal Permohonan --- */
function handler_verifikasi_berkas(): never {
    $idP    = (int) input('id_permohonan');
    $idB    = (int) input('id_berkas');
    $status = input('status_verifikasi');
    $balik  = input('balik') ?: "index.php?page=permohonan_layanan&berkas=$idP";

    if (in_array($status, ['Valid', 'Tidak Valid', 'Menunggu'], true)) {
        q('UPDATE permohonan_berkas SET status_verifikasi = ? WHERE id_permohonan = ? AND id_berkas = ?',
          [$status, $idP, $idB]);

        if ($status === 'Tidak Valid') {
            q("UPDATE permohonan_layanan SET status = 'Diajukan' WHERE id_permohonan = ? AND status = 'Diverifikasi'", [$idP]);
            flash('sukses', 'Berkas ditandai Tidak Valid. Warga dapat langsung mengunggah ulang berkas tersebut lewat Lacak Status tanpa mengajukan ulang.');
        } else {
            flash('sukses', "Status berkas diperbarui menjadi $status.");
        }
    }
    alihkan($balik);
}

/* --- Handler Unduh / Lihat Berkas Unggahan --- */
function unduh_berkas(string $kode): never {
    [$idP, $idB] = array_pad(explode('-', $kode, 2), 2, '');
    $row = satu('SELECT file_path FROM permohonan_berkas WHERE id_permohonan = ? AND id_berkas = ?', [$idP, $idB]);
    $fullPath = $row ? realpath(__DIR__ . '/' . $row['file_path']) : false;
    if (!$fullPath || !str_starts_with($fullPath, realpath(__DIR__ . '/uploads') ?: '') || !is_file($fullPath)) {
        http_response_code(404);
        exit('Berkas tidak ditemukan.');
    }
    header('Content-Type: ' . (mime_content_type($fullPath) ?: 'application/octet-stream'));
    header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
    readfile($fullPath);
    exit;
}

/* --- Handler Ekspor CSV --- */
function ekspor_csv(string $page, array $def): never {
    $rows = semua("SELECT * FROM ({$def['sql']}) x ORDER BY {$def['urut']}");
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"{$page}_" . date('Ymd') . ".csv\"");
    $out = fopen('php://output', 'w');
    fputcsv($out, array_values($def['daftar']));
    foreach ($rows as $r) {
        fputcsv($out, array_map(fn($k) => $r[$k] ?? '', array_keys($def['daftar'])));
    }
    fclose($out);
    exit;
}

/* =========================================================================
   4. ROUTING & PEMROSESAN REQUEST (POST / GET)
   ========================================================================= */
$page  = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'beranda';
$admin = !empty($_SESSION['admin']);
$lacak = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash('gagal', 'Total ukuran berkas melebihi batas server. Perkecil ukuran berkas (maksimal 2 MB per berkas).');
    alihkan('index.php?page=beranda');
}

if (isset($_GET['unduh'])) {
    if (!$admin) alihkan('index.php?page=login');
    unduh_berkas((string) $_GET['unduh']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], input('csrf'))) {
        flash('gagal', 'Sesi formulir kedaluwarsa. Silakan ulangi.');
        alihkan('index.php?page=beranda');
    }
    $aksi = input('aksi');
    if ($aksi === 'login')           handler_login($ADMIN_AUTH);
    if ($aksi === 'ajukan')          handler_ajukan();
    if ($aksi === 'revisi_berkas')   handler_revisi_berkas();
    if ($aksi === 'otorisasi_cetak') handler_otorisasi_cetak();
    if ($aksi === 'logout')          { $_SESSION = []; session_regenerate_id(true); alihkan('index.php'); }
    if (in_array($aksi, ['create', 'update', 'delete'], true)) {
        if (!$admin) { http_response_code(403); exit('Akses ditolak.'); }
        $tabel = input('tabel');
        if (!isset($TABEL[$tabel])) { http_response_code(400); exit('Tabel tidak dikenal.'); }
        handler_crud($tabel, $TABEL[$tabel], $aksi);
    }
    if ($aksi === 'status') {
        if (!$admin) { http_response_code(403); exit('Akses ditolak.'); }
        handler_status();
    }
    if ($aksi === 'verifikasi_berkas') {
        if (!$admin) { http_response_code(403); exit('Akses ditolak.'); }
        handler_verifikasi_berkas();
    }
    if ($aksi !== 'lacak') { http_response_code(400); exit('Aksi tidak dikenal.'); }
}

$logoSby = glob(__DIR__ . '/assets/logo-surabaya.*')[0] ?? '';
$srcLogo = $logoSby ? 'assets/' . basename($logoSby) . '?v=' . filemtime($logoSby) : '';

/* =========================================================================
   4B. HALAMAN CETAK OUTPUT DOKUMEN SESUAI LAYANAN (?cetak_dokumen=ID)
   ========================================================================= */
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
}

if (isset($TABEL[$page]) || $page === 'dashboard') {
    if (!$admin) alihkan('index.php?page=login');
    $view = isset($TABEL[$page]) ? 'tabel' : 'dashboard';
    if ($view === 'tabel' && ($_GET['export'] ?? '') === 'csv') ekspor_csv($page, $TABEL[$page]);
} elseif ($page === 'login') {
    if ($admin) alihkan('index.php?page=dashboard');
    $view = 'login';
} else {
    $view = 'beranda';
    if ($page !== 'beranda') { http_response_code(404); $page = 'beranda'; }
}

$flash     = $_SESSION['flash'] ?? null;
$lama      = $_SESSION['lama'] ?? [];
$tiket     = $_SESSION['tiket'] ?? null;
$lacakAuto = $_SESSION['lacak_kata'] ?? null;
unset($_SESSION['flash'], $_SESSION['lama'], $_SESSION['tiket'], $_SESSION['lacak_kata']);

$panel = in_array($view, ['dashboard', 'tabel'], true);
$input = 'w-full rounded-xl border border-slate-300/90 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-navy focus:outline-none focus:ring-4 focus:ring-emas/30 dark:border-slate-700 dark:bg-slate-800/90 dark:text-slate-100';
$ikonTabel = [
    'permohonan_layanan'  => '📨', 'permohonan_berkas'   => '📎', 'penduduk'            => '👥',
    'kartu_keluarga'      => '🏠', 'wilayah'             => '🗺️', 'jenis_layanan'       => '🧩',
    'berkas_syarat'       => '📄', 'syarat_layanan'      => '✅', 'petugas_verifikator' => '🧑‍💼'
];
$v = fn($f) => file_exists(__DIR__ . '/' . $f) ? $f . '?v=' . filemtime(__DIR__ . '/' . $f) : $f;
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
        <?php if ($view === 'dashboard'):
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

        <?php elseif ($view === 'tabel'):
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
        </main>
    </div>

<?php elseif ($view === 'login'): ?>
    <main>
        <div class="latar-gerak relative grid min-h-[75vh] place-items-center overflow-hidden px-4 py-12">
            <span class="gelembung left-10 top-10 h-48 w-48 bg-emas"></span>
            <span class="gelembung bottom-10 right-10 h-64 w-64 bg-emerald-400" style="animation-delay:-4s"></span>
            <form method="post" class="masuk relative w-full max-w-sm space-y-4 rounded-3xl bg-white/95 p-7 shadow-2xl dark:bg-slate-900/95">
                <div class="melayang text-center text-5xl" aria-hidden="true">🔐</div>
                <div class="text-center">
                    <h1 class="text-xl font-extrabold">Masuk Petugas</h1>
                    <p class="mt-1 text-xs text-slate-500">Gunakan akun verifikator Anda</p>
                </div>
                <?= csrf_field() ?>
                <label class="block text-sm font-medium">Username<input name="username" required autofocus autocomplete="username" class="mt-1 <?= $input ?>"></label>
                <label class="block text-sm font-medium">Password
                    <span class="mt-1 flex gap-2">
                        <input type="password" name="password" required autocomplete="current-password" class="<?= $input ?>">
                        <button type="button" class="rounded-xl border px-3 dark:border-slate-600" aria-label="Tampilkan password"
                                onclick="const i=this.previousElementSibling;i.type=i.type==='password'?'text':'password'">👁️</button>
                    </span>
                </label>
                <button name="aksi" value="login" class="w-full rounded-xl bg-gradient-to-r from-navy to-blue-600 py-3 font-bold text-white transition hover:scale-[1.02]">Masuk</button>
            </form>
        </div>
    </main>

<?php else:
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