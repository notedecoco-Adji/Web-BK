<?php
session_start();
require_once 'koneksi.php';

if (!isset($_SESSION['role'], $_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$role        = $_SESSION['role'];
$userId      = (int)$_SESSION['user_id'];
$namaLengkap = $_SESSION['nama_lengkap'] ?? 'Pengguna';

function e($val) {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

function setFlash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// =========================================================================
// HANDLER POST REQUESTS (CRUD DATABASE UNTUK SEMUA ROLE)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---------------------------------------------------------------------
    // A. AKSI KHUSUS ADMIN & SUPER ADMIN
    // ---------------------------------------------------------------------
    if (in_array($role, ['admin', 'super_admin'], true)) {

        // 1. Tambah Data Siswa (+ Opsional Akun Login Otomatis)
        if ($action === 'tambah_siswa') {
            $nis            = trim($_POST['nis'] ?? '');
            $nama_siswa     = trim($_POST['nama_siswa'] ?? '');
            $id_kelas       = (int)($_POST['id_kelas'] ?? 0);
            $jenis_kelamin  = $_POST['jenis_kelamin'] ?? 'L';
            $nama_orang_tua = trim($_POST['nama_orang_tua'] ?? '-');
            $no_hp_ortu     = trim($_POST['no_hp_orang_tua'] ?? '-');
            $alamat         = trim($_POST['alamat'] ?? '');
            $total_poin     = (int)($_POST['total_poin'] ?? 100);
            $buat_akun      = isset($_POST['buat_akun']);

            if ($nis === '' || $nama_siswa === '' || $id_kelas <= 0) {
                setFlash('error', 'NIS, Nama Siswa, dan Kelas wajib diisi!');
            } else {
                try {
                    $pdo->beginTransaction();

                    $cekNis = $pdo->prepare("SELECT id_siswa FROM siswa WHERE nis = ?");
                    $cekNis->execute([$nis]);
                    if ($cekNis->fetch()) {
                        throw new Exception("NIS $nis sudah terdaftar di sistem!");
                    }

                    $newUserId = null;
                    if ($buat_akun) {
                        $cekUser = $pdo->prepare("SELECT id_user FROM users WHERE username = ?");
                        $cekUser->execute([$nis]);
                        if ($cekUser->fetch()) {
                            throw new Exception("Username $nis sudah dipakai akun lain!");
                        }
                        $defaultHash = password_hash('password', PASSWORD_BCRYPT);
                        $insUser = $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, role, status) VALUES (?, ?, ?, 'siswa', 'aktif')");
                        $insUser->execute([$nis, $defaultHash, $nama_siswa]);
                        $newUserId = (int)$pdo->lastInsertId();
                    }

                    $insSiswa = $pdo->prepare("INSERT INTO siswa (id_user, id_kelas, nis, nama_siswa, jenis_kelamin, nama_orang_tua, no_hp_orang_tua, alamat, total_poin) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $insSiswa->execute([$newUserId, $id_kelas, $nis, $nama_siswa, $jenis_kelamin, $nama_orang_tua ?: '-', $no_hp_ortu ?: '-', $alamat, $total_poin]);

                    $pdo->commit();
                    setFlash('success', "Data siswa $nama_siswa berhasil ditambahkan" . ($buat_akun ? " (Username: $nis, Password: password)." : "."));
                } catch (Exception $ex) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    setFlash('error', $ex->getMessage());
                }
            }
            header("Location: dashboard.php?tab=siswa");
            exit;
        }

        // 2. Edit Data Siswa
        if ($action === 'edit_siswa') {
            $id_siswa       = (int)($_POST['id_siswa'] ?? 0);
            $nis            = trim($_POST['nis'] ?? '');
            $nama_siswa     = trim($_POST['nama_siswa'] ?? '');
            $id_kelas       = (int)($_POST['id_kelas'] ?? 0);
            $jenis_kelamin  = $_POST['jenis_kelamin'] ?? 'L';
            $nama_orang_tua = trim($_POST['nama_orang_tua'] ?? '-');
            $no_hp_ortu     = trim($_POST['no_hp_orang_tua'] ?? '-');
            $alamat         = trim($_POST['alamat'] ?? '');
            $total_poin     = max(0, (int)($_POST['total_poin'] ?? 100));

            if ($id_siswa <= 0 || $nis === '' || $nama_siswa === '' || $id_kelas <= 0) {
                setFlash('error', 'Data pembaruan siswa tidak lengkap!');
            } else {
                try {
                    $upd = $pdo->prepare("UPDATE siswa SET nis = ?, nama_siswa = ?, id_kelas = ?, jenis_kelamin = ?, nama_orang_tua = ?, no_hp_orang_tua = ?, alamat = ?, total_poin = ? WHERE id_siswa = ?");
                    $upd->execute([$nis, $nama_siswa, $id_kelas, $jenis_kelamin, $nama_orang_tua ?: '-', $no_hp_ortu ?: '-', $alamat, $total_poin, $id_siswa]);
                    setFlash('success', "Data siswa $nama_siswa berhasil diperbarui.");
                } catch (PDOException $ex) {
                    setFlash('error', "Gagal memperbarui data: NIS mungkin sudah dipakai siswa lain.");
                }
            }
            header("Location: dashboard.php?tab=siswa");
            exit;
        }

        // 3. Hapus Data Siswa
        if ($action === 'hapus_siswa') {
            $id_siswa = (int)($_POST['id_siswa'] ?? 0);
            if ($id_siswa > 0) {
                $pdo->prepare("DELETE FROM siswa WHERE id_siswa = ?")->execute([$id_siswa]);
                setFlash('success', 'Data siswa beserta riwayat terkait berhasil dihapus.');
            }
            header("Location: dashboard.php?tab=siswa");
            exit;
        }

        // 4. Catat Pelanggaran / Prestasi (Transaksi Atomik)
        if ($action === 'catat_poin') {
            $id_siswa      = (int)($_POST['id_siswa'] ?? 0);
            $id_jenis_poin = (int)($_POST['id_jenis_poin'] ?? 0);
            $tanggal       = $_POST['tanggal'] ?? date('Y-m-d');
            $keterangan    = trim($_POST['keterangan'] ?? '');
            $jenis_sanksi  = trim($_POST['jenis_sanksi'] ?? '');
            $status_sanksi = $_POST['status_sanksi'] ?? '';

            if ($id_siswa <= 0 || $id_jenis_poin <= 0 || $tanggal === '') {
                setFlash('error', 'Pilih siswa, jenis pelanggaran/prestasi, dan tanggal dengan benar!');
            } else {
                try {
                    $pdo->beginTransaction();

                    $stSiswa = $pdo->prepare("SELECT id_siswa, nama_siswa, total_poin FROM siswa WHERE id_siswa = ? FOR UPDATE");
                    $stSiswa->execute([$id_siswa]);
                    $siswaRow = $stSiswa->fetch();
                    if (!$siswaRow) throw new Exception("Siswa tidak ditemukan.");

                    $stJenis = $pdo->prepare("SELECT jenis, keterangan, poin FROM jenis_poin WHERE id_jenis_poin = ?");
                    $stJenis->execute([$id_jenis_poin]);
                    $jenisRow = $stJenis->fetch();
                    if (!$jenisRow) throw new Exception("Kategori poin tidak ditemukan.");

                    $deltaPoin = ($jenisRow['jenis'] === 'pelanggaran')
                        ? -abs((int)$jenisRow['poin'])
                        : abs((int)$jenisRow['poin']);

                    $ketFinal = $keterangan !== '' ? $keterangan : $jenisRow['keterangan'];
                    $sanksiVal = ($jenisRow['jenis'] === 'pelanggaran' && $jenis_sanksi !== '') ? $jenis_sanksi : null;
                    $statusVal = ($jenisRow['jenis'] === 'pelanggaran' && in_array($status_sanksi, ['berjalan', 'selesai'], true))
                        ? $status_sanksi
                        : ($sanksiVal ? 'berjalan' : null);

                    $insCat = $pdo->prepare("INSERT INTO catatan_poin (id_siswa, id_jenis_poin, id_user, tanggal, keterangan, poin, jenis_sanksi, status_sanksi) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $insCat->execute([$id_siswa, $id_jenis_poin, $userId, $tanggal, $ketFinal, $deltaPoin, $sanksiVal, $statusVal]);

                    $updPoin = $pdo->prepare("UPDATE siswa SET total_poin = GREATEST(total_poin + ?, 0) WHERE id_siswa = ?");
                    $updPoin->execute([$deltaPoin, $id_siswa]);

                    $pdo->commit();
                    $label = $deltaPoin < 0 ? "Pelanggaran ({$deltaPoin} poin)" : "Prestasi (+{$deltaPoin} poin)";
                    setFlash('success', "$label berhasil dicatat untuk {$siswaRow['nama_siswa']}.");
                } catch (Exception $ex) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    setFlash('error', $ex->getMessage());
                }
            }
            header("Location: dashboard.php?tab=pelanggaran");
            exit;
        }

        // 5. Tandai Sanksi Selesai
        if ($action === 'selesai_sanksi') {
            $id_catatan = (int)($_POST['id_catatan'] ?? 0);
            if ($id_catatan > 0) {
                $pdo->prepare("UPDATE catatan_poin SET status_sanksi = 'selesai' WHERE id_catatan = ?")->execute([$id_catatan]);
                setFlash('success', 'Status sanksi diperbarui menjadi Selesai.');
            }
            header("Location: dashboard.php?tab=pelanggaran");
            exit;
        }

        // 6. Hapus Catatan Poin & Kembalikan Poin Siswa
        if ($action === 'hapus_catatan') {
            $id_catatan = (int)($_POST['id_catatan'] ?? 0);
            if ($id_catatan > 0) {
                try {
                    $pdo->beginTransaction();
                    $st = $pdo->prepare("SELECT id_siswa, poin FROM catatan_poin WHERE id_catatan = ? FOR UPDATE");
                    $st->execute([$id_catatan]);
                    $cat = $st->fetch();
                    if ($cat) {
                        $pdo->prepare("DELETE FROM catatan_poin WHERE id_catatan = ?")->execute([$id_catatan]);
                        $pdo->prepare("UPDATE siswa SET total_poin = GREATEST(total_poin - ?, 0) WHERE id_siswa = ?")
                            ->execute([(int)$cat['poin'], (int)$cat['id_siswa']]);
                    }
                    $pdo->commit();
                    setFlash('success', 'Catatan poin dihapus dan total poin siswa telah disesuaikan kembali.');
                } catch (Exception $ex) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    setFlash('error', 'Gagal menghapus catatan poin.');
                }
            }
            header("Location: dashboard.php?tab=pelanggaran");
            exit;
        }

        // 7. Proses / Jadwalkan Pengajuan Konseling
        if ($action === 'update_konseling') {
            $id_konseling   = (int)($_POST['id_konseling'] ?? 0);
            $status         = $_POST['status'] ?? 'menunggu';
            $tanggal_jadwal = !empty($_POST['tanggal_jadwal']) ? $_POST['tanggal_jadwal'] : null;
            $jam_jadwal     = !empty($_POST['jam_jadwal']) ? $_POST['jam_jadwal'] : null;
            $catatan_bk     = trim($_POST['catatan_bk'] ?? '');

            if ($id_konseling > 0 && in_array($status, ['menunggu', 'disetujui', 'ditolak', 'selesai'], true)) {
                $upd = $pdo->prepare("UPDATE konseling SET id_user = ?, tanggal_jadwal = ?, jam_jadwal = ?, status = ?, catatan_bk = ? WHERE id_konseling = ?");
                $upd->execute([$userId, $tanggal_jadwal, $jam_jadwal, $status, $catatan_bk, $id_konseling]);
                setFlash('success', 'Status dan jadwal konseling berhasil diperbarui.');
            }
            header("Location: dashboard.php?tab=konseling");
            exit;
        }

        // 8. CRUD Kelas
        if ($action === 'tambah_kelas') {
            $nama_kelas    = trim($_POST['nama_kelas'] ?? '');
            $tahun_ajaran  = trim($_POST['tahun_ajaran'] ?? '');
            $id_wali_kelas = !empty($_POST['id_wali_kelas']) ? (int)$_POST['id_wali_kelas'] : null;

            if ($nama_kelas !== '' && $tahun_ajaran !== '') {
                $pdo->prepare("INSERT INTO kelas (nama_kelas, tahun_ajaran, id_wali_kelas) VALUES (?, ?, ?)")
                    ->execute([$nama_kelas, $tahun_ajaran, $id_wali_kelas]);
                setFlash('success', "Kelas $nama_kelas berhasil ditambahkan.");
            }
            header("Location: dashboard.php?tab=kelas");
            exit;
        }

        if ($action === 'update_wali_kelas') {
            $id_kelas      = (int)($_POST['id_kelas'] ?? 0);
            $id_wali_kelas = !empty($_POST['id_wali_kelas']) ? (int)$_POST['id_wali_kelas'] : null;
            if ($id_kelas > 0) {
                $pdo->prepare("UPDATE kelas SET id_wali_kelas = ? WHERE id_kelas = ?")->execute([$id_wali_kelas, $id_kelas]);
                setFlash('success', 'Wali kelas berhasil diperbarui.');
            }
            header("Location: dashboard.php?tab=kelas");
            exit;
        }

        if ($action === 'hapus_kelas') {
            $id_kelas = (int)($_POST['id_kelas'] ?? 0);
            if ($id_kelas > 0) {
                $pdo->prepare("DELETE FROM kelas WHERE id_kelas = ?")->execute([$id_kelas]);
                setFlash('success', 'Data kelas berhasil dihapus.');
            }
            header("Location: dashboard.php?tab=kelas");
            exit;
        }

        // 9. CRUD Master Jenis Poin
        if ($action === 'tambah_jenis_poin') {
            $jenis      = $_POST['jenis'] ?? 'pelanggaran';
            $keterangan = trim($_POST['keterangan'] ?? '');
            $poin       = abs((int)($_POST['poin'] ?? 0));

            if (in_array($jenis, ['pelanggaran', 'prestasi'], true) && $keterangan !== '' && $poin > 0) {
                $pdo->prepare("INSERT INTO jenis_poin (jenis, keterangan, poin) VALUES (?, ?, ?)")
                    ->execute([$jenis, $keterangan, $poin]);
                setFlash('success', 'Master jenis poin berhasil ditambahkan.');
            }
            header("Location: dashboard.php?tab=jenis_poin");
            exit;
        }

        if ($action === 'hapus_jenis_poin') {
            $id_jp = (int)($_POST['id_jenis_poin'] ?? 0);
            if ($id_jp > 0) {
                $pdo->prepare("DELETE FROM jenis_poin WHERE id_jenis_poin = ?")->execute([$id_jp]);
                setFlash('success', 'Master jenis poin berhasil dihapus.');
            }
            header("Location: dashboard.php?tab=jenis_poin");
            exit;
        }
    }

    // ---------------------------------------------------------------------
    // B. AKSI KHUSUS SISWA
    // ---------------------------------------------------------------------
    if ($role === 'siswa') {
        // Lengkapi Profil Siswa jika registrasi mandiri
        if ($action === 'lengkapi_profil') {
            $nis            = trim($_POST['nis'] ?? '');
            $id_kelas       = (int)($_POST['id_kelas'] ?? 0);
            $jenis_kelamin  = $_POST['jenis_kelamin'] ?? 'L';
            $nama_orang_tua = trim($_POST['nama_orang_tua'] ?? '');
            $no_hp_ortu     = trim($_POST['no_hp_orang_tua'] ?? '');
            $alamat         = trim($_POST['alamat'] ?? '');

            if ($nis === '' || $id_kelas <= 0 || $nama_orang_tua === '' || $no_hp_ortu === '') {
                setFlash('error', 'Harap lengkapi NIS, Kelas, Nama Orang Tua, dan No. HP Orang Tua!');
            } else {
                try {
                    // Cek apakah NIS sudah diinput admin sebelumnya tanpa id_user
                    $cek = $pdo->prepare("SELECT id_siswa, id_user FROM siswa WHERE nis = ?");
                    $cek->execute([$nis]);
                    $existing = $cek->fetch();

                    if ($existing) {
                        if ($existing['id_user'] !== null && (int)$existing['id_user'] !== $userId) {
                            setFlash('error', 'NIS tersebut sudah terhubung ke akun pengguna lain!');
                        } else {
                            $pdo->prepare("UPDATE siswa SET id_user = ?, id_kelas = ?, nama_siswa = ?, jenis_kelamin = ?, nama_orang_tua = ?, no_hp_orang_tua = ?, alamat = ? WHERE id_siswa = ?")
                                ->execute([$userId, $id_kelas, $namaLengkap, $jenis_kelamin, $nama_orang_tua, $no_hp_ortu, $alamat, $existing['id_siswa']]);
                            setFlash('success', 'Profil siswa berhasil ditautkan dengan data sekolah!');
                        }
                    } else {
                        $pdo->prepare("INSERT INTO siswa (id_user, id_kelas, nis, nama_siswa, jenis_kelamin, nama_orang_tua, no_hp_orang_tua, alamat, total_poin) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 100)")
                            ->execute([$userId, $id_kelas, $nis, $namaLengkap, $jenis_kelamin, $nama_orang_tua, $no_hp_ortu, $alamat]);
                        setFlash('success', 'Profil siswa berhasil disimpan dengan poin awal 100!');
                    }
                } catch (PDOException $ex) {
                    setFlash('error', 'Gagal menyimpan profil siswa: ' . $ex->getMessage());
                }
            }
            header("Location: dashboard.php?tab=beranda");
            exit;
        }

        // Ajukan Jadwal Konseling
        if ($action === 'ajukan_konseling') {
            $stS = $pdo->prepare("SELECT id_siswa FROM siswa WHERE id_user = ?");
            $stS->execute([$userId]);
            $mySiswa = $stS->fetch();

            $kategori = trim($_POST['kategori'] ?? 'Pribadi');
            $detail   = trim($_POST['detail'] ?? '');
            $tglAjuan = $_POST['tanggal_pengajuan'] ?? date('Y-m-d');

            if (!$mySiswa) {
                setFlash('error', 'Lengkapi profil data siswa Anda terlebih dahulu sebelum mengajukan konseling.');
            } elseif ($detail === '') {
                setFlash('error', 'Tuliskan topik atau permasalahan yang ingin dikonsultasikan.');
            } else {
                $topikFull = mb_substr($kategori . ' - ' . $detail, 0, 150);
                $ins = $pdo->prepare("INSERT INTO konseling (id_siswa, topik, tanggal_pengajuan, status) VALUES (?, ?, ?, 'menunggu')");
                $ins->execute([(int)$mySiswa['id_siswa'], $topikFull, $tglAjuan]);
                setFlash('success', 'Pengajuan konseling berhasil dikirim! Menunggu konfirmasi jadwal dari Guru BK.');
            }
            header("Location: dashboard.php?tab=konseling");
            exit;
        }
    }
}

