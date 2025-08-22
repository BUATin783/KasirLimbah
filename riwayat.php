<?php
// =============================================================================
// FILE: riwayat.php
// DESKRIPSI: Menampilkan riwayat transaksi dengan tampilan yang diperbarui.
// =============================================================================

session_start();

if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);
if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Ambil hak akses pengguna yang sedang login
$id_pengguna = $_SESSION['id_pengguna'];
$sql_user = "SELECT hak_akses FROM Pengguna WHERE id_pengguna = ?";
$stmt_user = $koneksi->prepare($sql_user);
$stmt_user->bind_param('i', $id_pengguna);
$stmt_user->execute();
$result_user = $stmt_user->get_result();
$user_data = $result_user->fetch_assoc();
$hak_akses = $user_data['hak_akses'] ?? 'kasir'; // Default ke 'kasir' jika tidak ditemukan

// Handle POST request for bulk soft delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'bulk_delete_transactions') {
    // Hanya admin yang bisa menghapus
    if ($hak_akses !== 'admin') {
        echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki izin untuk melakukan aksi ini.']);
        exit();
    }

    header('Content-Type: application/json');
    if (!isset($_POST['ids']) || empty(trim($_POST['ids']))) {
        echo json_encode(['success' => false, 'message' => 'Tidak ada transaksi yang dipilih.']);
        exit();
    }

    $ids_string = $_POST['ids'];
    $ids = explode(',', $ids_string);
    
    // Sanitize the array of IDs to ensure they are valid strings like 'T123'
    $sanitized_ids = array_filter(
        array_map('trim', $ids),
        function($id) {
            // Check if the ID matches the format 'T' followed by one or more digits.
            return preg_match('/^T\d+$/', $id);
        }
    );

    if (empty($sanitized_ids)) {
        echo json_encode(['success' => false, 'message' => 'ID Transaksi tidak valid. Data yang diterima tidak dapat diproses.']);
        exit();
    }

    $ids = array_values($sanitized_ids); // Re-index array for bind_param
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('s', count($ids)); // Use 's' for string type

    $sql_update = "UPDATE Transaksi SET status_transaksi = 'dihapus' WHERE id_transaksi IN ($placeholders)";
    $stmt_update = $koneksi->prepare($sql_update);
    $stmt_update->bind_param($types, ...$ids);

    if ($stmt_update->execute()) {
        echo json_encode(['success' => true, 'message' => 'Transaksi yang dipilih berhasil dihapus.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus transaksi.']);
    }
    exit();
}


// Ambil pengaturan toko untuk struk
$sql_get_settings = "SELECT * FROM pengaturan_toko WHERE id = 1";
$result_settings = $koneksi->query($sql_get_settings);
$pengaturan_toko = $result_settings->fetch_assoc();
$pengaturan_toko['template_thermal'] = json_decode($pengaturan_toko['template_thermal'] ?? '[]', true);
$pengaturan_toko['template_modern'] = json_decode($pengaturan_toko['template_modern'] ?? '[]', true);
$pengaturan_toko['template_nota'] = json_decode($pengaturan_toko['template_nota'] ?? '[]', true);

// --- Fungsi untuk mendeteksi perangkat seluler ---
function isMobileDevice() {
    return preg_match("/(android|avantgo|blackberry|bolt|boost|cricket|docomo|fone|hiptop|mini|mobi|palm|phone|pie|tablet|up\\.browser|up\\.link|webos|wos)/i", $_SERVER["HTTP_USER_AGENT"]);
}
$is_mobile = isMobileDevice();

// Ambil filter dari GET
$jenis_transaksi_filter = $_GET['jenis_transaksi'] ?? '';
$tanggal_mulai_filter   = $_GET['tanggal_mulai'] ?? '';
$tanggal_akhir_filter   = $_GET['tanggal_akhir'] ?? '';

// --- Query Riwayat Transaksi (Mirip seperti di dashboard) ---
$sql_transaksi = "SELECT T.id_transaksi, T.tanggal_transaksi, T.jenis_transaksi, P.username AS nama_pengguna, PL.nama AS nama_buyer_supplier, B.nama_barang, DT.kuantitas, DT.harga_satuan, (DT.kuantitas * DT.harga_satuan) AS total_harga_item, T.id_pihak, T.catatan FROM Transaksi AS T JOIN Pengguna AS P ON T.id_pengguna = P.id_pengguna JOIN Pihak_Lain AS PL ON T.id_pihak = PL.id_pihak JOIN Detail_Transaksi AS DT ON T.id_transaksi = DT.id_transaksi JOIN Barang AS B ON DT.id_barang = B.id_barang";

// Kondisi dasar untuk tidak menampilkan transaksi yang sudah dihapus
$conditions = ["T.status_transaksi != 'dihapus'"]; 
$params = []; 
$param_types = '';

if (!empty($jenis_transaksi_filter)) { $conditions[] = "T.jenis_transaksi = ?"; $params[] = $jenis_transaksi_filter; $param_types .= 's'; }
if (!empty($tanggal_mulai_filter)) { $conditions[] = "DATE(T.tanggal_transaksi) >= ?"; $params[] = $tanggal_mulai_filter; $param_types .= 's'; }
if (!empty($tanggal_akhir_filter)) { $conditions[] = "DATE(T.tanggal_transaksi) <= ?"; $params[] = $tanggal_akhir_filter; $param_types .= 's'; }

