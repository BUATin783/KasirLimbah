<?php
// Mengaktifkan sesi untuk melacak status login pengguna
session_start();

// Atur zona waktu default ke Asia/Jakarta
date_default_timezone_set('Asia/Jakarta');

// Cek jika pengguna belum login, alihkan ke halaman login
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

// --- Bagian 1: Konfigurasi dan Koneksi Database ---
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Ambil pesan dari sesi jika ada, lalu hapus
$pesan = $_SESSION['pesan'] ?? '';
$tipe_pesan = $_SESSION['tipe_pesan'] ?? 'sukses';
unset($_SESSION['pesan']);
unset($_SESSION['tipe_pesan']);

// Fungsi untuk mendapatkan saldo akhir dari database
function getSaldoAkhir($koneksi) {
    $sql = "SELECT saldo_akhir FROM saldo_kas ORDER BY id_kas DESC LIMIT 1";
    $result = $koneksi->query($sql);
    if ($result && $result->num_rows > 0) {
        return (float) $result->fetch_assoc()['saldo_akhir'];
    }
    return 0.0;
}

// Fungsi untuk mendapatkan nama pengguna
function getNamaPengguna($koneksi, $id_pengguna) {
    $sql = "SELECT username FROM Pengguna WHERE id_pengguna = ?";
    $stmt = $koneksi->prepare($sql);
    $stmt->bind_param("s", $id_pengguna);
    $stmt->execute();
    $result = $stmt->get_result();
    $nama = $result->fetch_assoc()['username'] ?? 'Pengguna';
    $stmt->close();
    return $nama;
}

$saldo_akhir = getSaldoAkhir($koneksi);
$id_pengguna_login = $_SESSION['id_pengguna'];
$nama_pengguna_login = getNamaPengguna($koneksi, $id_pengguna_login);

// --- Bagian 2: Logika untuk memproses Tutup Shift ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tutup_shift'])) {
    $koneksi->begin_transaction();
    try {
        $tanggal_tutup = date('Y-m-d');
        // Buat variabel untuk nilai 0.0
        $nol = 0.0;
        
        // 1. Masukkan entri "Tutup Shift" sebagai pengeluaran
        $keterangan_tutup_shift = "Tutup Shift (" . $nama_pengguna_login . ")";
        $sql_tutup = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir, id_pengguna) VALUES (?, ?, 'Keluar', ?, ?, ?)";
        $stmt_tutup = $koneksi->prepare($sql_tutup);
        // Penting: Saldo akhir setelah "Tutup Shift" seharusnya menjadi 0, karena seluruh saldo ditarik.
        // Menggunakan variabel $nol untuk menghindari kesalahan "cannot be passed by reference"
        $stmt_tutup->bind_param("ssdds", $tanggal_tutup, $keterangan_tutup_shift, $saldo_akhir, $nol, $id_pengguna_login);
        $stmt_tutup->execute();
        $stmt_tutup->close();

        // 2. Masukkan entri "Saldo Awal Shift Baru"
        $keterangan_saldo_awal_baru = "Saldo Awal Shift Baru";
        $sql_insert_saldo_awal_baru = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir, id_pengguna) VALUES (?, ?, 'Masuk', ?, ?, ?)";
        $stmt_saldo_awal_baru = $koneksi->prepare($sql_insert_saldo_awal_baru);
        // Saldo awal shift baru dimulai dari 0.
        // Menggunakan variabel $nol untuk menghindari kesalahan "cannot be passed by reference"
        $stmt_saldo_awal_baru->bind_param("ssdds", $tanggal_tutup, $keterangan_saldo_awal_baru, $nol, $nol, $id_pengguna_login);
        $stmt_saldo_awal_baru->execute();
        $stmt_saldo_awal_baru->close();

        $koneksi->commit();
        $_SESSION['pesan'] = 'Shift berhasil ditutup! Saldo akhir Rp' . number_format($saldo_akhir, 0, ',', '.') . ' telah dicatat. Saldo kas saat ini adalah Rp0,00.';
        $_SESSION['tipe_pesan'] = 'sukses';
        
        // --- Bagian yang Diperbarui: Hapus sesi dan alihkan ke halaman login ---
        // Hapus semua variabel sesi
        session_unset();
        // Hancurkan sesi
        session_destroy();
        
        // Redirect ke halaman login setelah sesi dihapus
        header("Location: login.php");
        exit();

    } catch (mysqli_sql_exception $exception) {
        $koneksi->rollback();
        $_SESSION['pesan'] = 'Gagal menutup shift: ' . $exception->getMessage();
        $_SESSION['tipe_pesan'] = 'error';
    }
}

$koneksi->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tutup Shift</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; }
        .card { background-color: #ffffff; border-radius: 1rem; padding: 2.5rem; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); text-align: center; }
        .btn-red { background-color: #ef4444; color: #ffffff; transition: background-color 0.3s; }
        .btn-red:hover { background-color: #dc2626; }
        .btn-gray { background-color: #6b7280; color: #ffffff; transition: background-color 0.3s; }
        .btn-gray:hover { background-color: #4b5563; }
        .message-success { color: #16a34a; }
        .message-error { color: #ef4444; }
    </style>
</head>
<body class="flex items-center justify-center min-h-screen">

<div class="card max-w-lg mx-auto">
    <?php if ($pesan): ?>
        <div class="mb-4 text-center <?php echo $tipe_pesan == 'sukses' ? 'message-success' : 'message-error'; ?>">
            <p class="font-bold"><?php echo htmlspecialchars($pesan); ?></p>
        </div>
    <?php endif; ?>

    <div class="w-16 h-16 bg-red-100 text-red-500 mx-auto rounded-full flex items-center justify-center mb-4">
        <i class="fas fa-handshake-slash text-3xl"></i>
    </div>
    <h2 class="text-2xl font-bold text-gray-800 mb-2">Konfirmasi Tutup Shift</h2>
    <p class="text-gray-600 mb-6">Saldo akhir Anda saat ini adalah: <br><span class="font-bold text-xl text-green-600">Rp<?php echo htmlspecialchars(number_format($saldo_akhir, 0, ',', '.')); ?></span></p>

    <p class="text-sm font-semibold text-gray-700 mb-4">Pastikan saldo sudah sesuai sebelum menutup shift.</p>

    <form method="POST" action="tutup_shift.php">
        <button type="submit" name="tutup_shift" class="w-full px-4 py-3 font-bold rounded-lg shadow-md mb-2 btn-red">
            <i class="fas fa-sign-out-alt mr-2"></i>Tutup Shift dan Keluar
        </button>
    </form>
    <a href="dashboard.php" class="w-full inline-block px-4 py-3 font-bold rounded-lg shadow-md btn-gray">
        <i class="fas fa-arrow-left mr-2"></i>Kembali
    </a>
</div>

</body>
</html>
