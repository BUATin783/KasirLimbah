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

// Cek jika pengguna belum login, alihkan ke halaman login
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

// Ambil pesan dari sesi jika ada, lalu hapus
$pesan = $_SESSION['pesan'] ?? '';
$tipe_pesan = $_SESSION['tipe_pesan'] ?? 'sukses';
unset($_SESSION['pesan']);
unset($_SESSION['tipe_pesan']);

// --- Bagian 2: Fungsi Helper Saldo dan Query ---

/**
 * Mengambil saldo terakhir dari tabel saldo_kas.
 * @param mysqli $koneksi
 * @return float
 */
function getSaldoTerakhir($koneksi) {
    $sql = "SELECT saldo_akhir FROM saldo_kas ORDER BY tanggal DESC, id_kas DESC LIMIT 1";
    $result = $koneksi->query($sql);
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        return (float) $row['saldo_akhir'];
    }
    return 0.0;
}

/**
 * Mengambil nama pengguna yang sedang login.
 * @param mysqli $koneksi
 * @param int $id_pengguna
 * @return string
 */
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

// --- Bagian 3: Menghandle Form Submission dan Export ---

// Handle POST request
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $pesan_internal = '';
    $tipe_pesan_internal = 'sukses';

    // Mendapatkan nama pengguna yang sedang login untuk log
    $nama_pengguna_login = getNamaPengguna($koneksi, $_SESSION['id_pengguna']);
    $tanggal_transaksi = date('Y-m-d H:i:s');

    try {
        $koneksi->begin_transaction();

        // LOGIC REVISI: Mengubah 'Set Saldo Awal' menjadi 'Penyesuaian Saldo'
        if (isset($_POST['adjust_saldo'])) {
            $jumlah_saldo_baru = (float) str_replace(['.', ','], '', $_POST['saldo_baru_formatted'] ?? '0');
            $saldo_terakhir = getSaldoTerakhir($koneksi);

            if ($jumlah_saldo_baru < 0) {
                throw new Exception("Jumlah saldo tidak valid. Harus lebih dari atau sama dengan nol.");
            }

            $diff = $jumlah_saldo_baru - $saldo_terakhir;
            $jenis = ($diff >= 0) ? "Masuk" : "Keluar";
            $jumlah_transaksi = abs($diff);
            $keterangan = "Penyesuaian Saldo ke Rp" . number_format($jumlah_saldo_baru, 0, ',', '.');
            
            if ($jumlah_transaksi > 0) {
                $sql_insert = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, ?, ?, ?)";
                $stmt = $koneksi->prepare($sql_insert);
                $stmt->bind_param("sssdd", $tanggal_transaksi, $keterangan, $jenis, $jumlah_transaksi, $jumlah_saldo_baru);
                $stmt->execute();
                $pesan_internal = "Saldo berhasil disesuaikan! Saldo akhir saat ini adalah Rp" . number_format($jumlah_saldo_baru, 0, ',', '.');
            } else {
                $pesan_internal = "Tidak ada perubahan saldo yang dicatat.";
            }
        }
        elseif (isset($_POST['tambah_saldo'])) {
            $jumlah_tambah = (float) str_replace(['.', ','], '', $_POST['tambah_saldo_formatted'] ?? '0');
            if ($jumlah_tambah <= 0) {
                throw new Exception("Jumlah saldo yang ditambahkan harus lebih dari 0.");
            }
            $saldo_terakhir = getSaldoTerakhir($koneksi);
            $saldo_baru = $saldo_terakhir + $jumlah_tambah;
            $keterangan = "Tambah Saldo";
            $jenis = "Masuk";
            $sql_insert = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, ?, ?, ?)";
            $stmt = $koneksi->prepare($sql_insert);
            $stmt->bind_param("sssdd", $tanggal_transaksi, $keterangan, $jenis, $jumlah_tambah, $saldo_baru);
            $stmt->execute();
            $pesan_internal = "Saldo berhasil ditambahkan!";
        }
        elseif (isset($_POST['tambah_pengeluaran'])) {
            $jumlah_pengeluaran = (float) str_replace(['.', ','], '', $_POST['jumlah_pengeluaran_formatted'] ?? '0');
            $keterangan_pengeluaran = htmlspecialchars($_POST['keterangan_pengeluaran']);
            if ($jumlah_pengeluaran <= 0 || empty($keterangan_pengeluaran)) {
                throw new Exception("Data pengeluaran tidak lengkap atau tidak valid.");
            }
            $saldo_terakhir = getSaldoTerakhir($koneksi);
            if ($saldo_terakhir < $jumlah_pengeluaran) {
                throw new Exception("Gagal! Saldo kas tidak mencukupi.");
            }
            $saldo_baru = $saldo_terakhir - $jumlah_pengeluaran;
            $sql_kas = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, 'Keluar', ?, ?)";
            $stmt = $koneksi->prepare($sql_kas);
            $stmt->bind_param("ssdd", $tanggal_transaksi, $keterangan_pengeluaran, $jumlah_pengeluaran, $saldo_baru);
            $stmt->execute();
            $pesan_internal = "Pengeluaran berhasil ditambahkan!";
        }
        elseif (isset($_POST['bayar_gaji'])) {
            $id_karyawan = htmlspecialchars($_POST['id_karyawan']);
            $jumlah_gaji = (float) str_replace(['.', ','], '', $_POST['jumlah_gaji_formatted'] ?? '0');
            $jenis_gaji = htmlspecialchars($_POST['jenis_gaji']);

            $sql_get_nama = "SELECT nama FROM karyawan WHERE NIK = ?";
            $stmt_nama = $koneksi->prepare($sql_get_nama);
            $stmt_nama->bind_param("s", $id_karyawan);
            $stmt_nama->execute();
            $nama_karyawan = $stmt_nama->get_result()->fetch_assoc()['nama'] ?? null;
            $stmt_nama->close();

            if ($jumlah_gaji <= 0 || $nama_karyawan === null) {
                throw new Exception("Data pembayaran gaji tidak valid atau karyawan tidak ditemukan.");
            }
            $saldo_terakhir = getSaldoTerakhir($koneksi);
            if ($saldo_terakhir < $jumlah_gaji) {
                throw new Exception("Gagal! Saldo kas tidak cukup untuk membayar gaji.");
            }
            $keterangan_gaji = "Gaji " . $nama_karyawan . " (" . $jenis_gaji . ")";
            $saldo_baru = $saldo_terakhir - $jumlah_gaji;
            $sql_kas = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, 'Keluar', ?, ?)";
            $stmt = $koneksi->prepare($sql_kas);
            $stmt->bind_param("ssdd", $tanggal_transaksi, $keterangan_gaji, $jumlah_gaji, $saldo_baru);
            $stmt->execute();
            $pesan_internal = "Pembayaran gaji berhasil dicatat!";
        }
        elseif (isset($_POST['tutup_shift'])) {
            $saldo_akhir_shift = getSaldoTerakhir($koneksi);
            $keterangan_tutup_shift = "Tutup Shift (" . $nama_pengguna_login . ")";
            $keterangan_saldo_awal_baru = "Saldo Awal Shift Baru";
            
            // Masukkan transaksi "Tutup Shift"
            $sql_insert_tutup = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, 'Keluar', ?, ?)";
            $stmt_tutup = $koneksi->prepare($sql_insert_tutup);
            $stmt_tutup->bind_param("ssdd", $tanggal_transaksi, $keterangan_tutup_shift, $saldo_akhir_shift, 0); // Saldo akhir menjadi 0
            $stmt_tutup->execute();
            
            // Masukkan transaksi "Saldo Awal Shift Baru"
            $sql_insert_saldo_awal_baru = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, 'Masuk', ?, ?)";
            $stmt_saldo_awal_baru = $koneksi->prepare($sql_insert_saldo_awal_baru);
            $stmt_saldo_awal_baru->bind_param("ssdd", $tanggal_transaksi, $keterangan_saldo_awal_baru, $saldo_akhir_shift, $saldo_akhir_shift);
            $stmt_saldo_awal_baru->execute();
            
            $pesan_internal = "Shift berhasil ditutup! Saldo akhir Rp" . number_format($saldo_akhir_shift, 0, ',', '.') . " telah dicatat. Saldo ini menjadi saldo awal untuk shift berikutnya.";
        }

        $koneksi->commit();
    } catch (Exception $e) {
        $koneksi->rollback();
        $pesan_internal = $e->getMessage();
        $tipe_pesan_internal = 'error';
    } finally {
        // Tutup statement jika ada
        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
        if (isset($stmt_nama) && $stmt_nama instanceof mysqli_stmt) {
            $stmt_nama->close();
        }
        if (isset($stmt_tutup) && $stmt_tutup instanceof mysqli_stmt) {
            $stmt_tutup->close();
        }
        if (isset($stmt_saldo_awal_baru) && $stmt_saldo_awal_baru instanceof mysqli_stmt) {
            $stmt_saldo_awal_baru->close();
        }
    }

    $_SESSION['pesan'] = $pesan_internal;
    $_SESSION['tipe_pesan'] = $tipe_pesan_internal;
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// --- Bagian 4: Menghandle Export Excel ---
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    $tanggal_mulai_filter = $_GET['tanggal_mulai'] ?? '';
    $tanggal_akhir_filter = $_GET['tanggal_akhir'] ?? '';
    $jenis_filter = $_GET['jenis'] ?? '';

    $where_conditions = [];
    $params = [];
    $param_types = '';

    // Perubahan: Menambahkan kondisi jumlah > 0 untuk export
    $where_conditions[] = "jumlah != 0";

    if (!empty($tanggal_mulai_filter)) {
        $where_conditions[] = "DATE(tanggal) >= ?";
        $params[] = $tanggal_mulai_filter;
        $param_types .= 's';
    }
    if (!empty($tanggal_akhir_filter)) {
        $where_conditions[] = "DATE(tanggal) <= ?";
        $params[] = $tanggal_akhir_filter;
        $param_types .= 's';
    }
    if (!empty($jenis_filter)) {
        $where_conditions[] = "jenis = ?";
        $params[] = $jenis_filter;
        $param_types .= 's';
    }

    $where_clause = !empty($where_conditions) ? " WHERE " . implode(" AND ", $where_conditions) : "";
    // Perbaikan: Menggunakan id_kas sebagai kolom pengurutan
    $sql_riwayat = "SELECT tanggal, keterangan, jenis, jumlah, saldo_akhir FROM saldo_kas" . $where_clause . " ORDER BY id_kas DESC";
    $stmt_riwayat = $koneksi->prepare($sql_riwayat);

    if (!empty($params)) {
        $stmt_riwayat->bind_param($param_types, ...$params);
    }
    $stmt_riwayat->execute();
    $result_riwayat = $stmt_riwayat->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="riwayat_kas_export_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, array('Tanggal', 'Keterangan', 'Jenis', 'Jumlah', 'Saldo Akhir'));

    while ($row = $result_riwayat->fetch_assoc()) {
        $row['tanggal'] = date('d M Y', strtotime($row['tanggal']));
        $row['jumlah'] = "\t" . number_format($row['jumlah'], 0, ',', '.');
        $row['saldo_akhir'] = "\t" . number_format($row['saldo_akhir'], 0, ',', '.');
        fputcsv($output, $row);
    }

    fclose($output);
    $stmt_riwayat->close();
    exit();
}

