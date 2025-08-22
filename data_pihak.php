<?php
// Mengaktifkan sesi untuk melacak status login pengguna
session_start();

// Cek jika pengguna belum login, alihkan ke halaman login
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

// --- Konfigurasi dan Koneksi Database ---
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";
$koneksi = new mysqli($servername, $username, $password, $dbname);
if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// =============================================================================
// BAGIAN AJAX BARU: Mengambil Data Barang untuk Simulasi
// =============================================================================
if (isset($_GET['ajax_get_barang'])) {
    header('Content-Type: application/json');
    $sql = "SELECT id_barang, nama_barang, harga_beli, harga_jual, stok FROM Barang";
    $result = $koneksi->query($sql);
    $data_barang = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $data_barang[] = $row;
        }
    }
    echo json_encode($data_barang);
    $koneksi->close();
    exit();
}


// =============================================================================
// BAGIAN AJAX LAMA: Mengambil Riwayat Harga Mitra
// =============================================================================
if (isset($_GET['ajax_get_harga'])) {
    header('Content-Type: application/json');
    $id_pihak = $_GET['id_pihak'] ?? '';
    if (empty($id_pihak)) {
        echo json_encode(['error' => 'ID Pihak tidak valid.']);
        exit();
    }

    $sql = "SELECT 
                dt.id_barang,
                b.nama_barang,
                dt.harga_satuan,
                t.tanggal_transaksi
            FROM Detail_Transaksi dt
            JOIN Transaksi t ON dt.id_transaksi = t.id_transaksi
            JOIN Barang b ON dt.id_barang = b.id_barang
            WHERE t.id_pihak = ?
            ORDER BY dt.id_barang, t.tanggal_transaksi DESC";
    
    $stmt = $koneksi->prepare($sql);
    $stmt->bind_param("s", $id_pihak);
    $stmt->execute();
    $result = $stmt->get_result();

    $data_harga = [];
    while ($row = $result->fetch_assoc()) {
        $data_harga[$row['id_barang']]['nama_barang'] = $row['nama_barang'];
        $data_harga[$row['id_barang']]['transaksi'][] = [
            'harga' => $row['harga_satuan'],
            'tanggal' => $row['tanggal_transaksi']
        ];
    }

    $statistik = [];
    foreach ($data_harga as $id_barang => $data) {
        $harga = array_column($data['transaksi'], 'harga');
        $statistik[] = [
            'nama_barang' => $data['nama_barang'],
            'harga_rata_rata' => count($harga) > 0 ? array_sum($harga) / count($harga) : 0,
            'harga_tertinggi' => count($harga) > 0 ? max($harga) : 0,
            'harga_terendah' => count($harga) > 0 ? min($harga) : 0,
            'transaksi' => $data['transaksi']
        ];
    }

    echo json_encode($statistik);
    $stmt->close();
    $koneksi->close();
    exit();
}


// =============================================================================
// BAGIAN PEMROSESAN FORM (POST REQUEST)
// =============================================================================
$message = '';
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['tambah_mitra'])) {
        $nama = $_POST['nama'];
        $alamat = $_POST['alamat'];
        $tipe = $_POST['tipe']; // 'Supplier' atau 'Buyer'

        if (!empty($nama) && !empty($alamat) && !empty($tipe)) {
            $prefix = ($tipe === 'Supplier') ? 'S' : 'B';
            
            // Dapatkan nomor terakhir untuk prefix yang sesuai
            $sql_count = "SELECT id_pihak FROM Pihak_Lain WHERE id_pihak LIKE ? ORDER BY id_pihak DESC LIMIT 1";
            $stmt_count = $koneksi->prepare($sql_count);
            $search_prefix = $prefix . '%';
            $stmt_count->bind_param("s", $search_prefix);
            $stmt_count->execute();
            $result_count = $stmt_count->get_result();
            
            $last_number = 0;
            if ($result_count->num_rows > 0) {
                $last_id = $result_count->fetch_assoc()['id_pihak'];
                $last_number = (int)substr($last_id, 1);
            }
            $new_number = $last_number + 1;
            $new_id_pihak = $prefix . str_pad($new_number, 3, '0', STR_PAD_LEFT);
            $stmt_count->close();

            $sql_insert = "INSERT INTO Pihak_Lain (id_pihak, nama, alamat) VALUES (?, ?, ?)";
            $stmt_insert = $koneksi->prepare($sql_insert);
            $stmt_insert->bind_param("sss", $new_id_pihak, $nama, $alamat);

            if ($stmt_insert->execute()) {
                $message = "<div class='bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4' role='alert'><p class='font-bold'>Berhasil!</p><p>Mitra baru berhasil ditambahkan.</p></div>";
            } else {
                $message = "<div class='bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4' role='alert'><p class='font-bold'>Gagal!</p><p>Terjadi kesalahan: " . $stmt_insert->error . "</p></div>";
            }
            $stmt_insert->close();
        } else {
            $message = "<div class='bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4 mb-4' role='alert'><p class='font-bold'>Peringatan!</p><p>Semua kolom harus diisi.</p></div>";
        }
    }
}

