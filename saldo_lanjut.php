<?php
session_start();

// Cek jika pengguna belum login, alihkan ke halaman login
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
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

// Fungsi untuk mendapatkan nama pengguna
function getNamaPengguna($koneksi, $id_pengguna) {
    $sql = "SELECT username FROM pengguna WHERE id_pengguna = ?";
    $stmt = $koneksi->prepare($sql);
    $stmt->bind_param("s", $id_pengguna);
    $stmt->execute();
    $result = $stmt->get_result();
    $nama = $result->fetch_assoc()['username'] ?? 'Pengguna';
    $stmt->close();
    return $nama;
}

// Ambil nama pengguna dari sesi dan gunakan fungsi baru
$id_pengguna_saat_ini = $_SESSION['id_pengguna'];
$nama_pengguna = getNamaPengguna($koneksi, $id_pengguna_saat_ini);

// Proses form jika ada aksi
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['set_saldo_awal'])) {
        // PERBAIKAN: Hapus baris yang menghapus data dan mereset auto-increment.
        // Sekarang, hanya tambahkan entri baru.
        $koneksi->begin_transaction();
        try {
            // Ambil saldo awal dari input form
            $saldo_awal_input = isset($_POST['jumlah_saldo_awal']) ? (float)str_replace('.', '', $_POST['jumlah_saldo_awal']) : 0.0;
            
            // Buat keterangan "Shift Baru (nama kasir)"
            $keterangan_shift_baru = "Shift Baru ({$nama_pengguna})";
            $tanggal = date('Y-m-d H:i:s'); // Menggunakan waktu lengkap untuk entri yang unik

            // Masukkan saldo awal baru sebagai entri baru di database
            $sql_insert = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, 'Masuk', ?, ?)";
            $stmt = $koneksi->prepare($sql_insert);
            // Saldo akhir untuk baris ini adalah saldo awal yang diinput
            $stmt->bind_param("ssdd", $tanggal, $keterangan_shift_baru, $saldo_awal_input, $saldo_awal_input); 
            $stmt->execute();
            $koneksi->commit();

            // Atur pesan dan arahkan ke dashboard
            $_SESSION['pesan'] = "Saldo awal berhasil diatur untuk shift baru!";
            $_SESSION['tipe_pesan'] = 'sukses';
            header("Location: dashboard.php");
            exit();

        } catch (mysqli_sql_exception $exception) {
            $koneksi->rollback();
            $_SESSION['pesan'] = "Gagal mengatur saldo awal: " . $exception->getMessage();
            $_SESSION['tipe_pesan'] = 'error';
            header("Location: saldo_lanjut.php");
            exit();
        }
    }
}
$koneksi->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lanjutkan Saldo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; display: flex; justify-content: center; align-items: center; min-height: 100vh; }
        .card { background-color: #ffffff; padding: 2rem; border-radius: 1.5rem; box-shadow: 0 10px 25px rgba(0,0,0,0.08); width: 100%; max-width: 420px; text-align: center; }
        .btn-green { background-color: #22c55e; color: white; }
        .btn-green:hover { background-color: #16a34a; }
        .btn-blue { background-color: #3b82f6; color: white; }
        .btn-blue:hover { background-color: #2563eb; }
        .input-group { position: relative; margin-bottom: 1rem; }
        .input-group input { padding-left: 2.5rem; }
        .input-group .input-icon { position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%); color: #6b7280; }
        .input-group label { text-align: left; display: block; margin-bottom: 0.5rem; font-weight: 500; color: #4b5563; }
    </style>
</head>
<body>

<div class="card">
    <div class="w-16 h-16 bg-blue-100 text-blue-500 mx-auto rounded-full flex items-center justify-center mb-4">
        <i class="fas fa-wallet text-3xl"></i>
    </div>
    <h2 class="text-2xl font-bold text-gray-800 mb-2">Pilih Saldo Shift</h2>
    <p class="text-sm font-semibold text-gray-700 mb-4">Input Saldo Awal Baru:</p>
    
    <!-- Formulir untuk input saldo awal -->
    <form method="POST" action="saldo_lanjut.php">
        <div class="input-group">
            <label for="jumlah_saldo_awal" class="block text-sm font-semibold text-gray-700 mb-1">Jumlah Saldo Awal</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-500">
                    Rp
                </span>
                <input type="text" id="jumlah_saldo_awal" name="jumlah_saldo_awal" placeholder="0" 
                       class="w-full pl-10 pr-3 py-2 border rounded-lg focus:outline-none focus:ring focus:border-blue-300"
                       oninput="this.value = this.value.replace(/[^0-9]/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');">
            </div>
        </div>
        <button type="submit" name="set_saldo_awal" class="w-full px-4 py-3 font-bold rounded-lg shadow-md btn-blue">
            <i class="fas fa-sync-alt mr-2"></i>Input Saldo Awal Baru
        </button>
    </form>
</div>

</body>
</html>