// --- Bagian 5: Menghitung Saldo dan Ringkasan untuk Tampilan ---
$tanggal_mulai_filter = $_GET['tanggal_mulai'] ?? '';
$tanggal_akhir_filter = $_GET['tanggal_akhir'] ?? '';
$jenis_filter = $_GET['jenis'] ?? '';

$saldo_akhir = getSaldoTerakhir($koneksi);
$sql_saldo_awal = "SELECT jumlah FROM saldo_kas WHERE keterangan LIKE 'Penyesuaian Saldo%' OR keterangan = 'Saldo Awal' OR keterangan = 'Saldo Awal Shift Baru' ORDER BY id_kas ASC LIMIT 1";
$result_sa = $koneksi->query($sql_saldo_awal);
$saldo_awal = ($result_sa && $result_sa->num_rows > 0) ? (float) $result_sa->fetch_assoc()['jumlah'] : 0;

// Filter untuk ringkasan
$summary_where_conditions = [];
$summary_params = [];
$summary_param_types = '';
if (!empty($tanggal_mulai_filter)) {
    $summary_where_conditions[] = "DATE(tanggal) >= ?";
    $summary_params[] = $tanggal_mulai_filter;
    $summary_param_types .= 's';
}
if (!empty($tanggal_akhir_filter)) {
    $summary_where_conditions[] = "DATE(tanggal) <= ?";
    $summary_params[] = $tanggal_akhir_filter;
    $summary_param_types .= 's';
}

