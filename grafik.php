<?php
// Mengaktifkan sesi untuk melacak status login pengguna
session_start();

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

// Memeriksa koneksi
if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// --- Bagian 2: Memproses Filter dan Mengambil Data ---
$tanggal_mulai_filter = $_GET['tanggal_mulai'] ?? '';
$tanggal_akhir_filter = $_GET['tanggal_akhir'] ?? '';
$jenis_transaksi_filter = $_GET['jenis_transaksi'] ?? '';
$id_barang_filter = $_GET['id_barang'] ?? '';
// Mengambil nilai dari dropdown, default 'Harian'
$group_by = $_GET['group_by'] ?? 'Harian';

// Logika untuk Export Detail Transaksi ke Excel
if (isset($_GET['export']) && $_GET['export'] === 'true') {
    $conditions = [];
    $params = [];
    $param_types = '';
    
    if (!empty($tanggal_mulai_filter) && !empty($tanggal_akhir_filter)) {
        $conditions[] = "DATE(T.tanggal_transaksi) BETWEEN ? AND ?";
        $params[] = $tanggal_mulai_filter;
        $params[] = $tanggal_akhir_filter;
        $param_types .= 'ss';
    }
    if (!empty($jenis_transaksi_filter)) {
        $conditions[] = "T.jenis_transaksi = ?";
        $params[] = $jenis_transaksi_filter;
        $param_types .= 's';
    }
    if (!empty($id_barang_filter)) {
        $conditions[] = "DT.id_barang = ?";
        $params[] = $id_barang_filter;
        $param_types .= 's';
    }

    $sql_export_detail = "
        SELECT T.tanggal_transaksi, T.jenis_transaksi, B.nama_barang,
            DT.kuantitas, DT.harga_satuan, (DT.kuantitas * DT.harga_satuan) AS total_harga_item
        FROM Transaksi AS T
        JOIN Detail_Transaksi AS DT ON T.id_transaksi = DT.id_transaksi
        JOIN Barang AS B ON DT.id_barang = B.id_barang
    ";
    if (!empty($conditions)) {
        $sql_export_detail .= " WHERE " . implode(" AND ", $conditions);
    }
    $sql_export_detail .= " ORDER BY T.tanggal_transaksi DESC;";
    
    $stmt_export_detail = $koneksi->prepare($sql_export_detail);
    if ($stmt_export_detail) {
        if (!empty($params)) {
            $stmt_export_detail->bind_param($param_types, ...$params);
        }
        $stmt_export_detail->execute();
        $result_export = $stmt_export_detail->get_result();
        
        $filename = "detail_transaksi_" . date('Y-m-d') . ".xls";
        header("Content-Type: application/vnd.ms-excel");
        header("Content-Disposition: attachment; filename=\"$filename\"");

        echo '<table border="1">';
        echo '<tr><th>Tanggal Transaksi</th><th>Jenis Transaksi</th><th>Nama Barang</th><th>Kuantitas</th><th>Harga Satuan</th><th>Total Harga</th></tr>';
        
        while ($row = $result_export->fetch_assoc()) {
            echo '<tr>';
            echo '<td>' . date('Y-m-d', strtotime($row['tanggal_transaksi'])) . '</td>';
            echo '<td>' . $row['jenis_transaksi'] . '</td>';
            echo '<td>' . htmlspecialchars($row['nama_barang']) . '</td>';
            echo '<td>' . $row['kuantitas'] . '</td>';
            echo '<td>' . $row['harga_satuan'] . '</td>';
            echo '<td>' . $row['total_harga_item'] . '</td>';
            echo '</tr>';
        }
        echo '</table>';
        
        $stmt_export_detail->close();
        $koneksi->close();
        exit();
    } else {
        die("Query export gagal: " . $koneksi->error);
    }
}

