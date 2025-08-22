<?php
// Mengaktifkan sesi untuk melacak status login pengguna
session_start();

// Atur zona waktu default ke Asia/Jakarta
date_default_timezone_set('Asia/Jakarta');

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

// Cek jika pengguna belum login, alihkan ke halaman login
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

// Dapatkan NIK pengguna yang sedang login
$nik_login = $_SESSION['id_pengguna'];

// --- Bagian BARU: Memasukkan Data Karyawan ke Absensi secara otomatis ---
// Gunakan pernyataan yang disiapkan untuk mencegah SQL Injection
$queryKaryawan = "SELECT NIK FROM karyawan";
$resultKaryawan = $koneksi->query($queryKaryawan);

// Dapatkan tanggal hari ini
$tanggalHariIni = date('Y-m-d');

if ($resultKaryawan->num_rows > 0) {
    // Siapkan pernyataan INSERT untuk tabel absensi, tapi hanya NIK dan tanggal dulu
    $stmtInsertAbsensi = $koneksi->prepare("INSERT INTO absensi (NIK, tanggal) VALUES (?, ?)");

    // Siapkan pernyataan SELECT untuk memeriksa data yang sudah ada
    $stmtCheckAbsensi = $koneksi->prepare("SELECT COUNT(*) FROM absensi WHERE NIK = ? AND tanggal = ?");

    while ($row = $resultKaryawan->fetch_assoc()) {
        $nik = $row['NIK'];

        // Periksa apakah absensi untuk NIK dan tanggal ini sudah ada
        $stmtCheckAbsensi->bind_param("ss", $nik, $tanggalHariIni);
        $stmtCheckAbsensi->execute();
        $stmtCheckAbsensi->bind_result($count);
        $stmtCheckAbsensi->fetch();
        $stmtCheckAbsensi->reset(); // Reset untuk penggunaan selanjutnya

        if ($count == 0) {
            // Hanya buat record kosong tanpa status atau waktu_masuk
            $stmtInsertAbsensi->bind_param("ss", $nik, $tanggalHariIni);
            $stmtInsertAbsensi->execute();
        }
    }

    // Tutup pernyataan yang disiapkan
    if (isset($stmtInsertAbsensi)) $stmtInsertAbsensi->close();
    if (isset($stmtCheckAbsensi)) $stmtCheckAbsensi->close();
}


// --- Bagian 2: Mengambil Data ---
// Hitung pengguna yang menunggu aktivasi untuk notifikasi
$sql_pending_count = "SELECT COUNT(*) as count FROM Pengguna WHERE status = 'pending'";
$pending_count = $koneksi->query($sql_pending_count)->fetch_assoc()['count'];

// Mengambil Daftar Pengguna (untuk aktivasi)
$sql_pengguna_pending = "SELECT id_pengguna, username FROM Pengguna WHERE status = 'pending' ORDER BY username ASC";
$result_pengguna_pending = $koneksi->query($sql_pengguna_pending);
$pengguna_pending = [];
if ($result_pengguna_pending->num_rows > 0) {
    while($row = $result_pengguna_pending->fetch_assoc()) {
        $pengguna_pending[] = $row;
    }
}

// Mengambil Daftar Karyawan (untuk ditampilkan dan diedit)
$sql_karyawan = "SELECT NIK, nama, jabatan, status, foto FROM karyawan ORDER BY nama ASC";
$result_karyawan = $koneksi->query($sql_karyawan);
$daftar_karyawan = [];
if ($result_karyawan && $result_karyawan->num_rows > 0) {
    while($row = $result_karyawan->fetch_assoc()) {
        $daftar_karyawan[] = $row;
    }
}

// Mengambil daftar karyawan yang belum memiliki akun untuk form registrasi
$sql_karyawan_no_account = "SELECT k.NIK, k.nama FROM karyawan k WHERE k.status = 'Aktif' AND k.NIK NOT IN (SELECT id_pengguna FROM Pengguna) ORDER BY k.nama ASC";
$result_karyawan_no_account = $koneksi->query($sql_karyawan_no_account);

// Mengambil daftar kasir yang sudah terdaftar
$sql_kasir_terdaftar = "
    SELECT 
        p.username, 
        p.status,
        k.nama,
        k.foto,
        k.NIK
    FROM Pengguna p
    JOIN karyawan k ON p.id_pengguna = k.NIK
    WHERE p.hak_akses = 'kasir'
    ORDER BY k.nama ASC";
$result_kasir_terdaftar = $koneksi->query($sql_kasir_terdaftar);
$daftar_kasir = [];
if ($result_kasir_terdaftar && $result_kasir_terdaftar->num_rows > 0) {
    while($row = $result_kasir_terdaftar->fetch_assoc()) {
        $daftar_kasir[] = $row;
    }
}

// Mengambil Data Absensi Karyawan
$sql_absensi = "
    SELECT 
        a.id, 
        a.NIK, 
        k.nama, 
        a.tanggal, 
        a.waktu_masuk, 
        a.waktu_keluar,
        a.status
    FROM absensi a
    JOIN karyawan k ON a.NIK = k.NIK
    ORDER BY a.tanggal DESC, a.waktu_masuk DESC";
$result_absensi = $koneksi->query($sql_absensi);
$daftar_absensi = [];
if ($result_absensi && $result_absensi->num_rows > 0) {
    while($row = $result_absensi->fetch_assoc()) {
        $daftar_absensi[] = $row;
    }
}