$summary_where_clause = !empty($summary_where_conditions) ? " AND " . implode(" AND ", $summary_where_conditions) : "";

$sql_pemasukan = "SELECT SUM(jumlah) as total FROM saldo_kas WHERE jenis = 'Masuk' AND keterangan NOT IN ('Saldo Awal', 'Saldo Awal Shift Baru') AND keterangan NOT LIKE 'Penyesuaian Saldo%'" . $summary_where_clause;
$stmt_pemasukan = $koneksi->prepare($sql_pemasukan);
if (!empty($summary_params)) {
    $stmt_pemasukan->bind_param($summary_param_types, ...$summary_params);
}
$stmt_pemasukan->execute();
$pemasukan = (float) $stmt_pemasukan->get_result()->fetch_assoc()['total'];
$stmt_pemasukan->close();

$sql_pengeluaran = "SELECT SUM(jumlah) as total FROM saldo_kas WHERE jenis = 'Keluar'" . $summary_where_clause;
$stmt_pengeluaran = $koneksi->prepare($sql_pengeluaran);
if (!empty($summary_params)) {
    $stmt_pengeluaran->bind_param($summary_param_types, ...$summary_params);
}
$stmt_pengeluaran->execute();
$pengeluaran = (float) $stmt_pengeluaran->get_result()->fetch_assoc()['total'];
$stmt_pengeluaran->close();

// Filter untuk riwayat transaksi
$riwayat_where_conditions = [];
$riwayat_params = [];
$riwayat_param_types = '';

$riwayat_where_conditions[] = "jumlah != 0";