// Logika API untuk permintaan grafik dari modal
if (isset($_GET['fetch_chart_data']) && $_GET['fetch_chart_data'] === 'true') {
    // Ambil semua parameter filter dari URL
    $tanggal_mulai_api = $_GET['tanggal_mulai'] ?? '';
    $tanggal_akhir_api = $_GET['tanggal_akhir'] ?? '';
    $jenis_transaksi_api = $_GET['jenis_transaksi'] ?? '';
    $id_barang_api = $_GET['id_barang'] ?? '';
    $group_by_api = $_GET['group_by'] ?? 'Harian';

    // Bangun kondisi query seperti sebelumnya
    $conditions_api = [];
    $params_api = [];
    $param_types_api = '';

    if (!empty($tanggal_mulai_api) && !empty($tanggal_akhir_api)) {
        $conditions_api[] = "DATE(T.tanggal_transaksi) BETWEEN ? AND ?";
        $params_api[] = $tanggal_mulai_api;
        $params_api[] = $tanggal_akhir_api;
        $param_types_api .= 'ss';
    }
    if (!empty($jenis_transaksi_api)) {
        $conditions_api[] = "T.jenis_transaksi = ?";
        $params_api[] = $jenis_transaksi_api;
        $param_types_api .= 's';
    }
    if (!empty($id_barang_api)) {
        $conditions_api[] = "DT.id_barang = ?";
        $params_api[] = $id_barang_api;
        $param_types_api .= 's';
    }

    // Tentukan klausa pengelompokan berdasarkan permintaan
    $date_select_clause_api = "";
    $group_by_clause_api = "";

    switch ($group_by_api) {
        case 'Mingguan':
            $date_select_clause_api = "DATE_FORMAT(T.tanggal_transaksi, '%x-%v') AS tanggal";
            $group_by_clause_api = "GROUP BY YEARWEEK(T.tanggal_transaksi, 1)";
            break;
        case 'Bulanan':
            $date_select_clause_api = "DATE_FORMAT(T.tanggal_transaksi, '%Y-%m') AS tanggal";
            $group_by_clause_api = "GROUP BY YEAR(T.tanggal_transaksi), MONTH(T.tanggal_transaksi)";
            break;
        case 'Tahunan':
            $date_select_clause_api = "YEAR(T.tanggal_transaksi) AS tanggal";
            $group_by_clause_api = "GROUP BY YEAR(T.tanggal_transaksi)";
            break;
        default: // Harian
            $date_select_clause_api = "DATE(T.tanggal_transaksi) AS tanggal";
            $group_by_clause_api = "GROUP BY DATE(T.tanggal_transaksi)";
            break;
    }

    $sql_chart_data_api = "
        SELECT {$date_select_clause_api},
            SUM(CASE WHEN T.jenis_transaksi = 'Jual' THEN DT.kuantitas * DT.harga_satuan ELSE 0 END) AS pemasukan,
            SUM(CASE WHEN T.jenis_transaksi = 'Beli' THEN DT.kuantitas * DT.harga_satuan ELSE 0 END) AS pengeluaran
        FROM Transaksi AS T JOIN Detail_Transaksi AS DT ON T.id_transaksi = DT.id_transaksi
    ";
    if (!empty($conditions_api)) {
        $sql_chart_data_api .= " WHERE " . implode(" AND ", $conditions_api);
    }
    $sql_chart_data_api .= " {$group_by_clause_api} ORDER BY tanggal ASC;";
    
    $stmt_chart_api = $koneksi->prepare($sql_chart_data_api);
    if ($stmt_chart_api) {
        if (!empty($params_api)) {
            $stmt_chart_api->bind_param($param_types_api, ...$params_api);
        }
        $stmt_chart_api->execute();
        $result_chart_api = $stmt_chart_api->get_result();
        $chart_data_api = [];
        while($row = $result_chart_api->fetch_assoc()) {
            $chart_data_api[] = $row;
        }
        $stmt_chart_api->close();
    } else {
        $chart_data_api = [];
    }

    // Set header dan kembalikan data sebagai JSON
    header('Content-Type: application/json');
    echo json_encode(['data' => $chart_data_api, 'groupBy' => $group_by_api]);
    $koneksi->close();
    exit();
}

// --- Bagian 3: Membangun Kondisi Query untuk Halaman Utama ---
$conditions = [];
$params = [];
$param_types = '';