// =========================================================================
// PERSIAPAN DATA VIEW BERDASARKAN ROLE
// =========================================================================
$defaultTab = ($role === 'siswa') ? 'beranda' : 'siswa';
$tab = $_GET['tab'] ?? $defaultTab;

$roleBadgeText = match ($role) {
    'super_admin' => 'Super Admin / Guru BK',
    'admin'       => 'Guru BK (Admin)',
    'wali_kelas'  => 'Wali Kelas',
    'siswa'       => 'Siswa / Orang Tua',
    default       => ucfirst($role),
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard <?= e($roleBadgeText) ?> — SIBK</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-100 text-slate-800 flex flex-col">

<!-- TOPBAR -->
<header class="bg-slate-800 text-white h-14 flex items-center justify-between px-6 shrink-0 shadow">
    <div class="flex items-center gap-3">
        <div class="w-8 h-8 rounded bg-blue-600 flex items-center justify-center font-extrabold text-sm">BK</div>
        <div class="font-bold tracking-tight">
            SIBK <span class="font-normal text-slate-300 text-sm border-l border-slate-600 pl-3 ml-2"><?= e($roleBadgeText) ?></span>
        </div>
    </div>
    <div class="flex items-center gap-4 text-sm">
        <span class="hidden sm:inline text-slate-300"><?= e($namaLengkap) ?></span>
        <a href="logout.php" class="border border-slate-500 hover:bg-slate-700 px-3 py-1 rounded transition">Keluar</a>
    </div>
</header>

<div class="flex flex-1 flex-col md:flex-row">
    <!-- SIDEBAR NAVIGASI -->
    <aside class="md:w-60 bg-white border-b md:border-b-0 md:border-r border-gray-300 shrink-0">
        <div class="px-4 py-3 text-xs font-bold tracking-wider text-gray-500 uppercase">Menu Utama</div>
        <nav class="flex md:flex-col overflow-x-auto">
            <?php if (in_array($role, ['admin', 'super_admin'], true)): ?>
                <?php
                $adminMenus = [
                    'siswa'       => 'Kelola Siswa',
                    'pelanggaran' => 'Catat Pelanggaran',
                    'konseling'   => 'Layanan Konseling',
                    'kelas'       => 'Data Kelas',
                    'jenis_poin'  => 'Master Jenis Poin',
                ];
                foreach ($adminMenus as $key => $label):
                    $isActive = ($tab === $key);
                ?>
                    <a href="?tab=<?= $key ?>"
                       class="px-4 py-3 border-l-4 whitespace-nowrap text-sm transition <?= $isActive ? 'border-blue-600 bg-blue-50 text-blue-800 font-semibold' : 'border-transparent text-gray-700 hover:bg-gray-100' ?>">
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>

                <?php if ($role === 'super_admin'): ?>
                    <div class="hidden md:block border-t border-gray-200 my-2"></div>
                    <a href="tambah_admin.php"
                       class="px-4 py-3 border-l-4 border-transparent whitespace-nowrap text-sm font-semibold text-purple-700 hover:bg-purple-50 transition">
                        + Kelola Akun Admin
                    </a>
                <?php endif; ?>

            <?php elseif ($role === 'wali_kelas'): ?>
                <a href="?tab=siswa"
                   class="px-4 py-3 border-l-4 whitespace-nowrap text-sm transition <?= $tab === 'siswa' ? 'border-blue-600 bg-blue-50 text-blue-800 font-semibold' : 'border-transparent text-gray-700 hover:bg-gray-100' ?>">
                    Daftar Siswa
                </a>
                <a href="?tab=riwayat"
                   class="px-4 py-3 border-l-4 whitespace-nowrap text-sm transition <?= $tab === 'riwayat' ? 'border-blue-600 bg-blue-50 text-blue-800 font-semibold' : 'border-transparent text-gray-700 hover:bg-gray-100' ?>">
                    Riwayat Pelanggaran
                </a>

            <?php elseif ($role === 'siswa'): ?>
                <a href="?tab=beranda"
                   class="px-4 py-3 border-l-4 whitespace-nowrap text-sm transition <?= $tab === 'beranda' ? 'border-blue-600 bg-blue-50 text-blue-800 font-semibold' : 'border-transparent text-gray-700 hover:bg-gray-100' ?>">
                    Beranda
                </a>
                <a href="?tab=konseling"
                   class="px-4 py-3 border-l-4 whitespace-nowrap text-sm transition <?= $tab === 'konseling' ? 'border-blue-600 bg-blue-50 text-blue-800 font-semibold' : 'border-transparent text-gray-700 hover:bg-gray-100' ?>">
                    Ajukan Konseling
                </a>
            <?php endif; ?>
        </nav>
    </aside>

    <!-- KONTEN UTAMA -->
    <main class="flex-1 p-6 min-w-0">

        <?php if ($flash): ?>
            <div class="mb-5 p-3.5 rounded border text-sm flex items-center justify-between <?= $flash['type'] === 'success' ? 'bg-green-50 border-green-300 text-green-800' : 'bg-red-50 border-red-300 text-red-800' ?>">
                <span><?= e($flash['msg']) ?></span>
                <button onclick="this.parentElement.remove()" class="text-xs font-bold opacity-70 hover:opacity-100 ml-4">✕</button>
            </div>
        <?php endif; ?>

        <?php
        // =================================================================
        // 1. TAMPILAN DASHBOARD ADMIN / GURU BK (DAN SUPER ADMIN)
        // =================================================================
        if (in_array($role, ['admin', 'super_admin'], true)):
            $totalSiswa       = (int)$pdo->query("SELECT COUNT(*) FROM siswa")->fetchColumn();
            $butuhSP          = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE total_poin < 50")->fetchColumn();
            $pelanggaranBulan = (int)$pdo->query("SELECT COUNT(*) FROM catatan_poin WHERE poin < 0 AND MONTH(tanggal) = MONTH(CURRENT_DATE()) AND YEAR(tanggal) = YEAR(CURRENT_DATE())")->fetchColumn();
            if ($pelanggaranBulan === 0) {
                $pelanggaranBulan = (int)$pdo->query("SELECT COUNT(*) FROM catatan_poin WHERE poin < 0")->fetchColumn();
            }
            $konselingWait    = (int)$pdo->query("SELECT COUNT(*) FROM konseling WHERE status = 'menunggu'")->fetchColumn();
            $kelasList        = $pdo->query("SELECT k.*, u.nama_lengkap AS nama_wali FROM kelas k LEFT JOIN users u ON k.id_wali_kelas = u.id_user ORDER BY k.nama_kelas ASC")->fetchAll();
        ?>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-5">
                <div>
                    <div class="text-xs text-gray-500 mb-0.5">Beranda / <?= e(ucwords(str_replace('_', ' ', $tab))) ?></div>
                    <h1 class="text-2xl font-bold">Dashboard Guru BK</h1>
                </div>
                <?php if ($role === 'super_admin'): ?>
                    <a href="tambah_admin.php" class="bg-purple-700 hover:bg-purple-800 text-white text-sm font-semibold px-4 py-2 rounded shadow-sm transition">
                        + Tambah / Kelola Akun Admin
                    </a>
                <?php endif; ?>
            </div>

            <!-- 4 Stat Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <div class="bg-white border border-gray-300 rounded p-4">
                    <div class="text-xs text-gray-500 font-medium">Total Siswa</div>
                    <div class="text-3xl font-bold text-slate-800 mt-1"><?= $totalSiswa ?></div>
                </div>
                <div class="bg-white border border-gray-300 rounded p-4">
                    <div class="text-xs text-gray-500 font-medium">Butuh SP (poin &lt; 50)</div>
                    <div class="text-3xl font-bold text-red-600 mt-1"><?= $butuhSP ?></div>
                </div>
                <div class="bg-white border border-gray-300 rounded p-4">
                    <div class="text-xs text-gray-500 font-medium">Total Pelanggaran Tercatat</div>
                    <div class="text-3xl font-bold text-slate-800 mt-1"><?= $pelanggaranBulan ?></div>
                </div>
                <div class="bg-white border border-gray-300 rounded p-4">
                    <div class="text-xs text-gray-500 font-medium">Konseling Menunggu</div>
                    <div class="text-3xl font-bold text-amber-600 mt-1"><?= $konselingWait ?></div>
                </div>
            </div>

            <?php if ($tab === 'siswa'): ?>
                <?php
                $q      = trim($_GET['q'] ?? '');
                $onlySP = isset($_GET['only_sp']) && $_GET['only_sp'] === '1';

                $sql = "SELECT s.*, k.nama_kelas,
                        (SELECT COUNT(*) FROM catatan_poin cp WHERE cp.id_siswa = s.id_siswa AND cp.poin < 0) AS jml_pelanggaran
                        FROM siswa s
                        LEFT JOIN kelas k ON s.id_kelas = k.id_kelas
                        WHERE 1=1";
                $params = [];
                if ($q !== '') {
                    $sql .= " AND (s.nama_siswa LIKE ? OR s.nis LIKE ? OR k.nama_kelas LIKE ?)";
                    $params[] = "%$q%";
                    $params[] = "%$q%";
                    $params[] = "%$q%";
                }
                if ($onlySP) {
                    $sql .= " AND s.total_poin < 50";
                }
                $sql .= " ORDER BY s.total_poin ASC, s.nama_siswa ASC";
                $stmtSiswa = $pdo->prepare($sql);
                $stmtSiswa->execute($params);
                $siswaRows = $stmtSiswa->fetchAll();
                ?>

                <div class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 p-4 border-b border-gray-300">
                        <h2 class="font-bold">Ringkasan Data Siswa</h2>
                        <form method="GET" class="flex flex-wrap items-center gap-3">
                            <input type="hidden" name="tab" value="siswa">
                            <label class="flex items-center gap-1.5 text-sm cursor-pointer">
                                <input type="checkbox" name="only_sp" value="1" <?= $onlySP ? 'checked' : '' ?> onchange="this.form.submit()">
                                Hanya butuh SP
                            </label>
                            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama / NIS / kelas…"
                                   class="border border-gray-300 rounded px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <button type="submit" class="bg-gray-200 hover:bg-gray-300 text-gray-800 text-sm px-3 py-1.5 rounded">Cari</button>
                            <button type="button" onclick="openModal('modalTambahSiswa')"
                                    class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-3.5 py-1.5 rounded transition">
                                + Tambah Siswa
                            </button>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-100 text-left text-gray-700">
                                <tr>
                                    <th class="px-4 py-2.5 border-b">No</th>
                                    <th class="px-4 py-2.5 border-b">NIS</th>
                                    <th class="px-4 py-2.5 border-b">Nama Siswa</th>
                                    <th class="px-4 py-2.5 border-b">Kelas</th>
                                    <th class="px-4 py-2.5 border-b">Pelanggaran</th>
                                    <th class="px-4 py-2.5 border-b">Total Poin</th>
                                    <th class="px-4 py-2.5 border-b">Status</th>
                                    <th class="px-4 py-2.5 border-b">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($siswaRows as $idx => $s):
                                    $isDanger = ((int)$s['total_poin'] < 50);
                                ?>
                                <tr class="border-b border-gray-200 <?= $isDanger ? 'bg-red-50' : 'hover:bg-gray-50' ?>">
                                    <td class="px-4 py-2.5 border-l-4 <?= $isDanger ? 'border-red-600' : 'border-transparent' ?>"><?= $idx + 1 ?></td>
                                    <td class="px-4 py-2.5 font-mono text-xs"><?= e($s['nis']) ?></td>
                                    <td class="px-4 py-2.5 font-semibold"><?= e($s['nama_siswa']) ?></td>
                                    <td class="px-4 py-2.5"><?= e($s['nama_kelas'] ?? '-') ?></td>
                                    <td class="px-4 py-2.5"><?= (int)$s['jml_pelanggaran'] ?>x</td>
                                    <td class="px-4 py-2.5 font-bold <?= $isDanger ? 'text-red-700' : 'text-slate-800' ?>"><?= (int)$s['total_poin'] ?></td>
                                    <td class="px-4 py-2.5">
                                        <?php if ($isDanger): ?>
                                            <span class="inline-block text-xs font-bold bg-red-600 text-white px-2 py-0.5 rounded">Butuh SP</span>
                                        <?php else: ?>
                                            <span class="inline-block text-xs font-semibold bg-gray-200 text-gray-700 px-2 py-0.5 rounded">Aman</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap space-x-1">
                                        <button type="button"
                                                onclick='openEditSiswa(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                                class="border border-gray-400 rounded px-2 py-0.5 text-xs hover:bg-gray-100">
                                            Edit / Detail
                                        </button>
                                        <form method="POST" class="inline" onsubmit="return confirm('Hapus data siswa <?= e($s['nama_siswa']) ?>?')">
                                            <input type="hidden" name="action" value="hapus_siswa">
                                            <input type="hidden" name="id_siswa" value="<?= (int)$s['id_siswa'] ?>">
                                            <button type="submit" class="border border-red-300 text-red-700 rounded px-2 py-0.5 text-xs hover:bg-red-100">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($siswaRows)): ?>
                                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">Tidak ada data siswa yang ditemukan.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="flex items-center gap-2 mt-3 text-xs text-gray-600">
                    <span class="w-3 h-3 bg-red-100 border-l-4 border-red-600 inline-block"></span>
                    Baris merah menandakan total poin &lt; 50 (siswa membutuhkan Surat Peringatan / SP).
                </div>

                <!-- MODAL TAMBAH SISWA -->
                <div id="modalTambahSiswa" class="fixed inset-0 bg-black/50 hidden items-center justify-center p-4 z-50">
                    <div class="bg-white rounded-lg max-w-lg w-full p-6 shadow-xl">
                        <div class="flex justify-between items-center border-b pb-3 mb-4">
                            <h3 class="font-bold text-lg">Tambah Data Siswa Baru</h3>
                            <button type="button" onclick="closeModal('modalTambahSiswa')" class="text-gray-500 hover:text-black font-bold">✕</button>
                        </div>
                        <form method="POST" class="space-y-3 text-sm">
                            <input type="hidden" name="action" value="tambah_siswa">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-semibold mb-1">NIS *</label>
                                    <input type="text" name="nis" required class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Kelas *</label>
                                    <select name="id_kelas" required class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                        <?php foreach ($kelasList as $kl): ?>
                                            <option value="<?= (int)$kl['id_kelas'] ?>"><?= e($kl['nama_kelas']) ?> (<?= e($kl['tahun_ajaran']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Nama Lengkap Siswa *</label>
                                <input type="text" name="nama_siswa" required class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-semibold mb-1">Jenis Kelamin</label>
                                    <select name="jenis_kelamin" class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                        <option value="L">Laki-laki (L)</option>
                                        <option value="P">Perempuan (P)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Poin Awal</label>
                                    <input type="number" name="total_poin" value="100" min="0" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-semibold mb-1">Nama Orang Tua / Wali</label>
                                    <input type="text" name="nama_orang_tua" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">No. HP Orang Tua</label>
                                    <input type="text" name="no_hp_orang_tua" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Alamat</label>
                                <textarea name="alamat" rows="2" class="w-full border border-gray-300 rounded px-3 py-2"></textarea>
                            </div>
                            <label class="flex items-center gap-2 pt-1 text-xs text-gray-700">
                                <input type="checkbox" name="buat_akun" value="1" checked>
                                Sekaligus buatkan akun login siswa (Username = NIS, Password default: <b>password</b>)
                            </label>
                            <div class="flex justify-end gap-2 pt-3 border-t">
                                <button type="button" onclick="closeModal('modalTambahSiswa')" class="px-4 py-2 border rounded">Batal</button>
                                <button type="submit" class="px-4 py-2 bg-blue-600 text-white font-semibold rounded">Simpan Siswa</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- MODAL EDIT / DETAIL SISWA -->
                <div id="modalEditSiswa" class="fixed inset-0 bg-black/50 hidden items-center justify-center p-4 z-50">
                    <div class="bg-white rounded-lg max-w-lg w-full p-6 shadow-xl">
                        <div class="flex justify-between items-center border-b pb-3 mb-4">
                            <h3 class="font-bold text-lg">Detail & Edit Data Siswa</h3>
                            <button type="button" onclick="closeModal('modalEditSiswa')" class="text-gray-500 hover:text-black font-bold">✕</button>
                        </div>
                        <form method="POST" class="space-y-3 text-sm">
                            <input type="hidden" name="action" value="edit_siswa">
                            <input type="hidden" name="id_siswa" id="edit_id_siswa">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-semibold mb-1">NIS *</label>
                                    <input type="text" name="nis" id="edit_nis" required class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Kelas *</label>
                                    <select name="id_kelas" id="edit_id_kelas" required class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                        <?php foreach ($kelasList as $kl): ?>
                                            <option value="<?= (int)$kl['id_kelas'] ?>"><?= e($kl['nama_kelas']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Nama Lengkap Siswa *</label>
                                <input type="text" name="nama_siswa" id="edit_nama_siswa" required class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-semibold mb-1">Jenis Kelamin</label>
                                    <select name="jenis_kelamin" id="edit_jk" class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                        <option value="L">Laki-laki (L)</option>
                                        <option value="P">Perempuan (P)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Total Poin Saat Ini</label>
                                    <input type="number" name="total_poin" id="edit_total_poin" min="0" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-semibold mb-1">Nama Orang Tua / Wali</label>
                                    <input type="text" name="nama_orang_tua" id="edit_ortu" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">No. HP Orang Tua</label>
                                    <input type="text" name="no_hp_orang_tua" id="edit_hp" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Alamat</label>
                                <textarea name="alamat" id="edit_alamat" rows="2" class="w-full border border-gray-300 rounded px-3 py-2"></textarea>
                            </div>
                            <div class="flex justify-end gap-2 pt-3 border-t">
                                <button type="button" onclick="closeModal('modalEditSiswa')" class="px-4 py-2 border rounded">Tutup</button>
                                <button type="submit" class="px-4 py-2 bg-blue-600 text-white font-semibold rounded">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>

            <?php elseif ($tab === 'pelanggaran'): ?>
                <?php
                $allSiswa = $pdo->query("SELECT s.id_siswa, s.nis, s.nama_siswa, s.total_poin, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON s.id_kelas = k.id_kelas ORDER BY s.nama_siswa ASC")->fetchAll();
                $allJenis = $pdo->query("SELECT * FROM jenis_poin ORDER BY jenis ASC, poin ASC")->fetchAll();
                $riwayatAll = $pdo->query("
                    SELECT cp.*, s.nis, s.nama_siswa, k.nama_kelas, jp.jenis AS kategori, jp.keterangan AS nama_jenis, u.nama_lengkap AS petugas
                    FROM catatan_poin cp
                    INNER JOIN siswa s ON cp.id_siswa = s.id_siswa
                    LEFT JOIN kelas k ON s.id_kelas = k.id_kelas
                    INNER JOIN jenis_poin jp ON cp.id_jenis_poin = jp.id_jenis_poin
                    INNER JOIN users u ON cp.id_user = u.id_user
                    ORDER BY cp.tanggal DESC, cp.id_catatan DESC
                ")->fetchAll();
                ?>
                <div class="grid lg:grid-cols-3 gap-6">
                    <!-- Form Input Pelanggaran / Prestasi -->
                    <div class="bg-white border border-gray-300 rounded p-5 h-fit">
                        <h2 class="font-bold text-base mb-1">Input Pelanggaran / Prestasi</h2>
                        <p class="text-xs text-gray-500 mb-4">Poin siswa akan otomatis berkurang atau bertambah sesuai kategori.</p>

                        <form method="POST" class="space-y-3 text-sm">
                            <input type="hidden" name="action" value="catat_poin">
                            <div>
                                <label class="block font-semibold mb-1">Pilih Siswa *</label>
                                <select name="id_siswa" required class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                    <option value="">-- Pilih Siswa --</option>
                                    <?php foreach ($allSiswa as $sw): ?>
                                        <option value="<?= (int)$sw['id_siswa'] ?>">
                                            <?= e($sw['nis']) ?> - <?= e($sw['nama_siswa']) ?> (<?= e($sw['nama_kelas']) ?> | Poin: <?= (int)$sw['total_poin'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Jenis Pelanggaran / Prestasi *</label>
                                <select name="id_jenis_poin" required class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                    <option value="">-- Pilih Kategori Poin --</option>
                                    <?php foreach ($allJenis as $jp):
                                        $sign = $jp['jenis'] === 'pelanggaran' ? '-' : '+';
                                    ?>
                                        <option value="<?= (int)$jp['id_jenis_poin'] ?>">
                                            [<?= strtoupper(e($jp['jenis'])) ?>] <?= e($jp['keterangan']) ?> (<?= $sign . (int)$jp['poin'] ?> poin)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Tanggal Kejadian *</label>
                                <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Kronologi / Keterangan Tambahan</label>
                                <textarea name="keterangan" rows="2" placeholder="Opsional, default mengikuti nama kategori" class="w-full border border-gray-300 rounded px-3 py-2"></textarea>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block font-semibold mb-1">Jenis Sanksi</label>
                                    <input type="text" name="jenis_sanksi" placeholder="Contoh: SP 1 / Teguran" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Status Sanksi</label>
                                    <select name="status_sanksi" class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                        <option value="berjalan">Berjalan</option>
                                        <option value="selesai">Selesai</option>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded transition">
                                Simpan Catatan Poin
                            </button>
                        </form>
                    </div>

                    <!-- Tabel Riwayat Catatan Poin -->
                    <div class="lg:col-span-2 bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="p-4 border-b border-gray-300 font-bold">Riwayat Catatan Pelanggaran & Prestasi</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-100 text-left">
                                    <tr>
                                        <th class="px-3 py-2.5 border-b">Tanggal</th>
                                        <th class="px-3 py-2.5 border-b">Siswa</th>
                                        <th class="px-3 py-2.5 border-b">Keterangan</th>
                                        <th class="px-3 py-2.5 border-b">Poin</th>
                                        <th class="px-3 py-2.5 border-b">Sanksi</th>
                                        <th class="px-3 py-2.5 border-b">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($riwayatAll as $r):
                                        $isNeg = ((int)$r['poin'] < 0);
                                    ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="px-3 py-2.5 whitespace-nowrap text-xs"><?= e($r['tanggal']) ?></td>
                                        <td class="px-3 py-2.5">
                                            <div class="font-semibold"><?= e($r['nama_siswa']) ?></div>
                                            <div class="text-xs text-gray-500"><?= e($r['nama_kelas']) ?></div>
                                        </td>
                                        <td class="px-3 py-2.5">
                                            <span class="text-xs font-semibold px-1.5 py-0.5 rounded <?= $isNeg ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                                                <?= ucfirst(e($r['kategori'])) ?>
                                            </span>
                                            <div class="mt-0.5"><?= e($r['keterangan']) ?></div>
                                        </td>
                                        <td class="px-3 py-2.5 font-bold <?= $isNeg ? 'text-red-700' : 'text-green-700' ?>">
                                            <?= $isNeg ? (int)$r['poin'] : '+' . (int)$r['poin'] ?>
                                        </td>
                                        <td class="px-3 py-2.5 text-xs">
                                            <?php if ($r['jenis_sanksi']): ?>
                                                <div><?= e($r['jenis_sanksi']) ?></div>
                                                <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded font-semibold <?= $r['status_sanksi'] === 'selesai' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' ?>">
                                                    <?= ucfirst(e($r['status_sanksi'] ?? 'berjalan')) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-gray-400">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2.5 whitespace-nowrap space-x-1">
                                            <?php if ($r['status_sanksi'] === 'berjalan'): ?>
                                                <form method="POST" class="inline">
                                                    <input type="hidden" name="action" value="selesai_sanksi">
                                                    <input type="hidden" name="id_catatan" value="<?= (int)$r['id_catatan'] ?>">
                                                    <button type="submit" class="border border-green-400 text-green-700 rounded px-2 py-0.5 text-xs hover:bg-green-50">Selesai</button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="POST" class="inline" onsubmit="return confirm('Hapus catatan ini dan kembalikan poin siswa?')">
                                                <input type="hidden" name="action" value="hapus_catatan">
                                                <input type="hidden" name="id_catatan" value="<?= (int)$r['id_catatan'] ?>">
                                                <button type="submit" class="border border-red-300 text-red-700 rounded px-2 py-0.5 text-xs hover:bg-red-50">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <?php elseif ($tab === 'konseling'): ?>
                <?php
                $konselingList = $pdo->query("
                    SELECT ks.*, s.nis, s.nama_siswa, k.nama_kelas, u.nama_lengkap AS guru_bk
                    FROM konseling ks
                    INNER JOIN siswa s ON ks.id_siswa = s.id_siswa
                    LEFT JOIN kelas k ON s.id_kelas = k.id_kelas
                    LEFT JOIN users u ON ks.id_user = u.id_user
                    ORDER BY FIELD(ks.status, 'menunggu', 'disetujui', 'selesai', 'ditolak'), ks.tanggal_pengajuan DESC
                ")->fetchAll();
                ?>
                <div class="bg-white border border-gray-300 rounded overflow-hidden">
                    <div class="p-4 border-b border-gray-300 font-bold">Daftar Pengajuan Layanan Konseling Siswa</div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-100 text-left">
                                <tr>
                                    <th class="px-4 py-2.5 border-b">Tgl Ajuan</th>
                                    <th class="px-4 py-2.5 border-b">Siswa</th>
                                    <th class="px-4 py-2.5 border-b">Topik Konseling</th>
                                    <th class="px-4 py-2.5 border-b">Jadwal BK</th>
                                    <th class="px-4 py-2.5 border-b">Status</th>
                                    <th class="px-4 py-2.5 border-b">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($konselingList as $ks):
                                    $stClass = match ($ks['status']) {
                                        'menunggu'  => 'bg-yellow-100 text-yellow-800',
                                        'disetujui' => 'bg-blue-100 text-blue-800',
                                        'selesai'   => 'bg-green-100 text-green-800',
                                        'ditolak'   => 'bg-red-100 text-red-800',
                                        default     => 'bg-gray-100 text-gray-800',
                                    };
                                ?>
                                <tr class="border-b border-gray-200 hover:bg-gray-50">
                                    <td class="px-4 py-2.5 whitespace-nowrap"><?= e($ks['tanggal_pengajuan']) ?></td>
                                    <td class="px-4 py-2.5">
                                        <div class="font-semibold"><?= e($ks['nama_siswa']) ?></div>
                                        <div class="text-xs text-gray-500"><?= e($ks['nis']) ?> — <?= e($ks['nama_kelas']) ?></div>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <div><?= e($ks['topik']) ?></div>
                                        <?php if ($ks['catatan_bk']): ?>
                                            <div class="text-xs text-gray-500 mt-0.5">Catatan BK: <?= e($ks['catatan_bk']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-xs">
                                        <?= $ks['tanggal_jadwal'] ? e($ks['tanggal_jadwal']) . ' ' . substr((string)$ks['jam_jadwal'], 0, 5) : '<span class="text-gray-400">Belum dijadwalkan</span>' ?>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="text-xs font-semibold px-2 py-0.5 rounded <?= $stClass ?>">
                                            <?= ucfirst(e($ks['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <button type="button"
                                                onclick='openModalKonseling(<?= json_encode($ks, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                                class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold px-3 py-1 rounded">
                                            Tindak Lanjuti
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- MODAL PROSES KONSELING -->
                <div id="modalKonseling" class="fixed inset-0 bg-black/50 hidden items-center justify-center p-4 z-50">
                    <div class="bg-white rounded-lg max-w-md w-full p-6 shadow-xl">
                        <div class="flex justify-between items-center border-b pb-3 mb-4">
                            <h3 class="font-bold text-lg">Proses Pengajuan Konseling</h3>
                            <button type="button" onclick="closeModal('modalKonseling')" class="text-gray-500 hover:text-black font-bold">✕</button>
                        </div>
                        <form method="POST" class="space-y-3 text-sm">
                            <input type="hidden" name="action" value="update_konseling">
                            <input type="hidden" name="id_konseling" id="ks_id">
                            <div class="bg-gray-50 p-3 rounded border text-xs">
                                <div class="font-bold" id="ks_siswa_nama"></div>
                                <div class="text-gray-600 mt-1" id="ks_topik_text"></div>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Status Pengajuan</label>
                                <select name="status" id="ks_status" class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                    <option value="menunggu">Menunggu</option>
                                    <option value="disetujui">Disetujui (Jadwalkan)</option>
                                    <option value="selesai">Selesai</option>
                                    <option value="ditolak">Ditolak</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-semibold mb-1">Tanggal Jadwal</label>
                                    <input type="date" name="tanggal_jadwal" id="ks_tgl" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Jam Konseling</label>
                                    <input type="time" name="jam_jadwal" id="ks_jam" class="w-full border border-gray-300 rounded px-3 py-2">
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Catatan Guru BK / Hasil Konseling</label>
                                <textarea name="catatan_bk" id="ks_catatan" rows="3" class="w-full border border-gray-300 rounded px-3 py-2"></textarea>
                            </div>
                            <div class="flex justify-end gap-2 pt-3 border-t">
                                <button type="button" onclick="closeModal('modalKonseling')" class="px-4 py-2 border rounded">Batal</button>
                                <button type="submit" class="px-4 py-2 bg-blue-600 text-white font-semibold rounded">Simpan Keputusan</button>
                            </div>
                        </form>
                    </div>
                </div>

            <?php elseif ($tab === 'kelas'): ?>
                <?php
                $waliList = $pdo->query("SELECT id_user, nama_lengkap, username FROM users WHERE role = 'wali_kelas' AND status = 'aktif' ORDER BY nama_lengkap ASC")->fetchAll();
                ?>
                <div class="grid lg:grid-cols-3 gap-6">
                    <div class="bg-white border border-gray-300 rounded p-5 h-fit">
                        <h2 class="font-bold text-base mb-3">Tambah Kelas Baru</h2>
                        <form method="POST" class="space-y-3 text-sm">
                            <input type="hidden" name="action" value="tambah_kelas">
                            <div>
                                <label class="block font-semibold mb-1">Nama Kelas *</label>
                                <input type="text" name="nama_kelas" required placeholder="Contoh: XI PPLG 2" class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Tahun Ajaran *</label>
                                <input type="text" name="tahun_ajaran" required value="2026/2027" class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Wali Kelas</label>
                                <select name="id_wali_kelas" class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                    <option value="">-- Belum Ditentukan --</option>
                                    <?php foreach ($waliList as $w): ?>
                                        <option value="<?= (int)$w['id_user'] ?>"><?= e($w['nama_lengkap']) ?> (<?= e($w['username']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 rounded">Tambah Kelas</button>
                        </form>
                    </div>

                    <div class="lg:col-span-2 bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="p-4 border-b border-gray-300 font-bold">Daftar Kelas & Wali Kelas</div>
                        <table class="w-full text-sm">
                            <thead class="bg-gray-100 text-left">
                                <tr>
                                    <th class="px-4 py-2.5 border-b">Kelas</th>
                                    <th class="px-4 py-2.5 border-b">Tahun Ajaran</th>
                                    <th class="px-4 py-2.5 border-b">Wali Kelas</th>
                                    <th class="px-4 py-2.5 border-b">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($kelasList as $kl): ?>
                                <tr class="border-b border-gray-200">
                                    <td class="px-4 py-2.5 font-semibold"><?= e($kl['nama_kelas']) ?></td>
                                    <td class="px-4 py-2.5"><?= e($kl['tahun_ajaran']) ?></td>
                                    <td class="px-4 py-2.5">
                                        <form method="POST" class="flex items-center gap-2">
                                            <input type="hidden" name="action" value="update_wali_kelas">
                                            <input type="hidden" name="id_kelas" value="<?= (int)$kl['id_kelas'] ?>">
                                            <select name="id_wali_kelas" class="border border-gray-300 rounded px-2 py-1 text-xs bg-white">
                                                <option value="">-- Kosong --</option>
                                                <?php foreach ($waliList as $w): ?>
                                                    <option value="<?= (int)$w['id_user'] ?>" <?= ((int)$kl['id_wali_kelas'] === (int)$w['id_user']) ? 'selected' : '' ?>>
                                                        <?= e($w['nama_lengkap']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="bg-gray-200 hover:bg-gray-300 px-2 py-1 rounded text-xs">Simpan</button>
                                        </form>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <form method="POST" onsubmit="return confirm('Hapus kelas <?= e($kl['nama_kelas']) ?>?')">
                                            <input type="hidden" name="action" value="hapus_kelas">
                                            <input type="hidden" name="id_kelas" value="<?= (int)$kl['id_kelas'] ?>">
                                            <button type="submit" class="border border-red-300 text-red-700 px-2 py-0.5 rounded text-xs hover:bg-red-50">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php elseif ($tab === 'jenis_poin'): ?>
                <?php
                $masterPoin = $pdo->query("SELECT * FROM jenis_poin ORDER BY jenis ASC, poin ASC")->fetchAll();
                ?>
                <div class="grid lg:grid-cols-3 gap-6">
                    <div class="bg-white border border-gray-300 rounded p-5 h-fit">
                        <h2 class="font-bold text-base mb-3">Tambah Master Jenis Poin</h2>
                        <form method="POST" class="space-y-3 text-sm">
                            <input type="hidden" name="action" value="tambah_jenis_poin">
                            <div>
                                <label class="block font-semibold mb-1">Kategori *</label>
                                <select name="jenis" class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                    <option value="pelanggaran">Pelanggaran (Mengurangi Poin)</option>
                                    <option value="prestasi">Prestasi (Menambah Poin)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Deskripsi Pelanggaran / Prestasi *</label>
                                <textarea name="keterangan" required rows="2" class="w-full border border-gray-300 rounded px-3 py-2"></textarea>
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Bobot Poin *</label>
                                <input type="number" name="poin" required min="1" max="100" value="5" class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 rounded">Simpan Kategori</button>
                        </form>
                    </div>

                    <div class="lg:col-span-2 bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="p-4 border-b border-gray-300 font-bold">Daftar Aturan Poin Pelanggaran & Prestasi</div>
                        <table class="w-full text-sm">
                            <thead class="bg-gray-100 text-left">
                                <tr>
                                    <th class="px-4 py-2.5 border-b">Kategori</th>
                                    <th class="px-4 py-2.5 border-b">Keterangan</th>
                                    <th class="px-4 py-2.5 border-b">Bobot Poin</th>
                                    <th class="px-4 py-2.5 border-b">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($masterPoin as $mp):
                                    $isPel = ($mp['jenis'] === 'pelanggaran');
                                ?>
                                <tr class="border-b border-gray-200">
                                    <td class="px-4 py-2.5">
                                        <span class="text-xs font-semibold px-2 py-0.5 rounded <?= $isPel ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                                            <?= ucfirst(e($mp['jenis'])) ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5"><?= e($mp['keterangan']) ?></td>
                                    <td class="px-4 py-2.5 font-bold <?= $isPel ? 'text-red-700' : 'text-green-700' ?>">
                                        <?= $isPel ? '-' . (int)$mp['poin'] : '+' . (int)$mp['poin'] ?>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <form method="POST" onsubmit="return confirm('Hapus aturan poin ini?')">
                                            <input type="hidden" name="action" value="hapus_jenis_poin">
                                            <input type="hidden" name="id_jenis_poin" value="<?= (int)$mp['id_jenis_poin'] ?>">
                                            <button type="submit" class="border border-red-300 text-red-700 px-2 py-0.5 rounded text-xs hover:bg-red-50">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

        <?php
        // =================================================================
        // 2. TAMPILAN DASHBOARD WALI KELAS
        // =================================================================
        elseif ($role === 'wali_kelas'):
            $stKelas = $pdo->prepare("SELECT * FROM kelas WHERE id_wali_kelas = ? LIMIT 1");
            $stKelas->execute([$userId]);
            $myKelas = $stKelas->fetch();
        ?>
            <div class="text-xs text-gray-500 mb-0.5">Beranda / <?= $tab === 'riwayat' ? 'Riwayat Pelanggaran' : 'Daftar Siswa' ?></div>
            <h1 class="text-2xl font-bold mb-5">
                Dashboard Wali Kelas <?= $myKelas ? '— ' . e($myKelas['nama_kelas']) . ' (' . e($myKelas['tahun_ajaran']) . ')' : '' ?>
            </h1>

            <?php if (!$myKelas): ?>
                <div class="bg-amber-50 border border-amber-300 text-amber-800 p-5 rounded-lg text-sm">
                    <div class="font-bold mb-1">Kelas Binaan Belum Ditentukan</div>
                    Akun Wali Kelas Anda belum ditautkan ke kelas manapun. Silakan hubungi Guru BK / Admin untuk mengatur penugasan wali kelas pada menu <b>Data Kelas</b>.
                </div>
            <?php else:
                $idKelasWali = (int)$myKelas['id_kelas'];
                $stSiswaWali = $pdo->prepare("
                    SELECT s.*,
                    (SELECT COUNT(*) FROM catatan_poin cp WHERE cp.id_siswa = s.id_siswa AND cp.poin < 0) AS jml_pelanggaran
                    FROM siswa s
                    WHERE s.id_kelas = ?
                    ORDER BY s.total_poin ASC, s.nama_siswa ASC
                ");
                $stSiswaWali->execute([$idKelasWali]);
                $kelasRows = $stSiswaWali->fetchAll();
                $spWali = count(array_filter($kelasRows, fn($r) => (int)$r['total_poin'] < 50));
            ?>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6">
                    <div class="bg-white border border-gray-300 rounded p-4">
                        <div class="text-xs text-gray-500">Total Siswa Kelas <?= e($myKelas['nama_kelas']) ?></div>
                        <div class="text-3xl font-bold mt-1"><?= count($kelasRows) ?></div>
                    </div>
                    <div class="bg-white border border-gray-300 rounded p-4">
                        <div class="text-xs text-gray-500">Siswa Butuh SP (&lt; 50)</div>
                        <div class="text-3xl font-bold text-red-600 mt-1"><?= $spWali ?></div>
                    </div>
                    <div class="bg-white border border-gray-300 rounded p-4 col-span-2 md:col-span-1">
                        <div class="text-xs text-gray-500">Tahun Ajaran</div>
                        <div class="text-2xl font-bold text-slate-700 mt-1"><?= e($myKelas['tahun_ajaran']) ?></div>
                    </div>
                </div>

                <?php if ($tab === 'siswa'): ?>
                    <div class="bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="p-4 border-b border-gray-300 font-bold">Daftar Siswa & Rekap Poin</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-100 text-left">
                                    <tr>
                                        <th class="px-4 py-2.5 border-b">No</th>
                                        <th class="px-4 py-2.5 border-b">NIS</th>
                                        <th class="px-4 py-2.5 border-b">Nama Siswa</th>
                                        <th class="px-4 py-2.5 border-b">Total Poin</th>
                                        <th class="px-4 py-2.5 border-b">Jumlah Pelanggaran</th>
                                        <th class="px-4 py-2.5 border-b">Status</th>
                                        <th class="px-4 py-2.5 border-b">Riwayat</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($kelasRows as $i => $s):
                                        $isDanger = ((int)$s['total_poin'] < 50);
                                    ?>
                                    <tr class="border-b border-gray-200 <?= $isDanger ? 'bg-red-50' : 'hover:bg-gray-50' ?>">
                                        <td class="px-4 py-2.5 border-l-4 <?= $isDanger ? 'border-red-600' : 'border-transparent' ?>"><?= $i + 1 ?></td>
                                        <td class="px-4 py-2.5 font-mono text-xs"><?= e($s['nis']) ?></td>
                                        <td class="px-4 py-2.5 font-semibold"><?= e($s['nama_siswa']) ?></td>
                                        <td class="px-4 py-2.5 font-bold <?= $isDanger ? 'text-red-700' : '' ?>"><?= (int)$s['total_poin'] ?></td>
                                        <td class="px-4 py-2.5"><?= (int)$s['jml_pelanggaran'] ?>x</td>
                                        <td class="px-4 py-2.5">
                                            <?php if ($isDanger): ?>
                                                <span class="inline-block text-xs font-bold bg-red-600 text-white px-2 py-0.5 rounded">Butuh SP</span>
                                            <?php else: ?>
                                                <span class="inline-block text-xs font-semibold bg-gray-200 text-gray-700 px-2 py-0.5 rounded">Aman</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-2.5">
                                            <a href="?tab=riwayat&id_siswa=<?= (int)$s['id_siswa'] ?>"
                                               class="border border-gray-400 rounded px-2.5 py-1 text-xs hover:bg-gray-100 inline-block">
                                                Lihat
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($kelasRows)): ?>
                                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Belum ada siswa di kelas ini.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php else: // tab === 'riwayat' ?>
                    <?php
                    $filterSiswaId = (int)($_GET['id_siswa'] ?? 0);
                    $sqlR = "
                        SELECT cp.*, s.nama_siswa, s.nis, jp.jenis AS kategori
                        FROM catatan_poin cp
                        INNER JOIN siswa s ON cp.id_siswa = s.id_siswa
                        INNER JOIN jenis_poin jp ON cp.id_jenis_poin = jp.id_jenis_poin
                        WHERE s.id_kelas = ?
                    ";
                    $pR = [$idKelasWali];
                    if ($filterSiswaId > 0) {
                        $sqlR .= " AND s.id_siswa = ?";
                        $pR[] = $filterSiswaId;
                    }
                    $sqlR .= " ORDER BY cp.tanggal DESC, cp.id_catatan DESC";
                    $stR = $pdo->prepare($sqlR);
                    $stR->execute($pR);
                    $riwayatKelas = $stR->fetchAll();
                    ?>
                    <div class="bg-white border border-gray-300 rounded overflow-hidden">
                        <div class="p-4 border-b border-gray-300 flex flex-wrap items-center justify-between gap-3">
                            <span class="font-bold">Riwayat Pelanggaran & Prestasi Siswa Kelas <?= e($myKelas['nama_kelas']) ?></span>
                            <form method="GET" class="flex items-center gap-2">
                                <input type="hidden" name="tab" value="riwayat">
                                <select name="id_siswa" onchange="this.form.submit()" class="border border-gray-300 rounded px-3 py-1.5 text-sm bg-white">
                                    <option value="0">Semua Siswa Kelas</option>
                                    <?php foreach ($kelasRows as $kr): ?>
                                        <option value="<?= (int)$kr['id_siswa'] ?>" <?= $filterSiswaId === (int)$kr['id_siswa'] ? 'selected' : '' ?>>
                                            <?= e($kr['nama_siswa']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-100 text-left">
                                    <tr>
                                        <th class="px-4 py-2.5 border-b">Tanggal</th>
                                        <th class="px-4 py-2.5 border-b">Siswa</th>
                                        <th class="px-4 py-2.5 border-b">Jenis</th>
                                        <th class="px-4 py-2.5 border-b">Keterangan</th>
                                        <th class="px-4 py-2.5 border-b">Sanksi</th>
                                        <th class="px-4 py-2.5 border-b">Poin</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($riwayatKelas as $rk):
                                        $isNeg = ((int)$rk['poin'] < 0);
                                    ?>
                                    <tr class="border-b border-gray-200">
                                        <td class="px-4 py-2.5 whitespace-nowrap"><?= e($rk['tanggal']) ?></td>
                                        <td class="px-4 py-2.5 font-semibold"><?= e($rk['nama_siswa']) ?></td>
                                        <td class="px-4 py-2.5">
                                            <span class="text-xs font-semibold px-2 py-0.5 rounded <?= $isNeg ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                                                <?= ucfirst(e($rk['kategori'])) ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-2.5"><?= e($rk['keterangan']) ?></td>
                                        <td class="px-4 py-2.5 text-xs"><?= e($rk['jenis_sanksi'] ?? '-') ?></td>
                                        <td class="px-4 py-2.5 font-bold <?= $isNeg ? 'text-red-700' : 'text-green-700' ?>">
                                            <?= $isNeg ? (int)$rk['poin'] : '+' . (int)$rk['poin'] ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($riwayatKelas)): ?>
                                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada catatan pelanggaran atau prestasi.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

        <?php
        // =================================================================
        // 3. TAMPILAN DASHBOARD SISWA / ORANG TUA
        // =================================================================
        elseif ($role === 'siswa'):
            $stMe = $pdo->prepare("SELECT s.*, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON s.id_kelas = k.id_kelas WHERE s.id_user = ? LIMIT 1");
            $stMe->execute([$userId]);
            $me = $stMe->fetch();
        ?>
            <div class="text-xs text-gray-500 mb-0.5">Beranda / <?= $tab === 'konseling' ? 'Ajukan Konseling' : 'Beranda' ?></div>
            <h1 class="text-2xl font-bold mb-5">
                Dashboard Siswa <?= $me ? '— ' . e($me['nama_siswa']) . ' (' . e($me['nama_kelas'] ?? '') . ')' : '' ?>
            </h1>

            <?php if (!$me):
                $kelasOpts = $pdo->query("SELECT * FROM kelas ORDER BY nama_kelas ASC")->fetchAll();
            ?>
                <!-- Form Lengkapi Profil jika akun siswa baru register mandiri -->
                <div class="max-w-xl bg-white border border-gray-300 rounded-lg p-6 shadow-sm">
                    <h2 class="text-lg font-bold mb-1">Lengkapi Data Profil Siswa</h2>
                    <p class="text-sm text-gray-500 mb-4">
                        Akun Anda belum terhubung dengan data induk siswa. Silakan lengkapi data berikut untuk melihat poin kedisiplinan dan mengajukan konseling.
                    </p>
                    <form method="POST" class="space-y-3 text-sm">
                        <input type="hidden" name="action" value="lengkapi_profil">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block font-semibold mb-1">NIS *</label>
                                <input type="text" name="nis" required placeholder="Nomor Induk Siswa" class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">Kelas *</label>
                                <select name="id_kelas" required class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                    <?php foreach ($kelasOpts as $ko): ?>
                                        <option value="<?= (int)$ko['id_kelas'] ?>"><?= e($ko['nama_kelas']) ?> (<?= e($ko['tahun_ajaran']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Jenis Kelamin</label>
                            <select name="jenis_kelamin" class="w-full border border-gray-300 rounded px-3 py-2 bg-white">
                                <option value="L">Laki-laki</option>
                                <option value="P">Perempuan</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block font-semibold mb-1">Nama Orang Tua / Wali *</label>
                                <input type="text" name="nama_orang_tua" required class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-semibold mb-1">No. HP Orang Tua *</label>
                                <input type="text" name="no_hp_orang_tua" required class="w-full border border-gray-300 rounded px-3 py-2">
                            </div>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Alamat</label>
                            <textarea name="alamat" rows="2" class="w-full border border-gray-300 rounded px-3 py-2"></textarea>
                        </div>
                        <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded">
                            Simpan Profil Siswa
                        </button>
                    </form>
                </div>

            <?php else:
                $totalPoin = (int)$me['total_poin'];
                $pctBar    = min(100, max(0, $totalPoin));
            ?>
                <?php if ($tab === 'beranda'):
                    $stMyCat = $pdo->prepare("
                        SELECT cp.*, jp.jenis AS kategori
                        FROM catatan_poin cp
                        INNER JOIN jenis_poin jp ON cp.id_jenis_poin = jp.id_jenis_poin
                        WHERE cp.id_siswa = ?
                        ORDER BY cp.tanggal DESC, cp.id_catatan DESC
                    ");
                    $stMyCat->execute([(int)$me['id_siswa']]);
                    $myHistory = $stMyCat->fetchAll();
                ?>
                    <div class="grid lg:grid-cols-3 gap-6">
                        <!-- Kartu Total Poin -->
                        <div class="bg-white border border-gray-300 rounded p-6 text-center h-fit">
                            <div class="text-sm text-gray-500">Total Poin Saat Ini</div>
                            <div class="text-7xl font-bold my-2 <?= $totalPoin < 50 ? 'text-red-600' : 'text-slate-800' ?>">
                                <?= $totalPoin ?>
                            </div>
                            <div class="text-xs text-gray-500">Poin awal setiap siswa: 100</div>
                            <div class="h-2.5 bg-gray-200 rounded mt-4 overflow-hidden">
                                <div class="h-full <?= $totalPoin < 50 ? 'bg-red-600' : 'bg-blue-600' ?>" style="width: <?= $pctBar ?>%"></div>
                            </div>
                            <div class="text-xs text-gray-500 mt-2">Batas aman: 50 poin</div>

                            <?php if ($totalPoin < 50): ?>
                                <div class="mt-4 p-2.5 bg-red-50 border border-red-300 text-red-700 text-xs rounded font-semibold">
                                    Peringatan: Poin Anda di bawah batas aman (50). Segera temui Guru BK untuk pembinaan.
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Tabel Riwayat Sanksi & Prestasi -->
                        <div class="lg:col-span-2 bg-white border border-gray-300 rounded overflow-hidden">
                            <div class="p-4 border-b border-gray-300 font-bold">Riwayat Sanksi & Prestasi</div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-gray-100 text-left">
                                        <tr>
                                            <th class="px-4 py-2.5 border-b">Tanggal</th>
                                            <th class="px-4 py-2.5 border-b">Jenis</th>
                                            <th class="px-4 py-2.5 border-b">Keterangan</th>
                                            <th class="px-4 py-2.5 border-b">Sanksi</th>
                                            <th class="px-4 py-2.5 border-b">Poin</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($myHistory as $mh):
                                            $isNeg = ((int)$mh['poin'] < 0);
                                        ?>
                                        <tr class="border-b border-gray-200">
                                            <td class="px-4 py-2.5 whitespace-nowrap"><?= e($mh['tanggal']) ?></td>
                                            <td class="px-4 py-2.5">
                                                <span class="text-xs font-semibold px-2 py-0.5 rounded <?= $isNeg ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                                                    <?= $isNeg ? 'Sanksi' : 'Prestasi' ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-2.5"><?= e($mh['keterangan']) ?></td>
                                            <td class="px-4 py-2.5 text-xs"><?= e($mh['jenis_sanksi'] ?? '-') ?></td>
                                            <td class="px-4 py-2.5 font-bold <?= $isNeg ? 'text-red-700' : 'text-green-700' ?>">
                                                <?= $isNeg ? (int)$mh['poin'] : '+' . (int)$mh['poin'] ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if (empty($myHistory)): ?>
                                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Belum ada riwayat pelanggaran maupun prestasi.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                <?php else: // tab === 'konseling'
                    $stMyKs = $pdo->prepare("
                        SELECT ks.*, u.nama_lengkap AS guru_bk
                        FROM konseling ks
                        LEFT JOIN users u ON ks.id_user = u.id_user
                        WHERE ks.id_siswa = ?
                        ORDER BY ks.tanggal_pengajuan DESC, ks.id_konseling DESC
                    ");
                    $stMyKs->execute([(int)$me['id_siswa']]);
                    $myKonseling = $stMyKs->fetchAll();
                ?>
                    <div class="grid lg:grid-cols-2 gap-6">
                        <!-- Form Pengajuan Konseling -->
                        <div class="bg-white border border-gray-300 rounded p-5 h-fit">
                            <h2 class="font-bold text-base mb-4">Ajukan Jadwal Konseling</h2>
                            <form method="POST" class="space-y-4 text-sm">
                                <input type="hidden" name="action" value="ajukan_konseling">
                                <div>
                                    <label class="block font-semibold mb-1">Tanggal Pengajuan</label>
                                    <input type="date" name="tanggal_pengajuan" value="<?= date('Y-m-d') ?>" required
                                           class="w-full border border-gray-300 rounded px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Bidang / Kategori Konseling</label>
                                    <select name="kategori" class="w-full border border-gray-300 rounded px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="Pribadi">Pribadi</option>
                                        <option value="Belajar">Belajar</option>
                                        <option value="Sosial">Sosial</option>
                                        <option value="Karir">Karir</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block font-semibold mb-1">Topik / Hal yang Ingin Dikonsultasikan *</label>
                                    <textarea name="detail" rows="3" required placeholder="Ceritakan singkat topik yang ingin dibahas bersama Guru BK..."
                                              class="w-full border border-gray-300 rounded px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                                </div>
                                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-5 py-2.5 rounded transition">
                                    Ajukan Jadwal
                                </button>
                            </form>
                        </div>

                        <!-- Daftar Pengajuan Saya -->
                        <div class="bg-white border border-gray-300 rounded overflow-hidden">
                            <div class="p-4 border-b border-gray-300 font-bold">Pengajuan Saya</div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-gray-100 text-left">
                                        <tr>
                                            <th class="px-4 py-2.5 border-b">Tgl Ajuan</th>
                                            <th class="px-4 py-2.5 border-b">Topik & Catatan BK</th>
                                            <th class="px-4 py-2.5 border-b">Jadwal</th>
                                            <th class="px-4 py-2.5 border-b">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($myKonseling as $mk):
                                            $badge = match ($mk['status']) {
                                                'menunggu'  => 'bg-yellow-100 text-yellow-800',
                                                'disetujui' => 'bg-blue-100 text-blue-800',
                                                'selesai'   => 'bg-green-100 text-green-800',
                                                'ditolak'   => 'bg-red-100 text-red-800',
                                                default     => 'bg-gray-200 text-gray-700',
                                            };
                                        ?>
                                        <tr class="border-b border-gray-200">
                                            <td class="px-4 py-2.5 whitespace-nowrap"><?= e($mk['tanggal_pengajuan']) ?></td>
                                            <td class="px-4 py-2.5">
                                                <div><?= e($mk['topik']) ?></div>
                                                <?php if ($mk['catatan_bk']): ?>
                                                    <div class="text-xs text-blue-700 mt-1">Catatan BK: <?= e($mk['catatan_bk']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-2.5 whitespace-nowrap text-xs">
                                                <?= $mk['tanggal_jadwal'] ? e($mk['tanggal_jadwal']) . ' ' . substr((string)$mk['jam_jadwal'], 0, 5) : '-' ?>
                                            </td>
                                            <td class="px-4 py-2.5">
                                                <span class="text-xs font-semibold px-2 py-0.5 rounded <?= $badge ?>">
                                                    <?= ucfirst(e($mk['status'])) ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if (empty($myKonseling)): ?>
                                            <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Belum ada riwayat pengajuan konseling.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>

<script>
    function openModal(id) {
        const el = document.getElementById(id);
        if (el) {
            el.classList.remove('hidden');
            el.classList.add('flex');
        }
    }

    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) {
            el.classList.add('hidden');
            el.classList.remove('flex');
        }
    }

    function openEditSiswa(data) {
        document.getElementById('edit_id_siswa').value = data.id_siswa || '';
        document.getElementById('edit_nis').value = data.nis || '';
        document.getElementById('edit_id_kelas').value = data.id_kelas || '';
        document.getElementById('edit_nama_siswa').value = data.nama_siswa || '';
        document.getElementById('edit_jk').value = data.jenis_kelamin || 'L';
        document.getElementById('edit_total_poin').value = data.total_poin ?? 100;
        document.getElementById('edit_ortu').value = data.nama_orang_tua || '';
        document.getElementById('edit_hp').value = data.no_hp_orang_tua || '';
        document.getElementById('edit_alamat').value = data.alamat || '';
        openModal('modalEditSiswa');
    }

    function openModalKonseling(data) {
        document.getElementById('ks_id').value = data.id_konseling || '';
        document.getElementById('ks_siswa_nama').textContent = (data.nama_siswa || '') + ' (' + (data.nama_kelas || '-') + ')';
        document.getElementById('ks_topik_text').textContent = data.topik || '';
        document.getElementById('ks_status').value = data.status || 'menunggu';
        document.getElementById('ks_tgl').value = data.tanggal_jadwal || '';
        document.getElementById('ks_jam').value = data.jam_jadwal ? data.jam_jadwal.substring(0, 5) : '';
        document.getElementById('ks_catatan').value = data.catatan_bk || '';
        openModal('modalKonseling');
    }
</script>

</body>
</html>