// --- Bagian 3: Memproses Aksi Form ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $pesan_internal = '';
    $tipe_pesan_internal = 'sukses';

    if (isset($_POST['aktivasi_pengguna'])) {
        $id_pengguna_aktivasi = $_POST['id_pengguna'];
        $hak_akses_baru = $_POST['hak_akses'];
        $status_baru = 'aktif';
        $sql_update_pengguna = "UPDATE Pengguna SET hak_akses = ?, status = ? WHERE id_pengguna = ?";
        $stmt_update = $koneksi->prepare($sql_update_pengguna);
        $stmt_update->bind_param("sss", $hak_akses_baru, $status_baru, $id_pengguna_aktivasi);
        if ($stmt_update->execute()) {
            $pesan_internal = "Pengguna berhasil diaktifkan.";
        } else {
            $pesan_internal = "Gagal mengaktifkan pengguna.";
            $tipe_pesan_internal = 'error';
        }
        $stmt_update->close();
    }
    elseif (isset($_POST['add_karyawan'])) {
        $nik = $_POST['nik_add'];
        $nama = $_POST['nama_add'];
        $jabatan = $_POST['jabatan_add'];
        $status_karyawan = 'Aktif';
        
        $nama_foto_baru = null;
        if (isset($_FILES['foto_add']) && $_FILES['foto_add']['error'] == 0) {
            $target_dir = "uploads/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $nama_foto_baru = uniqid() . '_' . basename($_FILES["foto_add"]["name"]);
            $target_file = $target_dir . $nama_foto_baru;
            if (!move_uploaded_file($_FILES["foto_add"]["tmp_name"], $target_file)) {
                $nama_foto_baru = null;
                $pesan_internal = "Gagal mengunggah foto.";
                $tipe_pesan_internal = 'error';
            }
        }

        if ($tipe_pesan_internal !== 'error') {
            $sql_cek_karyawan = "SELECT NIK FROM karyawan WHERE NIK = ?";
            $stmt_cek = $koneksi->prepare($sql_cek_karyawan);
            $stmt_cek->bind_param("s", $nik);
            $stmt_cek->execute();
            if ($stmt_cek->get_result()->num_rows > 0) {
                $pesan_internal = "NIK sudah terdaftar.";
                $tipe_pesan_internal = 'error';
            } else {
                $sql_insert = "INSERT INTO karyawan (NIK, nama, jabatan, status, foto) VALUES (?, ?, ?, ?, ?)";
                $stmt_insert = $koneksi->prepare($sql_insert);
                $stmt_insert->bind_param("sssss", $nik, $nama, $jabatan, $status_karyawan, $nama_foto_baru);
                if ($stmt_insert->execute()) {
                    $pesan_internal = "Karyawan baru berhasil ditambahkan.";
                } else {
                    $pesan_internal = "Gagal menambahkan karyawan.";
                    $tipe_pesan_internal = 'error';
                }
                $stmt_insert->close();
            }
            $stmt_cek->close();
        }
    }
    elseif (isset($_POST['edit_karyawan'])) {
        $nik_edit = $_POST['nik_edit'];
        $nama_edit = $_POST['nama_edit'];
        $jabatan_edit = $_POST['jabatan_edit'];
        $status_edit = $_POST['status_edit'];
        $foto_lama = $_POST['foto_lama'];
        $nama_foto_baru = $foto_lama;
        if (isset($_FILES['foto_edit']) && $_FILES['foto_edit']['error'] == 0) {
            $target_dir = "uploads/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $nama_foto_baru = uniqid() . '_' . basename($_FILES["foto_edit"]["name"]);
            $target_file = $target_dir . $nama_foto_baru;
            if (move_uploaded_file($_FILES["foto_edit"]["tmp_name"], $target_file)) {
                if (!empty($foto_lama) && file_exists($target_dir . $foto_lama)) {
                    unlink($target_dir . $foto_lama);
                }
            } else {
                $nama_foto_baru = $foto_lama;
                $pesan_internal = "Gagal mengunggah foto baru.";
                $tipe_pesan_internal = 'error';
            }
        }
        $sql_update_karyawan = "UPDATE karyawan SET nama = ?, jabatan = ?, status = ?, foto = ? WHERE NIK = ?";
        $stmt_update_k = $koneksi->prepare($sql_update_karyawan);
        $stmt_update_k->bind_param("sssss", $nama_edit, $jabatan_edit, $status_edit, $nama_foto_baru, $nik_edit);
        if ($stmt_update_k->execute()) {
             $pesan_internal = "Data karyawan berhasil diperbarui.";
        } else {
            $pesan_internal = "Gagal memperbarui data karyawan.";
            $tipe_pesan_internal = 'error';
        }
        $stmt_update_k->close();
    }
    elseif (isset($_POST['registrasi_kasir'])) {
        $nik_karyawan = $_POST['nik_karyawan'];
        $username_baru = $_POST['username_baru'];
        $password_baru = $_POST['password_baru'];
        $password_hash = password_hash($password_baru, PASSWORD_DEFAULT);

        $sql_cek_user = "SELECT username FROM Pengguna WHERE username = ?";
        $stmt_cek_user = $koneksi->prepare($sql_cek_user);
        $stmt_cek_user->bind_param("s", $username_baru);
        $stmt_cek_user->execute();
        if ($stmt_cek_user->get_result()->num_rows > 0) {
            $pesan_internal = "Username sudah digunakan. Silakan pilih username lain.";
            $tipe_pesan_internal = 'error';
        } else {
            $sql_register = "INSERT INTO Pengguna (id_pengguna, username, password_hash, hak_akses, status) VALUES (?, ?, ?, 'kasir', 'aktif')";
            $stmt_register = $koneksi->prepare($sql_register);
            $stmt_register->bind_param("sss", $nik_karyawan, $username_baru, $password_hash);
            if ($stmt_register->execute()) {
                $pesan_internal = "Registrasi berhasil! Akun kasir telah aktif dan bisa digunakan.";
            } else {
                $pesan_internal = "Gagal melakukan registrasi.";
                $tipe_pesan_internal = 'error';
            }
            $stmt_register->close();
        }
        $stmt_cek_user->close();
    }
    elseif (isset($_POST['toggle_akun_status'])) {
        $nik_akun = $_POST['nik_akun'];
        $status_sekarang = $_POST['status_sekarang'];
        $status_baru = ($status_sekarang == 'aktif') ? 'nonaktif' : 'aktif';
        
        $sql_toggle = "UPDATE Pengguna SET status = ? WHERE id_pengguna = ?";
        $stmt_toggle = $koneksi->prepare($sql_toggle);
        $stmt_toggle->bind_param("ss", $status_baru, $nik_akun);
        if ($stmt_toggle->execute()) {
            $pesan_internal = "Status akun berhasil diubah menjadi " . $status_baru . ".";
        } else {
            $pesan_internal = "Gagal mengubah status akun.";
            $tipe_pesan_internal = 'error';
        }
        $stmt_toggle->close();
    }
    elseif (isset($_POST['hapus_akun'])) {
        $nik_akun_hapus = $_POST['nik_akun_hapus'];
        
        $sql_hapus = "DELETE FROM Pengguna WHERE id_pengguna = ?";
        $stmt_hapus = $koneksi->prepare($sql_hapus);
        $stmt_hapus->bind_param("s", $nik_akun_hapus);
        if ($stmt_hapus->execute()) {
            $pesan_internal = "Akun kasir berhasil dihapus.";
        } else {
            $pesan_internal = "Gagal menghapus akun kasir.";
            $tipe_pesan_internal = 'error';
        }
        $stmt_hapus->close();
    }
    
    $_SESSION['pesan'] = $pesan_internal;
    $_SESSION['tipe_pesan'] = $tipe_pesan_internal;
    // Ganti ke halaman saat ini untuk menampilkan pesan
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Karyawan - Aplikasi Kasir</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; }
        .modal { 
            display: none; 
            background-color: rgba(0, 0, 0, 0.5);
            visibility: hidden;
            opacity: 0;
            transition: visibility 0s, opacity 0.3s;
        }
        .modal.show { 
            display: flex;
            visibility: visible;
            opacity: 1;
        }
        .modal-content-container {
            background-color: white;
            padding: 2rem;
            border-radius: 1.5rem;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            max-width: 90%;
            width: 400px;
            position: relative;
            transform: scale(0.95);
            transition: transform 0.3s ease-out;
        }
        .modal.show .modal-content-container {
            transform: scale(1);
        }
        /* Style untuk langkah interaktif di modal panduan */
        .step {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding: 1rem;
            background-color: #f9fafb;
            border-radius: 1rem;
            transition: background-color 0.3s ease;
        }
        .step:hover {
            background-color: #f3f4f6;
        }
        .step-icon {
            flex-shrink: 0;
            width: 2.5rem;
            height: 2.5rem;
            background-color: #e0f2fe;
            color: #0b95f2;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            font-weight: bold;
        }
        /* Tambahan CSS untuk membuat modal panduan dapat digulir */
        #fingerprint-info-modal .modal-content-container .space-y-4 {
            max-height: 70vh; /* Atur tinggi maksimum, sesuaikan jika perlu */
            overflow-y: auto; /* Aktifkan gulir vertikal */
            padding-right: 1rem; /* Beri ruang agar tidak menempel ke scrollbar */
        }

        /* Responsive styling for absensi section */
        .absensi-table-container {
            overflow-x: auto;
        }
        .absensi-table-desktop {
            display: none;
        }
        .absensi-list-mobile {
            display: block;
        }
        @media (min-width: 1024px) { /* lg breakpoint */
            .absensi-table-desktop {
                display: table;
            }
            .absensi-list-mobile {
                display: none;
            }
        }
    </style>