if (!empty($tanggal_mulai_filter) && !empty($tanggal_akhir_filter)) {
    $conditions[] = "DATE(T.tanggal_transaksi) BETWEEN ? AND ?";
    $params[] = $tanggal_mulai_filter;
    $params[] = $tanggal_akhir_filter;
    $param_types .= 'ss';
}
if (!empty($jenis_transaksi_filter)) {
    $conditions[] = "T.jenis_transaksi = ?";
    $params[] = $jenis_transaksi_filter;
    $param_types .= 's';
}
if (!empty($id_barang_filter)) {
    $conditions[] = "DT.id_barang = ?";
    $params[] = $id_barang_filter;
    $param_types .= 's';
}

// Query untuk Ringkasan Keuangan
$sql_summary_data = "
    SELECT
        SUM(CASE WHEN T.jenis_transaksi = 'Jual' THEN DT.kuantitas * DT.harga_satuan ELSE 0 END) AS total_penjualan,
        SUM(CASE WHEN T.jenis_transaksi = 'Beli' THEN DT.kuantitas * DT.harga_satuan ELSE 0 END) AS total_pembelian
    FROM Transaksi AS T JOIN Detail_Transaksi AS DT ON T.id_transaksi = DT.id_transaksi
";
if (!empty($conditions)) {
    $sql_summary_data .= " WHERE " . implode(" AND ", $conditions);
}
$stmt_summary = $koneksi->prepare($sql_summary_data);
if ($stmt_summary) {
    if (!empty($params)) {
        $stmt_summary->bind_param($param_types, ...$params);
    }
    $stmt_summary->execute();
    $result_summary = $stmt_summary->get_result();
    $summary_data = $result_summary->fetch_assoc();
    $total_penjualan = $summary_data['total_penjualan'] ?? 0;
    $total_pembelian = $summary_data['total_pembelian'] ?? 0;
    $laba_kotor = $total_penjualan - $total_pembelian;
    $stmt_summary->close();
} else {
    $total_penjualan = 0; $total_pembelian = 0; $laba_kotor = 0;
}

// Query untuk Data Grafik Halaman Utama (default Harian)
$date_select_clause_main = "DATE(T.tanggal_transaksi) AS tanggal";
$group_by_clause_main = "GROUP BY DATE(T.tanggal_transaksi)";
$sql_chart_data_main = "
    SELECT {$date_select_clause_main},
        SUM(CASE WHEN T.jenis_transaksi = 'Jual' THEN DT.kuantitas * DT.harga_satuan ELSE 0 END) AS pemasukan,
        SUM(CASE WHEN T.jenis_transaksi = 'Beli' THEN DT.kuantitas * DT.harga_satuan ELSE 0 END) AS pengeluaran
    FROM Transaksi AS T JOIN Detail_Transaksi AS DT ON T.id_transaksi = DT.id_transaksi
";
if (!empty($conditions)) {
    $sql_chart_data_main .= " WHERE " . implode(" AND ", $conditions);
}
$sql_chart_data_main .= " {$group_by_clause_main} ORDER BY tanggal ASC;";
$stmt_chart_main = $koneksi->prepare($sql_chart_data_main);
if ($stmt_chart_main) {
    if (!empty($params)) {
        $stmt_chart_main->bind_param($param_types, ...$params);
    }
    $stmt_chart_main->execute();
    $result_chart_main = $stmt_chart_main->get_result();
    $chart_data_main = [];
    while($row = $result_chart_main->fetch_assoc()) {
        $chart_data_main[] = $row;
    }
    $stmt_chart_main->close();
} else {
    $chart_data_main = [];
}

// Query untuk Detail Transaksi
$sql_detail_data = "
    SELECT T.tanggal_transaksi, T.jenis_transaksi, B.id_barang, B.nama_barang,
        DT.kuantitas, DT.harga_satuan, (DT.kuantitas * DT.harga_satuan) AS total_harga_item
    FROM Transaksi AS T
    JOIN Detail_Transaksi AS DT ON T.id_transaksi = DT.id_transaksi
    JOIN Barang AS B ON DT.id_barang = B.id_barang
";
if (!empty($conditions)) {
    $sql_detail_data .= " WHERE " . implode(" AND ", $conditions);
}
$sql_detail_data .= " ORDER BY T.tanggal_transaksi DESC;";
$stmt_detail = $koneksi->prepare($sql_detail_data);
if ($stmt_detail) {
    if (!empty($params)) {
        $stmt_detail->bind_param($param_types, ...$params);
    }
    $stmt_detail->execute();
    $result_detail = $stmt_detail->get_result();
} else {
    $result_detail = false;
}

