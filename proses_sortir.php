<?php
// Mulai sesi dan cek autentikasi pengguna
session_start();

// Redirect ke halaman login jika pengguna belum terautentikasi
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}
// Atur zona waktu default ke Asia/Jakarta
date_default_timezone_set('Asia/Jakarta');


// Konfigurasi koneksi database
$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

// Periksa koneksi database
if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

/**
 * Fungsi untuk memformat angka dengan pemisah ribuan.
 * Tidak menampilkan desimal jika angkanya adalah bilangan bulat.
 * @param float|int $number Angka yang akan diformat.
 * @return string Angka yang telah diformat.
 */
function format_number_id($number) {
    if (is_numeric($number) && floor($number) == $number) {
        return number_format($number, 0, '', '.');
    }
    return number_format($number, 2, ',', '.');
}

// Ambil semua data barang untuk dropdown bahan baku/barang sumber dan hasil
$sql_barang = "SELECT id_barang, nama_barang, stok FROM Barang ORDER BY nama_barang ASC";
$result_barang = $koneksi->query($sql_barang);
$barang_options = [];
if ($result_barang->num_rows > 0) {
    while($row = $result_barang->fetch_assoc()) {
        $barang_options[] = $row;
    }
}

$pesan_sukses = "";
$pesan_error  = "";

// --- Proses Formulir Saat Dikirim ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'proses_sortir') {
    
    // Ambil data dari formulir
    $id_barang_sumber = $_POST['id_barang_sumber'];
    $kuantitas_sumber = $_POST['kuantitas_sumber'];
    $hasil_items = $_POST['items'];
    $tanggal_proses = date('Y-m-d H:i:s');
    $id_pengguna = $_SESSION['id_pengguna'];

    // Mulai transaksi database
    $koneksi->begin_transaction();

    try {
        // Validasi data masukan
        if (empty($id_barang_sumber) || $kuantitas_sumber <= 0) {
            throw new Exception("Data barang sumber tidak valid.");
        }
        if (empty($hasil_items)) {
            throw new Exception("Hasil proses tidak boleh kosong.");
        }

        // --- Langkah 1: Buat ID untuk Proses Sortir baru dengan format SRT001 ---
        $sql_last_sortir = "SELECT id_sortir FROM Proses_Sortir ORDER BY id_sortir DESC LIMIT 1";
        $result_last = $koneksi->query($sql_last_sortir);
        $last_num = 0;
        if ($result_last->num_rows > 0) {
            $last_sortir_id = $result_last->fetch_assoc()['id_sortir'];
            $last_num = (int)substr($last_sortir_id, 3);
        }
        $new_sortir_id = "SRT" . str_pad($last_num + 1, 3, '0', STR_PAD_LEFT);

        // Catat proses sortir di tabel Proses_Sortir
        $sql_sortir = "INSERT INTO Proses_Sortir (id_sortir, id_barang_sumber, kuantitas_sumber, tanggal_proses, id_pengguna) VALUES (?, ?, ?, ?, ?)";
        $stmt_sortir = $koneksi->prepare($sql_sortir);
        $stmt_sortir->bind_param("ssdds", $new_sortir_id, $id_barang_sumber, $kuantitas_sumber, $tanggal_proses, $id_pengguna);
        $stmt_sortir->execute();
        
        // --- Langkah 2: Buat ID untuk Detail Sortir baru dengan format DSRT001 ---
        $sql_last_detail = "SELECT id_detail_sortir FROM Detail_Sortir ORDER BY id_detail_sortir DESC LIMIT 1";
        $result_last_detail = $koneksi->query($sql_last_detail);
        $last_num_detail = 0;
        if ($result_last_detail->num_rows > 0) {
            $last_detail_id = $result_last_detail->fetch_assoc()['id_detail_sortir'];
            $last_num_detail = (int)substr($last_detail_id, 4);
        }
        $new_detail_num = $last_num_detail;

        // Catat detail untuk setiap item hasil di tabel Detail_Sortir
        foreach ($hasil_items as $item) {
            $id_barang_hasil = $item['id_barang'];
            $kuantitas_hasil = $item['kuantitas'];
            
            if (!empty($id_barang_hasil) && !empty($kuantitas_hasil) && $kuantitas_hasil > 0) {
                // Tambahkan 1 ke nomor ID detail baru
                $new_detail_num++;
                $new_detail_id = "DSRT" . str_pad($new_detail_num, 3, '0', STR_PAD_LEFT);

                $sql_detail_hasil = "INSERT INTO Detail_Sortir (id_detail_sortir, id_sortir, id_barang_hasil, kuantitas_hasil) VALUES (?, ?, ?, ?)";
                $stmt_detail_hasil = $koneksi->prepare($sql_detail_hasil);
                $stmt_detail_hasil->bind_param("sssd", $new_detail_id, $new_sortir_id, $id_barang_hasil, $kuantitas_hasil);
                $stmt_detail_hasil->execute();
            }
        }
        
        // --- Langkah 3: Perbarui stok barang ---
        // Kurangi stok barang sumber
        $sql_update_sumber = "UPDATE Barang SET stok = stok - ? WHERE id_barang = ?";
        $stmt_update_sumber = $koneksi->prepare($sql_update_sumber);
        $stmt_update_sumber->bind_param("ds", $kuantitas_sumber, $id_barang_sumber);
        $stmt_update_sumber->execute();

        // Tambahkan stok barang hasil
        foreach ($hasil_items as $item) {
            $id_barang_hasil = $item['id_barang'];
            $kuantitas_hasil = $item['kuantitas'];
            if (!empty($id_barang_hasil) && $kuantitas_hasil > 0) {
                $sql_update_hasil = "UPDATE Barang SET stok = stok + ? WHERE id_barang = ?";
                $stmt_update_hasil = $koneksi->prepare($sql_update_hasil);
                $stmt_update_hasil->bind_param("ds", $kuantitas_hasil, $id_barang_hasil);
                $stmt_update_hasil->execute();
            }
        }

        // Commit transaksi jika semua operasi berhasil
        $koneksi->commit();
        
        // Redirect setelah POST untuk mencegah refresh form submission
        header("Location: proses_sortir.php?status=success");
        exit();

    } catch (Exception $e) {
        // Rollback transaksi jika terjadi kesalahan
        $koneksi->rollback();
        $pesan_error = "Proses gagal: " . $e->getMessage();
    }
}