</head>
<body class="p-4 sm:p-6">
    <div class="max-w-7xl mx-auto">
        
<header class="mb-6 flex flex-row justify-between items-start gap-4">
    <div class="flex-1">
        <h1 class="text-3xl font-extrabold text-gray-800">Manajemen Karyawan & Akun</h1>
        <p class="text-gray-500 mt-1">Kelola data karyawan dan aktivasi akun baru.</p>
    </div>
    <div class="flex items-center gap-2">
        <button id="notif-btn" class="relative flex-shrink-0 px-4 py-2.5 bg-white text-gray-700 font-bold rounded-full shadow-md hover:bg-gray-100 transition duration-300">
            <i class="fas fa-bell"></i>
            <?php if ($pending_count > 0): ?>
            <span class="absolute top-0 right-0 -mt-1 -mr-1 flex h-5 w-5 items-center justify-center rounded-full bg-red-500 text-white text-xs"><?php echo $pending_count; ?></span>
            <?php endif; ?>
        </button>
        <a id="back-btn" href="dashboard.php" class="flex-shrink-0 flex items-center px-5 py-2.5 bg-gray-800 text-white font-bold rounded-full shadow-md hover:bg-gray-900 transition duration-300">
            <i class="fas fa-arrow-left sm:mr-2"></i>
            <span class="hidden sm:inline">Dashboard</span>
        </a>
    </div>