// Ambil data barang untuk filter
$sql_barang_filter = "SELECT id_barang, nama_barang FROM Barang ORDER BY nama_barang ASC";
$result_barang_filter = $koneksi->query($sql_barang_filter);

$koneksi->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analisis Transaksi</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f0f2f5; }
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.8);
            justify-content: center;
            align-items: center;
            padding: 1rem;
        }
        .modal-content-container {
            width: 95vw;
            height: 90vh;
            max-width: 1600px;
            position: relative;
        }
        /* Pop up modal agar full di layar hp dan dipaksa landscape */
        @media screen and (max-width: 768px) and (orientation: portrait) {
            .modal {
                padding: 0;
            }
            .modal-content-container {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%) rotate(90deg);
                width: 100vh;
                height: 100vw;
                max-width: none;
            }
            #modal-chart-card {
                height: 100%;
                width: 100%;
                border-radius: 0;
            }
        }
        .slider-button {
            transition: all 0.2s ease-in-out;
            color: #9ca3af; /* gray-400 */
            flex: 1;
            text-align: center;
        }
        .slider-button.active {
            background-color: #4f46e5; /* indigo-600 */
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
        }
    </style>
</head>
<body class="p-4 sm:p-6 lg:p-8">
<div class="container mx-auto w-full max-w-10xl p-6 sm:p-10 ">
    <div class="flex justify-between items-center mb-6 sm:mb-8 pb-4 border-b ">
        <h2 class="text-3xl sm:text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-blue-500 to-blue-600">
            Analisis Transaksi
        </h2>
        <a href="dashboard.php" class="inline-flex items-center gap-2 px-5 py-2 sm:px-6 sm:py-3 bg-gray-700 text-white font-bold rounded-full shadow-lg hover:bg-gray-800 transition-all text-sm sm:text-base">
            <i class="fas fa-arrow-left"></i>
        <span class="hidden sm:inline">Dashboard</span>
        </a>
    </div>

        <!-- Filter Section -->
        <div class="bg-white p-6 rounded-xl shadow-md mb-8">
            <form id="filter-form" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <div>
                    <label for="tanggal_mulai" class="block text-sm font-medium text-gray-700 mb-1">Dari Tanggal</label>
                    <input type="date" id="tanggal_mulai" name="tanggal_mulai" value="<?php echo htmlspecialchars($tanggal_mulai_filter); ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-base p-3">
                </div>
                <div>
                    <label for="tanggal_akhir" class="block text-sm font-medium text-gray-700 mb-1">Sampai Tanggal</label>
                    <input type="date" id="tanggal_akhir" name="tanggal_akhir" value="<?php echo htmlspecialchars($tanggal_akhir_filter); ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-base p-3">
                </div>
                <div>
                    <label for="jenis_transaksi" class="block text-sm font-medium text-gray-700 mb-1">Tipe Transaksi</label>
                    <select id="jenis_transaksi" name="jenis_transaksi" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-base p-3">
                        <option value="">Semua Tipe</option>
                        <option value="Jual" <?php if ($jenis_transaksi_filter === 'Jual') echo 'selected'; ?>>Penjualan</option>
                        <option value="Beli" <?php if ($jenis_transaksi_filter === 'Beli') echo 'selected'; ?>>Pembelian</option>
                    </select>
                </div>
                <div>
                    <label for="id_barang" class="block text-sm font-medium text-gray-700 mb-1">Jenis Barang</label>
                    <select id="id_barang" name="id_barang" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-base p-3">
                        <option value="">Semua Barang</option>
                        <?php while($row = $result_barang_filter->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($row['id_barang']); ?>" <?php if ($id_barang_filter === $row['id_barang']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($row['nama_barang']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <button type="submit" class="w-full px-4 py-2 bg-indigo-600 text-white font-bold rounded-md shadow-md hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition col-span-1 sm:col-span-2 lg:col-span-4">Terapkan Filter</button>
            </form>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-white p-6 rounded-xl shadow-md flex items-center gap-5">
                <div class="bg-green-100 text-green-600 p-4 rounded-full"><i class="fas fa-arrow-up fa-2x"></i></div>
                <div>
                    <p class="text-sm text-gray-500 font-medium">Total Penjualan</p>
                    <p class="text-2xl font-bold text-gray-800">Rp<?php echo htmlspecialchars(number_format($total_penjualan, 0, ',', '.')); ?></p>
                </div>
            </div>
            <div class="bg-white p-6 rounded-xl shadow-md flex items-center gap-5">
                <div class="bg-red-100 text-red-600 p-4 rounded-full"><i class="fas fa-arrow-down fa-2x"></i></div>
                <div>
                    <p class="text-sm text-gray-500 font-medium">Total Pembelian</p>
                    <p class="text-2xl font-bold text-gray-800">Rp<?php echo htmlspecialchars(number_format($total_pembelian, 0, ',', '.')); ?></p>
                </div>
            </div>
            <div class="bg-white p-6 rounded-xl shadow-md flex items-center gap-5">
                <div class="bg-indigo-100 text-indigo-600 p-4 rounded-full">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 14 14" class="w-8 h-8">
                        <g>
                            <path fill-rule="evenodd" d="M8 0c-0.55228 0 -1 0.447715 -1 1 0 0.55228 0.44772 1 1 1h1.5c0.27614 0 0.5 0.22386 0.5 0.5v6H8.5c-0.20223 0 -0.38455 0.12182 -0.46194 0.30866 -0.07739 0.18684 -0.03461 0.40189 0.10839 0.54489l2.49995 2.50005c0.1953 0.1952 0.5119 0.1952 0.7072 0l2.5 -2.50005c0.143 -0.143 0.1857 -0.35805 0.1083 -0.54489C13.8845 8.62182 13.7022 8.5 13.5 8.5H12v-6C12 1.11929 10.8807 0 9.5 0H8ZM3.35355 2.14645c-0.19526 -0.19527 -0.51184 -0.19527 -0.7071 0l-2.500003 2.5c-0.14299938 0.143 -0.1857772 0.35805 -0.1083868 0.54489C0.115451 5.37818 0.297769 5.5 0.5 5.5H2v6C2 12.8807 3.11929 14 4.5 14H6c0.55228 0 1 -0.4477 1 -1s-0.44772 -1 -1 -1H4.5c-0.27614 0 -0.5 -0.2239 -0.5 -0.5v-6h1.5c0.20223 0 0.38455 -0.12182 0.46194 -0.30866 0.07739 -0.18684 0.03461 -0.40189 -0.10839 -0.54489l-2.5 -2.5Z" clip-rule="evenodd" stroke-width="1"></path>
                        </g>
                    </svg>
                </div>
                <div>
                    <p class="text-sm text-gray-500 font-medium">Laba Kotor</p>
                    <p class="text-2xl font-bold text-gray-800">Rp<?php echo htmlspecialchars(number_format($laba_kotor, 0, ',', '.')); ?></p>
                </div>
            </div>
        </div>
        
        <!-- Chart Section -->
        <div class="relative mb-8">
            <div id="grafik-keuangan" class="bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900 p-6 rounded-2xl shadow-2xl">
                <div class="flex flex-col sm:flex-row justify-between items-start mb-4 gap-4">
                    <h3 class="text-xl font-bold text-white tracking-wide w-full sm:w-auto text-center sm:text-left">📊 Grafik Keuangan</h3>
                </div>
                <div class="relative h-96">
                    <canvas id="dailyBalanceChart"></canvas>
                </div>
            </div>
            <button id="zoom-button" class="absolute top-4 right-4 bg-gray-700 hover:bg-gray-600 text-white font-bold p-2 rounded-full transition-colors duration-200 z-10">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" id="Zoom-Out-Map-Fill--Streamline-Outlined-Fill-Material" height="24" width="24">
                    <desc>
                        Zoom Out Map Fill Streamline Icon: https://streamlinehq.com
                    </desc>
                    <path fill="#ffffff" d="M3 21V15.25h1.5v3.175l3.7 -3.7 1.075 1.075 -3.7 3.7h3.175v1.5H3Zm12.25 0v-1.5h3.175l-3.675 -3.675 1.075 -1.075L19.5 18.425V15.25h1.5V21H15.25ZM8.175 9.25 4.5 5.575v3.175H3V3h5.75v1.5h-3.175l3.675 3.675 -1.075 1.075Zm7.65 0 -1.075 -1.075L18.425 4.5H15.25V3H21v5.75h-1.5v-3.175l-3.675 3.675Z" stroke-width="0.5"></path>
                </svg>
            </button>
        </div>
        
        <!-- Detail Transaksi Section -->
        <div class="bg-white p-6 rounded-xl shadow-md">
            <div class="flex flex-col sm:flex-row justify-between sm:items-center mb-4 gap-4">
                <h3 class="text-xl font-bold text-gray-800">Detail Transaksi</h3>
                <a href="?export=true&tanggal_mulai=<?php echo htmlspecialchars($tanggal_mulai_filter); ?>&tanggal_akhir=<?php echo htmlspecialchars($tanggal_akhir_filter); ?>&jenis_transaksi=<?php echo htmlspecialchars($jenis_transaksi_filter); ?>&id_barang=<?php echo htmlspecialchars($id_barang_filter); ?>" class="w-full sm:w-auto px-4 py-2 bg-green-600 text-white font-bold rounded-md shadow-md hover:bg-green-700 flex items-center justify-center gap-2">
                    <i class="fas fa-file-excel"></i>
                    <span>Export</span>
                </a>
            </div>
            
                <div class="overflow-y-auto max-h-96">
                    <table class="min-w-full border-collapse">
                        <thead class="bg-gradient-to-r from-cyan-500 to-blue-500 text-white sticky top-0 z-10">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider rounded-tl-xl">Tanggal</th>
                            <th scope="col" class="px-6 px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Jenis</th>
                            <th scope="col" class="px-6 px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Nama Barang</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Kuantitas</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Harga Satuan</th>
                            <th scope="col" class="px-6 py-4 text-center text-sm font-semibold uppercase tracking-wider rounded-tr-xl">Total</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if ($result_detail && $result_detail->num_rows > 0): ?>
                            <?php $result_detail->data_seek(0); ?>
                            <?php while($row = $result_detail->fetch_assoc()): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-800"><?= date('d M Y', strtotime($row['tanggal_transaksi'])); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?= $row['jenis_transaksi'] == 'Jual' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?= htmlspecialchars($row['jenis_transaksi']); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= htmlspecialchars($row['nama_barang']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-right"><?= number_format($row['kuantitas'], 0, ',', '.'); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-right">Rp<?= number_format($row['harga_satuan'], 0, ',', '.'); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-800 font-semibold text-right">Rp<?= number_format($row['total_harga_item'], 0, ',', '.'); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="px-6 py-4 text-center text-gray-500">Tidak ada data transaksi untuk filter yang dipilih.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                
                <!-- Tampilan Mobile (Card) -->
                <div class="md:hidden space-y-4">
                    <?php if ($result_detail && $result_detail->num_rows > 0): ?>
                        <?php $result_detail->data_seek(0); ?>
                        <?php while($row = $result_detail->fetch_assoc()): ?>
                        <div class="bg-white rounded-lg border border-gray-200 p-4">
                            <div class="flex justify-between items-start mb-2">
                                <div>
                                    <p class="text-sm font-bold text-gray-900"><?= htmlspecialchars($row['nama_barang']); ?></p>
                                    <p class="text-xs text-gray-500"><?= date('d M Y, H:i', strtotime($row['tanggal_transaksi'])); ?></p>
                                </div>
                                <span class="px-2 py-1 text-xs leading-5 font-semibold rounded-full <?= $row['jenis_transaksi'] == 'Jual' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                    <?= htmlspecialchars($row['jenis_transaksi']); ?>
                                </span>
                            </div>
                            <div class="mt-2 pt-2 border-t border-gray-200">
                                <div class="flex justify-between items-center text-sm">
                                    <span class="text-gray-600">Total Harga:</span>
                                    <span class="font-bold text-gray-800">Rp<?= number_format($row['total_harga_item'], 0, ',', '.'); ?></span>
                                </div>
                                <div class="flex justify-between items-center text-xs text-gray-500 mt-1">
                                    <span><?= number_format($row['kuantitas'], 0, ',', '.'); ?> x Rp<?= number_format($row['harga_satuan'], 0, ',', '.'); ?></span>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-center text-gray-500 py-4">Tidak ada data transaksi untuk filter yang dipilih.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- The Modal -->
<div id="graph-modal" class="modal">
    <div class="modal-content-container">
        <div id="modal-chart-card" class="relative bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900 p-6 rounded-2xl shadow-2xl h-full">
            <!-- Tombol X di dalam card -->
            <button id="modal-tutup" class="absolute top-4 right-4 text-gray-400 hover:text-white transition-colors z-10">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>

            <div class="flex flex-col sm:flex-row justify-between items-center mb-4 gap-4">
                 <div class="flex items-center gap-4">
                    <h3 class="text-xl font-bold text-white tracking-wide">📊 Grafik Keuangan</h3>
                    <div id="modal-group-by-slider" class="flex items-center bg-gray-800/50 rounded-lg p-1 space-x-1">
                        <button data-value="Harian" class="slider-button px-3 py-1 text-sm font-medium rounded-md">Harian</button>
                        <button data-value="Mingguan" class="slider-button px-3 py-1 text-sm font-medium rounded-md">Mingguan</button>
                        <button data-value="Bulanan" class="slider-button px-3 py-1 text-sm font-medium rounded-md">Bulanan</button>
                        <button data-value="Tahunan" class="slider-button px-3 py-1 text-sm font-medium rounded-md">Tahunan</button>
                    </div>
                </div>
            </div>

            <!-- Canvas container for responsive chart -->
            <div class="relative h-[calc(100%-4rem)]">
                <canvas id="modal-chart"></canvas>
            </div>

            <div id="modal-loading-indicator" class="absolute inset-0 bg-gray-800 bg-opacity-75 flex items-center justify-center rounded-2xl hidden">
                <i class="fas fa-spinner fa-spin text-white text-4xl"></i>
            </div>
        </div>
    </div>
</div>    
    <script>
        
        document.addEventListener('DOMContentLoaded', function() {
            // Chart Logic
            const ctx = document.getElementById('dailyBalanceChart').getContext('2d');
            const rawChartDataMain = <?php echo json_encode($chart_data_main); ?>;
            
            // Function to format the labels based on group_by
            const formatLabel = (tanggal, groupBy) => {
                switch(groupBy) {
                    case 'Mingguan':
                        const [year, week] = tanggal.split('-');
                        return `Minggu ${week}, ${year}`;
                    case 'Bulanan':
                        return new Date(tanggal + '-02').toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
                    case 'Tahunan':
                        return tanggal;
                    case 'Harian':
                    default:
                        return new Date(tanggal).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
                }
            };
            
            // Function to create or update the chart
            const createOrUpdateChart = (canvasId, chartInstance, data, groupBy) => {
                const chartCanvas = document.getElementById(canvasId);
                if (!chartCanvas) return null;
                const chartCtx = chartCanvas.getContext('2d');

                const labels = data.map(item => formatLabel(item.tanggal, groupBy));
                const pemasukanData = data.map(item => item.pemasukan);
                const pengeluaranData = data.map(item => item.pengeluaran);
                
                const datasets = [
                    {
                        type: 'line',
                        label: 'Pemasukan',
                        data: pemasukanData,
                        borderColor: '#60a5fa',
                        backgroundColor: chartCtx.createLinearGradient(0, 0, 0, chartCanvas.height),
                        fill: true,
                        pointBackgroundColor: '#1e40af',
                        pointBorderColor: '#93c5fd',
                        pointHoverBackgroundColor: '#fff',
                        pointHoverBorderColor: '#60a5fa',
                        tension: 0.4,
                        pointRadius: 5,
                        pointHoverRadius: 7,
                        pointBorderWidth: 2
                    },
                    {
                        type: 'bar',
                        label: 'Pengeluaran',
                        data: pengeluaranData,
                        backgroundColor: '#ef4444',
                        borderColor: '#ef4444',
                        barThickness: 30,
                        borderRadius: 5
                    }
                ];

                datasets[0].backgroundColor.addColorStop(0, 'rgba(59, 130, 246, 0.8)');
                datasets[0].backgroundColor.addColorStop(1, 'rgba(59, 130, 246, 0)');

                const config = {
                    data: { labels: labels, datasets: datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: { 
                                grid: { color: '#4b5563' },
                                ticks: { color: '#9ca3af' }
                            },
                            y: {
                                grid: { color: '#4b5563' },
                                ticks: {
                                    color: '#9ca3af',
                                    callback: (value) => 'Rp' + new Intl.NumberFormat('id-ID').format(value)
                                }
                            }
                        },
                        plugins: {
                            legend: { 
                                position: 'top',
                                labels: {
                                    color: '#f3f4f6'
                                }
                            },
                            tooltip: {
                                backgroundColor: '#1f2937',
                                titleColor: '#fff',
                                bodyColor: '#f3f4f6',
                                borderRadius: 10,
                                callbacks: {
                                    label: (context) => `${context.dataset.label}: Rp${new Intl.NumberFormat('id-ID').format(context.parsed.y)}`
                                }
                            }
                        }
                    }
                };

                if (chartInstance) {
                    chartInstance.data.labels = labels;
                    chartInstance.data.datasets[0].data = pemasukanData;
                    chartInstance.data.datasets[1].data = pengeluaranData;
                    chartInstance.update();
                    return chartInstance;
                } else {
                    return new Chart(chartCtx, config);
                }
            };

            // Initial chart render
            let mainChart = createOrUpdateChart('dailyBalanceChart', null, rawChartDataMain, 'Harian');

            // Modal and Button Logic
            const modal = document.getElementById('graph-modal');
            const zoomButton = document.getElementById('zoom-button');
            const closeButton = document.getElementById('modal-tutup');
            const loadingIndicator = document.getElementById('modal-loading-indicator');
            let modalChart = null;

            const sliderButtons = document.querySelectorAll('#modal-group-by-slider .slider-button');
            
            // Set initial active state
            const initialActiveButton = document.querySelector('#modal-group-by-slider .slider-button[data-value="Harian"]');
            if(initialActiveButton) {
                initialActiveButton.classList.add('active');
            }

            sliderButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // Remove active class from all buttons
                    sliderButtons.forEach(btn => btn.classList.remove('active'));
                    // Add active class to the clicked button
                    this.classList.add('active');
                    
                    const newGroupBy = this.dataset.value;
                    fetchDataAndRenderChart(newGroupBy);
                });
            });

            zoomButton.onclick = function() {
                modal.style.display = 'flex';
                
                const currentActiveButton = document.querySelector('#modal-group-by-slider .slider-button.active');
                const groupByValue = currentActiveButton ? currentActiveButton.dataset.value : 'Harian';

                fetchDataAndRenderChart(groupByValue);
            };

            const fetchDataAndRenderChart = (groupBy) => {
                loadingIndicator.style.display = 'flex';

                const urlParams = new URLSearchParams(window.location.search);
                const tanggalMulai = urlParams.get('tanggal_mulai') || '';
                const tanggalAkhir = urlParams.get('tanggal_akhir') || '';
                const jenisTransaksi = urlParams.get('jenis_transaksi') || '';
                const idBarang = urlParams.get('id_barang') || '';

                const query = new URLSearchParams({
                    tanggal_mulai: tanggalMulai,
                    tanggal_akhir: tanggalAkhir,
                    jenis_transaksi: jenisTransaksi,
                    id_barang: idBarang,
                    group_by: groupBy,
                    fetch_chart_data: 'true'
                });

                fetch(`grafik.php?${query.toString()}`)
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok');
                        }
                        return response.json();
                    })
                    .then(result => {
                        modalChart = createOrUpdateChart('modal-chart', modalChart, result.data, result.groupBy);
                    })
                    .catch(error => {
                        console.error('Ada masalah dengan fetch operation:', error);
                    })
                    .finally(() => {
                        loadingIndicator.style.display = 'none';
                    });
            };

            closeButton.onclick = function() {
                modal.style.display = 'none';
            };

            window.onclick = function(event) {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            };
        });
    </script>
</body>
</html>