$sql_transaksi .= " WHERE " . implode(" AND ", $conditions);
$sql_transaksi .= " ORDER BY T.tanggal_transaksi DESC;";
$stmt_transaksi = $koneksi->prepare($sql_transaksi);
if (!empty($params)) { $stmt_transaksi->bind_param($param_types, ...$params); }
$stmt_transaksi->execute();
$result_transaksi = $stmt_transaksi->get_result();
$rows = [];
if ($result_transaksi) { while ($row = $result_transaksi->fetch_assoc()) { $rows[] = $row; } }

// Fungsi untuk generate HTML riwayat transaksi (diambil dari dashboard.php)
function generate_riwayat_transaksi_html($rows, $is_mobile, $hak_akses) {
    ob_start();

    if (empty($rows)) {
        echo '<div class="text-center py-10"><p class="text-gray-500">Tidak ada data transaksi untuk ditampilkan.</p></div>';
    } else {
        $grouped_transactions = [];
        foreach ($rows as $row) {
            $grouped_transactions[$row['id_transaksi']]['items'][] = $row;
            if (!isset($grouped_transactions[$row['id_transaksi']]['details'])) {
                $grouped_transactions[$row['id_transaksi']]['details'] = $row;
            }
        }
        ?>
        <div>
            <?php if ($is_mobile): ?>
                <div class="space-y-4 p-4">
                    <?php foreach ($grouped_transactions as $id_transaksi => $transaction_data):
                        $details = $transaction_data['details'];
                        $items = $transaction_data['items'];
                        $total_transaksi = array_sum(array_column($items, 'total_harga_item'));
                    ?>
                    <div class="bg-white rounded-lg shadow border border-gray-200 transaction-card">
                        <div class="flex items-start p-4">
                            <?php if ($hak_akses === 'admin'): ?>
                            <div class="mr-4 pt-1">
                                <input type="checkbox" class="transaction-checkbox h-5 w-5 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500" value="<?php echo htmlspecialchars($id_transaksi); ?>">
                            </div>
                            <?php endif; ?>
                            <div class="flex-1">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <div class="text-sm font-semibold text-gray-900">#<?php echo htmlspecialchars($id_transaksi); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo date('d M Y, H:i', strtotime($details['tanggal_transaksi'])); ?></div>
                                    </div>
                                    <?php if ($details['jenis_transaksi'] == 'Jual'): ?>
                                        <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">Jual</span>
                                    <?php else: ?>
                                        <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">Beli</span>
                                    <?php endif; ?>
                                </div>
                                <div class="space-y-2 my-3 border-t border-b py-3">
                                    <?php foreach($items as $item): ?>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-gray-700 flex-1 pr-2"><?php echo htmlspecialchars($item['nama_barang']); ?> <span class="text-xs">(<?php echo htmlspecialchars($item['kuantitas']); ?> x <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?>)</span></span>
                                        <span class="font-medium text-gray-800">Rp <?php echo number_format($item['total_harga_item'], 0, ',', '.'); ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="flex justify-end">
                                    <button type="button" class="toggle-details-btn text-indigo-600 p-2 text-sm font-medium flex items-center">
                                        <span>Lihat Detail</span>
                                        <i class="fas fa-chevron-down ml-1 transition-transform duration-300"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="item-details px-4 pb-4" style="display: none;">
                             <div class="border-t pt-3">
                                <div class="flex justify-between items-center mb-3">
                                    <span class="text-sm font-bold text-gray-900">Total</span>
                                    <span class="text-sm font-bold text-gray-900">Rp <?php echo number_format($total_transaksi, 0, ',', '.'); ?></span>
                                </div>
                                <div class="flex justify-end gap-2 mb-2">
                                    <button type="button" class="print-receipt-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full hover:bg-green-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                        <i class="fas fa-print"></i>
                                        <span>Cetak</span>
                                    </button>
                                    <button type="button" class="view-receipt-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-100 rounded-full hover:bg-indigo-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                        <i class="fas fa-download"></i>
                                        <span>Download</span>
                                    </button>
                                </div>
                                <div class="text-xs text-gray-500 text-right">
                                    Oleh: <?php echo htmlspecialchars($details['nama_pengguna']); ?> | Mitra: <?php echo htmlspecialchars($details['nama_buyer_supplier']); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <body class="overflow-hidden">
                    <div class="max-h-[600px]">
                        <table class="min-w-full border-collapse">
                            <thead class="bg-gradient-to-r from-cyan-500 to-blue-500 text-white sticky top-0 z-10">
                                <tr>                           
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider rounded-tl-xl">ID Transaksi</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Tanggal</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Detail Item</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Total Transaksi</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Info Lain</th>
                                <th scope="col" class="px-6 py-4 text-center text-sm font-semibold uppercase tracking-wider rounded-tr-xl">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($grouped_transactions as $id_transaksi => $transaction_data):
                                $details = $transaction_data['details'];
                                $items = $transaction_data['items'];
                                $total_transaksi = array_sum(array_column($items, 'total_harga_item'));
                            ?>
                                <tr class="transaction-row">
                                    <td class="px-4 py-4 whitespace-nowrap align-top">
                                        <div class="flex items-center">
                                            <?php if ($hak_akses === 'admin'): ?>
                                            <input type="checkbox" class="transaction-checkbox h-4 w-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500 mr-3" value="<?php echo htmlspecialchars($id_transaksi); ?>">
                                            <?php endif; ?>
                                            <div>
                                                <div class="text-sm font-semibold text-gray-900">#<?php echo htmlspecialchars($id_transaksi); ?></div>
                                                <?php if ($details['jenis_transaksi'] == 'Jual'): ?>
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">Jual</span>
                                                <?php else: ?>
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">Beli</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500 align-top"><?php echo date('d M Y, H:i', strtotime($details['tanggal_transaksi'])); ?></td>
                                    <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500 align-top">
                                        <?php foreach($items as $item): ?>
                                            <div class="mb-1">
                                                <span class="font-medium text-gray-800"><?php echo htmlspecialchars($item['nama_barang']); ?></span>
                                                <span class="text-xs">(<?php echo htmlspecialchars($item['kuantitas']); ?> x <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?>)</span>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-right text-sm font-bold text-gray-800 align-top">Rp <?php echo number_format($total_transaksi, 0, ',', '.'); ?></td>
                                     <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500 align-top">
                                        <div>Oleh: <span class="font-medium text-gray-800"><?php echo htmlspecialchars($details['nama_pengguna']); ?></span></div>
                                        <div>Mitra: <span class="font-medium text-gray-800"><?php echo htmlspecialchars($details['nama_buyer_supplier']); ?></span></div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-center text-sm font-medium align-top">
                                        <div class="flex flex-col items-center gap-2">
                                            <button type="button" class="print-receipt-btn w-full flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full hover:bg-green-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                                <i class="fas fa-print"></i>
                                                <span>Cetak</span>
                                            </button>
                                            <button type="button" class="view-receipt-btn w-full flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-100 rounded-full hover:bg-indigo-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                                <i class="fas fa-download"></i>
                                                <span>Download</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    return ob_get_clean();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; }
        .modal-overlay { opacity: 0; visibility: hidden; transition: opacity 0.4s ease, visibility 0.4s ease; }
        .modal-overlay.open { opacity: 1; visibility: visible; }
        .modal-card { transform: scale(0.9); transition: transform 0.4s ease; }
        .modal-overlay.open .modal-card { transform: scale(1); }
        .toggle-details-btn i.rotate-180 { transform: rotate(180deg); }
        tr.selected { background-color: #eff6ff; }
        .transaction-card.selected { background-color: #eff6ff; border-color: #93c5fd; }
        
        /* Styles for Receipts */
        .struk-modern { width: 480px; padding: 30px; background-color: #ffffff; border-radius: 1rem; box-shadow: 0 8px 24px rgba(0,0,0,0.1); font-family: 'Poppins', sans-serif; color: #1f2937; box-sizing: border-box; border: 1px solid #e5e7eb; }
        .struk-modern .header { text-align: center; margin-bottom: 5px; }
        .struk-modern .header .store-name { font-size: 28px; font-weight: 800; color: #000000ff; margin-bottom: 15px; line-height: 1; }
        .struk-modern .header .transaction-status { font-size: 14px; color: #0f9c08ff; line-height: 1.4; }
        .struk-modern .card { background-color: #f9fafb; border-radius: 1rem; padding: 20px; margin-top: 10px; }
        .struk-modern .info-group { margin-bottom: 15px; }
        .struk-modern .info-row { display: flex; justify-content: space-between; margin-bottom: 4px; }
        .struk-modern .info-label { font-size: 16px; font-weight: 600; color: #4b5563; }
        .struk-modern .info-value { text-align: right; color: #1f2937; font-size: 16px; }
        .struk-modern .divider { height: 1px; background-color: #d1d5db; margin: 10px 0; }
        .struk-modern .items-list { margin-bottom: 15px; }
        .struk-modern .item-line { margin-bottom: 8px; }
        .struk-modern .item-name-row { display: flex; justify-content: space-between; font-weight: 600; }
        .struk-modern .item-name-label { font-size: 16px; color: #1f2937; }
        .struk-modern .item-total-price { font-size: 16px; color: #1f2937; }
        .struk-modern .item-details-row { display: flex; justify-content: space-between; font-size: 14px; color: #6b7280; }
        .struk-modern .total-section { text-align: right; margin-top: 10px; }
        .struk-modern .total-row { display: flex; justify-content: space-between; margin-bottom: 8px; }
        .struk-modern .total-label { font-size: 16px; font-weight: 600; color: #4b5563; }
        .struk-modern .total-amount { font-size: 16px; font-weight: 600; color: #1f2937; }
        .struk-modern .total-amount-blue { font-size: 20px; font-weight: 800; color: #2563eb; }
        .struk-modern .footer { text-align: center; margin-top: 20px; font-size: 10px; color: #9ca3af; }
        .nota-landscape { width: 1123px; padding: 40px; background-color: #ffffff; box-shadow: 0 8px 24px rgba(0,0,0,0.1); font-family: 'Poppins', sans-serif; color: #1f2937; box-sizing: border-box; }
        .nota-landscape .header { display: flex; justify-content: space-between; align-items: flex-start; padding: 2rem; color: white; border-radius: 0.5rem 0.5rem 0 0; }
        .nota-landscape .header .store-info h2 { font-size: 28px; font-weight: 800; }
        .nota-landscape .header .invoice-title { text-align: right; }
        .nota-landscape .header .invoice-title h1 { font-size: 48px; font-weight: 800; text-transform: uppercase; line-height: 1; }
        .nota-landscape .details-section { display: flex; justify-content: space-between; padding: 2rem; background-color: #f3f4f6; }
        .nota-landscape .details-section .info-block { font-size: 14px; }
        .nota-landscape .details-section .info-block h3 { font-weight: 700; color: #111827; margin-bottom: 0.5rem; }
        .nota-landscape .items-table { width: 100%; border-collapse: collapse; }
        .nota-landscape .items-table th, .nota-landscape .items-table td { padding: 1rem 2rem; border-bottom: 1px solid #e5e7eb; }
        .nota-landscape .items-table thead { background-color: #1f2937; color: white; }
        .nota-landscape .items-table th { text-align: left; font-weight: 600; }
        .nota-landscape .items-table td { text-align: right; }
        .nota-landscape .items-table td:first-child { text-align: left; font-weight: 500; }
        .nota-landscape .summary-section { display: flex; justify-content: flex-end; padding: 2rem; }
        .nota-landscape .summary-section table { width: 40%; }
        .nota-landscape .summary-section td { padding: 0.5rem 0; }
        .nota-landscape .summary-section .total-label { font-weight: 600; color: #4b5563; text-align: left; }
        .nota-landscape .summary-section .total-amount { font-weight: 700; text-align: right; }
        .nota-landscape .summary-section .grand-total td { font-size: 1.25rem; font-weight: 800; padding-top: 1rem; border-top: 2px solid #1f2937; }
        .nota-landscape .footer { text-align: center; padding: 2rem; font-size: 12px; color: #9ca3af; }
        
        .print-preview-container { width: 80mm; max-width: 100%; margin: 0 auto; border: 1px dashed #ccc; padding: 10px; background-color: #fff; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .struk-cetak { width: 100%; font-family: monospace; font-size: 9px; line-height: 1.2; box-sizing: border-box; color: #000; }
        .struk-cetak .header { text-align: center; margin-bottom: 5px; }
        .struk-cetak .header h1 { font-size: 14px; font-weight: bold; margin: 0; }
        .struk-cetak .info { font-size: 9px; border-top: 1px dashed black; border-bottom: 1px dashed black; padding: 2px 0; margin: 5px 0; }
        .struk-cetak .info .info-row { display: flex; justify-content: space-between; }
        .struk-cetak .items-table { margin-top: 5px; }
        .struk-cetak .items-table .info-row { display: flex; justify-content: space-between; }
        .struk-cetak .total-section { border-top: 1px dashed black; padding-top: 5px; margin-top: 5px; }
        .struk-cetak .total-section .info-row { display: flex; justify-content: space-between; }
        .struk-cetak .footer { text-align: center; font-size: 8px; margin-top: 10px; }
    </style>
</head>
<body class="p-4 sm:p-6 md:p-8">

    <div class="container mx-auto w-full max-w-7xl">
        <div class="bg-white p-4 sm:p-6 lg:p-8 rounded-2xl shadow-lg">
            <div class="flex justify-between items-center mb-6 sm:mb-8 pb-4 border-b ">
                <h2 class="text-2xl sm:text-3xl font-bold text-gray-800">
                    Riwayat Transaksi
                </h2>
                <div class="flex items-center gap-2">
                    <?php if ($hak_akses === 'admin'): ?>
                        <a href="sampah.php" class="inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 text-white font-semibold rounded-full shadow-lg hover:bg-yellow-600 transition-all text-sm">
                            <i class="fas fa-trash-alt"></i>
                            <span class="hidden sm:inline">Sampah</span>
                        </a>
                    <?php endif; ?>
                    <a href="dashboard.php" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-700 text-white font-semibold rounded-full shadow-lg hover:bg-gray-800 transition-all text-sm">
                        <i class="fas fa-arrow-left"></i>
                        <span class="hidden sm:inline">Kembali</span>
                    </a>
                </div>
            </div>

            <form method="GET" class="mb-6 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 items-end">
                <div>
                    <label for="jenis_transaksi" class="block text-sm font-medium text-gray-700">Jenis Transaksi</label>
                    <select id="jenis_transaksi" name="jenis_transaksi" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm sm:text-sm">
                        <option value="">Semua</option>
                        <option value="Jual" <?php if ($jenis_transaksi_filter == "Jual") echo "selected"; ?>>Jual</option>
                        <option value="Beli" <?php if ($jenis_transaksi_filter == "Beli") echo "selected"; ?>>Beli</option>
                    </select>
                </div>
                <div>
                    <label for="tanggal_mulai" class="block text-sm font-medium text-gray-700">Tanggal Mulai</label>
                    <input type="date" id="tanggal_mulai" name="tanggal_mulai" value="<?php echo htmlspecialchars($tanggal_mulai_filter); ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm sm:text-sm">
                </div>
                <div>
                    <label for="tanggal_akhir" class="block text-sm font-medium text-gray-700">Tanggal Akhir</label>
                    <input type="date" id="tanggal_akhir" name="tanggal_akhir" value="<?php echo htmlspecialchars($tanggal_akhir_filter); ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm sm:text-sm">
                </div>
                <div class="col-span-1 sm:col-span-2 md:col-span-1">
                    <button type="submit" class="w-full px-4 py-2 rounded-md bg-indigo-600 text-white font-semibold flex items-center justify-center gap-2 hover:bg-indigo-700">
                        <i class="fas fa-filter"></i>
                        <span>Filter</span>
                    </button>
                </div>
            </form>

            <div class="bg-white rounded-lg shadow border">
                <?php if ($hak_akses === 'admin'): ?>
                 <div id="transaction-controls" class="flex justify-between items-center p-4 border-b bg-gray-50 rounded-t-lg">
                    <div class="flex items-center gap-3">
                        <input type="checkbox" id="select-all-header" class="select-all-checkbox h-4 w-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <label for="select-all-header" class="text-sm font-medium text-gray-700">Pilih Semua</label>
                    </div>
                    <button type="button" id="bulk-delete-btn" class="px-4 py-2 rounded-md bg-red-600 text-white font-semibold flex items-center justify-center gap-2 hover:bg-red-700 hidden text-sm">
                        <i class="fas fa-trash"></i>
                        <span id="delete-count">Hapus</span>
                    </button>
                </div>
                <?php endif; ?>
                <div id="riwayat-container" style="max-height: 70vh; overflow-y: auto;">
                    <?php echo generate_riwayat_transaksi_html($rows, $is_mobile, $hak_akses); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <div id="modal-opsi-struk" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
        <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
            <button id="modal-close-x" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times text-xl"></i>
            </button>
             <div id="modal-loader-download" class="text-center">
                <i class="fas fa-spinner fa-spin text-4xl text-indigo-600"></i>
                <p class="mt-2 text-gray-600">Memuat detail...</p>
            </div>
            <div id="modal-content-download" class="hidden">
                <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">Opsi Unduh Struk</h3>
                <p class="text-gray-700 mb-8">Pilih format untuk mengunduh bukti transaksi.</p>
                <div class="flex flex-col gap-4">
                    <button type="button" id="modal-download-struk" class="px-6 py-3 bg-blue-600 text-white font-bold rounded-full hover:bg-blue-700 transition-colors">Struk Modern</button>
                    <button type="button" id="modal-download-nota" class="px-6 py-3 bg-indigo-600 text-white font-bold rounded-full hover:bg-indigo-700 transition-colors">Nota</button>
                </div>
            </div>
        </div>
    </div>
    
    <div id="modal-opsi-cetak" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
        <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
            <button id="modal-close-print-x" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 transition-colors">
                <it class="fas fa-times text-xl"></i>
            </button>
             <div id="modal-loader-print" class="text-center">
                <i class="fas fa-spinner fa-spin text-4xl text-indigo-600"></i>
                <p class="mt-2 text-gray-600">Memuat detail...</p>
            </div>
            <div id="modal-content-print" class="hidden">
                <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">Pratinjau Struk Termal</h3>
                <p class="text-gray-700 mb-4">Pastikan terhubung dengan printer termal Anda.</p>
                <div class="print-preview-container mb-4">
                    <div id="print-preview-area"></div>
                </div>
                <button type="button" id="modal-print-button" class="px-6 py-3 bg-green-600 text-white font-bold rounded-full hover:bg-green-700 transition-colors">Cetak Struk</button>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Hapus -->
    <div id="modal-konfirmasi-hapus" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
        <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
            <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">Konfirmasi Hapus</h3>
            <p class="text-gray-700 mb-8">Apakah Anda yakin ingin menghapus transaksi yang dipilih? Transaksi akan dipindahkan ke sampah.</p>
            <div class="flex justify-center gap-4">
                <button type="button" id="modal-batal-hapus" class="px-6 py-3 bg-gray-200 text-gray-800 font-bold rounded-full hover:bg-gray-300 transition-colors">Batal</button>
                <button type="button" id="modal-konfirmasi-hapus-btn" class="px-6 py-3 bg-red-600 text-white font-bold rounded-full hover:bg-red-700 transition-colors">Ya, Hapus</button>
            </div>
        </div>
    </div>

    <div id="receipt-render-area" class="hidden fixed top-0 left-[-9999px]"></div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const pengaturanToko = <?php echo json_encode($pengaturan_toko); ?>;
            let currentStrukData = null;
            const hakAkses = '<?php echo $hak_akses; ?>';

            const formatCurrency = (amount) => new Intl.NumberFormat('id-ID').format(Math.round(amount) || 0);
            
            const toggleDownloadModal = (open) => document.getElementById('modal-opsi-struk').classList.toggle('open', open);
            const togglePrintModal = (open) => document.getElementById('modal-opsi-cetak').classList.toggle('open', open);
            const deleteConfirmModal = document.getElementById('modal-konfirmasi-hapus');
            const toggleDeleteConfirmModal = (open) => deleteConfirmModal.classList.toggle('open', open);

            if (hakAkses === 'admin') {
                const bulkDeleteBtn = document.getElementById('bulk-delete-btn');
                const deleteCountSpan = document.getElementById('delete-count');
                const selectAllCheckboxes = document.querySelectorAll('.select-all-checkbox');
                const transactionCheckboxes = document.querySelectorAll('.transaction-checkbox');

                function updateDeleteButtonVisibility() {
                    const selectedCheckboxes = document.querySelectorAll('.transaction-checkbox:checked');
                    const count = selectedCheckboxes.length;
                    
                    if (count > 0) {
                        bulkDeleteBtn.classList.remove('hidden');
                        deleteCountSpan.textContent = `Hapus (${count})`;
                    } else {
                        bulkDeleteBtn.classList.add('hidden');
                    }
                    
                    selectAllCheckboxes.forEach(box => {
                        box.checked = count > 0 && count === transactionCheckboxes.length;
                    });
                }

                transactionCheckboxes.forEach(checkbox => {
                    checkbox.addEventListener('change', () => {
                        const row = checkbox.closest('.transaction-row');
                        const card = checkbox.closest('.transaction-card');
                        if(row) row.classList.toggle('selected', checkbox.checked);
                        if(card) card.classList.toggle('selected', checkbox.checked);
                        updateDeleteButtonVisibility();
                    });
                });

                selectAllCheckboxes.forEach(box => {
                    box.addEventListener('change', (e) => {
                        const isChecked = e.target.checked;
                        transactionCheckboxes.forEach(checkbox => {
                            checkbox.checked = isChecked;
                            const row = checkbox.closest('.transaction-row');
                            const card = checkbox.closest('.transaction-card');
                            if(row) row.classList.toggle('selected', isChecked);
                            if(card) card.classList.toggle('selected', isChecked);
                        });
                        updateDeleteButtonVisibility();
                    });
                });

                if (bulkDeleteBtn) {
                    bulkDeleteBtn.addEventListener('click', () => {
                        const selectedCheckboxes = document.querySelectorAll('.transaction-checkbox:checked');
                        if (selectedCheckboxes.length > 0) {
                            toggleDeleteConfirmModal(true);
                        }
                    });
                }
            }


            document.getElementById('riwayat-container').addEventListener('click', async function(e) {
                const viewBtn = e.target.closest('.view-receipt-btn');
                if (viewBtn) {
                    const transactionId = viewBtn.dataset.id;
                    const loader = document.getElementById('modal-loader-download');
                    const content = document.getElementById('modal-content-download');

                    loader.style.display = 'block';
                    content.style.display = 'none';
                    toggleDownloadModal(true);

                    try {
                        const response = await fetch(`get_transaksi_detail.php?id=${transactionId}`);
                        if (!response.ok) throw new Error('Gagal mengambil data');
                        
                        currentStrukData = await response.json();
                        
                        loader.style.display = 'none';
                        content.style.display = 'block';
                    } catch (error) {
                        console.error('Error:', error);
                        alert('Gagal memuat detail transaksi.');
                        toggleDownloadModal(false);
                    }
                    return;
                }

                const printBtn = e.target.closest('.print-receipt-btn');
                if (printBtn) {
                    const transactionId = printBtn.dataset.id;
                    const loader = document.getElementById('modal-loader-print');
                    const content = document.getElementById('modal-content-print');
                    
                    loader.style.display = 'block';
                    content.style.display = 'none';
                    togglePrintModal(true);
                    
                    try {
                        const response = await fetch(`get_transaksi_detail.php?id=${transactionId}`);
                        if (!response.ok) throw new Error('Gagal mengambil data');
                        
                        currentStrukData = await response.json();
                        
                        const printHtml = getReceiptHTML(currentStrukData, 'thermal');
                        document.getElementById('print-preview-area').innerHTML = printHtml;
                        
                        loader.style.display = 'none';
                        content.style.display = 'block';
                    } catch (error) {
                        console.error('Error:', error);
                        alert('Gagal memuat detail transaksi.');
                        togglePrintModal(false);
                    }
                    return;
                }

                const toggleBtn = e.target.closest('.toggle-details-btn');
                if (toggleBtn) {
                    const card = toggleBtn.closest('.transaction-card');
                    const detailsDiv = card.querySelector('.item-details');
                    const icon = toggleBtn.querySelector('i');
                    const textSpan = toggleBtn.querySelector('span');

                    if (detailsDiv.style.display === 'none' || detailsDiv.style.display === '') {
                        detailsDiv.style.display = 'block';
                        icon.classList.add('rotate-180');
                        if(textSpan) textSpan.textContent = 'Sembunyikan';
                    } else {
                        detailsDiv.style.display = 'none';
                        icon.classList.remove('rotate-180');
                        if(textSpan) textSpan.textContent = 'Lihat Detail';
                    }
                }
            });
            
            function getReceiptHTML(data, type) {
                const templateConfig = pengaturanToko[`template_${type}`] || [];
                const isVisible = (key) => templateConfig.find(item => item.key === key)?.visible ?? false;
                
                const display_name = (data.nama_supplier === 'B999' || data.nama_supplier === 'S999') ? (data.catatan || data.nama_supplier) : data.nama_supplier;
                const info = { ...data, ...pengaturanToko, nama_mitra: display_name };
                
                const elementBuilders = {
                    thermal: {
                        header: (info) => `<div class="header"><h1>${info.nama_toko}</h1><p>${info.alamat_toko}</p><p>${info.telepon_toko}</p></div>`,
                        info: (info) => `<div class="info" style="font-size: 8px;"><div class="info-row"><span>ID:</span><span>#${info.id_transaksi}</span></div><div class="info-row"><span>Tanggal:</span><span>${new Date(info.tanggal_transaksi).toLocaleString('id-ID')}</span></div><div class="info-row"><span>Kasir:</span><span>${info.nama_pengguna}</span></div><div class="info-row"><span>Mitra:</span><span>${info.nama_mitra}</span></div></div>`,
                        items: (info) => `<div class="items-table">${info.items.map(item => `<div>${item.nama_barang}</div><div class="info-row"><span>${item.kuantitas} x ${formatCurrency(item.harga_satuan)}</span><span>${formatCurrency(item.total_harga)}</span></div>`).join('')}</div>`,
                        total: (info) => `<div class="total-section"><div class="info-row"><span>Total:</span><span>Rp ${formatCurrency(info.total_harga)}</span></div><div class="info-row"><span>Tunai:</span><span>Rp ${formatCurrency(info.uang_pembayaran)}</span></div><div class="info-row"><span>Kembali:</span><span>Rp ${formatCurrency(info.kembalian)}</span></div></div>`,
                        footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
                    },
                    modern: {
                        header: (info) => `<div class="header"><h1 class="store-name" style="color: ${info.warna_modern};">${info.nama_toko}</h1><p class="transaction-status">Transaksi Berhasil</p></div>`,
                        info: (info) => `<div class="info-group">
                            <div class="info-row"><span class="info-label">Tanggal</span><span class="info-value">${new Date(info.tanggal_transaksi).toLocaleDateString('id-ID')}</span></div>
                            ${(info.nama_mitra === 'B999' || info.nama_mitra === 'S999') ? 
                                `<div class="info-row"><span class="info-label">ID Mitra</span><span class="info-value">${info.catatan || info.nama_mitra}</span></div>` :
                                `<div class="info-row"><span class="info-label">Nama Mitra</span><span class="info-value">${info.nama_mitra}</span></div>`
                            }
                            <div class="info-row"><span class="info-label">ID Transaksi</span><span class="info-value">#${info.id_transaksi}</span></div>
                            </div>`,
                        items: (info) => `<div class="items-list">${info.items.map(item => `<div class="item-line"><div class="item-name-row"><span class="item-name-label">${item.nama_barang}</span><span class="item-total-price">Rp ${formatCurrency(item.total_harga)}</span></div><div class="item-details-row"><span class="item-qty">${item.kuantitas} kg</span><span class="item-unit-price">Rp ${formatCurrency(item.harga_satuan)}/kg</span></div></div>`).join('')}</div>`,
                        total: (info) => `<div class="total-section"><div class="total-row"><span class="total-label">Total Transaksi</span><span class="total-amount-blue" style="color: ${info.warna_modern};">Rp ${formatCurrency(info.total_harga)}</span></div><div class="total-row"><span class="total-label">Uang Pembayaran</span><span class="total-amount">Rp ${formatCurrency(info.uang_pembayaran)}</span></div><div class="total-row"><span class="total-label">Kembalian</span><span class="total-amount">Rp ${formatCurrency(info.kembalian)}</span></div></div>`,
                        footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
                    },
                    nota: {
                        header: (info) => `<div class="header" style="background-color: ${info.warna_nota};"><div class="store-info"><h2>${info.nama_toko}</h2><p>${info.alamat_toko}<br>${info.telepon_toko}</p><p>ID: #${info.id_transaksi}</p></div><div class="invoice-title"><h1>NOTA</h1></div></div>`,
                        info: (info) => `<div class="details-section">
                            <div class="info-block">
                                <h3>Untuk:</h3>
                                <p>${(info.nama_mitra === 'B999' || info.nama_mitra === 'S999') ? (info.catatan || 'CATATAN') : info.nama_mitra}</p>
                                ${(info.nama_mitra === 'B999' || info.nama_mitra === 'S999') ? `<p>ID: ${info.nama_mitra}</p>` : ''}
                            </div>
                            <div class="info-block text-right">
                                <h3>Tanggal:</h3>
                                <p>${new Date(info.tanggal_transaksi).toLocaleDateString('id-ID', { year: 'numeric', month: 'long', day: 'numeric' })}</p>
                            </div>
                            </div>`,
                        items: (info) => `<div class="p-8"><table class="items-table"><thead><tr><th>Deskripsi</th><th>Berat</th><th>Harga Satuan</th><th>Total</th></tr></thead><tbody>${info.items.map(item => `<tr><td>${item.nama_barang}</td><td>${item.kuantitas}</td><td>${formatCurrency(item.harga_satuan)}</td><td>${formatCurrency(item.total_harga)}</td></tr>`).join('')}</tbody></table></div>`,
                        total: (info) => `<div class="summary-section"><table><tr><td class="total-label">Subtotal</td><td class="total-amount">${formatCurrency(info.total_harga)}</td></tr><tr class="grand-total"><td class="total-label">TOTAL</td><td class="total-amount">${formatCurrency(info.total_harga)}</td></tr></table></div>`,
                        footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
                    }
                };
                
                const builder = elementBuilders[type];
                let contentHtml = '';

                if (isVisible('header')) contentHtml += builder.header(info);
                if (type === 'thermal' && isVisible('header')) contentHtml += '<div class="divider"></div>';
                if (type === 'modern' && (isVisible('info') || isVisible('items') || isVisible('total'))) contentHtml += '<div class="card">';
                if (isVisible('info')) contentHtml += builder.info(info);
                if (type === 'thermal' && isVisible('info')) contentHtml += '<div class="divider"></div>';
                if (type === 'modern' && isVisible('info') && isVisible('items')) contentHtml += '<div class="divider"></div>';
                if (isVisible('items')) contentHtml += builder.items(info);
                if (type === 'thermal' && isVisible('items')) contentHtml += '<div class="divider"></div>';
                if (type === 'modern' && isVisible('items') && isVisible('total')) contentHtml += '<div class="divider"></div>';
                if (isVisible('total')) contentHtml += builder.total(info);
                if (type === 'modern') contentHtml += '</div>';
                if (builder.footer) contentHtml += builder.footer(info);

                const mainClass = type === 'nota' ? 'nota-landscape' : (type === 'modern' ? 'struk-modern' : 'struk-cetak');
                return `<div class="${mainClass}">${contentHtml}</div>`;
            }

            async function downloadAsImage(elementId, filename, event) {
                const renderArea = document.getElementById(elementId);
                const element = renderArea.firstElementChild;
                if (!element) return;
                
                const button = event.target.closest('button');
                const originalText = button.innerHTML;
                button.innerHTML = `<i class="fas fa-spinner fa-spin mr-2"></i> Memproses...`;
                button.disabled = true;

                renderArea.classList.remove('hidden');

                try {
                    const canvas = await html2canvas(element, { scale: 2, useCORS: true, backgroundColor: '#ffffff' });
                    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
                    const url = URL.createObjectURL(blob);
                    
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = filename;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    URL.revokeObjectURL(url);
                } catch (error) {
                    console.error('Gagal membuat PNG:', error);
                    alert('Gagal membuat PNG. Silakan coba lagi.');
                } finally {
                    renderArea.classList.add('hidden');
                    button.innerHTML = originalText;
                    button.disabled = false;
                }
            }

function printReceipt(html) {
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
            <head>
                <title>Cetak Struk</title>
                <style>
                    @media print {
                        body { -webkit-print-color-adjust: exact; }
                        .no-print { display: none; }
                    }
                    .struk-cetak { width: 80mm; padding: 5mm; font-family: monospace; font-size: 10px; line-height: 1.2; box-sizing: border-box; }
                    .struk-cetak .header { text-align: center; margin-bottom: 5mm; }
                    .struk-cetak .header h1 { font-size: 16px; font-weight: bold; margin: 0; }
                    .struk-cetak .info { font-size: 10px; border-top: 1px dashed black; border-bottom: 1px dashed black; padding: 2mm 0; margin: 5mm 0; }
                    .struk-cetak .info .info-row { display: flex; justify-content: space-between; }
                    .struk-cetak .items-table { margin-top: 5mm; }
                    .struk-cetak .items-table .info-row { display: flex; justify-content: space-between; }
                    .struk-cetak .total-section { border-top: 1px dashed black; padding-top: 5mm; margin-top: 5mm; }
                    .struk-cetak .total-section .info-row { display: flex; justify-content: space-between; }
                    .struk-cetak .footer { text-align: center; font-size: 8px; margin-top: 10mm; }
                </style>
            </head>
            <body>
                ${html}
                <script>
                    window.onload = function() {
                        window.print();
                        setTimeout(function() {
                            window.close();
                        }, 500);
                    }
                <\/script>
            </body>
        </html>
    `);
    printWindow.document.close();
}

            document.getElementById('modal-close-x').addEventListener('click', () => toggleDownloadModal(false));
            document.getElementById('modal-close-print-x').addEventListener('click', () => togglePrintModal(false));
            
            document.getElementById('modal-download-struk').addEventListener('click', (event) => {
                if (!currentStrukData) return;
                document.getElementById('receipt-render-area').innerHTML = getReceiptHTML(currentStrukData, 'modern');
                downloadAsImage('receipt-render-area', `struk-${currentStrukData.id_transaksi}.png`, event);
            });
            
            document.getElementById('modal-download-nota').addEventListener('click', (event) => {
                if (!currentStrukData) return;
                document.getElementById('receipt-render-area').innerHTML = getReceiptHTML(currentStrukData, 'nota');
                downloadAsImage('receipt-render-area', `nota-${currentStrukData.id_transaksi}.png`, event);
            });

            document.getElementById('modal-print-button').addEventListener('click', () => {
                if (!currentStrukData) return;
                const printHtml = getReceiptHTML(currentStrukData, 'thermal');
                printReceipt(printHtml);
                togglePrintModal(false);
            });

            // Logika untuk modal hapus
            document.getElementById('modal-batal-hapus').addEventListener('click', () => {
                toggleDeleteConfirmModal(false);
            });

            if (hakAkses === 'admin') {
                document.getElementById('modal-konfirmasi-hapus-btn').addEventListener('click', async () => {
                    const selectedCheckboxes = document.querySelectorAll('.transaction-checkbox:checked');
                    const idsToDelete = Array.from(selectedCheckboxes).map(cb => cb.value);

                    if (idsToDelete.length === 0) return;

                    const button = document.getElementById('modal-konfirmasi-hapus-btn');
                    button.disabled = true;
                    button.innerHTML = `<i class="fas fa-spinner fa-spin mr-2"></i> Menghapus...`;

                    try {
                        const formData = new FormData();
                        formData.append('action', 'bulk_delete_transactions');
                        formData.append('ids', idsToDelete.join(','));

                        const response = await fetch('riwayat.php', {
                            method: 'POST',
                            body: formData
                        });

                        const result = await response.json();

                        if (result.success) {
                            idsToDelete.forEach(id => {
                                const checkbox = document.querySelector(`.transaction-checkbox[value='${id}']`);
                                if (checkbox) {
                                    const row = checkbox.closest('.transaction-row');
                                    const card = checkbox.closest('.transaction-card');
                                    if (row) row.remove();
                                    if (card) card.remove();
                                }
                            });
                            updateDeleteButtonVisibility();
                        } else {
                            alert('Gagal menghapus transaksi: ' + (result.message || ''));
                        }

                    } catch (error) {
                        console.error('Error:', error);
                        alert('Terjadi kesalahan saat menghubungi server.');
                    } finally {
                        toggleDeleteConfirmModal(false);
                        button.disabled = false;
                        button.innerHTML = 'Ya, Hapus';
                    }
                });
            }
        });
    </script>
</body>
</html>
