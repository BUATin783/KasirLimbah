<?php
// Mengaktifkan sesi
session_start();

// Konfigurasi dan Koneksi Database
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Inisialisasi variabel
$pesan_sukses = "";
$pesan_error = "";
$mode_registrasi = "kasir"; // Default mode

// Cek apakah ada pengguna di database
$sql_cek_pengguna = "SELECT COUNT(*) AS total FROM Pengguna";
$result_cek = $koneksi->query($sql_cek_pengguna);
$row_cek = $result_cek->fetch_assoc();

if ($row_cek['total'] == 0) {
    $mode_registrasi = "admin"; // Jika tidak ada pengguna, mode menjadi registrasi admin pertama
}

// Proses form jika ada data yang dikirim
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username_input = trim($_POST['username']);
    $password_input = $_POST['password'];
    $konfirmasi_password = $_POST['konfirmasi_password'];
    // [PERBAIKAN] Ambil NIK dari form
    $nik_input = ($mode_registrasi == 'kasir') ? trim($_POST['nik']) : 'admin_' . uniqid();

    // Validasi dasar
    if (empty($username_input) || empty($password_input) || ($mode_registrasi == 'kasir' && empty($nik_input))) {
        $pesan_error = "NIK, Username, dan password tidak boleh kosong.";
    } elseif ($password_input !== $konfirmasi_password) {
        $pesan_error = "Password dan konfirmasi password tidak cocok.";
    } elseif (strlen($password_input) < 6) {
        $pesan_error = "Password minimal harus 6 karakter.";
    } else {
        // Cek duplikasi username
        $sql_cek_username = "SELECT id_pengguna FROM Pengguna WHERE username = ?";
        $stmt_cek_username = $koneksi->prepare($sql_cek_username);
        $stmt_cek_username->bind_param("s", $username_input);
        $stmt_cek_username->execute();
        $stmt_cek_username->store_result();

        if ($stmt_cek_username->num_rows > 0) {
            $pesan_error = "Username sudah digunakan. Silakan pilih yang lain.";
        } else {
            $validasi_lanjut = true;
            if ($mode_registrasi == 'kasir') {
                // Cek apakah NIK ada di tabel karyawan
                $sql_cek_nik = "SELECT NIK FROM karyawan WHERE NIK = ?";
                $stmt_cek_nik = $koneksi->prepare($sql_cek_nik);
                $stmt_cek_nik->bind_param("s", $nik_input);
                $stmt_cek_nik->execute();
                if ($stmt_cek_nik->get_result()->num_rows == 0) {
                    $pesan_error = "NIK tidak terdaftar sebagai karyawan.";
                    $validasi_lanjut = false;
                }
                $stmt_cek_nik->close();

                // Cek apakah NIK sudah punya akun
                if ($validasi_lanjut) {
                    $sql_cek_akun = "SELECT id_pengguna FROM Pengguna WHERE id_pengguna = ?";
                    $stmt_cek_akun = $koneksi->prepare($sql_cek_akun);
                    $stmt_cek_akun->bind_param("s", $nik_input);
                    $stmt_cek_akun->execute();
                    if ($stmt_cek_akun->get_result()->num_rows > 0) {
                        $pesan_error = "Karyawan dengan NIK ini sudah memiliki akun.";
                        $validasi_lanjut = false;
                    }
                    $stmt_cek_akun->close();
                }
            }

            if ($validasi_lanjut) {
                if ($mode_registrasi == "admin") {
                    $hak_akses = 'admin';
                    $status = 'aktif';
                } else {
                    $hak_akses = 'kasir';
                    $status = 'pending'; // Kasir yang daftar sendiri statusnya pending
                }
                
                $hashed_password = password_hash($password_input, PASSWORD_DEFAULT);

                $sql_insert = "INSERT INTO Pengguna (id_pengguna, username, password_hash, hak_akses, status) VALUES (?, ?, ?, ?, ?)";
                $stmt_insert = $koneksi->prepare($sql_insert);
                $stmt_insert->bind_param("sssss", $nik_input, $username_input, $hashed_password, $hak_akses, $status);

                if ($stmt_insert->execute()) {
                    if ($mode_registrasi == "admin") {
                        $pesan_sukses = "Registrasi Admin berhasil! Silakan <a href='login.php' class='font-bold text-blue-600 hover:underline'>login</a>.";
                    } else {
                        $pesan_sukses = "Registrasi berhasil! Akun Anda sedang menunggu persetujuan dari Admin.";
                    }
                } else {
                    $pesan_error = "Terjadi kesalahan saat registrasi.";
                }
                $stmt_insert->close();
            }
        }
        $stmt_cek_username->close();
    }
}