// Cek apakah ada pesan sukses dari redirect
if (isset($_GET['status']) && $_GET['status'] == 'success') {
    $pesan_sukses = "Proses berhasil dicatat!";
}

// --- Ambil data Olah Barang untuk ditampilkan di tabel ---
$riwayat_proses = [];
$sql_riwayat = "
    SELECT
        ps.id_sortir,
        ps.tanggal_proses,
        ps.kuantitas_sumber,
        bs.nama_barang AS nama_sumber,
        dh.kuantitas_hasil,
        bh.nama_barang AS nama_hasil
    FROM
        Proses_Sortir ps
    JOIN
        Barang bs ON ps.id_barang_sumber = bs.id_barang
    JOIN
        Detail_Sortir dh ON ps.id_sortir = dh.id_sortir
    JOIN
        Barang bh ON dh.id_barang_hasil = bh.id_barang
    ORDER BY
        ps.tanggal_proses DESC
";
$result_riwayat = $koneksi->query($sql_riwayat);

$temp_riwayat = [];
if ($result_riwayat->num_rows > 0) {
    while($row = $result_riwayat->fetch_assoc()) {
        $id_sortir = $row['id_sortir'];
        if (!isset($temp_riwayat[$id_sortir])) {
            $temp_riwayat[$id_sortir] = [
                'tanggal' => $row['tanggal_proses'],
                'sumber' => ['nama' => $row['nama_sumber'], 'kuantitas' => $row['kuantitas_sumber']],
                'hasil' => []
            ];
        }
        $temp_riwayat[$id_sortir]['hasil'][] = [
            'nama' => $row['nama_hasil'],
            'kuantitas' => $row['kuantitas_hasil']
        ];
    }
}

foreach ($temp_riwayat as $id_sortir => $data) {
    $total_hasil = array_reduce($data['hasil'], function($sum, $item) {
        return $sum + $item['kuantitas'];
    }, 0);
    
    $selisih = $data['sumber']['kuantitas'] - $total_hasil;

    $riwayat_proses[] = [
        'id_sortir' => $id_sortir,
        'tanggal' => date('d M Y H:i', strtotime($data['tanggal'])),
        'sumber' => $data['sumber'],
        'hasil' => $data['hasil'],
        'selisih' => $selisih
    ];
}