</header>

        <?php if (!empty($pesan)): ?>
        <div id="alert-box" class="<?php echo $tipe_pesan === 'sukses' ? 'bg-green-100 border-green-400 text-green-700' : 'bg-red-100 border-red-400 text-red-700'; ?> px-4 py-3 rounded-lg relative mb-6" role="alert">
            <span class="block sm:inline"><?php echo htmlspecialchars($pesan); ?></span>
            <button onclick="document.getElementById('alert-box').style.display='none'" class="absolute top-0 bottom-0 right-0 px-4 py-3"><i class="fas fa-times"></i></button>
        </div>
        <?php endif; ?>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mt-8">
            <!-- Kartu Registrasi Akun Kasir -->
            <div class="bg-white p-6 rounded-2xl shadow-xl space-y-6">
                <h3 class="text-xl font-bold text-gray-800 mb-4">Registrasi Akun Kasir</h3>
                <form method="POST" action="laporan_harian.php" class="space-y-4">
                    <div>
                        <label for="nik_karyawan" class="block text-sm font-medium text-gray-700 mb-1">Pilih Karyawan</label>
                        <select id="nik_karyawan" name="nik_karyawan" required class="mt-1 block w-full px-4 py-3 rounded-lg border-gray-300 bg-gray-50">
                            <option value="">-- Pilih Karyawan --</option>
                            <?php if ($result_karyawan_no_account && $result_karyawan_no_account->num_rows > 0) {
                                while($k_no_acc = $result_karyawan_no_account->fetch_assoc()) {
                                    echo '<option value="'.htmlspecialchars($k_no_acc['NIK']).'">'.htmlspecialchars($k_no_acc['nama']).'</option>';
                                }
                            } ?>
                        </select>
                    </div>
                    <div>
                        <label for="username_baru" class="block text-sm font-medium text-gray-700 mb-1">Username Baru</label>
                        <input type="text" name="username_baru" id="username_baru" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3" placeholder="Masukkan username">
                    </div>
                    <div>
                        <label for="password_baru" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                        <input type="password" name="password_baru" id="password_baru" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3" placeholder="Masukkan password">
                    </div>
                    <button type="submit" name="registrasi_kasir" class="w-full px-4 py-3 bg-green-600 text-white font-bold rounded-lg shadow-md hover:bg-green-700">
                        <i class="fas fa-user-plus mr-2"></i>Daftarkan Akun
                    </button>
                </form>
            </div>

            <!-- Kartu Daftar Akun Kasir -->
            <div class="bg-white p-6 rounded-2xl shadow-xl">
                <h3 class="text-xl font-bold text-gray-800 mb-4">Daftar Akun Kasir</h3>
                <div class="overflow-y-auto max-h-[400px] space-y-3 pr-2">
                    <?php if (empty($daftar_kasir)): ?>
                        <p class="text-sm text-gray-500 text-center py-4">Belum ada akun kasir yang terdaftar.</p>
                    <?php else: ?>
                        <?php foreach ($daftar_kasir as $kasir): ?>
                            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                                <div class="flex items-center gap-3">
                                    <img src="<?php echo (!empty($kasir['foto']) && file_exists('uploads/' . $kasir['foto'])) ? 'uploads/' . $kasir['foto'] : 'https://i.pravatar.cc/40?u=' . $kasir['NIK']; ?>" alt="Foto" class="w-10 h-10 rounded-full object-cover">
                                    <div>
                                        <p class="font-bold text-gray-800"><?php echo htmlspecialchars($kasir['nama']); ?></p>
                                        <p class="text-sm text-gray-500">@<?php echo htmlspecialchars($kasir['username']); ?></p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full <?php echo ($kasir['status'] == 'aktif') ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?php echo htmlspecialchars($kasir['status']); ?>
                                    </span>
                                    <button 
                                        class="kelola-akun-btn text-indigo-600 hover:text-indigo-900"
                                        data-nik="<?php echo htmlspecialchars($kasir['NIK']); ?>"
                                        data-nama="<?php echo htmlspecialchars($kasir['nama']); ?>"
                                        data-username="<?php echo htmlspecialchars($kasir['username']); ?>"
                                        data-status="<?php echo htmlspecialchars($kasir['status']); ?>"
                                    >
                                        <i class="fas fa-cog"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Kartu Daftar Karyawan -->
            <div class="bg-white p-6 rounded-2xl shadow-xl">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-xl font-bold text-gray-800">Daftar Karyawan</h3>
                    <button id="add-karyawan-btn" class="px-4 py-2 bg-blue-600 text-white font-medium rounded-lg shadow hover:bg-blue-700 transition duration-300">
                        <i class="fas fa-user-plus sm:mr-2"></i>
                        <span class="hidden sm:inline">Tambah</span>
                    </button>
                </div>
                <div class="overflow-y-auto max-h-[400px] space-y-3 pr-2">
                    <?php if (empty($daftar_karyawan)): ?>
                        <p class="text-sm text-gray-500 text-center py-4">Belum ada data karyawan.</p>
                    <?php else: ?>
                        <?php foreach ($daftar_karyawan as $karyawan): ?>
                            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                                <div class="flex items-center gap-3">
                                    <img src="<?php echo (!empty($karyawan['foto']) && file_exists('uploads/' . $karyawan['foto'])) ? 'uploads/' . $karyawan['foto'] : 'https://i.pravatar.cc/40?u=' . $karyawan['NIK']; ?>" alt="Foto" class="w-10 h-10 rounded-full object-cover">
                                    <div>
                                        <p class="font-bold text-gray-800"><?php echo htmlspecialchars($karyawan['nama']); ?></p>
                                        <p class="text-sm text-gray-500"><?php echo htmlspecialchars($karyawan['jabatan']); ?></p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full 
                                        <?php echo ($karyawan['status'] == 'Aktif') ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?php echo htmlspecialchars($karyawan['status']); ?>
                                    </span>
                                    <button 
                                        class="edit-karyawan-btn text-indigo-600 hover:text-indigo-900"
                                        data-nik="<?php echo htmlspecialchars($karyawan['NIK']); ?>"
                                        data-nama="<?php echo htmlspecialchars($karyawan['nama']); ?>"
                                        data-jabatan="<?php echo htmlspecialchars($karyawan['jabatan']); ?>"
                                        data-status="<?php echo htmlspecialchars($karyawan['status']); ?>"
                                        data-foto="<?php echo htmlspecialchars($karyawan['foto']); ?>"
                                    >
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