$koneksi->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi - Aplikasi Kasir</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f0f4f8; display: flex; justify-content: center; align-items: center; min-height: 100vh; }
        .form-container { background-color: #ffffff; padding: 2.5rem; border-radius: 1.5rem; box-shadow: 0 10px 25px rgba(0,0,0,0.08); width: 100%; max-width: 420px; text-align: center; }
        h2 { color: #334155; margin-bottom: 0.5rem; font-size: 2rem; font-weight: 700; }
        .subtitle { color: #64748b; margin-bottom: 2rem; }
        .form-group { margin-bottom: 1.5rem; text-align: left; }
        .form-label { display: block; margin-bottom: 0.5rem; color: #4b5563; font-weight: 600; }
        .form-input { width: 100%; padding: 0.85rem; border: 1px solid #e2e8f0; border-radius: 0.75rem; box-sizing: border-box; transition: all 0.2s; }
        .form-input:focus { outline: none; border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2); }
        .form-submit { width: 100%; padding: 0.85rem; background-color: #3b82f6; color: white; border: none; border-radius: 0.75rem; cursor: pointer; font-weight: bold; transition: background-color 0.2s; }
        .form-submit:hover { background-color: #2563eb; }
        .message { margin-top: 1.5rem; padding: 1rem; border-radius: 0.75rem; }
        .error-message { background-color: #fee2e2; color: #b91c1c; }
        .success-message { background-color: #dcfce7; color: #166534; }
        .links { margin-top: 1.5rem; }
        .link-text { color: #64748b; font-size: 0.875rem; }
        .link-text a { color: #3b82f6; font-weight: 600; text-decoration: none; transition: color 0.2s; }
        .link-text a:hover { color: #2563eb; text-decoration: underline; }
    </style>
</head>
<body>

<div class="form-container">
    <?php if ($mode_registrasi == 'admin'): ?>
        <h2>Registrasi Admin Pertama</h2>
        <p class="subtitle">Buat akun administrator utama untuk aplikasi.</p>
    <?php else: ?>
        <h2>Registrasi Akun Kasir</h2>
        <p class="subtitle">Daftarkan akun baru untuk kasir.</p>
    <?php endif; ?>

    <?php if (empty($pesan_sukses)): ?>
    <form method="POST" action="register.php">
        <?php if ($mode_registrasi == 'kasir'): ?>
        <div class="form-group">
            <label for="nik" class="form-label">NIK (Nomor Induk Karyawan)</label>
            <input type="text" id="nik" name="nik" class="form-input" required>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label for="username" class="form-label">Username</label>
            <input type="text" id="username" name="username" class="form-input" required>
        </div>
        <div class="form-group">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password" class="form-input" required>
        </div>
        <div class="form-group">
            <label for="konfirmasi_password" class="form-label">Konfirmasi Password</label>
            <input type="password" id="konfirmasi_password" name="konfirmasi_password" class="form-input" required>
        </div>
        <button type="submit" class="form-submit">
            <?php echo ($mode_registrasi == 'admin') ? 'Daftar Sebagai Admin' : 'Daftar Sebagai Kasir'; ?>
        </button>
    </form>
    <?php endif; ?>

    <?php if (!empty($pesan_error)): ?>
        <p class="error-message message"><?php echo htmlspecialchars($pesan_error); ?></p>
    <?php endif; ?>
    <?php if (!empty($pesan_sukses)): ?>
        <p class="success-message message"><?php echo $pesan_sukses; ?></p>
    <?php endif; ?>

    <div class="links">
        <p class="link-text">Sudah punya akun? <a href="login.php">Login di sini</a></p>
    </div>
</div>

</body>
</html>