// Tutup koneksi database
$koneksi->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proses Sortir Barang</title>
    <!-- Tailwind CSS untuk styling modern dan responsif -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Poppins Font dari Google Fonts -->
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap">
    <!-- Font Awesome untuk ikon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { 
            font-family: 'Poppins', sans-serif; 
            background-color: #f0f4f8; 
        }
        .form-input { 
            width: 100%; 
            padding: 0.75rem 1rem; 
            border: 1px solid #e2e8f0; 
            border-radius: 0.75rem; 
            transition: all 0.2s ease-in-out;
            background-color: #ffffff;
            font-size: 1rem;
        }
        .form-input:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
        }

        /* Styling untuk dropdown kustom */
        .custom-select-container {
            position: relative;
            width: 100%;
        }
        .select-button {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            background-color: #ffffff;
            cursor: pointer;
            transition: all 0.2s ease-in-out;
            line-height: 1.5; /* Tambahkan line-height agar tinggi konsisten */
        }
        .select-button:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
        }
        .select-list-container {
            position: absolute;
            width: 100%;
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            margin-top: 0.5rem;
            z-index: 10;
            max-height: 10em; /* Batasan tinggi untuk 4 item */
            overflow-y: auto;
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            display: none; /* Sembunyikan secara default */
        }
        .select-list-item {
            padding: 0.5rem 1rem;
            cursor: pointer;
            transition: background-color 0.2s;
            line-height: 1.5;
        }
        .select-list-item:hover, .select-list-item.selected {
            background-color: #f1f5f9;
        }
        .select-list-item.hidden {
            display: none;
        }
        .select-list-container::-webkit-scrollbar {
            width: 8px;
        }
        .select-list-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        .select-list-container::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 10px;
        }
        .select-list-container::-webkit-scrollbar-thumb:hover {
            background: #555;
        }

        /* Batasan tinggi tabel riwayat dan sticky header */
        #riwayat-table-container {
            max-height: 25rem; /* Batasan tinggi untuk sekitar 7-8 baris */
            overflow-y: auto;
        }
        #riwayat-table-container thead {
            position: sticky;
            top: 0;
            z-index: 1;
            background-color: #3b82f6; /* Warna latar belakang agar header tetap terlihat */
        }
        #riwayat-table-container table {
            width: 100%;
            border-collapse: collapse;
        }
    </style>
</head>
<body>

