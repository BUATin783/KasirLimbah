<?php
// Mengaktifkan sesi untuk melacak status login pengguna
session_start();

// Cek jika pengguna sudah login, alihkan ke dashboard.php
if (isset($_SESSION['id_pengguna'])) {
    header("Location: dashboard.php");
    exit();
}

// Konfigurasi dan Koneksi Database
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir"; // Ganti dengan nama database Anda

$koneksi = new mysqli($servername, $username, $password, $dbname);

if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Fungsi untuk membuat hash kata sandi yang aman
function buat_hash_password($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Inisialisasi pesan
$pesan_sukses = "";
$pesan_error = "";

// Logika untuk memproses lupa kata sandi
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $input_nik = $_POST['nik'];
    $new_password = $_POST['new_password'];

    $sql_cek_nik = "SELECT id_pengguna FROM Pengguna WHERE id_pengguna = ?";
    $stmt_cek = $koneksi->prepare($sql_cek_nik);
    $stmt_cek->bind_param("s", $input_nik);
    $stmt_cek->execute();
    $result_cek = $stmt_cek->get_result();

    if ($result_cek->num_rows > 0) {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $sql_update = "UPDATE Pengguna SET password_hash = ? WHERE id_pengguna = ?";
        $stmt_update = $koneksi->prepare($sql_update);
        $stmt_update->bind_param("ss", $hashed_password, $input_nik);

        if ($stmt_update->execute()) {
            $pesan_sukses = "Kata sandi berhasil diatur ulang. Silakan <a href='login.php' class='font-bold text-blue-600 hover:underline'>login</a> dengan kata sandi baru Anda.";
        } else {
            $pesan_error = "Gagal memperbarui kata sandi: " . $stmt_update->error;
        }
    } else {
        $pesan_error = "NIK tidak ditemukan. Pastikan Anda memasukkan NIK yang benar.";
    }
}
$koneksi->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Kata Sandi Aplikasi Kasir</title>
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
        /* Style untuk ikon gembok */
        .password-toggle-icon {
            font-size: 1.5rem;
            cursor: pointer;
            transition: color 0.2s;
        }
    </style>
</head>
<body>

<div class="form-container">
    <h2>Lupa Kata Sandi</h2>
    <form method="POST" action="">
        <div class="form-group">
            <label for="nik_reset" class="form-label">Masukkan NIK Anda</label>
            <input type="text" id="nik_reset" name="nik" class="form-input" required>
        </div>
        <div class="form-group relative">
            <label for="new_password_reset" class="form-label">Kata Sandi Baru</label>
            <input type="password" id="new_password_reset" name="new_password" class="form-input pr-12" required>
            <button type="button" class="absolute right-3 top-9 text-gray-400 hover:text-gray-600 focus:outline-none" onclick="togglePasswordVisibility('new_password_reset')">
                <!-- Simbol gembok terkunci, ditampilkan secara default -->
                <span id="icon-lock-new_password_reset" class="password-toggle-icon">🔒</span>
                <!-- Simbol gembok terbuka, disembunyikan secara default -->
                <span id="icon-unlock-new_password_reset" class="password-toggle-icon hidden">🔓</span>
            </button>
        </div>
        <button type="submit" class="form-submit">Atur Ulang Kata Sandi</button>
    </form>
    <?php if (!empty($pesan_error)): ?>
        <p class="error-message message"><?php echo htmlspecialchars($pesan_error); ?></p>
    <?php endif; ?>
    <?php if (!empty($pesan_sukses)): ?>
        <p class="success-message message"><?php echo $pesan_sukses; ?></p>
    <?php endif; ?>
    <div class="links">
        <p class="link-text">Sudah ingat? <a href="login.php">Login di sini</a></p>
    </div>
</div>

<script>
    function togglePasswordVisibility(inputId) {
        const passwordInput = document.getElementById(inputId);
        const lockIcon = document.getElementById(`icon-lock-${inputId}`);
        const unlockIcon = document.getElementById(`icon-unlock-${inputId}`);

        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            if (lockIcon) lockIcon.classList.add('hidden');
            if (unlockIcon) unlockIcon.classList.remove('hidden');
        } else {
            passwordInput.type = 'password';
            if (lockIcon) lockIcon.classList.remove('hidden');
            if (unlockIcon) unlockIcon.classList.add('hidden');
        }
    }
</script>

</body>
</html>