if (!empty($tanggal_mulai_filter)) {
    $riwayat_where_conditions[] = "DATE(tanggal) >= ?";
    $riwayat_params[] = $tanggal_mulai_filter;
    $riwayat_param_types .= 's';
}
if (!empty($tanggal_akhir_filter)) {
    $riwayat_where_conditions[] = "DATE(tanggal) <= ?";
    $riwayat_params[] = $tanggal_akhir_filter;
    $riwayat_param_types .= 's';
}
if (!empty($jenis_filter)) {
    $riwayat_where_conditions[] = "jenis = ?";
    $riwayat_params[] = $jenis_filter;
    $riwayat_param_types .= 's';
}

$riwayat_where_clause = !empty($riwayat_where_conditions) ? " WHERE " . implode(" AND ", $riwayat_where_conditions) : "";
$sql_riwayat = "SELECT id_kas, tanggal, keterangan, jenis, jumlah, saldo_akhir FROM saldo_kas" . $riwayat_where_clause . " ORDER BY id_kas DESC";
$stmt_riwayat = $koneksi->prepare($sql_riwayat);
if (!empty($riwayat_params)) {
    $stmt_riwayat->bind_param($riwayat_param_types, ...$riwayat_params);
}
$stmt_riwayat->execute();
$result_riwayat = $stmt_riwayat->get_result();
$riwayat_rows = $result_riwayat->fetch_all(MYSQLI_ASSOC);
$stmt_riwayat->close();