// --- Mengambil Data Mitra dari Database ---
$sql_pemasok = "SELECT id_pihak, nama, alamat FROM Pihak_Lain WHERE id_pihak LIKE 'S%' AND id_pihak != 'S999' ORDER BY nama ASC";
$result_pemasok = $koneksi->query($sql_pemasok);

$sql_pembeli = "SELECT id_pihak, nama, alamat FROM Pihak_Lain WHERE id_pihak LIKE 'B%' AND id_pihak != 'B999' ORDER BY nama ASC";
$result_pembeli = $koneksi->query($sql_pembeli);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Mitra</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Library untuk Export Excel -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; }
        .tab-button.active, .list-tab-button.active { border-color: #4f46e5; color: #4f46e5; background-color: #eef2ff; }
        .tab-content, .list-tab-content { display: none; }
        .tab-content.active, .list-tab-content.active { display: block; }
        .modal-overlay { opacity: 0; visibility: hidden; transition: opacity 0.3s ease; }
        .modal-overlay.open { opacity: 1; visibility: visible; }
        .modal-card { position: relative; transform: scale(0.95); transition: transform 0.3s ease; }
        .modal-overlay.open .modal-card { transform: scale(1); }
        .indicator-red { color: #ef4444; }
        .indicator-yellow { color: #facc15; }
        .indicator-green { color: #22c55e; }
        .tooltip-container { position: relative; display: inline-block; }
        .tooltip-text {
            visibility: hidden;
            background-color: #333;
            color: #fff;
            text-align: center;
            border-radius: 6px;
            padding: 5px 8px;
            position: absolute;
            z-index: 1;
            bottom: 125%; /* Position the tooltip above the text */
            left: 50%;
            margin-left: -60px;
            opacity: 0;
            transition: opacity 0.3s;
            white-space: nowrap;
        }
        .tooltip-container:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }
        .table-container { overflow-x: auto; }
        .table-container::-webkit-scrollbar { display: none; }
        .table-container { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="p-4 md:p-8">
<div class="container mx-auto w-full max-w-10xl p-6 sm:p-10 ">
    <div class="flex justify-between items-center mb-6 sm:mb-8 pb-4 border-b ">
        <h2 class="text-3xl sm:text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-emerald-500 to-emerald-700">
            Data Mitra
        </h2>
        <div class="flex gap-2">
            <button id="open-simulation-modal-btn" class="inline-flex items-center gap-2 px-4 py-2 sm:px-6 sm:py-3 bg-indigo-600 text-white font-bold rounded-full shadow-lg hover:bg-indigo-700 transition-all text-sm sm:text-base">
                <i class="fas fa-chart-line"></i>
                <span class="hidden sm:inline">Simulasi Laba/Rugi</span>
            </button>
            <a href="dashboard.php" class="inline-flex items-center gap-2 px-5 py-2 sm:px-6 sm:py-3 bg-gray-700 text-white font-bold rounded-full shadow-lg hover:bg-gray-800 transition-all text-sm sm:text-base">
                <i class="fas fa-arrow-left"></i>
            <span class="hidden sm:inline">Dashboard</span>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Kolom Kiri: Form Tambah -->
        <div class="lg:col-span-1">
            <div class="bg-white p-6 rounded-2xl shadow-lg sticky top-8">
                <h3 class="text-xl font-bold text-gray-800 mb-4">Tambah Mitra Baru</h3>
                <div class="border-b border-gray-200 mb-4">
                    <nav class="-mb-px flex space-x-4" aria-label="Tabs">
                        <button class="tab-button active whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm" data-tab="supplier">Pemasok</button>
                        <button class="tab-button whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm text-gray-500 hover:text-gray-700 hover:border-gray-300" data-tab="buyer">Pembeli</button>
                    </nav>
                </div>

                <?php echo $message; ?>

                <!-- Form Pemasok -->
                <div id="supplier-content" class="tab-content active">
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                        <input type="hidden" name="tipe" value="Supplier">
                        <div class="space-y-4">
                            <div>
                                <label for="nama_supplier" class="block text-sm font-medium text-gray-700">Nama Pemasok</label>
                                <input type="text" id="nama_supplier" name="nama" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2">
                            </div>
                            <div>
                                <label for="alamat_supplier" class="block text-sm font-medium text-gray-700">Alamat</label>
                                <input type="text" id="alamat_supplier" name="alamat" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2">
                            </div>
                            <button type="submit" name="tambah_mitra" class="w-full px-4 py-2.5 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700">
                                <i class="fas fa-plus mr-2"></i>Tambah Pemasok
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Form Pembeli -->
                <div id="buyer-content" class="tab-content">
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                        <input type="hidden" name="tipe" value="Buyer">
                        <div class="space-y-4">
                            <div>
                                <label for="nama_buyer" class="block text-sm font-medium text-gray-700">Nama Pembeli</label>
                                <input type="text" id="nama_buyer" name="nama" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2">
                            </div>
                            <div>
                                <label for="alamat_buyer" class="block text-sm font-medium text-gray-700">Alamat</label>
                                <input type="text" id="alamat_buyer" name="alamat" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2">
                            </div>
                            <button type="submit" name="tambah_mitra" class="w-full px-4 py-2.5 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700">
                                <i class="fas fa-plus mr-2"></i>Tambah Pembeli
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Daftar Mitra -->
        <div class="lg:col-span-2">
            <div class="bg-white p-6 rounded-2xl shadow-lg">
                <h3 class="text-xl font-bold text-gray-800">Daftar Mitra</h3>
                <!-- Kolom Pencarian -->
                <div class="my-4">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-search text-gray-400"></i>
                        </div>
                        <input type="text" id="search-mitra" class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm" placeholder="Cari nama mitra...">
                    </div>
                </div>
                
                <div class="border-b border-gray-200 mb-4">
                    <nav class="-mb-px flex space-x-4" aria-label="Tabs">
                        <button class="list-tab-button active whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm" data-list-tab="pemasok">Pemasok</button>
                        <button class="list-tab-button whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm text-gray-500 hover:text-gray-700 hover:border-gray-300" data-list-tab="pembeli">Pembeli</button>
                    </nav>
                </div>

                <!-- Daftar Pemasok -->
                <div id="pemasok-list-content" class="list-tab-content active space-y-4">
                    <?php if ($result_pemasok && $result_pemasok->num_rows > 0): ?>
                        <?php while($row = $result_pemasok->fetch_assoc()): ?>
                            <div class="mitra-card border border-gray-200 rounded-lg p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                                <div>
                                    <p class="font-bold text-gray-900 nama-mitra"><?php echo htmlspecialchars($row["nama"]); ?></p>
                                    <p class="text-sm text-gray-500"><?php echo htmlspecialchars($row["alamat"]); ?></p>
                                    <span class="inline-flex mt-2 items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Pemasok</span>
                                </div>
                                <button class="view-history-btn flex-shrink-0 text-sm font-medium text-indigo-600 hover:text-indigo-800" data-id="<?php echo htmlspecialchars($row['id_pihak']); ?>" data-nama="<?php echo htmlspecialchars($row['nama']); ?>">
                                    Lihat Riwayat Harga <i class="fas fa-arrow-right ml-1"></i>
                                </button>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-center text-gray-500 py-6">Belum ada data pemasok.</p>
                    <?php endif; ?>
                </div>

                <!-- Daftar Pembeli -->
                <div id="pembeli-list-content" class="list-tab-content space-y-4">
                     <?php if ($result_pembeli && $result_pembeli->num_rows > 0): ?>
                        <?php while($row = $result_pembeli->fetch_assoc()): ?>
                            <div class="mitra-card border border-gray-200 rounded-lg p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                                <div>
                                    <p class="font-bold text-gray-900 nama-mitra"><?php echo htmlspecialchars($row["nama"]); ?></p>
                                    <p class="text-sm text-gray-500"><?php echo htmlspecialchars($row["alamat"]); ?></p>
                                    <span class="inline-flex mt-2 items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">Pembeli</span>
                                </div>
                                <button class="view-history-btn flex-shrink-0 text-sm font-medium text-indigo-600 hover:text-indigo-800" data-id="<?php echo htmlspecialchars($row['id_pihak']); ?>" data-nama="<?php echo htmlspecialchars($row['nama']); ?>">
                                    Lihat Riwayat Harga <i class="fas fa-arrow-right ml-1"></i>
                                </button>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-center text-gray-500 py-6">Belum ada data pembeli.</p>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>
</div>

<!-- Modal Riwayat Harga -->
<div id="history-modal" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
    <div class="modal-card bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col">
        <div class="flex justify-between items-center p-4 border-b">
            <h3 class="text-lg font-bold text-gray-900" id="modal-title">Riwayat Harga</h3>
            <button id="close-modal-btn" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <div class="p-6 overflow-y-auto" id="modal-content">
            <!-- Konten dinamis akan dimuat di sini -->
            <div class="text-center" id="modal-loader">
                <i class="fas fa-spinner fa-spin text-3xl text-indigo-500"></i>
                <p class="mt-2 text-gray-600">Memuat data...</p>
            </div>
        </div>
        <!-- Tombol Export Melayang -->
        <button id="export-excel-btn" title="Export ke Excel" class="hidden absolute bottom-2 left-1/2 transform -translate-x-1/2 px-4 py-2 bg-green-600 text-white rounded-full shadow-lg hover:bg-green-700 flex items-center justify-center z-10 transition-transform transform hover:scale-110">
            <i class="fas fa-file-excel text-xl"></i>
        </button>
    </div>
</div>

<!-- Modal Simulasi Harga -->
<div id="simulation-modal" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
    <div class="modal-card bg-white rounded-2xl shadow-xl w-full max-w-4xl max-h-[95vh] flex flex-col">
        <div class="flex justify-between items-center p-4 border-b">
            <h3 class="text-lg font-bold text-gray-900">Simulasi Analisa Harga</h3>
            <button id="close-simulation-modal-btn" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <div class="p-6 overflow-y-auto flex-grow flex flex-col">
            <div id="simulation-form-container" class="bg-gray-50 p-4 rounded-lg mb-4">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label for="select-barang" class="block text-sm font-medium text-gray-700">Pilih Barang</label>
                        <select id="select-barang" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 bg-white"></select>
                    </div>
                    <div>
                        <label for="input-qty" class="block text-sm font-medium text-gray-700">Kuantitas</label>
                        <input type="number" id="input-qty" value="" min="0" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2">
                    </div>
                    <div>
                        <label for="input-harga-beli" class="block text-sm font-medium text-gray-700">Harga Beli (Rp)</label>
                        <input type="text" id="input-harga-beli" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2" inputmode="numeric">
                    </div>
                    <div>
                        <label for="input-harga-jual" class="block text-sm font-medium text-gray-700">Harga Jual (Rp)</label>
                        <input type="text" id="input-harga-jual" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2" inputmode="numeric">
                    </div>
                    <div class="md:col-span-4 flex justify-end">
                        <button id="add-item-btn" class="w-full md:w-auto px-4 py-2.5 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700 transition-all">
                            <i class="fas fa-plus-circle mr-2"></i>Tambah Barang
                        </button>
                    </div>
                </div>
            </div>

            <div id="simulation-result-container" class="flex-grow">
                <div class="table-container overflow-x-auto rounded-lg shadow-md mb-4">
                    <table class="min-w-full divide-y divide-gray-200 bg-white">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Barang</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Qty</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Modal</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Pendapatan</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Laba/Rugi</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Margin (%)</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Harga Jual Minimal</th>
                            </tr>
                        </thead>
                        <tbody id="simulation-table-body" class="bg-white divide-y divide-gray-200">
                            <!-- Rows will be added dynamically here -->
                            <tr id="empty-state-row">
                                <td colspan="7" class="py-10 text-center text-gray-400">
                                    <i class="fas fa-cube text-4xl mb-2"></i>
                                    <p>Tambahkan barang untuk memulai simulasi.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Summary section -->
                <div id="simulation-summary" class="hidden bg-gray-700 text-white p-6 rounded-lg shadow-xl mt-4">
                    <h4 class="text-xl font-bold mb-3">Ringkasan Total Simulasi</h4>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="bg-gray-600 rounded-md p-3">
                            <p class="text-sm text-gray-300">Total Modal</p>
                            <p id="summary-modal" class="text-lg font-bold">Rp 0</p>
                        </div>
                        <div class="bg-gray-600 rounded-md p-3">
                            <p class="text-sm text-gray-300">Total Pendapatan</p>
                            <p id="summary-pendapatan" class="text-lg font-bold">Rp 0</p>
                        </div>
                        <div class="bg-gray-600 rounded-md p-3">
                            <p class="text-sm text-gray-300">Total Laba/Rugi</p>
                            <p id="summary-laba" class="text-lg font-bold">Rp 0</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="p-4 border-t flex justify-end">
            <button id="reset-simulation-btn" class="px-4 py-2 bg-red-500 text-white font-semibold rounded-lg shadow-md hover:bg-red-600 transition-all">
                <i class="fas fa-redo mr-2"></i>Reset Simulasi
            </button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let currentModalData = []; // Variabel untuk menyimpan data modal saat ini
    let allBarangData = []; // Variabel untuk menyimpan data barang
    let simulationItems = []; // Variabel untuk menyimpan item simulasi

    // Fungsi untuk memformat angka dengan pemisah ribuan
    function formatCurrency(value) {
        // Handle undefined, null, or empty string values
        if (value === null || typeof value === 'undefined' || value === '') {
            return '';
        }
        
        // Ensure the value is a number before formatting
        const numberValue = parseFloat(value);
        if (isNaN(numberValue)) {
            return '';
        }
        
        return new Intl.NumberFormat('id-ID').format(numberValue);
    }
    
    // Logika Tab Form
    const tabButtons = document.querySelectorAll('.tab-button');
    const tabContents = document.querySelectorAll('.tab-content');
    tabButtons.forEach(button => {
        button.addEventListener('click', () => {
            tabButtons.forEach(btn => btn.classList.remove('active'));
            button.classList.add('active');
            tabContents.forEach(content => content.classList.remove('active'));
            document.getElementById(button.dataset.tab + '-content').classList.add('active');
        });
    });

    // Logika Tab Daftar Mitra
    const listTabButtons = document.querySelectorAll('.list-tab-button');
    const listTabContents = document.querySelectorAll('.list-tab-content');
    listTabButtons.forEach(button => {
        button.addEventListener('click', () => {
            listTabButtons.forEach(btn => btn.classList.remove('active'));
            button.classList.add('active');
            listTabContents.forEach(content => content.classList.remove('active'));
            document.getElementById(button.dataset.listTab + '-list-content').classList.add('active');
        });
    });

    // Logika Pencarian Mitra
    const searchInput = document.getElementById('search-mitra');
    
    searchInput.addEventListener('keyup', function() {
        const searchTerm = searchInput.value.toLowerCase();
        const activeList = document.querySelector('.list-tab-content.active');
        const mitraCards = activeList.querySelectorAll('.mitra-card');
        
        mitraCards.forEach(card => {
            const namaMitra = card.querySelector('.nama-mitra').textContent.toLowerCase();
            if (namaMitra.includes(searchTerm)) {
                card.style.display = 'flex';
            } else {
                card.style.display = 'none';
            }
        });
    });

    // Logika Modal Riwayat Harga
    const historyModal = document.getElementById('history-modal');
    const modalTitle = document.getElementById('modal-title');
    const modalContent = document.getElementById('modal-content');
    const modalLoader = document.getElementById('modal-loader');
    const closeHistoryModalBtn = document.getElementById('close-modal-btn');
    const exportBtn = document.getElementById('export-excel-btn');

    function openHistoryModal() { historyModal.classList.add('open'); }
    function closeHistoryModal() { 
        historyModal.classList.remove('open'); 
        exportBtn.classList.add('hidden'); // Sembunyikan tombol export saat modal ditutup
        currentModalData = []; // Kosongkan data
    }

    closeHistoryModalBtn.addEventListener('click', closeHistoryModal);
    historyModal.addEventListener('click', (e) => {
        if (e.target === historyModal) closeHistoryModal();
    });

    document.querySelectorAll('.view-history-btn').forEach(button => {
        button.addEventListener('click', async () => {
            const pihakId = button.dataset.id;
            const pihakNama = button.dataset.nama;
            
            modalTitle.textContent = `Riwayat Harga : ${pihakNama}`;
            modalContent.innerHTML = ''; // Kosongkan konten lama
            modalContent.appendChild(modalLoader);
            modalLoader.style.display = 'block';
            openHistoryModal();

            try {
                const response = await fetch(`?ajax_get_harga=1&id_pihak=${pihakId}`);
                const data = await response.json();
                
                modalLoader.style.display = 'none';
                if (data.error) {
                    modalContent.innerHTML = `<p class="text-red-500">${data.error}</p>`;
                    exportBtn.classList.add('hidden');
                } else if (data.length === 0) {
                    modalContent.innerHTML = `<p class="text-gray-500">Tidak ada riwayat harga untuk mitra ini.</p>`;
                    exportBtn.classList.add('hidden');
                } else {
                    currentModalData = data; // Simpan data untuk diexport
                    exportBtn.classList.remove('hidden'); // Tampilkan tombol export

                    let html = '<div class="space-y-6">';
                    data.forEach(item => {
                        html += `
                            <div class="border rounded-lg p-4">
                                <h4 class="font-bold text-md mb-3">${item.nama_barang}</h4>
                                <div class="grid grid-cols-3 gap-4 text-center mb-4">
                                    <div>
                                        <p class="text-xs text-gray-500">Rata-rata</p>
                                        <p class="font-semibold text-green-600">Rp ${formatCurrency(item.harga_rata_rata)}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs text-gray-500">Tertinggi</p>
                                        <p class="font-semibold text-red-600">Rp ${formatCurrency(item.harga_tertinggi)}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs text-gray-500">Terendah</p>
                                        <p class="font-semibold text-blue-600">Rp ${formatCurrency(item.harga_terendah)}</p>
                                    </div>
                                </div>
                                <details>
                                    <summary class="text-sm font-medium text-indigo-600 cursor-pointer">Lihat Rincian Transaksi</summary>
                                    <ul class="mt-2 space-y-1 text-sm text-gray-600 border-t pt-2">
                                        ${item.transaksi.map(t => `
                                            <li class="flex justify-between">
                                                <span>${new Date(t.tanggal).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })}</span>
                                                <strong>Rp ${formatCurrency(t.harga)}</strong>
                                            </li>
                                        `).join('')}
                                    </ul>
                                </details>
                            </div>
                        `;
                    });
                    html += '</div>';
                    modalContent.innerHTML = html;
                }
            } catch (error) {
                modalLoader.style.display = 'none';
                modalContent.innerHTML = `<p class="text-red-500">Gagal memuat data. Silakan coba lagi.</p>`;
                console.error('Fetch error:', error);
                exportBtn.classList.add('hidden');
            }
        });
    });

    // Fungsi untuk export ke Excel
    function exportDataToExcel() {
        if (currentModalData.length === 0) {
            return;
        }

        const pihakNama = modalTitle.textContent.replace('Riwayat Harga : ', '').trim();
        const flatData = [];

        currentModalData.forEach(item => {
            if (item.transaksi && item.transaksi.length > 0) {
                item.transaksi.forEach(t => {
                    flatData.push({
                        'Tanggal Transaksi': new Date(t.tanggal).toLocaleDateString('id-ID'),
                        'Nama Barang': item.nama_barang,
                        'Harga Satuan': parseFloat(t.harga),
                        'Nama Mitra': pihakNama
                    });
                });
            }
        });

        const worksheet = XLSX.utils.json_to_sheet(flatData, {header: ["Tanggal Transaksi", "Nama Barang", "Harga Satuan", "Nama Mitra"]});
        const workbook = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(workbook, worksheet, 'Rincian Transaksi');

        // Menambahkan sheet untuk ringkasan
        const summaryData = currentModalData.map(item => ({
            'Nama Barang': item.nama_barang,
            'Harga Rata-rata': parseFloat(item.harga_rata_rata),
            'Harga Tertinggi': parseFloat(item.harga_tertinggi),
            'Harga Terendah': parseFloat(item.harga_terendah),
            'Harga Jual Minimal': parseFloat(item.harga_rata_rata) * 1.10
        }));
        const summaryWorksheet = XLSX.utils.json_to_sheet(summaryData);
        XLSX.utils.book_append_sheet(workbook, summaryWorksheet, 'Ringkasan Harga');

        XLSX.writeFile(workbook, `Riwayat Harga - ${pihakNama}.xlsx`);
    }

    exportBtn.addEventListener('click', exportDataToExcel);

    // =========================================================================
    // LOGIKA FITUR SIMULASI BARU
    // =========================================================================
    const simulationModal = document.getElementById('simulation-modal');
    const openSimulationBtn = document.getElementById('open-simulation-modal-btn');
    const closeSimulationModalBtn = document.getElementById('close-simulation-modal-btn');
    const selectBarang = document.getElementById('select-barang');
    const inputQty = document.getElementById('input-qty');
    const inputHargaBeli = document.getElementById('input-harga-beli');
    const inputHargaJual = document.getElementById('input-harga-jual');
    const addItemBtn = document.getElementById('add-item-btn');
    const simulationTableBody = document.getElementById('simulation-table-body');
    const emptyStateRow = document.getElementById('empty-state-row');
    const simulationSummary = document.getElementById('simulation-summary');
    const summaryModal = document.getElementById('summary-modal');
    const summaryPendapatan = document.getElementById('summary-pendapatan');
    const summaryLaba = document.getElementById('summary-laba');
    const resetSimulationBtn = document.getElementById('reset-simulation-btn');

    // Fungsi untuk menghapus semua karakter non-digit kecuali koma atau titik
    function cleanInput(value) {
        return value.replace(/[^0-9]/g, '');
    }

    // Fungsi untuk memformat input harga saat diketik
    function formatInputHarga(event) {
        let value = event.target.value;
        const cleaned = cleanInput(value);
        if (cleaned) {
            // Gunakan `Intl.NumberFormat` untuk format mata uang
            event.target.value = new Intl.NumberFormat('id-ID').format(cleaned);
        } else {
            event.target.value = '';
        }
    }

    // Tambahkan event listener ke input harga beli dan jual
    inputHargaBeli.addEventListener('input', formatInputHarga);
    inputHargaJual.addEventListener('input', formatInputHarga);

    async function fetchBarangData() {
        try {
            const response = await fetch('?ajax_get_barang=1');
            const data = await response.json();
            allBarangData = data;
            populateBarangSelect(data);
        } catch (error) {
            console.error('Gagal memuat data barang:', error);
        }
    }

    function populateBarangSelect(data) {
        selectBarang.innerHTML = '<option value="">Pilih barang...</option>';
        data.forEach(item => {
            const option = document.createElement('option');
            option.value = item.id_barang;
            // Ubah stok negatif menjadi 0 saat ditampilkan
            const displayStok = item.stok < 0 ? 0 : item.stok;
            option.textContent = `${item.nama_barang} (Stok: ${displayStok})`;
            selectBarang.appendChild(option);
        });
    }

    function calculateAndRender() {
        if (simulationItems.length === 0) {
            simulationTableBody.innerHTML = `<tr id="empty-state-row"><td colspan="7" class="py-10 text-center text-gray-400"><i class="fas fa-cube text-4xl mb-2"></i><p>Tambahkan barang untuk memulai simulasi.</p></td></tr>`;
            simulationSummary.classList.add('hidden');
            return;
        }

        simulationTableBody.innerHTML = '';
        let totalModal = 0;
        let totalPendapatan = 0;
        let totalLaba = 0;

        simulationItems.forEach(item => {
            const modal = item.harga_beli * item.qty;
            const pendapatan = item.harga_jual * item.qty;
            const laba = pendapatan - modal;
            const margin = (modal > 0) ? (laba / modal) * 100 : 0;
            const recommendedPrice = item.harga_beli * 1.10;

            totalModal += modal;
            totalPendapatan += pendapatan;
            totalLaba += laba;
            
            let marginColorClass = '';
            if (laba < 0) {
                marginColorClass = 'bg-red-100 text-red-800';
            } else if (margin < 5) {
                marginColorClass = 'bg-yellow-100 text-yellow-800';
            } else {
                marginColorClass = 'bg-green-100 text-green-800';
            }

            const row = document.createElement('tr');
            row.innerHTML = `
                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">${item.nama_barang}</td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${formatCurrency(item.qty)}</td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">Rp ${formatCurrency(modal)}</td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">Rp ${formatCurrency(pendapatan)}</td>
                <td class="px-6 py-4 whitespace-nowrap text-sm">
                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full ${laba < 0 ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800'}">
                        Rp ${formatCurrency(laba)}
                    </span>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm">
                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full ${marginColorClass}">
                        ${margin.toFixed(2)} %
                    </span>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 tooltip-container">
                    Rp ${formatCurrency(recommendedPrice)}
                    <span class="tooltip-text">Harga beli + 10% margin</span>
                </td>
            `;
            simulationTableBody.appendChild(row);
        });

        // Update summary
        summaryModal.textContent = `Rp ${formatCurrency(totalModal)}`;
        summaryPendapatan.textContent = `Rp ${formatCurrency(totalPendapatan)}`;
        summaryLaba.textContent = `Rp ${formatCurrency(totalLaba)}`;
        if (totalLaba < 0) {
            summaryLaba.classList.add('indicator-red');
            summaryLaba.classList.remove('indicator-green', 'indicator-yellow');
        } else {
            summaryLaba.classList.add('indicator-green');
            summaryLaba.classList.remove('indicator-red', 'indicator-yellow');
        }
        simulationSummary.classList.remove('hidden');
    }

    // Event Listeners for Simulation
    openSimulationBtn.addEventListener('click', () => {
        fetchBarangData();
        simulationModal.classList.add('open');
    });

    closeSimulationModalBtn.addEventListener('click', () => {
        simulationModal.classList.remove('open');
    });

    simulationModal.addEventListener('click', (e) => {
        if (e.target === simulationModal) {
            simulationModal.classList.remove('open');
        }
    });

    addItemBtn.addEventListener('click', () => {
        const selectedOption = selectBarang.options[selectBarang.selectedIndex];
        
        // Dapatkan nilai numerik dari input setelah membersihkan pemisah ribuan
        const hargaBeli = parseFloat(cleanInput(inputHargaBeli.value));
        const hargaJual = parseFloat(cleanInput(inputHargaJual.value));

        if (!selectedOption.value) {
            alert("Pilih barang terlebih dahulu.");
            return;
        }
        
        if (isNaN(hargaBeli) || hargaBeli <= 0) {
            alert("Harga beli harus lebih dari 0.");
            return;
        }

        if (isNaN(hargaJual) || hargaJual <= 0) {
            alert("Harga jual harus lebih dari 0.");
            return;
        }
        
        const qty = parseInt(inputQty.value, 10);
        
        if (isNaN(qty) || qty <= 0) {
            alert("Kuantitas harus lebih dari 0.");
            return;
        }

        const selectedBarang = allBarangData.find(item => item.id_barang === selectedOption.value);
        const namaBarang = selectedBarang ? selectedBarang.nama_barang : 'Barang Tidak Dikenal';

        simulationItems.push({
            nama_barang: namaBarang,
            qty: qty,
            harga_beli: hargaBeli,
            harga_jual: hargaJual,
        });

        calculateAndRender();
        inputQty.value = ""; // Reset quantity input
        inputHargaBeli.value = "";
        inputHargaJual.value = "";
        selectBarang.value = "";
    });

    resetSimulationBtn.addEventListener('click', () => {
        simulationItems = [];
        calculateAndRender();
        // Reset input fields
        selectBarang.value = '';
        inputQty.value = '';
        inputHargaBeli.value = '';
        inputHargaJual.value = '';
    });

    // Initial fetch of barang data
    fetchBarangData();
});
</script>
</body>
</html>