<!-- Kartu Daftar Absensi Karyawan -->
<div class="bg-white p-6 rounded-2xl shadow-xl lg:col-span-3">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center">
            <h3 class="text-xl font-bold text-gray-800">Daftar Absensi Karyawan</h3>
            <button id="show-fingerprint-info-btn" 
                    class="ml-2 w-6 h-6 flex items-center justify-center bg-gray-200 text-gray-600 rounded-full font-bold text-xs hover:bg-gray-300 transition duration-300">
                ?
            </button>
        </div>
    </div>

    <!-- Filter -->
    <form method="GET" class="flex flex-col md:flex-row gap-3 mb-4">
        <!-- Filter Nama -->
        <input type="text" name="nama" value="<?= htmlspecialchars($_GET['nama'] ?? '') ?>"
               placeholder="Cari nama..." 
               class="px-3 py-2 border rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">

        <!-- Filter Status -->
        <select name="status" class="px-3 py-2 border rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
            <option value="">Semua Status</option>
            <option value="Hadir" <?= (($_GET['status'] ?? '') == 'Hadir') ? 'selected' : '' ?>>Hadir</option>
            <option value="Lupa Absen Pulang" <?= (($_GET['status'] ?? '') == 'Lupa Absen Pulang') ? 'selected' : '' ?>>Lupa Absen Pulang</option>
            <option value="Mangkir" <?= (($_GET['status'] ?? '') == 'Mangkir') ? 'selected' : '' ?>>Mangkir</option>
        </select>

        <!-- Filter Tanggal -->
        <input type="date" name="tanggal" value="<?= htmlspecialchars($_GET['tanggal'] ?? '') ?>"
               class="px-3 py-2 border rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">

        <!-- Tombol -->
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700">
            Filter
        </button>
        <a href="?" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-sm hover:bg-gray-300">
            Reset
        </a>
    </form>

    <?php
    // ===== Filter Data PHP =====
    $filtered_absensi = array_filter($daftar_absensi, function ($item) {
        $nama = $_GET['nama'] ?? '';
        $status = $_GET['status'] ?? '';
        $tanggal = $_GET['tanggal'] ?? '';

        return 
            ($nama === '' || stripos($item['nama'], $nama) !== false) &&
            ($status === '' || $item['status'] === $status) &&
            ($tanggal === '' || $item['tanggal'] === $tanggal);
    });
    ?>

    <!-- Tampilan Tabel untuk Desktop -->
    <div class="overflow-y-auto max-h-96 hidden md:block">
        <table class="min-w-full border-collapse">
            <thead class="bg-gradient-to-r from-cyan-500 to-blue-500 text-white sticky top-0 z-10">
                <tr>
                    <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider rounded-tl-xl">NIK</th>
                    <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Nama</th>
                    <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Tanggal</th>
                    <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Masuk</th>
                    <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Keluar</th>
                    <th class="px-6 py-4 text-center text-sm font-semibold uppercase tracking-wider rounded-tr-xl">Status</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if (empty($filtered_absensi)): ?>
                    <tr>
                        <td colspan="6" class="px-6 py-4 text-center text-gray-500">Tidak ada data absensi.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($filtered_absensi as $absensi): ?>
                        <tr>
                            <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= htmlspecialchars($absensi['NIK']); ?></td>
                            <td class="px-6 py-4 text-sm text-gray-500"><?= htmlspecialchars($absensi['nama']); ?></td>
                            <td class="px-6 py-4 text-sm text-gray-500"><?= htmlspecialchars($absensi['tanggal']); ?></td>
                            <td class="px-6 py-4 text-sm text-gray-500"><?= htmlspecialchars($absensi['waktu_masuk'] ?? '-'); ?></td>
                            <td class="px-6 py-4 text-sm text-gray-500"><?= htmlspecialchars($absensi['waktu_keluar'] ?? '-'); ?></td>
                            <td class="px-6 py-4">
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                    <?php
                                        $status = $absensi['status'];
                                        if ($status == 'Hadir') {
                                            echo 'bg-green-100 text-green-800';
                                        } elseif ($status == 'Lupa Absen Pulang') {
                                            echo 'bg-yellow-100 text-yellow-800';
                                        } elseif ($status == 'Mangkir') {
                                            echo 'bg-red-100 text-red-800';
                                        } else {
                                            echo 'bg-gray-100 text-gray-800';
                                        }
                                    ?>
                                "><?= htmlspecialchars($status); ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Tampilan Card untuk Mobile -->
    <div class="max-h-[600px] overflow-y-auto space-y-4 lg:hidden">
        <?php if (empty($filtered_absensi)): ?>
            <p class="text-sm text-gray-500 text-center py-4">Tidak ada data absensi.</p>
        <?php else: ?>
            <?php foreach ($filtered_absensi as $absensi): ?>
                <div class="bg-gray-50 p-4 rounded-lg shadow-sm">
                    <div class="flex justify-between items-center mb-2">
                    <h4 class="font-bold text-gray-800 text-base">
                        <?= htmlspecialchars($absensi['nama']); ?>
                        <span class="text-xs text-gray-500 ml-2">(<?= htmlspecialchars($absensi['tanggal']); ?>)</span>
                    </h4>
                        <span class="px-2 py-1 text-xs font-semibold rounded-full 
                            <?php
                                $status = $absensi['status'];
                                if ($status == 'Hadir') {
                                    echo 'bg-green-100 text-green-800';
                                } elseif ($status == 'Lupa Absen Pulang') {
                                    echo 'bg-yellow-100 text-yellow-800';
                                } elseif ($status == 'Mangkir') {
                                    echo 'bg-red-100 text-red-800';
                                } else {
                                    echo 'bg-gray-100 text-gray-800';
                                }
                            ?>
                        "><?= htmlspecialchars($status); ?></span>
                    </div>
                    <div class="flex items-center gap-4 text-sm text-gray-600 mb-3">
                        <p><i class="fas fa-sign-in-alt text-green-500 mr-1"></i> Masuk: <?= htmlspecialchars($absensi['waktu_masuk'] ?? '-'); ?></p>
                        <p><i class="fas fa-sign-out-alt text-red-500 mr-1"></i> Keluar: <?= htmlspecialchars($absensi['waktu_keluar'] ?? '-'); ?></p>
                    </div>
                    <button
                        class="show-absensi-detail-btn w-full text-center px-4 py-2 text-sm bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition duration-300"
                        data-nik="<?= htmlspecialchars($absensi['NIK']); ?>"
                        data-nama="<?= htmlspecialchars($absensi['nama']); ?>"
                        data-tanggal="<?= htmlspecialchars($absensi['tanggal']); ?>"
                        data-masuk="<?= htmlspecialchars($absensi['waktu_masuk'] ?? '-'); ?>"
                        data-keluar="<?= htmlspecialchars($absensi['waktu_keluar'] ?? '-'); ?>"
                        data-status="<?= htmlspecialchars($absensi['status']); ?>"
                    >
                        Lihat Detail
                    </button>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

        <!-- Modal Notifikasi Aktivasi Akun -->
        <div id="notif-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Aktivasi Akun</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <div class="my-5 overflow-y-auto max-h-80 space-y-4">
                    <?php if (empty($pengguna_pending)): ?>
                        <p class="text-center text-gray-500">Tidak ada permintaan aktivasi baru.</p>
                    <?php else: ?>
                        <?php foreach ($pengguna_pending as $pengguna): ?>
                            <div class="flex justify-between items-center p-4 bg-gray-50 rounded-lg">
                                <div>
                                    <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($pengguna['username']); ?></p>
                                    <p class="text-sm text-gray-500">Menunggu aktivasi</p>
                                </div>
                                <button class="aktivasi-btn px-4 py-2 text-sm bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition duration-300" 
                                        data-id-pengguna="<?php echo htmlspecialchars($pengguna['id_pengguna']); ?>"
                                        data-username="<?php echo htmlspecialchars($pengguna['username']); ?>">
                                    Aktivasi
                                </button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Modal Aktivasi Pengguna -->
        <div id="aktivasi-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Aktivasi Akun</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <p class="text-center text-gray-600 mb-4">Aktivasi akun <strong id="aktivasi-username"></strong>?</p>
                <form id="aktivasi-form" method="POST" action="laporan_harian.php" class="space-y-4">
                    <input type="hidden" name="aktivasi_pengguna" value="1">
                    <input type="hidden" id="aktivasi-id-pengguna" name="id_pengguna">
                    <div>
                        <label for="hak_akses" class="block text-sm font-medium text-gray-700">Hak Akses</label>
                        <select id="hak_akses" name="hak_akses" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                            <option value="kasir">Kasir</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="flex justify-end pt-4">
                        <button type="submit" class="w-full px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 shadow-md transition duration-300">Aktivasi Sekarang</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Modal Tambah Karyawan -->
        <div id="add-karyawan-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Tambah Karyawan Baru</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <form id="add-karyawan-form" method="POST" action="laporan_harian.php" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="add_karyawan" value="1">
                    <div>
                        <label for="nik_add" class="block text-sm font-medium text-gray-700">NIK</label>
                        <input type="text" id="nik_add" name="nik_add" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                    </div>
                    <div>
                        <label for="nama_add" class="block text-sm font-medium text-gray-700">Nama</label>
                        <input type="text" id="nama_add" name="nama_add" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                    </div>
                    <div>
                        <label for="jabatan_add" class="block text-sm font-medium text-gray-700">Jabatan</label>
                        <input type="text" id="jabatan_add" name="jabatan_add" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                    </div>
                    <div>
                        <label for="foto_add" class="block text-sm font-medium text-gray-700">Foto</label>
                        <input type="file" id="foto_add" name="foto_add" class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                    </div>
                    <div class="flex justify-end pt-4">
                        <button type="submit" class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 shadow-md transition duration-300">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Modal Edit Karyawan -->
        <div id="edit-karyawan-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Edit Karyawan</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <form id="edit-karyawan-form" method="POST" action="laporan_harian.php" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="edit_karyawan" value="1">
                    <input type="hidden" id="nik_edit" name="nik_edit">
                    <input type="hidden" id="foto_lama" name="foto_lama">
                    <div>
                        <label for="nama_edit" class="block text-sm font-medium text-gray-700">Nama</label>
                        <input type="text" id="nama_edit" name="nama_edit" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                    </div>
                    <div>
                        <label for="jabatan_edit" class="block text-sm font-medium text-gray-700">Jabatan</label>
                        <input type="text" id="jabatan_edit" name="jabatan_edit" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                    </div>
                    <div>
                        <label for="status_edit" class="block text-sm font-medium text-gray-700">Status</label>
                        <select id="status_edit" name="status_edit" required class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                            <option value="Aktif">Aktif</option>
                            <option value="Tidak Aktif">Tidak Aktif</option>
                        </select>
                    </div>
                    <div>
                        <label for="foto_edit" class="block text-sm font-medium text-gray-700">Ganti Foto</label>
                        <input type="file" id="foto_edit" name="foto_edit" class="mt-1 w-full rounded-md border-gray-300 px-4 py-3">
                        <img id="foto-preview" src="" alt="Preview Foto" class="mt-2 w-20 h-20 rounded-full object-cover hidden">
                    </div>
                    <div class="flex justify-end pt-4">
                        <button type="submit" class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 shadow-md transition duration-300">Perbarui</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Hapus Akun Confirm -->
        <div id="hapus-akun-confirm-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container text-center">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Konfirmasi Hapus Akun</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <div class="my-5">
                    <p class="text-gray-600">Apakah Anda yakin ingin menghapus akun ini? Aksi ini tidak dapat dibatalkan.</p>
                    <form id="hapus-akun-form" method="POST" action="laporan_harian.php">
                        <input type="hidden" name="hapus_akun" value="1">
                        <input type="hidden" id="hapus-nik-akun" name="nik_akun_hapus">
                    </form>
                </div>
                <div class="flex justify-center pt-2 space-x-4">
                    <button type="button" class="modal-close px-6 py-3 bg-gray-200 text-gray-600 font-medium rounded-lg hover:bg-gray-300 transition duration-300">Batal</button>
                    <button type="submit" form="hapus-akun-form" class="px-6 py-3 bg-red-600 text-white font-medium rounded-lg hover:bg-red-700 shadow-md transition duration-300">Hapus</button>
                </div>
            </div>
        </div>

        <!-- Modal Kelola Akun -->
        <div id="kelola-akun-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Kelola Akun</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <div class="my-5 text-center">
                    <h4 id="kelola-akun-nama" class="font-bold text-lg mb-1">Nama Pengguna</h4>
                    <p id="kelola-akun-username" class="text-gray-600 text-sm mb-4">@username</p>
                </div>
                <div class="flex flex-col gap-4">
                    <form id="toggle-akun-form" method="POST" action="laporan_harian.php">
                        <input type="hidden" name="toggle_akun_status" value="1">
                        <input type="hidden" id="toggle-nik-akun" name="nik_akun">
                        <input type="hidden" id="toggle-status-sekarang" name="status_sekarang">
                        <button type="submit" id="toggle-status-btn" class="w-full px-6 py-3 rounded-lg font-medium bg-gray-500 text-white hover:bg-gray-600 shadow-md transition duration-300"></button>
                    </form>
                    <button id="hapus-akun-btn" class="w-full px-6 py-3 rounded-lg font-medium bg-red-600 text-white hover:bg-red-700 shadow-md transition duration-300">Hapus Akun</button>
                </div>
            </div>
        </div>

        <!-- Modal Pop-up Koneksi Fingerprint -->
        <div id="fingerprint-info-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Panduan Koneksi Fingerprint</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <div class="my-5 space-y-4">
                    <div class="step">
                        <span class="step-icon"><i class="fas fa-network-wired"></i></span>
                        <div>
                            <h4 class="font-bold text-gray-800">1. Pastikan Jaringan</h4>
                            <p class="text-sm text-gray-600">Pastikan perangkat fingerprint terhubung ke jaringan lokal yang sama dengan server.</p>
                        </div>
                    </div>
                    <div class="step">
                        <span class="step-icon"><i class="fas fa-map-marker-alt"></i></span>
                        <div>
                            <h4 class="font-bold text-gray-800">2. Dapatkan Alamat</h4>
                            <p class="text-sm text-gray-600">Dapatkan **IP Address** dan **Port** dari perangkat fingerprint Anda.</p>
                        </div>
                    </div>
                    <div class="step">
                        <span class="step-icon"><i class="fas fa-cogs"></i></span>
                        <div>
                            <h4 class="font-bold text-gray-800">3. Konfigurasi Perangkat</h4>
                            <p class="text-sm text-gray-600">Pada perangkat lunak fingerprint, atur **IP Address** dan **Port** untuk mengarahkan data absensi ke server Anda.</p>
                        </div>
                    </div>
                    <div class="step">
                        <span class="step-icon"><i class="fas fa-server"></i></span>
                        <div>
                            <h4 class="font-bold text-gray-800">4. Jalankan API Server</h4>
                            <p class="text-sm text-gray-600">Pastikan skrip API (seperti `absensi_api.php`) berjalan di server Anda dan dapat diakses melalui IP dan port yang sesuai.</p>
                        </div>
                    </div>
                    <div class="step">
                        <span class="step-icon"><i class="fas fa-fingerprint"></i></span>
                        <div>
                            <h4 class="font-bold text-gray-800">5. Lakukan Pengujian</h4>
                            <p class="text-sm text-gray-600">Uji koneksi dengan melakukan absensi pada perangkat fingerprint. Data seharusnya akan terkirim dan tercatat di database.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Detail Absensi -->
        <div id="absensi-detail-modal" class="modal fixed inset-0 z-50 items-center justify-center">
            <div class="modal-overlay absolute w-full h-full bg-gray-900 opacity-50"></div>
            <div class="modal-content-container">
                <div class="flex justify-between items-center mb-6">
                    <p class="text-2xl font-bold text-gray-800">Detail Absensi</p>
                    <button class="modal-close p-2 rounded-full hover:bg-gray-200 transition duration-200">
                        <svg class="fill-current text-gray-600 hover:text-gray-900" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">
                            <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z"></path>
                        </svg>
                    </button>
                </div>
                <div class="my-5 space-y-4 text-gray-700">
                    <div>
                        <p class="font-semibold">Nama:</p>
                        <p id="detail-nama" class="font-bold"></p>
                    </div>
                    <div>
                        <p class="font-semibold">NIK:</p>
                        <p id="detail-nik"></p>
                    </div>
                    <div>
                        <p class="font-semibold">Tanggal:</p>
                        <p id="detail-tanggal"></p>
                    </div>
                    <div>
                        <p class="font-semibold">Waktu Masuk:</p>
                        <p id="detail-masuk"></p>
                    </div>
                    <div>
                        <p class="font-semibold">Waktu Keluar:</p>
                        <p id="detail-keluar"></p>
                    </div>
                    <div>
                        <p class="font-semibold">Status:</p>
                        <p id="detail-status"></p>
                    </div>
        </div>

    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modalContainers = document.querySelectorAll('.modal');
            const modalCloseButtons = document.querySelectorAll('.modal-close');
            
            modalCloseButtons.forEach(btn => {
                btn.addEventListener('click', () => {
                    btn.closest('.modal').classList.remove('show');
                });
            });

            modalContainers.forEach(modal => {
                modal.addEventListener('click', (e) => {
                    if (e.target.classList.contains('modal')) {
                        modal.classList.remove('show');
                    }
                });
            });

            // --- Logika Tombol "Notifikasi" (lonceng) ---
            const notifBtn = document.getElementById('notif-btn');
            const notifModal = document.getElementById('notif-modal');

            if (notifBtn) {
                notifBtn.addEventListener('click', () => {
                    notifModal.classList.add('show');
                });
            }

            // --- Logika Tombol "Aktivasi" di Modal Notifikasi ---
            const aktivasiBtns = document.querySelectorAll('.aktivasi-btn');
            const aktivasiModal = document.getElementById('aktivasi-modal');
            const aktivasiIdInput = document.getElementById('aktivasi-id-pengguna');
            const aktivasiUsernameDisplay = document.getElementById('aktivasi-username');

            aktivasiBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    const idPengguna = btn.getAttribute('data-id-pengguna');
                    const username = btn.getAttribute('data-username');
                    
                    aktivasiIdInput.value = idPengguna;
                    aktivasiUsernameDisplay.textContent = username;
                    notifModal.classList.remove('show'); // Tutup modal notifikasi
                    aktivasiModal.classList.add('show'); // Buka modal aktivasi
                });
            });

            // --- Logika Tombol "Tambah Karyawan" ---
            const addKaryawanBtn = document.getElementById('add-karyawan-btn');
            const addKaryawanModal = document.getElementById('add-karyawan-modal');

            if(addKaryawanBtn) {
                addKaryawanBtn.addEventListener('click', () => {
                    addKaryawanModal.classList.add('show');
                });
            }

            // --- Logika Tombol "Edit" Karyawan ---
            const editKaryawanBtns = document.querySelectorAll('.edit-karyawan-btn');
            const editKaryawanModal = document.getElementById('edit-karyawan-modal');
            const nikEditInput = document.getElementById('nik_edit');
            const namaEditInput = document.getElementById('nama_edit');
            const jabatanEditInput = document.getElementById('jabatan_edit');
            const statusEditSelect = document.getElementById('status_edit');
            const fotoLamaInput = document.getElementById('foto_lama');
            const fotoPreview = document.getElementById('foto-preview');

            editKaryawanBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    const nik = btn.getAttribute('data-nik');
                    const nama = btn.getAttribute('data-nama');
                    const jabatan = btn.getAttribute('data-jabatan');
                    const status = btn.getAttribute('data-status');
                    const foto = btn.getAttribute('data-foto');

                    nikEditInput.value = nik;
                    namaEditInput.value = nama;
                    jabatanEditInput.value = jabatan;
                    statusEditSelect.value = status;
                    fotoLamaInput.value = foto;

                    if (foto) {
                        fotoPreview.src = 'uploads/' + foto;
                        fotoPreview.classList.remove('hidden');
                    } else {
                        fotoPreview.classList.add('hidden');
                    }
                    
                    editKaryawanModal.classList.add('show');
                });
            });

            // --- Logika Tombol "Kelola Akun" ---
            const kelolaAkunBtns = document.querySelectorAll('.kelola-akun-btn');
            const kelolaAkunModal = document.getElementById('kelola-akun-modal');
            const hapusAkunConfirmModal = document.getElementById('hapus-akun-confirm-modal');
            const hapusAkunBtn = document.getElementById('hapus-akun-btn');

            kelolaAkunBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    const nik = btn.getAttribute('data-nik');
                    const nama = btn.getAttribute('data-nama');
                    const username = btn.getAttribute('data-username');
                    const status = btn.getAttribute('data-status');

                    document.getElementById('kelola-akun-nama').textContent = nama;
                    document.getElementById('kelola-akun-username').textContent = `@${username}`;
                    
                    const toggleBtn = document.getElementById('toggle-status-btn');
                    const toggleNikInput = document.getElementById('toggle-nik-akun');
                    const toggleStatusInput = document.getElementById('toggle-status-sekarang');
                    
                    toggleNikInput.value = nik;
                    toggleStatusInput.value = status;
                    
                    if (status === 'aktif') {
                        toggleBtn.textContent = 'Nonaktifkan Akun';
                        toggleBtn.className = 'w-full px-6 py-3 rounded-lg font-medium bg-yellow-500 text-white hover:bg-yellow-600 shadow-md transition duration-300';
                    } else {
                        toggleBtn.textContent = 'Aktifkan Akun';
                        toggleBtn.className = 'w-full px-6 py-3 rounded-lg font-medium bg-green-500 text-white hover:bg-green-600 shadow-md transition duration-300';
                    }
                    
                    document.getElementById('hapus-nik-akun').value = nik;
                    kelolaAkunModal.classList.add('show');
                });
            });

            if(hapusAkunBtn) {
                hapusAkunBtn.addEventListener('click', () => {
                    kelolaAkunModal.classList.remove('show');
                    hapusAkunConfirmModal.classList.add('show');
                });
            }

            // --- Logika Tombol Panduan Fingerprint (?) ---
            const showFingerprintInfoBtn = document.getElementById('show-fingerprint-info-btn');
            const fingerprintInfoModal = document.getElementById('fingerprint-info-modal');

            if(showFingerprintInfoBtn) {
                showFingerprintInfoBtn.addEventListener('click', () => {
                    fingerprintInfoModal.classList.add('show');
                });
            }

            // --- Logika Tombol "Lihat Detail" Absensi ---
            const showAbsensiDetailBtns = document.querySelectorAll('.show-absensi-detail-btn');
            const absensiDetailModal = document.getElementById('absensi-detail-modal');

            showAbsensiDetailBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    document.getElementById('detail-nama').textContent = btn.getAttribute('data-nama');
                    document.getElementById('detail-nik').textContent = btn.getAttribute('data-nik');
                    document.getElementById('detail-tanggal').textContent = btn.getAttribute('data-tanggal');
                    document.getElementById('detail-masuk').textContent = btn.getAttribute('data-masuk');
                    document.getElementById('detail-keluar').textContent = btn.getAttribute('data-keluar');
                    document.getElementById('detail-status').textContent = btn.getAttribute('data-status');
                    absensiDetailModal.classList.add('show');
                });
            });
        });
    </script>
</body>
</html>
<?php
$koneksi->close();
?>