<div class="container mx-auto w-full max-w-10xl p-6 sm:p-10">
    <!-- Header dengan judul dan tombol kembali ke Dashboard -->
    <div class="flex justify-between items-center mb-6 sm:mb-8 pb-4 border-b">
        <h2 id="main-title" class="text-3xl sm:text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-yellow-500 to-yellow-600">
            Proses Olah Barang
        </h2>
        <a href="dashboard.php" class="inline-flex items-center gap-2 px-5 py-2 sm:px-6 sm:py-3 bg-gray-700 text-white font-bold rounded-full shadow-lg hover:bg-gray-800 transition-all text-sm sm:text-base">
            <i class="fas fa-arrow-left"></i>
            <span class="hidden sm:inline">Dashboard</span>
        </a>
    </div>

    <!-- Area pesan sukses atau error -->
    <?php if (!empty($pesan_sukses)): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-xl mb-6 text-sm" role="alert">
            <span class="block sm:inline"><?php echo htmlspecialchars($pesan_sukses); ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($pesan_error)): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-xl mb-6 text-sm" role="alert">
            <span class="block sm:inline"><?php echo htmlspecialchars($pesan_error); ?></span>
        </div>
    <?php endif; ?>

    <!-- Kartu Formulir untuk Proses Sortir -->
    <div class="bg-slate-50 p-6 rounded-2xl shadow-md border border-slate-200 mb-6 sm:mb-8">
        <form method="POST" action="">
            <input type="hidden" name="action" value="proses_sortir">

            <!-- Bagian Barang Sumber -->
            <div class="mb-6 sm:mb-8">
                <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-4 sm:mb-6">
                    <i class="fas fa-box-open mr-2 text-red-500"></i> Barang Sumber
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6">
                    <!-- Dropdown Barang Sumber -->
                    <div class="relative custom-select-container">
                        <label for="id_barang_sumber_display" class="block font-semibold mb-2 text-gray-700 text-sm">Pilih Barang</label>
                        <div id="id_barang_sumber_display" class="select-button">
                            <span class="select-value">-- Pilih Barang Sumber --</span>
                            <i class="fas fa-chevron-down text-gray-400"></i>
                        </div>
                        <div class="select-list-container">
                            <?php foreach ($barang_options as $barang): ?>
                                <div class="select-list-item" data-value="<?= htmlspecialchars($barang['id_barang']) ?>" data-stok="<?= htmlspecialchars($barang['stok']) ?>">
                                    <?= htmlspecialchars($barang['nama_barang']) ?> (Stok: <?= format_number_id($barang['stok']) ?> Kg)
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="id_barang_sumber" required>
                    </div>

                    <div>
                        <label for="kuantitas_sumber" class="block font-semibold mb-2 text-gray-700 text-sm">Berat (Kg)</label>
                        <input type="text" id="kuantitas_sumber" name="kuantitas_sumber" class="form-input text-right" required placeholder="Contoh: 50">
                    </div>
                </div>
            </div>

            <!-- Bagian Hasil Sortir -->
            <div class="mb-6 sm:mb-8">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4 sm:mb-6">
                    <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-2 sm:mb-0">
                        <i class="fas fa-boxes-stacked mr-2 text-emerald-500"></i> Hasil
                    </h3>
                    <button type="button" id="add-item-btn" class="flex items-center gap-2 px-4 py-2 sm:px-5 sm:py-2 bg-blue-100 text-blue-700 font-bold rounded-full hover:bg-blue-200 transition-colors text-sm">
                        <i class="fas fa-plus"></i>
                        <span>Tambah Hasil</span>
                    </button>
                </div>
                <div id="items-container" class="space-y-4">
                    <!-- Baris item akan ditambahkan di sini oleh JavaScript -->
                </div>
                <div class="mt-6 pt-4 border-t border-gray-100 text-right">
                    <p class="text-base sm:text-lg font-bold text-gray-800">
                        Total Berat Hasil: 
                        <span id="total-hasil" class="text-green-600">0</span> Kg
                    </p>
                    <p id="selisih-text" class="text-sm font-medium text-gray-500 mt-1">
                        Selisih Berat: 
                        <span id="selisih" class="text-red-500 font-bold"></span> Kg
                    </p>
                </div>
            </div>
            
            <!-- Tombol "Simpan Proses" -->
            <div class="flex justify-center sm:justify-end mt-8">
                <button type="submit" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-10 py-4 bg-gradient-to-r from-teal-500 to-blue-500 text-white font-bold rounded-full shadow-lg hover:from-teal-600 hover:to-blue-600 transition-all text-base sm:text-lg">
                    <i class="fas fa-save"></i>
                    <span>Simpan</span>
                </button>
            </div>
        </form>
    </div>

                <!-- Riwayat Proses Sortir Section -->
                <div class="bg-white rounded-3xl shadow-xl p-4 sm:p-6">
                    <h2 class="text-2xl font-bold text-gray-800 mb-4">
                         <i class="fas fa-history text-indigo-500"></i>
                        Riwayat Olah Barang
                    </h2>

                    <!-- Tampilan Tabel (Desktop & Tablet) -->
                    <div id="riwayat-table-container" class="hidden md:block table-responsive">
                        <table class="w-full text-left">
                            <thead class="bg-blue-500 text-white text-sm uppercase">
                            <tr>
                                <th scope="col" class="px-4 py-3 rounded-tl-xl">Tanggal</th>
                                <th scope="col" class="px-4 py-3">Sumber</th>
                                <th scope="col" class="px-4 py-3">Berat</th> <!-- Berat Sumber -->
                                <th scope="col" class="px-4 py-3">Hasil</th>
                                <th scope="col" class="px-4 py-3">Berat</th> <!-- Berat Hasil -->
                                <th scope="col" class="px-4 py-3 rounded-tr-xl">Selisih</th>
                            </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 text-gray-700 text-sm">
                                <?php if (count($riwayat_proses) > 0): ?>
                                    <?php foreach ($riwayat_proses as $riwayat): ?>
                                    <tr class="hover:bg-gray-50 transition-colors">
                                        <td class="px-4 py-3 whitespace-nowrap"><?php echo htmlspecialchars($riwayat['tanggal']); ?></td>
                                        
                                        <!-- Sumber -->
                                        <td class="px-4 py-3">
                                            <span class="font-semibold text-gray-900"><?php echo htmlspecialchars($riwayat['sumber']['nama']); ?></span>
                                        </td>
                                        <!-- Berat Sumber -->
                                        <td class="px-4 py-3">
                                            <?php echo format_number_id($riwayat['sumber']['kuantitas']); ?> Kg
                                        </td>

                                        <!-- Hasil -->
                                        <td class="px-4 py-3">
                                            <ul class="list-disc list-inside space-y-1">
                                                <?php foreach ($riwayat['hasil'] as $hasil): ?>
                                                    <li>
                                                        <span class="font-semibold text-gray-900"><?php echo htmlspecialchars($hasil['nama']); ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                        <!-- Berat Hasil -->
                                        <td class="px-4 py-3">
                                            <ul class="list-disc list-inside space-y-1">
                                                <?php foreach ($riwayat['hasil'] as $hasil): ?>
                                                    <li>
                                                        <?php echo format_number_id($hasil['kuantitas']); ?> Kg
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>

                                        <!-- Selisih -->
                                        <td class="px-4 py-3 font-bold <?php echo ($riwayat['selisih'] < 0) ? 'text-red-500' : 'text-green-500'; ?>">
                                            <?php echo format_number_id($riwayat['selisih']); ?> Kg
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="px-4 py-3 text-center text-gray-500">Tidak ada riwayat proses sortir.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Tampilan Kartu (Mobile) -->
                    <div class="md:hidden space-y-4 card-scroll-area">
                        <?php if (count($riwayat_proses) > 0): ?>
                            <?php foreach ($riwayat_proses as $riwayat): ?>
                                <div class="bg-gray-50 rounded-xl p-4 shadow-sm border border-gray-200 card-item">
                                    <p class="text-sm font-semibold text-gray-800 mb-2">Tanggal: <?php echo htmlspecialchars($riwayat['tanggal']); ?></p>
                                    <div class="flex flex-wrap justify-around gap-4">
                                        <!-- Kartu Sumber -->
                                        <div class="flex-1 p-3 bg-white rounded-lg border border-gray-200 min-w-0 max-w-full sm:min-w-[150px]">
                                            <p class="text-sm text-gray-600 font-semibold mb-1">Sumber:</p>
                                            <p class="text-base text-gray-900 font-bold"><?php echo htmlspecialchars($riwayat['sumber']['nama']); ?></p>
                                            <p class="text-xs text-gray-500">Qty: <?php echo format_number_id($riwayat['sumber']['kuantitas']); ?></p>
                                        </div>
                                        <!-- Kartu Hasil -->
                                        <div class="flex-1 p-3 bg-white rounded-lg border border-gray-200 min-w-0 max-w-full sm:min-w-[150px]">
                                            <p class="text-sm text-gray-600 font-semibold mb-1">Hasil:</p>
                                            <ul class="list-none space-y-1">
                                                <?php foreach ($riwayat['hasil'] as $hasil): ?>
                                                    <li>
                                                        <span class="text-sm text-gray-900 font-semibold block"><?php echo htmlspecialchars($hasil['nama']); ?></span>
                                                        <span class="text-xs text-gray-500 block">Qty: <?php echo format_number_id($hasil['kuantitas']); ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </div>
                                    <div class="mt-4">
                                        <p class="text-sm text-gray-600 font-semibold">Selisih:</p>
                                        <span class="font-bold text-lg <?php echo ($riwayat['selisih'] < 0) ? 'text-red-500' : 'text-green-500'; ?>"><?php echo format_number_id($riwayat['selisih']); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-center text-gray-500 p-4">Tidak ada riwayat proses sortir.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        let itemIndex = 0;
        const itemsContainer = document.getElementById('items-container');
        const addItemBtn = document.getElementById('add-item-btn');
        const kuantitasSumberInput = document.getElementById('kuantitas_sumber');
        const totalHasilSpan = document.getElementById('total-hasil');
        const selisihSpan = document.getElementById('selisih');
        const form = document.querySelector('form');
        const exportExcelBtn = document.getElementById('export-excel-btn');
        
        const barangOptions = <?php echo json_encode($barang_options); ?>;

        // Fungsi inisiasi dropdown kustom yang lebih andal
        function setupCustomDropdown(container) {
            const displayButton = container.querySelector('.select-button');
            const dropdownList = container.querySelector('.select-list-container');
            const hiddenInput = container.querySelector('input[type="hidden"]');
            const selectValueSpan = container.querySelector('.select-value');

            // Toggle visibilitas dropdown
            displayButton.addEventListener('click', (event) => {
                event.stopPropagation(); // Mencegah event menyebar ke listener document
                // Tutup dropdown lain yang terbuka sebelum membuka yang ini
                document.querySelectorAll('.select-list-container').forEach(list => {
                    if (list !== dropdownList) {
                        list.style.display = 'none';
                    }
                });
                dropdownList.style.display = dropdownList.style.display === 'block' ? 'none' : 'block';
            });

            // Handle klik pada item dropdown
            dropdownList.querySelectorAll('.select-list-item').forEach(item => {
                item.addEventListener('click', () => {
                    const value = item.getAttribute('data-value');
                    const text = item.textContent;

                    selectValueSpan.textContent = text;
                    hiddenInput.value = value;
                    dropdownList.style.display = 'none';

                    // Panggil logika khusus untuk dropdown sumber
                    if (container.parentElement.querySelector('#id_barang_sumber_hidden')) {
                         const stok = item.getAttribute('data-stok');
                        if (stok) {
                            kuantitasSumberInput.value = formatDisplayNumber(parseFloat(stok));
                        } else {
                            kuantitasSumberInput.value = '';
                        }
                        calculateTotals();
                    }
                });
            });

            // Tutup dropdown jika klik di luar
            document.addEventListener('click', (event) => {
                if (!container.contains(event.target)) {
                    dropdownList.style.display = 'none';
                }
            });
        }

        function parseNumber(string) {
            // Menghilangkan titik (.), mengganti koma (,) dengan titik (.)
            return parseFloat(string.replace(/\./g, '').replace(',', '.')) || 0;
        }

        function formatDisplayNumber(number) {
            if (number % 1 === 0) {
                return new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0
                }).format(number);
            }
            return new Intl.NumberFormat('id-ID', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }).format(number);
        }

        function formatInputNumber(inputElement) {
            const start = inputElement.selectionStart;
            let value = inputElement.value.replace(/[^0-9,]/g, '');
            const parts = value.split(',');
            if (parts.length > 2) {
                value = parts[0] + ',' + parts.slice(1).join('');
            }
            let [integerPart, decimalPart] = value.split(',');
            if (integerPart) {
                integerPart = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            }
            const newValue = decimalPart !== undefined ? `${integerPart},${decimalPart}` : integerPart;
            inputElement.value = newValue;
            const newStart = start + (newValue.length - value.length);
            inputElement.setSelectionRange(newStart, newStart);
        }

        function calculateTotals() {
            let totalHasil = 0;
            document.querySelectorAll('.item-row input[name$="[kuantitas]"]').forEach(input => {
                const parsedValue = parseNumber(input.value);
                totalHasil += parsedValue;
            });
            totalHasilSpan.textContent = formatDisplayNumber(totalHasil);
            const kuantitasSumber = parseNumber(kuantitasSumberInput.value);
            const selisih = kuantitasSumber - totalHasil;
            selisihSpan.textContent = formatDisplayNumber(selisih);
            
            if (selisih > 0) {
                selisihSpan.classList.remove('text-green-600');
                selisihSpan.classList.add('text-red-500');
            } else if (selisih < 0) {
                 selisihSpan.classList.remove('text-red-500');
                 selisihSpan.classList.add('text-green-600');
            } else {
                selisihSpan.classList.remove('text-red-500', 'text-green-600');
            }
        }

        function createItemRow() {
            const newRow = document.createElement('div');
            newRow.classList.add('item-row', 'grid', 'grid-cols-1', 'md:grid-cols-3', 'gap-4', 'items-center');
            
            let barangOptionsHtml = '';
            barangOptions.forEach(barang => {
                const stokFormatted = formatDisplayNumber(barang.stok);
                barangOptionsHtml += `<div class="select-list-item" data-value="${barang.id_barang}" data-stok="${barang.stok}">
                                        ${barang.nama_barang} (Stok: ${stokFormatted} Kg)
                                      </div>`;
            });

            const currentItemIndex = itemIndex;

            newRow.innerHTML = `
                    <div class="md:col-span-2">
                        <label for="barang_hasil_${currentItemIndex}_display" class="block font-semibold mb-2 text-gray-700 text-sm md:hidden">Pilih Barang Hasil</label>
                        <div id="barang_hasil_${currentItemIndex}_dropdown" class="custom-select-container">
                            <div class="select-button">
                                <span class="select-value">-- Pilih Hasil --</span>
                                <i class="fas fa-chevron-down text-gray-400"></i>
                            </div>
                            <div class="select-list-container">
                                ${barangOptionsHtml}
                            </div>
                            <input type="hidden" name="items[${currentItemIndex}][id_barang]" required>
                        </div>
                    </div>
                    <div class="flex items-end gap-2">
                        <div class="flex-grow">
                            <label for="kuantitas_hasil_${currentItemIndex}" class="block font-semibold mb-2 text-gray-700 text-sm md:hidden">Berat (Kg)</label>
                            <input type="text" id="kuantitas_hasil_${currentItemIndex}" name="items[${currentItemIndex}][kuantitas]" class="form-input w-full text-right" required placeholder="Berat (Kg)">
                        </div>
                        <button type="button" class="remove-item-btn text-red-500 hover:text-red-700 p-2 text-xl transition-colors">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
            `;
            
            const kuantitasHasilInput = newRow.querySelector('input[name$="[kuantitas]"]');
            
            kuantitasHasilInput.addEventListener('input', (event) => {
                formatInputNumber(event.target);
                calculateTotals();
            });

            newRow.querySelector('.remove-item-btn').addEventListener('click', () => {
                newRow.remove();
                calculateTotals();
            });

            itemsContainer.appendChild(newRow);

            // Inisiasi dropdown barang hasil yang baru dibuat
            setupCustomDropdown(newRow.querySelector('.custom-select-container'));
            
            itemIndex++;
        }

        // Fungsi untuk mengekspor data tabel ke Excel (CSV)
        function exportToExcel() {
            const table = document.getElementById('riwayat-table');
            if (!table) {
                console.error('Tabel riwayat tidak ditemukan!');
                return;
            }

            let csvContent = "data:text/csv;charset=utf-8,";
            
            // Tambahkan header
            const headerRow = table.querySelector('thead tr');
            const headers = Array.from(headerRow.querySelectorAll('th'))
                                 .map(th => `"${th.textContent.trim()}"`);
            csvContent += headers.join(',') + '\r\n';

            // Tambahkan data baris
            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(row => {
                const rowData = [];
                // Kolom pertama, ID Sortir
                rowData.push(`"${row.cells[0].textContent.trim()}"`);
                // Kolom kedua, Tanggal
                rowData.push(`"${row.cells[1].textContent.trim()}"`);
                // Kolom ketiga, Barang Sumber (nama dan kuantitas)
                const sumberText = row.cells[2].textContent.trim().replace(/\s+/g, ' ');
                rowData.push(`"${sumberText}"`);
                // Kolom keempat, Barang Hasil (nama dan kuantitas)
                const hasilText = row.cells[3].textContent.trim().replace(/\s+/g, ' ');
                rowData.push(`"${hasilText}"`);
                // Kolom kelima, Selisih Berat
                const selisihText = row.cells[4].textContent.trim();
                rowData.push(`"${selisihText}"`);
                
                csvContent += rowData.join(',') + '\r\n';
            });
            
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "riwayat_proses_sortir.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        // Inisialisasi dropdown sumber
        setupCustomDropdown(document.querySelector('#id_barang_sumber_display').parentElement);

        kuantitasSumberInput.addEventListener('input', (event) => {
            formatInputNumber(event.target);
            calculateTotals();
        });

        addItemBtn.addEventListener('click', createItemRow);
        
        form.addEventListener('submit', (event) => {
            kuantitasSumberInput.value = parseNumber(kuantitasSumberInput.value);
            document.querySelectorAll('.item-row input[name$="[kuantitas]"]').forEach(input => {
                input.value = parseNumber(input.value);
            });
        });

        exportExcelBtn.addEventListener('click', exportToExcel);

        // Buat satu baris awal
        createItemRow();
    });
</script>