// Query untuk mengambil data karyawan
$sql_karyawan = "SELECT NIK, nama FROM karyawan ORDER BY nama";
$result_karyawan = $koneksi->query($sql_karyawan);
$karyawan_rows = $result_karyawan ? $result_karyawan->fetch_all(MYSQLI_ASSOC) : [];
$koneksi->close();

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Kas - Aplikasi Kasir</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f3f4f6;
        }

        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            z-index: 100;
            justify-content: center;
            align-items: center;
            transition: opacity 0.3s ease;
        }

        .modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: 1.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            transform: translateY(-20px);
            transition: transform 0.3s ease, opacity 0.3s ease;
            max-width: 90%;
            width: 500px;
        }

        .modal-overlay.show {
            display: flex;
            opacity: 1;
        }

        .modal-overlay.show .modal-content {
            transform: translateY(0);
            opacity: 1;
        }

        .fade-in {
            animation: fadeIn 0.3s ease-out;
        }

        .fade-out {
            animation: fadeOut 0.3s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeOut {
            from { opacity: 1; transform: translateY(0); }
            to { opacity: 0; transform: translateY(-20px); }
        }
        
        /* Styles for mobile card view */
        @media (max-width: 639px) {
            .table-mobile-card thead {
                display: none;
            }
            .table-mobile-card tr {
                display: flex;
                flex-direction: column;
                border: 1px solid #e5e7eb;
                border-radius: 1rem;
                margin-bottom: 1rem;
                background-color: #fff;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
                padding: 1rem;
            }
            .table-mobile-card tr:last-child {
                margin-bottom: 0;
            }
            .table-mobile-card td {
                display: flex;
                justify-content: space-between;
                padding: 0.5rem 0;
                border: none;
            }
            .table-mobile-card td span.label {
                font-weight: 500;
                color: #4b5563;
            }
        }

        /* Updated thead style for better aesthetics and sticky header */
        .table-rounded-header thead {
            /* Membuat header tetap di atas saat digulir */
            position: sticky;
            top: 0;
            z-index: 10;
            
            /* Menghilangkan bayangan dan menggunakan warna solid */
            border-radius: 1rem;
            overflow: hidden;
            background-color: #374151; /* Warna solid yang lebih gelap */
            box-shadow: none; /* Menghapus bayangan */
        }
        
        .table-rounded-header thead th {
            /* Menggunakan warna solid dan membulatkan sudut */
            background-color: #374151; /* Pastikan warna ini sama dengan thead */
            color: white;
            font-weight: 700;
            border: none;
        }
    </style>
</head>
<body class="p-4 sm:p-6">
    <div class="max-w-7xl mx-auto">
        
        <!-- Header Section -->
        <header class="mb-8 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h1 class="text-3xl font-extrabold text-gray-800">Manajemen Kas</h1>
                <p class="text-gray-500 mt-1">Kelola arus kas, pengeluaran, dan pembayaran gaji dengan mudah.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="laporan_harian.php" class="flex-shrink-0 flex items-center px-5 py-2.5 bg-blue-600 text-white font-bold rounded-full shadow-md hover:bg-blue-700 transition duration-300">
                    <i class="fas fa-users sm:mr-2"></i>
                    <span class="hidden sm:inline">Manajemen Karyawan</span>
                </a>
                <a href="dashboard.php" class="flex-shrink-0 flex items-center px-5 py-2.5 bg-gray-800 text-white font-bold rounded-full shadow-md hover:bg-gray-900 transition duration-300">
                    <i class="fas fa-arrow-left sm:mr-2"></i>
                    <span class="hidden sm:inline">Dashboard</span>
                </a>
            </div>
        </header>

        <!-- Ringkasan Saldo (Cards) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
            <!-- Saldo Akhir -->
            <div class="bg-gradient-to-br from-indigo-500 to-indigo-700 text-white p-6 rounded-2xl shadow-lg transform hover:scale-105 transition-transform duration-300">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-sm font-medium opacity-80">Saldo Kas</h3>
                    <i class="fas fa-wallet text-xl opacity-80"></i>
                </div>
                <p id="saldo-akhir" class="text-3xl font-bold">
                    Rp<?php echo number_format($saldo_akhir, 0, ',', '.'); ?>
                </p>
                <p class="text-xs opacity-60 mt-1">Jumlah total kas saat ini</p>
            </div>

            <!-- Pemasukan -->
            <div class="bg-gradient-to-br from-green-500 to-green-600 text-white p-6 rounded-2xl shadow-lg transform hover:scale-105 transition-transform duration-300">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-sm font-medium opacity-80">Pemasukan</h3>
                    <i class="fas fa-arrow-up text-xl opacity-80"></i>
                </div>
                <p id="pemasukan" class="text-3xl font-bold">
                    Rp<?php echo number_format($pemasukan, 0, ',', '.'); ?>
                </p>
                <p class="text-xs opacity-60 mt-1">Total pemasukan tanpa saldo awal</p>
            </div>

            <!-- Pengeluaran -->
            <div class="bg-gradient-to-br from-red-500 to-red-600 text-white p-6 rounded-2xl shadow-lg transform hover:scale-105 transition-transform duration-300">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-sm font-medium opacity-80">Pengeluaran</h3>
                    <i class="fas fa-arrow-down text-xl opacity-80"></i>
                </div>
                <p id="pengeluaran" class="text-3xl font-bold">
                    Rp<?php echo number_format($pengeluaran, 0, ',', '.'); ?>
                </p>
                <p class="text-xs opacity-60 mt-1">Total pengeluaran</p>
            </div>
        </div>

        <!-- Bagian Input dan Aksi -->
        <div class="flex flex-col md:flex-row gap-6 mb-8">
            <div class="flex-1 bg-white p-6 rounded-2xl shadow-xl">
                <h2 class="text-xl font-bold text-gray-800 mb-4">Aksi & Pengaturan</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <button onclick="showModal('add-saldo-modal')" class="flex items-center justify-center gap-2 px-6 py-4 bg-green-500 text-white font-semibold rounded-xl shadow-lg hover:bg-green-600 transition duration-300">
                        <i class="fas fa-plus-circle"></i> Tambah Saldo
                    </button>
                    <button onclick="showModal('add-pengeluaran-modal')" class="flex items-center justify-center gap-2 px-6 py-4 bg-red-500 text-white font-semibold rounded-xl shadow-lg hover:bg-red-600 transition duration-300">
                        <i class="fas fa-minus-circle"></i> Tambah Pengeluaran
                    </button>
                    <button onclick="showModal('pay-gaji-modal')" class="flex items-center justify-center gap-2 px-6 py-4 bg-blue-500 text-white font-semibold rounded-xl shadow-lg hover:bg-blue-600 transition duration-300">
                        <i class="fas fa-user-tie"></i> Bayar Gaji
                    </button>
                    <button onclick="showModal('close-shift-modal')" class="flex items-center justify-center gap-2 px-6 py-4 bg-yellow-500 text-white font-semibold rounded-xl shadow-lg hover:bg-yellow-600 transition duration-300">
                        <i class="fas fa-clock-rotate-le"></i> Tutup Shift
                    </button>
                </div>
            </div>
            
            <div class="flex-1 bg-white p-6 rounded-2xl shadow-xl">
                <h2 class="text-xl font-bold text-gray-800 mb-4">Penyesuaian Saldo Kas</h2>
                <p class="text-gray-500 mb-4 text-sm">Gunakan fitur ini untuk menyesuaikan saldo kas jika ada perbedaan,Ini akan mencatat transaksi penyesuaian baru.</p>
                <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST" class="space-y-4">
                    <div class="relative">
                        <label for="saldo_baru_formatted" class="block text-sm font-medium text-gray-700 mb-1">Saldo Baru</label>
                        <input type="text" id="saldo_baru_formatted" name="saldo_baru_formatted" placeholder="Contoh: 5.000.000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3" required>
                        <input type="hidden" id="saldo_baru" name="saldo_baru">
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">Rp</span>
                    </div>
                    <button type="submit" name="adjust_saldo" class="w-full px-4 py-3 bg-indigo-600 text-white font-semibold rounded-xl shadow-md hover:bg-indigo-700 transition duration-300">
                        <i class="fas fa-sync-alt mr-2"></i> Sesuaikan Saldo
                    </button>
                </form>
            </div>
        </div>

        <!-- Riwayat Transaksi -->
        <div class="bg-white p-6 rounded-2xl shadow-xl">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-xl font-bold text-gray-800">Riwayat Transaksi</h2>
                <div class="flex items-center gap-2">
                    <button id="export-excel-btn" class="flex-shrink-0 flex items-center gap-2 px-4 py-2 bg-green-600 text-white font-medium rounded-full shadow hover:bg-green-700 transition-colors duration-200">
                        <i class="fas fa-file-excel"></i>
                        <span class="hidden sm:inline">Export Excel</span>
                    </button>
                </div>
            </div>
            
            <!-- Filter Form -->
            <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="GET" class="mb-6 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <div class="col-span-1">
                    <label for="tanggal_mulai_filter" class="block text-sm font-medium text-gray-700">Tanggal Mulai</label>
                    <input type="date" id="tanggal_mulai_filter" name="tanggal_mulai" value="<?php echo htmlspecialchars($tanggal_mulai_filter); ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div class="col-span-1">
                    <label for="tanggal_akhir_filter" class="block text-sm font-medium text-gray-700">Tanggal Akhir</label>
                    <input type="date" id="tanggal_akhir_filter" name="tanggal_akhir" value="<?php echo htmlspecialchars($tanggal_akhir_filter); ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div class="col-span-1">
                    <label for="jenis_filter" class="block text-sm font-medium text-gray-700">Jenis Transaksi</label>
                    <select id="jenis_filter" name="jenis" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua</option>
                        <option value="Masuk" <?php echo ($jenis_filter == 'Masuk') ? 'selected' : ''; ?>>Pemasukan</option>
                        <option value="Keluar" <?php echo ($jenis_filter == 'Keluar') ? 'selected' : ''; ?>>Pengeluaran</option>
                    </select>
                </div>
                <div class="col-span-1">
                    <button type="submit" class="w-full bg-indigo-600 text-white px-4 py-2 rounded-md font-semibold hover:bg-indigo-700 transition-colors duration-200">
                        <i class="fas fa-filter mr-2"></i> Terapkan Filter
                    </button>
                </div>
            </form>

            <!-- Tabel Riwayat -->
            <div class="overflow-x-auto max-h-[500px] overflow-y-auto">
                <table class="min-w-full divide-y divide-gray-200 table-mobile-card table-rounded-header">
                    <thead>
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider rounded-tl-xl">Tanggal</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Keterangan</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Jenis</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider">Jumlah</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider rounded-tr-xl">Saldo Akhir</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y sm:divide-gray-200">
                        <?php 
                        $filtered_rows = array_filter($riwayat_rows, function($row) {
                            return $row['jumlah'] != 0;
                        });
                        if (count($filtered_rows) > 0): 
                            foreach ($filtered_rows as $row): ?>
                                <tr>
                                    <td class="sm:px-6 sm:py-4 sm:whitespace-nowrap text-sm text-gray-500">
                                        <span class="sm:hidden label">Tanggal:</span>
                                        <?php echo date('d M Y', strtotime($row['tanggal'])); ?>
                                    </td>
                                    <td class="sm:px-6 sm:py-4 sm:whitespace-nowrap text-sm text-gray-900">
                                        <span class="sm:hidden label">Keterangan:</span>
                                        <?php echo htmlspecialchars($row['keterangan']); ?>
                                    </td>
                                    <td class="sm:px-6 sm:py-4 sm:whitespace-nowrap text-sm">
                                        <span class="sm:hidden label">Jenis:</span>
                                        <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo ($row['jenis'] == 'Masuk') ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                            <?php echo htmlspecialchars($row['jenis']); ?>
                                        </span>
                                    </td>
                                    <td class="sm:px-6 sm:py-4 sm:whitespace-nowrap text-sm <?php echo ($row['jenis'] == 'Masuk') ? 'text-green-600' : 'text-red-600'; ?>">
                                        <span class="sm:hidden label">Jumlah:</span>
                                        Rp<?php echo number_format($row['jumlah'], 0, ',', '.'); ?>
                                    </td>
                                    <td class="sm:px-6 sm:py-4 sm:whitespace-nowrap text-sm text-gray-900">
                                        <span class="sm:hidden label">Saldo Akhir:</span>
                                        Rp<?php echo number_format($row['saldo_akhir'], 0, ',', '.'); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="px-6 py-4 whitespace-nowrap text-center text-sm text-gray-500">
                                    Tidak ada riwayat transaksi yang ditemukan.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modals -->
    
    <!-- Modal Tambah Saldo -->
    <div id="add-saldo-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="flex justify-between items-center pb-3 border-b border-gray-200 mb-4">
                <h3 class="text-xl font-bold text-gray-800">Tambah Saldo</h3>
                <button onclick="closeModal('add-saldo-modal')" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST" class="space-y-4">
                <div class="relative">
                    <label for="tambah_saldo_formatted" class="block text-sm font-medium text-gray-700 mb-1">Jumlah Saldo</label>
                    <input type="text" id="tambah_saldo_formatted" name="tambah_saldo_formatted" placeholder="Contoh: 100.000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3" required>
                    <input type="hidden" id="tambah_saldo" name="tambah_saldo">
                    <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">Rp</span>
                </div>
                <button type="submit" name="tambah_saldo" class="w-full px-4 py-3 bg-green-600 text-white font-semibold rounded-xl shadow-md hover:bg-green-700 transition duration-300">
                    <i class="fas fa-plus-circle mr-2"></i> Tambah Saldo
                </button>
            </form>
        </div>
    </div>

    <!-- Modal Tambah Pengeluaran -->
    <div id="add-pengeluaran-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="flex justify-between items-center pb-3 border-b border-gray-200 mb-4">
                <h3 class="text-xl font-bold text-gray-800">Tambah Pengeluaran</h3>
                <button onclick="closeModal('add-pengeluaran-modal')" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST" class="space-y-4">
                <div class="relative">
                    <label for="jumlah_pengeluaran_formatted" class="block text-sm font-medium text-gray-700 mb-1">Jumlah Pengeluaran</label>
                    <input type="text" id="jumlah_pengeluaran_formatted" name="jumlah_pengeluaran_formatted" placeholder="Contoh: 50.000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3" required>
                    <input type="hidden" id="jumlah_pengeluaran" name="jumlah_pengeluaran">
                    <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">Rp</span>
                </div>
                <div>
                    <label for="keterangan_pengeluaran" class="block text-sm font-medium text-gray-700 mb-1">Keterangan</label>
                    <textarea id="keterangan_pengeluaran" name="keterangan_pengeluaran" rows="3" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3" placeholder="Contoh: Pembelian alat kebersihan" required></textarea>
                </div>
                <button type="submit" name="tambah_pengeluaran" class="w-full px-4 py-3 bg-red-600 text-white font-semibold rounded-xl shadow-md hover:bg-red-700 transition duration-300">
                    <i class="fas fa-minus-circle mr-2"></i> Tambah Pengeluaran
                </button>
            </form>
        </div>
    </div>

    <!-- Modal Bayar Gaji -->
    <div id="pay-gaji-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="flex justify-between items-center pb-3 border-b border-gray-200 mb-4">
                <h3 class="text-xl font-bold text-gray-800">Bayar Gaji Karyawan</h3>
                <button onclick="closeModal('pay-gaji-modal')" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST" class="space-y-4">
                <div>
                    <label for="id_karyawan" class="block text-sm font-medium text-gray-700 mb-1">Pilih Karyawan</label>
                    <select id="id_karyawan" name="id_karyawan" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3" required>
                        <option value="">-- Pilih Karyawan --</option>
                        <?php foreach ($karyawan_rows as $karyawan): ?>
                            <option value="<?php echo htmlspecialchars($karyawan['NIK']); ?>">
                                <?php echo htmlspecialchars($karyawan['nama']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="relative">
                    <label for="jumlah_gaji_formatted" class="block text-sm font-medium text-gray-700 mb-1">Jumlah Gaji</label>
                    <input type="text" id="jumlah_gaji_formatted" name="jumlah_gaji_formatted" placeholder="Contoh: 1.500.000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3" required>
                    <input type="hidden" id="jumlah_gaji" name="jumlah_gaji">
                    <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">Rp</span>
                </div>
                <div>
                    <label for="jenis_gaji" class="block text-sm font-medium text-gray-700 mb-1">Jenis Gaji</label>
                    <select id="jenis_gaji" name="jenis_gaji" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3" required>
                        <option value="Bulanan">Bulanan</option>
                        <option value="Mingguan">Mingguan</option>
                        <option value="Harian">Harian</option>
                    </select>
                </div>
                <button type="submit" name="bayar_gaji" class="w-full px-4 py-3 bg-blue-600 text-white font-semibold rounded-xl shadow-md hover:bg-blue-700 transition duration-300">
                    <i class="fas fa-paper-plane mr-2"></i> Bayar Gaji
                </button>
            </form>
        </div>
    </div>

    <!-- Modal Tutup Shift -->
    <div id="close-shift-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="flex justify-between items-center pb-3 border-b border-gray-200 mb-4">
                <h3 class="text-xl font-bold text-gray-800">Konfirmasi Tutup Shift</h3>
                <button onclick="closeModal('close-shift-modal')" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <div class="text-center text-gray-600 mb-6">
                <p>Apakah Anda yakin ingin menutup shift? Tindakan ini akan mencatat saldo akhir saat ini dan mengaturnya sebagai saldo awal untuk shift berikutnya.</p>
                <p class="mt-2 text-lg font-semibold text-gray-900">Saldo Akhir: Rp<?php echo number_format($saldo_akhir, 0, ',', '.'); ?></p>
            </div>
            <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST">
                <button type="submit" name="tutup_shift" class="w-full px-4 py-3 bg-yellow-600 text-white font-semibold rounded-xl shadow-md hover:bg-yellow-700 transition duration-300">
                    <i class="fas fa-check-circle mr-2"></i> Tutup Shift Sekarang
                </button>
            </form>
        </div>
    </div>


    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Function to format currency input
            function formatCurrency(inputElement, hiddenInput) {
                inputElement.addEventListener('input', function(e) {
                    let value = e.target.value;
                    value = value.replace(/\D/g, ''); // Remove non-digit characters
                    let formattedValue = '';
                    if (value) {
                        formattedValue = new Intl.NumberFormat('id-ID').format(value);
                    }
                    e.target.value = formattedValue;
                    hiddenInput.value = value;
                });
            }

            // Apply currency format to all relevant inputs
            const saldoBaruFormatted = document.getElementById('saldo_baru_formatted');
            const saldoBaruHidden = document.getElementById('saldo_baru');
            if (saldoBaruFormatted && saldoBaruHidden) {
                formatCurrency(saldoBaruFormatted, saldoBaruHidden);
            }

            const tambahSaldoFormatted = document.getElementById('tambah_saldo_formatted');
            const tambahSaldoHidden = document.getElementById('tambah_saldo');
            if (tambahSaldoFormatted && tambahSaldoHidden) {
                formatCurrency(tambahSaldoFormatted, tambahSaldoHidden);
            }

            const jumlahPengeluaranFormatted = document.getElementById('jumlah_pengeluaran_formatted');
            const jumlahPengeluaranHidden = document.getElementById('jumlah_pengeluaran');
            if (jumlahPengeluaranFormatted && jumlahPengeluaranHidden) {
                formatCurrency(jumlahPengeluaranFormatted, jumlahPengeluaranHidden);
            }

            const jumlahGajiFormatted = document.getElementById('jumlah_gaji_formatted');
            const jumlahGajiHidden = document.getElementById('jumlah_gaji');
            if (jumlahGajiFormatted && jumlahGajiHidden) {
                formatCurrency(jumlahGajiFormatted, jumlahGajiHidden);
            }

            // Function to show modals
            window.showModal = function(modalId) {
                const modal = document.getElementById(modalId);
                if (modal) {
                    modal.classList.add('show');
                }
            }

            // Function to close modals
            window.closeModal = function(modalId) {
                const modal = document.getElementById(modalId);
                if (modal) {
                    modal.classList.remove('show');
                }
            }

            // Close modals when clicking outside
            document.querySelectorAll('.modal-overlay').forEach(overlay => {
                overlay.addEventListener('click', (e) => {
                    if (e.target === overlay) {
                        closeModal(e.target.id);
                    }
                });
            });

            // Handle success/error messages inside a modal
            <?php if (!empty($pesan)): ?>
                window.onload = function() {
                    const messageModal = document.createElement('div');
                    messageModal.id = 'message-modal';
                    messageModal.classList.add('modal-overlay', 'show');
                    messageModal.innerHTML = `
                        <div class="modal-content text-center">
                            <h3 class="text-2xl font-bold mb-4 ${'<?php echo $tipe_pesan; ?>' === 'sukses' ? 'text-green-600' : 'text-red-600'}">
                                <i class="fas ${'<?php echo $tipe_pesan; ?>' === 'sukses' ? 'fa-check-circle' : 'fa-times-circle'} mb-2"></i>
                                <br>${'<?php echo $tipe_pesan; ?>' === 'sukses' ? 'Berhasil!' : 'Gagal!'}
                            </h3>
                            <p class="text-gray-700 mb-6"><?php echo htmlspecialchars($pesan); ?></p>
                            <button onclick="closeModal('message-modal')" class="px-6 py-3 bg-indigo-600 text-white font-semibold rounded-full hover:bg-indigo-700 transition duration-300">
                                Tutup
                            </button>
                        </div>
                    `;
                    document.body.appendChild(messageModal);
                };
            <?php endif; ?>

            // Logika untuk tombol Export Excel
            const exportBtn = document.getElementById('export-excel-btn');
            exportBtn.addEventListener('click', (event) => {
                event.preventDefault();
                const tanggalMulai = document.getElementById('tanggal_mulai_filter').value;
                const tanggalAkhir = document.getElementById('tanggal_akhir_filter').value;
                const jenis = document.getElementById('jenis_filter').value;

                let url = 'saldo_kas.php?export=excel';
                if (tanggalMulai) url += `&tanggal_mulai=${tanggalMulai}`;
                if (tanggalAkhir) url += `&tanggal_akhir=${tanggalAkhir}`;
                if (jenis) url += `&jenis=${jenis}`;
                
                window.location.href = url;
            });
        });
    </script>
</body>
</html>
