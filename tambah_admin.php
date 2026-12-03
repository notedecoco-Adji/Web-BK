<?php
session_start();
require_once 'koneksi.php';

// Proteksi Khusus Super Admin
if (!isset($_SESSION['role'], $_SESSION['user_id']) || $_SESSION['role'] !== 'super_admin') {
    header("Location: dashboard.php");
    exit;
}

function e($val) {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Tambah Akun Admin / Super Admin Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_admin') {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $password     = $_POST['password'] ?? '';
    $role         = $_POST['role'] ?? 'admin';

    if (!in_array($role, ['admin', 'super_admin'], true)) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Role tidak valid!'];
    } elseif ($nama_lengkap === '' || $username === '' || $password === '') {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Semua bidang wajib diisi!'];
    } elseif (strlen($password) < 6) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Password minimal 6 karakter!'];
    } else {
        $cek = $pdo->prepare("SELECT id_user FROM users WHERE username = ?");
        $cek->execute([$username]);
        if ($cek->fetch()) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Username sudah digunakan!'];
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $ins = $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, role, status) VALUES (?, ?, ?, ?, 'aktif')");
            $ins->execute([$username, $hash, $nama_lengkap, $role]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Akun $role ($username) berhasil ditambahkan!"];
        }
    }
    header("Location: tambah_admin.php");
    exit;
}

// Toggle Status Aktif / Nonaktif
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    $targetId = (int)($_POST['id_user'] ?? 0);
    if ($targetId === (int)$_SESSION['user_id']) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Anda tidak dapat menonaktifkan akun Anda sendiri!'];
    } elseif ($targetId > 0) {
        $pdo->prepare("UPDATE users SET status = IF(status = 'aktif', 'nonaktif', 'aktif') WHERE id_user = ? AND role IN ('admin', 'super_admin')")
            ->execute([$targetId]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Status akun admin berhasil diperbarui.'];
    }
    header("Location: tambah_admin.php");
    exit;
}

$admins = $pdo->query("SELECT id_user, username, nama_lengkap, role, status, created_at FROM users WHERE role IN ('admin', 'super_admin') ORDER BY id_user DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Akun Admin — SIBK Super Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-100 text-slate-800">

<header class="bg-slate-800 text-white h-14 flex items-center justify-between px-6 shadow">
    <div class="flex items-center gap-3">
        <span class="font-bold text-lg tracking-tight">SIBK</span>
        <span class="text-slate-400 text-sm border-l border-slate-600 pl-3">Panel Super Admin</span>
    </div>
    <div class="flex items-center gap-4 text-sm">
        <span class="text-slate-300"><?= e($_SESSION['nama_lengkap']) ?></span>
        <a href="dashboard.php" class="bg-blue-600 hover:bg-blue-700 px-3 py-1.5 rounded font-medium transition">← Kembali ke Dashboard</a>
    </div>
</header>

<main class="max-w-6xl mx-auto p-6">
    <div class="mb-6">
        <div class="text-xs text-gray-500 mb-1">Super Admin / Manajemen Hak Akses</div>
        <h1 class="text-2xl font-bold">Kelola Akun Admin & Guru BK</h1>
    </div>

    <?php if ($flash): ?>
        <div class="mb-5 p-3.5 rounded border text-sm <?= $flash['type'] === 'success' ? 'bg-green-50 border-green-300 text-green-800' : 'bg-red-50 border-red-300 text-red-800' ?>">
            <?= e($flash['msg']) ?>
        </div>
    <?php endif; ?>

    <div class="grid lg:grid-cols-3 gap-6">
        <!-- Form Tambah Admin -->
        <div class="bg-white border border-gray-300 rounded-lg p-5 h-fit shadow-sm">
            <h2 class="font-bold text-base mb-1">Tambah Akun Admin Baru</h2>
            <p class="text-xs text-gray-500 mb-4">Hanya Super Admin yang memiliki otoritas menambahkan akun Guru BK / Admin.</p>

            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="create_admin">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap & Gelar</label>
                    <input type="text" name="nama_lengkap" required placeholder="Contoh: Ibu Ratna, S.Pd."
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Username Login</label>
                    <input type="text" name="username" required placeholder="Contoh: guru_ratna"
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password</label>
                    <input type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter"
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Role / Hak Akses</label>
                    <select name="role" class="w-full border border-gray-300 rounded px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="admin">Admin / Guru BK</option>
                        <option value="super_admin">Super Admin</option>
                    </select>
                </div>
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded text-sm transition">
                    + Simpan Akun Admin
                </button>
            </form>
        </div>

        <!-- Tabel Daftar Admin -->
        <div class="lg:col-span-2 bg-white border border-gray-300 rounded-lg overflow-hidden shadow-sm">
            <div class="p-4 border-b border-gray-300 flex items-center justify-between">
                <h2 class="font-bold text-base">Daftar Akun Pengelola Sistem</h2>
                <span class="text-xs text-gray-500">Total: <?= count($admins) ?> akun</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-100 text-left text-gray-600">
                        <tr>
                            <th class="px-4 py-2.5 border-b">No</th>
                            <th class="px-4 py-2.5 border-b">Username</th>
                            <th class="px-4 py-2.5 border-b">Nama Lengkap</th>
                            <th class="px-4 py-2.5 border-b">Role</th>
                            <th class="px-4 py-2.5 border-b">Status</th>
                            <th class="px-4 py-2.5 border-b">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admins as $i => $adm): ?>
                        <tr class="border-b border-gray-200 hover:bg-gray-50">
                            <td class="px-4 py-2.5"><?= $i + 1 ?></td>
                            <td class="px-4 py-2.5 font-mono text-xs font-semibold"><?= e($adm['username']) ?></td>
                            <td class="px-4 py-2.5 font-medium"><?= e($adm['nama_lengkap']) ?></td>
                            <td class="px-4 py-2.5">
                                <?php if ($adm['role'] === 'super_admin'): ?>
                                    <span class="bg-purple-100 text-purple-800 text-xs font-semibold px-2 py-0.5 rounded">Super Admin</span>
                                <?php else: ?>
                                    <span class="bg-blue-100 text-blue-800 text-xs font-semibold px-2 py-0.5 rounded">Admin / Guru BK</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="text-xs font-semibold px-2 py-0.5 rounded <?= $adm['status'] === 'aktif' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700' ?>">
                                    <?= ucfirst(e($adm['status'])) ?>
                                </span>
                            </td>
                            <td class="px-4 py-2.5">
                                <?php if ((int)$adm['id_user'] !== (int)$_SESSION['user_id']): ?>
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id_user" value="<?= (int)$adm['id_user'] ?>">
                                        <button type="submit" class="border border-gray-300 hover:bg-gray-100 px-2.5 py-1 rounded text-xs">
                                            <?= $adm['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-gray-400 italic">Akun Anda</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

</body>
</html>
