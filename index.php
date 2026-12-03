<?php
session_start();
require_once 'koneksi.php';

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    header("Location: dashboard.php");
    exit;
}

$error = '';
$success = '';
$activeTab = 'login';

// Proses Register (Khusus Siswa & Wali Kelas)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
    $activeTab    = 'register';
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $password     = $_POST['password'] ?? '';
    $role         = $_POST['role'] ?? '';

    if (!in_array($role, ['siswa', 'wali_kelas'], true)) {
        $error = "Pendaftaran mandiri hanya tersedia untuk Siswa dan Wali Kelas.";
    } elseif ($nama_lengkap === '' || $username === '' || $password === '') {
        $error = "Semua kolom registrasi wajib diisi!";
    } elseif (strlen($password) < 6) {
        $error = "Password minimal 6 karakter!";
    } else {
        $stmt = $pdo->prepare("SELECT id_user FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $error = "Username sudah terdaftar! Silakan gunakan username lain.";
        } else {
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $ins = $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, role, status) VALUES (?, ?, ?, ?, 'aktif')");
            if ($ins->execute([$username, $hashed, $nama_lengkap, $role])) {
                $success   = "Registrasi berhasil! Silakan login menggunakan akun Anda.";
                $activeTab = 'login';
            } else {
                $error = "Terjadi kesalahan saat menyimpan akun.";
            }
        }
    }
}

// Proses Login (Deteksi Role Otomatis dari Database)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $activeTab = 'login';
    $username  = trim($_POST['username'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = "Username dan password wajib diisi!";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] !== 'aktif') {
                $error = "Akun Anda berstatus nonaktif. Hubungi Super Admin / Guru BK.";
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']      = (int)$user['id_user'];
                $_SESSION['username']     = $user['username'];
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                $_SESSION['role']         = $user['role'];

                header("Location: dashboard.php");
                exit;
            }
        } else {
            $error = "Username atau password salah!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login & Register — Sistem Informasi Bimbingan Konseling</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4" style="background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 20px 20px;">

<div class="w-full max-w-5xl bg-white rounded-xl shadow-lg border border-gray-200 overflow-hidden grid md:grid-cols-2 min-h-[600px]">
    <!-- Panel Kiri -->
    <div class="hidden md:flex flex-col justify-between bg-slate-800 text-white p-10">
        <div>
            <div class="inline-flex items-center gap-2 bg-blue-600/20 border border-blue-400/30 text-blue-300 text-xs font-bold px-3 py-1 rounded-full mb-6">
                SIBK — SMK NEGERI 1 DEPOK
            </div>
            <h1 class="text-3xl font-bold leading-tight mb-3">Sistem Informasi Bimbingan Konseling</h1>
            <p class="text-slate-300 text-sm leading-relaxed">
                Pantau poin kedisiplinan, catat pelanggaran dan prestasi, serta ajukan layanan konseling secara terpusat dalam satu tempat.
            </p>
        </div>

        <div class="bg-slate-900/70 border border-slate-700 rounded-lg p-4 text-xs text-slate-300 space-y-1.5">
            <div class="font-semibold text-white mb-1">Akun Demo (Password: <code class="text-blue-400">password</code>)</div>
            <div>• <span class="text-amber-300 font-semibold">superadmin</span> — Super Admin</div>
            <div>• <span class="text-blue-300 font-semibold">admin</span> — Guru BK / Admin</div>
            <div>• <span class="text-emerald-300 font-semibold">wali</span> — Wali Kelas (X IPA 1)</div>
            <div>• <span class="text-purple-300 font-semibold">siswa</span> / <span class="text-purple-300 font-semibold">cahyo</span> — Siswa</div>
        </div>
    </div>

    <!-- Panel Kanan -->
    <div class="p-8 md:p-10 flex flex-col justify-center">
        <div class="flex border-b border-gray-300 mb-6">
            <button type="button" id="tabLogin" onclick="switchTab('login')"
                class="flex-1 pb-3 text-center font-semibold border-b-2 -mb-px transition <?= $activeTab === 'login' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-800' ?>">
                Login
            </button>
            <button type="button" id="tabRegister" onclick="switchTab('register')"
                class="flex-1 pb-3 text-center font-semibold border-b-2 -mb-px transition <?= $activeTab === 'register' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-800' ?>">
                Register
            </button>
        </div>

        <?php if ($error !== ''): ?>
            <div class="mb-4 p-3 rounded bg-red-50 border border-red-300 text-red-700 text-sm">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="mb-4 p-3 rounded bg-green-50 border border-green-300 text-green-700 text-sm">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <!-- Form Login -->
        <form id="formLogin" method="POST" class="<?= $activeTab === 'login' ? 'block' : 'hidden' ?>">
            <input type="hidden" name="action" value="login">
            <div class="mb-4">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Username</label>
                <input type="text" name="username" required placeholder="Masukkan username"
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-6">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Password</label>
                <input type="password" name="password" required placeholder="••••••••"
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded-lg transition">
                Masuk
            </button>
            <p class="text-sm text-gray-500 mt-5 text-center">
                Belum punya akun?
                <button type="button" onclick="switchTab('register')" class="text-blue-600 font-semibold hover:underline">Register</button>
            </p>
        </form>

        <!-- Form Register -->
        <form id="formRegister" method="POST" class="<?= $activeTab === 'register' ? 'block' : 'hidden' ?>">
            <input type="hidden" name="action" value="register">
            <div class="mb-4">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Nama Lengkap</label>
                <input type="text" name="nama_lengkap" required placeholder="Nama lengkap sesuai data sekolah"
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-4">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Username</label>
                <input type="text" name="username" required placeholder="Buat username unik"
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-4">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Password</label>
                <input type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter"
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-6">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Daftar sebagai</label>
                <select name="role" required class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="siswa">Siswa</option>
                    <option value="wali_kelas">Wali Kelas</option>
                </select>
                <span class="text-xs text-gray-500 mt-1 block">* Akun Admin / Guru BK dibuat oleh Super Admin.</span>
            </div>
            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded-lg transition">
                Buat Akun
            </button>
            <p class="text-sm text-gray-500 mt-5 text-center">
                Sudah punya akun?
                <button type="button" onclick="switchTab('login')" class="text-blue-600 font-semibold hover:underline">Login</button>
            </p>
        </form>
    </div>
</div>

<script>
    function switchTab(tab) {
        const formLogin = document.getElementById('formLogin');
        const formRegister = document.getElementById('formRegister');
        const tabLogin = document.getElementById('tabLogin');
        const tabRegister = document.getElementById('tabRegister');

        if (tab === 'login') {
            formLogin.classList.remove('hidden');
            formRegister.classList.add('hidden');
            tabLogin.className = 'flex-1 pb-3 text-center font-semibold border-b-2 -mb-px transition border-blue-600 text-blue-700';
            tabRegister.className = 'flex-1 pb-3 text-center font-semibold border-b-2 -mb-px transition border-transparent text-gray-500 hover:text-gray-800';
        } else {
            formRegister.classList.remove('hidden');
            formLogin.classList.add('hidden');
            tabRegister.className = 'flex-1 pb-3 text-center font-semibold border-b-2 -mb-px transition border-blue-600 text-blue-700';
            tabLogin.className = 'flex-1 pb-3 text-center font-semibold border-b-2 -mb-px transition border-transparent text-gray-500 hover:text-gray-800';
        }
    }
</script>

</body>
</html>
