<?php
// Mengaktifkan sesi untuk melacak status login pengguna
session_start();

// Cek jika pengguna sudah login, langsung alihkan ke halaman saldo_lanjut
if (isset($_SESSION['id_pengguna'])) {
    header("Location: saldo_lanjut.php");
    exit();
}

// Konfigurasi dan Koneksi Database
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Inisialisasi pesan
$pesan_error = "";

// Logika untuk memproses login
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $input_username = $_POST['username'];
    $input_password = $_POST['password'];

    // Ambil data pengguna termasuk hak_akses dan status
    $sql_login = "SELECT id_pengguna, password_hash, hak_akses, status FROM Pengguna WHERE username = ?";
    $stmt_login = $koneksi->prepare($sql_login);
    $stmt_login->bind_param("s", $input_username);
    $stmt_login->execute();
    $result_login = $stmt_login->get_result();

    if ($result_login->num_rows > 0) {
        $row = $result_login->fetch_assoc();
        
        // Verifikasi password
        if (password_verify($input_password, $row['password_hash'])) {
            // Cek status akun
            if ($row['status'] == 'aktif') {
                // Simpan data sesi
                $_SESSION['id_pengguna'] = $row['id_pengguna'];
                $_SESSION['username'] = $input_username;
                $_SESSION['hak_akses'] = $row['hak_akses'];

                // Arahkan ke halaman saldo_lanjut.php untuk semua pengguna
                header("Location: saldo_lanjut.php"); 
                exit();
            } elseif ($row['status'] == 'pending') {
                $pesan_error = "Akun Anda belum diaktifkan oleh Admin.";
            } else {
                $pesan_error = "Status akun tidak valid.";
            }
        } else {
            $pesan_error = "Password salah. Silakan coba lagi.";
        }
    } else {
        $pesan_error = "Username tidak ditemukan. Silakan coba lagi.";
    }
    $stmt_login->close();
}
$koneksi->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Aplikasi Kasir</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f0f4f8; display: flex; justify-content: center; align-items: center; min-height: 100vh; }
        .form-container { background-color: #ffffff; padding: 2.5rem; border-radius: 1.5rem; box-shadow: 0 10px 25px rgba(0,0,0,0.08); width: 100%; max-width: 420px; text-align: center; }
        h2 { color: #334155; margin-bottom: 2rem; font-size: 2rem; font-weight: 700; }
        .form-group { margin-bottom: 1.5rem; text-align: left; }
        .form-label { display: block; margin-bottom: 0.5rem; color: #4b5563; font-weight: 600; }
        .form-input { width: 100%; padding: 0.85rem; border: 1px solid #e2e8f0; border-radius: 0.75rem; box-sizing: border-box; transition: all 0.2s; }
        .form-input:focus { outline: none; border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2); }
        .form-submit { width: 100%; padding: 0.85rem; background-color: #3b82f6; color: white; border: none; border-radius: 0.75rem; cursor: pointer; font-weight: bold; transition: background-color 0.2s; }
        .form-submit:hover { background-color: #2563eb; }
        .message { margin-top: 1.5rem; }
        .error-message { color: #ef4444; }
        .success-message { color: #16a34a; }
        .links { margin-top: 1.5rem; }
        .link-text { color: #64748b; font-size: 0.875rem; }
        .link-text a { color: #3b82f6; font-weight: 600; text-decoration: none; transition: color 0.2s; }
        .link-text a:hover { color: #2563eb; text-decoration: underline; }
    </style>
</head>
<body>

<div class="form-container">
    <h2>Login</h2>
    <form method="POST" action="login.php">
        <div class="form-group">
            <label for="username" class="form-label">Username</label>
            <input type="text" id="username" name="username" class="form-input" required>
        </div>
        <div class="form-group relative">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password" class="form-input pr-12" required>
        </div>
        <button type="submit" class="form-submit">Login</button>
    </form>
    <?php if (!empty($pesan_error)): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mt-6" role="alert">
            <p><?php echo htmlspecialchars($pesan_error); ?></p>
        </div>
    <?php endif; ?>
    <div class="links">
        <p class="link-text">Belum punya akun? <a href="register.php">Daftar di sini</a></p>
        <p class="link-text mt-2">Lupa kata sandi? <a href="forgot_password.php">Atur ulang di sini</a></p>
    </div>
</div>

</body>
</html>
