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

if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Ambil semua pengaturan toko dari database
// Menggunakan SELECT * agar lebih fleksibel jika ada kolom yang belum ada di database pengguna
$sql_get_settings = "SELECT * FROM pengaturan_toko WHERE id = 1";
$result_settings = $koneksi->query($sql_get_settings);
$pengaturan_toko = $result_settings->fetch_assoc();

// Decode template JSON, pastikan ada fallback jika null atau tidak valid
$pengaturan_toko['template_thermal'] = json_decode($pengaturan_toko['template_thermal'] ?? '[]', true);
$pengaturan_toko['template_modern'] = json_decode($pengaturan_toko['template_modern'] ?? '[]', true);
$pengaturan_toko['template_nota'] = json_decode($pengaturan_toko['template_nota'] ?? '[]', true);


// --- Fungsi untuk mendeteksi perangkat seluler ---
function isMobileDevice() {
    return preg_match("/(android|avantgo|blackberry|bolt|boost|cricket|docomo|fone|hiptop|mini|mobi|palm|phone|pie|tablet|up\\.browser|up\\.link|webos|wos)/i", $_SERVER["HTTP_USER_AGENT"]);
}

$is_mobile = isMobileDevice();
$view_type = $is_mobile ? 'mobile' : 'desktop';

// --- Mengambil dan Mempersiapkan Pengaturan Tampilan Dashboard ---
$sql_layout = "SELECT layout_dashboard FROM pengaturan_toko WHERE id = 1";
$result_layout = $koneksi->query($sql_layout);
$pengaturan_layout_raw = $result_layout->fetch_assoc();
$layout_json = $pengaturan_layout_raw['layout_dashboard'] ?? '{}';
$pengaturan_layout = json_decode($layout_json, true);
if (!is_array($pengaturan_layout)) {
    $pengaturan_layout = [];
}

// --- Sinkronisasi daftar seksi default ---
$sections_default = [
    'ringkasan_hari_ini' => ['title' => 'Ringkasan Hari Ini', 'visible' => true],
    'aktivitas_utama' => ['title' => 'Aktivitas Utama', 'visible' => true],
    'data_analisis' => ['title' => 'Data & Analisis', 'visible' => true],
    'riwayat_transaksi' => ['title' => 'Riwayat Transaksi Terakhir', 'visible' => true]
];

// Cek apakah struktur data baru (dengan desktop/mobile) ada
if (isset($pengaturan_layout['desktop']) && isset($pengaturan_layout['mobile'])) {
    $layout_untuk_view_ini = $pengaturan_layout[$view_type];
} else {
    // Fallback untuk struktur lama jika masih ada
    $layout_untuk_view_ini = $pengaturan_layout;
}

$sections_db = $layout_untuk_view_ini['sections'] ?? [];
$sections = array_replace_recursive($sections_default, $sections_db);
$order_db = $layout_untuk_view_ini['order'] ?? [];
$order = array_values(array_unique(array_merge($order_db, array_keys($sections_default))));

// --- Mengambil Nama Pengguna dan Tanggal ---
$id_pengguna_login = $_SESSION['id_pengguna'];
$sql_user = "SELECT username FROM Pengguna WHERE id_pengguna = ?";
$stmt_user = $koneksi->prepare($sql_user);
$stmt_user->bind_param("s", $id_pengguna_login);
$stmt_user->execute();
$result_user = $stmt_user->get_result();
$row_user = $result_user->fetch_assoc();
$nama_pengguna_login = $row_user['username'] ?? 'Pengguna';
$tanggal_sekarang = date('d-m-Y');

// --- Query Riwayat Transaksi ---
$sql_transaksi = "
    SELECT 
        T.id_transaksi, 
        T.tanggal_transaksi, 
        T.jenis_transaksi, 
        P.username AS nama_pengguna, 
        CASE 
            WHEN T.id_pihak = 'S999' OR T.id_pihak = 'B999' THEN T.catatan
            ELSE PL.nama 
        END AS nama_buyer_supplier, 
        B.nama_barang, 
        KB.nama_kategori, 
        DT.kuantitas, 
        DT.harga_satuan, 
        (DT.kuantitas * DT.harga_satuan) AS total_harga_item, 
        T.id_pihak, 
        T.catatan 
    FROM Transaksi AS T 
    JOIN Pengguna AS P ON T.id_pengguna = P.id_pengguna 
    LEFT JOIN Pihak_Lain AS PL ON T.id_pihak = PL.id_pihak 
    JOIN Detail_Transaksi AS DT ON T.id_transaksi = DT.id_transaksi 
    JOIN Barang AS B ON DT.id_barang = B.id_barang 
    JOIN kategori_barang AS KB ON B.id_kategori = KB.id_kategori 
    ORDER BY T.tanggal_transaksi DESC 
    LIMIT 100;
";
$stmt_transaksi = $koneksi->prepare($sql_transaksi);
$stmt_transaksi->execute();
$result_transaksi = $stmt_transaksi->get_result();
$rows = [];
if ($result_transaksi) { while ($row = $result_transaksi->fetch_assoc()) { $rows[] = $row; } }

// --- Hitung Ringkasan Harian ---
$total_penjualan_hari_ini = 0;
$total_pengeluaran_hari_ini = 0;
$tanggal_hari_ini = date('Y-m-d');
foreach ($rows as $row) {
    if (substr($row['tanggal_transaksi'], 0, 10) === $tanggal_hari_ini) {
        if ($row['jenis_transaksi'] == 'Jual') {
            $total_penjualan_hari_ini += $row['total_harga_item'];
        } else if ($row['jenis_transaksi'] == 'Beli') {
            $total_pengeluaran_hari_ini += $row['total_harga_item'];
        }
    }
}

function generate_riwayat_transaksi_html($rows, $is_mobile) {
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
        <div class="max-h-[400px] overflow-y-auto custom-scrollbar pr-2">
            <?php if ($is_mobile): ?>
                <div class="space-y-4">
                    <?php foreach ($grouped_transactions as $id_transaksi => $transaction_data):
                        $details = $transaction_data['details'];
                        $items = $transaction_data['items'];
                        $total_transaksi = array_sum(array_column($items, 'total_harga_item'));
                    ?>
                    <div class="bg-white rounded-lg shadow p-4 border border-gray-100">
                        <div class="flex justify-between items-start pb-3 mb-3 border-b">
                            <div>
                                <div class="text-sm font-semibold text-gray-900">#<?php echo htmlspecialchars($id_transaksi); ?></div>
                                <div class="text-xs text-gray-500"><?php echo date('d M Y, H:i', strtotime($details['tanggal_transaksi'])); ?></div>
                            </div>
                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo $details['jenis_transaksi'] == 'Jual' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>"><?php echo $details['jenis_transaksi']; ?></span>
                        </div>
                        <div class="space-y-2 mb-3">
                            <?php foreach($items as $item): ?>
                            <div class="flex justify-between items-center text-sm">
                                <span class="text-gray-700 flex-1 pr-2"><?php echo htmlspecialchars($item['nama_barang']); ?> <span class="text-xs">(<?php echo htmlspecialchars($item['kuantitas']); ?> x <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?>)</span></span>
                                <span class="font-medium text-gray-800">Rp <?php echo number_format($item['total_harga_item'], 0, ',', '.'); ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="flex justify-end border-t pt-2">
                            <button type="button" class="toggle-details-btn text-indigo-600 p-2 text-sm font-medium flex items-center">
                                <span>Lihat Detail</span>
                                <i class="fas fa-chevron-down ml-1 transition-transform duration-300"></i>
                            </button>
                        </div>
                        <div class="item-details pt-3 hidden">
                            <div class="flex justify-between items-center mb-3">
                                <span class="text-sm font-bold text-gray-900">Total</span>
                                <span class="text-sm font-bold text-gray-900">Rp <?php echo number_format($total_transaksi, 0, ',', '.'); ?></span>
                            </div>
                            <div class="flex justify-end gap-2 mb-2">
                                <button type="button" class="print-receipt-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full hover:bg-green-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>"><i class="fas fa-print"></i><span>Cetak</span></button>
                                <button type="button" class="view-receipt-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-100 rounded-full hover:bg-indigo-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>"><i class="fas fa-download"></i><span>Download</span></button>
                            </div>
                            <div class="text-xs text-gray-500 text-right">Oleh: <?php echo htmlspecialchars($details['nama_pengguna']); ?> | Mitra: <?php echo htmlspecialchars($details['nama_buyer_supplier']); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="overflow-y-auto max-h-96">
                    <table class="min-w-full border-collapse">
                        <thead class="bg-gradient-to-r from-cyan-500 to-blue-500 text-white sticky top-0 z-10">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider rounded-tl-xl">ID Transaksi</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Tanggal</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Detail Item</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Total Transaksi</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold uppercase tracking-wider">Info Lain</th>
                                <th class="px-6 py-4 text-center text-sm font-semibold uppercase tracking-wider rounded-tr-xl">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($grouped_transactions as $id_transaksi => $transaction_data):
                                $details = $transaction_data['details'];
                                $items = $transaction_data['items'];
                                $total_transaksi = array_sum(array_column($items, 'total_harga_item'));
                            ?>
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap align-top">
                                        <div class="text-sm font-semibold text-gray-900">#<?php echo htmlspecialchars($id_transaksi); ?></div>
                                        <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo $details['jenis_transaksi'] == 'Jual' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>"><?php echo $details['jenis_transaksi']; ?></span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 align-top"><?php echo date('d M Y, H:i', strtotime($details['tanggal_transaksi'])); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 align-top">
                                        <?php foreach($items as $item): ?>
                                            <div class="mb-1"><span class="font-medium text-gray-800"><?php echo htmlspecialchars($item['nama_barang']); ?></span> <span class="text-xs">(<?php echo htmlspecialchars($item['kuantitas']); ?> x <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?>)</span></div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-bold text-gray-800 align-top">Rp <?php echo number_format($total_transaksi, 0, ',', '.'); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 align-top">
                                        <div>Oleh: <span class="font-medium text-gray-800"><?php echo htmlspecialchars($details['nama_pengguna']); ?></span></div>
                                        <div>Mitra: <span class="font-medium text-gray-800"><?php echo htmlspecialchars($details['nama_buyer_supplier']); ?></span></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-medium align-top">
                                        <div class="flex justify-center items-center gap-2">
                                            <button type="button" class="print-receipt-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full hover:bg-green-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>"><i class="fas fa-print"></i><span>Cetak</span></button>
                                            <button type="button" class="view-receipt-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-100 rounded-full hover:bg-indigo-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>"><i class="fas fa-download"></i><span>Download</span></button>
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

$aktivitas_utama_buttons_settings = $sections['aktivitas_utama']['buttons'] ?? [];
$data_analisis_buttons_settings = $sections['data_analisis']['buttons'] ?? [];

$ringkasan_items = [
    'penjualan' => ['title' => 'Penjualan Hari Ini', 'value' => 'Rp ' . number_format($total_penjualan_hari_ini, 0, ',', '.')],
    'pengeluaran' => ['title' => 'Pengeluaran Hari Ini', 'value' => 'Rp ' . number_format($total_pengeluaran_hari_ini, 0, ',', '.')]
];

$aktivitas_utama_items = [
    'beli_limbah' => ['href' => 'beli_limbah.php', 'text' => $aktivitas_utama_buttons_settings['beli_limbah']['title'] ?? 'Beli Limbah', 'visible' => $aktivitas_utama_buttons_settings['beli_limbah']['visible'] ?? true, 'icon' => $aktivitas_utama_buttons_settings['beli_limbah']['icon'] ?? 'fa-cart-plus', 'color' => $aktivitas_utama_buttons_settings['beli_limbah']['color'] ?? 'blue'],
    'jual_limbah' => ['href' => 'jual_limbah.php', 'text' => $aktivitas_utama_buttons_settings['jual_limbah']['title'] ?? 'Jual Limbah', 'visible' => $aktivitas_utama_buttons_settings['jual_limbah']['visible'] ?? true, 'icon' => $aktivitas_utama_buttons_settings['jual_limbah']['icon'] ?? 'fa-hand-holding-usd', 'color' => $aktivitas_utama_buttons_settings['jual_limbah']['color'] ?? 'blue'],
    'proses_sortir' => ['href' => 'proses_sortir.php', 'text' => $aktivitas_utama_buttons_settings['proses_sortir']['title'] ?? 'Proses Sortir', 'visible' => $aktivitas_utama_buttons_settings['proses_sortir']['visible'] ?? true, 'icon' => $aktivitas_utama_buttons_settings['proses_sortir']['icon'] ?? 'fa-recycle', 'color' => $aktivitas_utama_buttons_settings['proses_sortir']['color'] ?? 'blue'],
    'laporan_harian' => ['href' => 'laporan_harian.php', 'text' => $aktivitas_utama_buttons_settings['laporan_harian']['title'] ?? 'Laporan Harian', 'visible' => $aktivitas_utama_buttons_settings['laporan_harian']['visible'] ?? true, 'icon' => $aktivitas_utama_buttons_settings['laporan_harian']['icon'] ?? 'fa-clipboard-list', 'color' => $aktivitas_utama_buttons_settings['laporan_harian']['color'] ?? 'blue']
];
$data_analisis_items = [
    'stok_barang' => ['href' => 'data_barang.php', 'text' => $data_analisis_buttons_settings['stok_barang']['title'] ?? 'Stok Barang', 'visible' => $data_analisis_buttons_settings['stok_barang']['visible'] ?? true, 'icon' => $data_analisis_buttons_settings['stok_barang']['icon'] ?? 'fa-list-check', 'color' => $data_analisis_buttons_settings['stok_barang']['color'] ?? 'teal'],
    'saldo_kas' => ['href' => 'saldo_kas.php', 'text' => $data_analisis_buttons_settings['saldo_kas']['title'] ?? 'Saldo Kas', 'visible' => $data_analisis_buttons_settings['saldo_kas']['visible'] ?? true, 'icon' => $data_analisis_buttons_settings['saldo_kas']['icon'] ?? 'fa-wallet', 'color' => $data_analisis_buttons_settings['saldo_kas']['color'] ?? 'teal'],
    'grafik_penjualan' => ['href' => 'grafik.php', 'text' => $data_analisis_buttons_settings['grafik_penjualan']['title'] ?? 'Grafik Penjualan', 'visible' => $data_analisis_buttons_settings['grafik_penjualan']['visible'] ?? true, 'icon' => $data_analisis_buttons_settings['grafik_penjualan']['icon'] ?? 'fa-chart-line', 'color' => $data_analisis_buttons_settings['grafik_penjualan']['color'] ?? 'teal'],
    'data_mitra' => ['href' => 'data_pihak.php', 'text' => $data_analisis_buttons_settings['data_mitra']['title'] ?? 'Data Mitra', 'visible' => $data_analisis_buttons_settings['data_mitra']['visible'] ?? true, 'icon' => $data_analisis_buttons_settings['data_mitra']['icon'] ?? 'fa-users', 'color' => $data_analisis_buttons_settings['data_mitra']['color'] ?? 'teal']
];

$ringkasan_order = $layout_untuk_view_ini['item_orders']['ringkasan_hari_ini'] ?? array_keys($ringkasan_items);
$aktivitas_utama_order = $sections['aktivitas_utama']['button_order'] ?? array_keys($aktivitas_utama_items);
$data_analisis_order = $sections['data_analisis']['button_order'] ?? array_keys($data_analisis_items);

// --- Pemetaan Warna ke Kelas Tailwind ---
$color_map = [
    'blue' => ['bg' => 'bg-blue-100', 'text' => 'text-blue-600', 'hover_bg' => 'group-hover:bg-blue-200'],
    'teal' => ['bg' => 'bg-teal-100', 'text' => 'text-teal-600', 'hover_bg' => 'group-hover:bg-teal-200'],
    'green' => ['bg' => 'bg-green-100', 'text' => 'text-green-600', 'hover_bg' => 'group-hover:bg-green-200'],
    'red' => ['bg' => 'bg-red-100', 'text' => 'text-red-600', 'hover_bg' => 'group-hover:bg-red-200'],
    'purple' => ['bg' => 'bg-purple-100', 'text' => 'text-purple-600', 'hover_bg' => 'group-hover:bg-purple-200'],
    'orange' => ['bg' => 'bg-orange-100', 'text' => 'text-orange-600', 'hover_bg' => 'group-hover:bg-orange-200'],
];

// --- GENERATE KONTEN SEKSI ---
ob_start(); // Ringkasan Hari Ini
?>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4 md:gap-6">
    <?php foreach ($ringkasan_order as $key): if (isset($ringkasan_items[$key])): $item = $ringkasan_items[$key]; ?>
    <div class="p-6 bg-white rounded-2xl shadow-md border border-gray-100 flex items-center">
        <div class="p-4 rounded-xl mr-4 flex-shrink-0 <?php echo ($key === 'penjualan' ? 'bg-green-50 text-green-600' : 'bg-red-50 text-red-600'); ?>">
            <i class="fas <?php echo ($key === 'penjualan' ? 'fa-arrow-up' : 'fa-arrow-down'); ?> text-3xl"></i>
        </div>
        <div>
            <p class="text-sm font-medium text-gray-500"><?php echo htmlspecialchars($item['title']); ?></p>
            <p class="text-3xl font-extrabold text-gray-900 mt-1"><?php echo $item['value']; ?></p>
        </div>
    </div>
    <?php endif; endforeach; ?>
</div>
<?php $section_content['ringkasan_hari_ini'] = ob_get_clean();

ob_start(); // Aktivitas Utama
?>
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 md:gap-6">
    <?php foreach ($aktivitas_utama_order as $key): 
        if (isset($aktivitas_utama_items[$key]) && $aktivitas_utama_items[$key]['visible']): 
        $item = $aktivitas_utama_items[$key]; 
        $color_classes = $color_map[$item['color']] ?? $color_map['blue'];
    ?>
    <a href="<?php echo htmlspecialchars($item['href']); ?>" class="flex flex-col items-center justify-center p-6 bg-white rounded-2xl shadow-md border border-gray-100 transition-transform hover:scale-105 group">
        <div class="p-4 <?php echo $color_classes['bg']; ?> rounded-full mb-3 <?php echo $color_classes['hover_bg']; ?> transition-colors"><i class="fas <?php echo $item['icon']; ?> text-3xl <?php echo $color_classes['text']; ?>"></i></div>
        <span class="text-sm sm:text-base font-semibold text-gray-800 text-center"><?php echo htmlspecialchars($item['text']); ?></span>
    </a>
    <?php endif; endforeach; ?>
</div>
<?php $section_content['aktivitas_utama'] = ob_get_clean();

ob_start(); // Data & Analisis
?>
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 md:gap-6">
    <?php foreach ($data_analisis_order as $key): 
        if (isset($data_analisis_items[$key]) && $data_analisis_items[$key]['visible']): 
        $item = $data_analisis_items[$key]; 
        $color_classes = $color_map[$item['color']] ?? $color_map['teal'];
    ?>
    <a href="<?php echo htmlspecialchars($item['href']); ?>" class="flex flex-col items-center justify-center p-6 bg-white rounded-2xl shadow-md border border-gray-100 transition-transform hover:scale-105 group">
        <div class="p-4 <?php echo $color_classes['bg']; ?> rounded-full mb-3 <?php echo $color_classes['hover_bg']; ?> transition-colors"><i class="fas <?php echo $item['icon']; ?> text-3xl <?php echo $color_classes['text']; ?>"></i></div>
        <span class="text-sm sm:text-base font-semibold text-gray-800 text-center"><?php echo htmlspecialchars($item['text']); ?></span>
    </a>
    <?php endif; endforeach; ?>
</div>
<?php $section_content['data_analisis'] = ob_get_clean();

ob_start(); // Riwayat Transaksi
?>
<div class="bg-white p-6 rounded-2xl shadow-md border border-gray-100">
    <div id="riwayat-container"><?php echo generate_riwayat_transaksi_html($rows, $is_mobile); ?></div>
</div>
<?php $section_content['riwayat_transaksi'] = ob_get_clean();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Kasir</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;600;700;800&display=swap">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; }
        #notification-box { transition: opacity 0.5s ease-in-out; }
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
        .modal-overlay { opacity: 0; visibility: hidden; transition: opacity 0.4s ease, visibility 0.4s ease; }
        .modal-overlay.open { opacity: 1; visibility: visible; }
        .modal-card { transform: scale(0.9); transition: transform 0.4s ease; }
        .modal-overlay.open .modal-card { transform: scale(1); }
        .toggle-details-btn i.rotate-180 { transform: rotate(180deg); }
        
        /* Styles for Receipts Preview & Download */
        .print-preview-container { width: 80mm; max-width: 100%; margin: 0 auto; border: 1px dashed #ccc; padding: 10px; background-color: #fff; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        
        .struk-cetak { width: 302px; padding: 1rem; font-family: 'Courier New', Courier, monospace; font-size: 12px; color: #000; background: #fff; }
        .struk-cetak .header { text-align: center; }
        .struk-cetak .header h1 { font-size: 16px; font-weight: bold; margin: 0; }
        .struk-cetak .header p { margin: 2px 0; }
        .struk-cetak .divider { border-top: 1px dashed #000; margin: 10px 0; }
        .struk-cetak .info-row, .struk-modern .info-row, .struk-modern .item-name-row, .struk-modern .item-details-row, .struk-modern .total-row { display: flex; justify-content: space-between; }
        .struk-cetak .items-table { width: 100%; }
        .struk-cetak .total-section { text-align: right; margin-top: 10px; }
        .struk-cetak .total-section .info-row { font-weight: bold; }
        .struk-cetak .footer, .struk-modern .footer, .nota-landscape .footer { text-align: center; font-size: 10px; }

        .struk-modern, .nota-landscape { font-family: 'Poppins', sans-serif; color: #1f2937; box-sizing: border-box; }
        .struk-modern { width: 480px; padding: 30px; background-color: #ffffff; border-radius: 1rem; box-shadow: 0 8px 24px rgba(0,0,0,0.1); border: 1px solid #e5e7eb; }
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
        
        .nota-landscape { width: 1123px; padding: 40px; background-color: #ffffff; box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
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
    </style>
</head>
<body class="bg-gray-100 p-4 md:p-8">

<div class="container mx-auto max-w-7xl space-y-8">
    <!-- Header Dashboard -->
<div class="p-6 bg-gradient-to-br from-blue-600 to-indigo-700 rounded-2xl shadow-lg text-white">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center">
        <div class="mb-4 sm:mb-0">
            <h1 class="text-3xl sm:text-4xl font-extrabold">
                Hello, <?= htmlspecialchars($nama_pengguna_login); ?>! 🖐
            </h1>
            <?php
            // Hari Indonesia
            $hariInggris = date('l');
            $hariIndo = [
                'Sunday'    => 'Ahad',
                'Monday'    => 'Senin',
                'Tuesday'   => 'Selasa',
                'Wednesday' => 'Rabu',
                'Thursday'  => 'Kamis',
                'Friday'    => "Jum'at",
                'Saturday'  => 'Sabtu'
            ];

            // Bulan Indonesia
            $bulanIndo = [
                '01' => 'Januari',
                '02' => 'Februari',
                '03' => 'Maret',
                '04' => 'April',
                '05' => 'Mei',
                '06' => 'Juni',
                '07' => 'Juli',
                '08' => 'Agustus',
                '09' => 'September',
                '10' => 'Oktober',
                '11' => 'November',
                '12' => 'Desember'
            ];

            $tanggal = date('d');
            $bulan   = $bulanIndo[date('m')];
            $tahun   = date('Y');
            ?>
            <p class="text-lg font-semibold"><?= $hariIndo[$hariInggris]; ?></p>
            <p class="text-xs text-white text-opacity-70"><?= $tanggal . ' ' . $bulan . ' ' . $tahun; ?></p>
        </div>
        <div class="flex-shrink-0 flex items-center gap-3">
            <a href="pengaturan.php" class="flex items-center gap-2 px-4 py-2 bg-white bg-opacity-20 text-white font-semibold rounded-xl hover:bg-opacity-30 transition duration-300 text-sm">
                <i class="fas fa-cog"></i><span class="hidden sm:inline">Pengaturan</span>
            </a>
            <a href="riwayat.php" class="flex items-center gap-2 px-4 py-2 bg-green-500 bg-opacity-80 text-white font-semibold rounded-xl hover:bg-opacity-100 transition duration-300 text-sm">
                <i class="fas fa-history"></i><span class="hidden sm:inline">Riwayat</span>
            </a>
            <a href="tutup_shift.php" class="flex items-center gap-2 px-4 py-2 bg-red-500 bg-opacity-80 text-white font-semibold rounded-xl hover:bg-opacity-100 transition duration-300 text-sm">
                <i class="fas fa-sign-out-alt"></i><span class="hidden sm:inline">Log Out</span>
            </a>
        </div>
    </div>
</div>
    
    <?php
    // Loop untuk menampilkan seksi dashboard sesuai urutan
    foreach ($order as $key) {
        if (isset($sections[$key]) && $sections[$key]['visible'] && isset($section_content[$key])) {
            echo '<section id="' . htmlspecialchars($key) . '" class="mb-8">';
            echo '<div class="flex justify-between items-center gap-2 mb-4">';
            echo '<h2 class="text-2xl font-bold text-gray-800">' . htmlspecialchars($sections[$key]['title']) . '</h2>';
            if ($key === 'riwayat_transaksi') {
                echo '<a href="riwayat.php?from=dashboard" id="expand-history-btn" class="flex items-center gap-2 px-3 py-1.5 bg-gray-100 text-gray-600 font-semibold rounded-full hover:bg-gray-200 transition duration-300 text-xs"><i class="fas fa-expand-alt"></i><span>Perluas</span></a>';
            }
            echo '</div>';
            echo $section_content[$key];
            echo '</section>';
        }
    }
    // Menutup statement dan koneksi database
    $stmt_user->close();
    $stmt_transaksi->close();
    $koneksi->close();
    ?>
</div>

<!-- Kotak Notifikasi -->
<div id="notification-box" class="hidden fixed top-4 left-1/2 -translate-x-1/2 px-4 py-2 bg-white text-black rounded-full shadow-lg z-50"></div>

<!-- Modal Opsi Unduh Struk -->
<div id="modal-opsi-struk" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
    <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
        <button id="modal-close-x" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
        <div id="modal-loader-download"><i class="fas fa-spinner fa-spin text-4xl text-indigo-600"></i><p class="mt-2 text-gray-600">Memuat detail...</p></div>
        <div id="modal-content-download" class="hidden">
            <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">Opsi Unduh Struk</h3>
            <p class="text-gray-700 mb-8">Pilih format untuk mengunduh bukti transaksi.</p>
            <div class="flex flex-col gap-4">
                <button type="button" id="modal-download-struk" class="px-6 py-3 bg-blue-600 text-white font-bold rounded-full hover:bg-blue-700">Struk Modern</button>
                <button type="button" id="modal-download-nota" class="px-6 py-3 bg-indigo-600 text-white font-bold rounded-full hover:bg-indigo-700">Nota</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Opsi Cetak Struk -->
<div id="modal-opsi-cetak" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
    <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
        <button id="modal-close-print-x" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
        <div id="modal-loader-print"><i class="fas fa-spinner fa-spin text-4xl text-indigo-600"></i><p class="mt-2 text-gray-600">Memuat detail...</p></div>
        <div id="modal-content-print" class="hidden">
            <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">Pratinjau Struk Termal</h3>
            <p class="text-gray-700 mb-4">Pastikan terhubung dengan printer termal Anda.</p>
            <div class="print-preview-container mb-4"><div id="print-preview-area"></div></div>
            <button type="button" id="modal-print-button" class="px-6 py-3 bg-green-600 text-white font-bold rounded-full hover:bg-green-700">Cetak Struk</button>
        </div>
    </div>
</div>

<!-- Area Tersembunyi untuk Render Gambar Struk -->
<div id="receipt-render-area" class="hidden fixed top-0 left-[-9999px]"></div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Mengambil data pengaturan toko dari PHP
    const pengaturanToko = <?php echo json_encode($pengaturan_toko); ?>;
    let currentStrukData = null;
    const formatCurrency = (amount) => new Intl.NumberFormat('id-ID').format(Math.round(amount) || 0);
    const toggleModal = (modalId, open) => document.getElementById(modalId).classList.toggle('open', open);

    // Event listener untuk tombol di riwayat transaksi
    document.getElementById('riwayat-container').addEventListener('click', async (e) => {
        const viewBtn = e.target.closest('.view-receipt-btn');
        const printBtn = e.target.closest('.print-receipt-btn');
        const toggleBtn = e.target.closest('.toggle-details-btn');

        if (viewBtn || printBtn) {
            const transactionId = (viewBtn || printBtn).dataset.id;
            const modalId = viewBtn ? 'modal-opsi-struk' : 'modal-opsi-cetak';
            const loader = document.getElementById(viewBtn ? 'modal-loader-download' : 'modal-loader-print');
            const content = document.getElementById(viewBtn ? 'modal-content-download' : 'modal-content-print');

            loader.style.display = 'block';
            content.style.display = 'none';
            toggleModal(modalId, true);

            try {
                const response = await fetch(`get_transaksi_detail.php?id=${transactionId}`);
                if (!response.ok) throw new Error('Gagal mengambil data');
                currentStrukData = await response.json();
                
                if (printBtn) {
                    document.getElementById('print-preview-area').innerHTML = getReceiptHTML(currentStrukData, 'thermal');
                }
                
                loader.style.display = 'none';
                content.style.display = 'block';
            } catch (error) {
                console.error('Error:', error);
                alert('Gagal memuat detail transaksi.');
                toggleModal(modalId, false);
            }
        } else if (toggleBtn) {
            const card = toggleBtn.closest('.bg-white');
            const detailsDiv = card.querySelector('.item-details');
            const icon = toggleBtn.querySelector('i');
            const textSpan = toggleBtn.querySelector('span');

            if (detailsDiv && icon && textSpan) {
                detailsDiv.classList.toggle('hidden');
                const isNowVisible = !detailsDiv.classList.contains('hidden');
                
                icon.classList.toggle('rotate-180', isNowVisible);
                textSpan.textContent = isNowVisible ? 'Sembunyikan' : 'Lihat Detail';
            }
        }
    });

    // --- FUNGSI GENERATE STRUK YANG TELAH DIPERBARUI ---
    function getReceiptHTML(data, type) {
        // Memastikan templateConfig adalah array, jika tidak, gunakan array kosong
        const templateConfig = Array.isArray(pengaturanToko[`template_${type}`]) ? pengaturanToko[`template_${type}`] : [];
        
        // Fungsi untuk memeriksa visibilitas elemen struk
        const isVisible = (key) => {
            // Jika tidak ada konfigurasi, anggap semua terlihat (default)
            if (templateConfig.length === 0) return true;
            const item = templateConfig.find(item => item.key === key);
            // Jika item ditemukan, gunakan status visibilitasnya. Jika tidak, anggap terlihat.
            return item ? item.visible : true;
        };
        
        const display_name = (data.id_pihak === 'B999' || data.id_pihak === 'S999') ? (data.catatan || data.nama_buyer_supplier) : data.nama_buyer_supplier;
        const info = { ...data, ...pengaturanToko, nama_mitra: display_name };
        
        // Blok pembangun elemen HTML untuk setiap jenis struk
        const elementBuilders = {
thermal: {
                        header: (info) => `<div class="header"><h1>${info.nama_toko}</h1><p>${info.alamat_toko}</p><p>${info.telepon_toko}</p></div>`,
                        info: (info) => `<div class="info"><div class="info-row"><span>ID:</span><span>#${info.id_transaksi}</span></div><div class="info-row"><span>Tanggal:</span><span>${new Date(info.tanggal_transaksi).toLocaleString('id-ID')}</span></div><div class="info-row"><span>Kasir:</span><span>${info.nama_pengguna}</span></div><div class="info-row"><span>Mitra:</span><span>${info.nama_mitra}</span></div></div>`,
                        items: (info) => `<div class="items-table">${info.items.map(item => `<div>${item.nama_barang}</div><div class="info-row"><span>${item.kuantitas} x ${formatCurrency(item.harga_satuan)}</span><span>${formatCurrency(item.total_harga)}</span></div>`).join('')}</div>`,
                        total: (info) => `<div class="total-section"><div class="info-row"><span>Total:</span><span>Rp ${formatCurrency(info.total_harga)}</span></div><div class="info-row"><span>Tunai:</span><span>Rp ${formatCurrency(info.uang_pembayaran)}</span></div><div class="info-row"><span>Kembali:</span><span>Rp ${formatCurrency(info.kembalian)}</span></div></div>`,
                        footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
                    },
                    modern: {
                        header: (info) => `<div class="header"><h1 class="store-name" style="color: ${info.warna_modern};">${info.nama_toko}</h1><p class="transaction-status">Transaksi Berhasil</p></div>`,
                        info: (info) => `<div class="info-group"><div class="info-row"><span class="info-label">Tanggal</span><span class="info-value">${new Date(info.tanggal_transaksi).toLocaleDateString('id-ID')}</span></div><div class="info-row"><span class="info-label">Nama Mitra</span><span class="info-value">${info.nama_mitra}</span></div><div class="info-row"><span class="info-label">ID Transaksi</span><span class="info-value">#${info.id_transaksi}</span></div></div>`,
                        items: (info) => `<div class="items-list">${info.items.map(item => `<div class="item-line"><div class="item-name-row"><span class="item-name-label">${item.nama_barang}</span><span class="item-total-price">Rp ${formatCurrency(item.total_harga)}</span></div><div class="item-details-row"><span class="item-qty">${item.kuantitas} kg</span><span class="item-unit-price">Rp ${formatCurrency(item.harga_satuan)}/kg</span></div></div>`).join('')}</div>`,
                        total: (info) => `<div class="total-section"><div class="total-row"><span class="total-label">Total Transaksi</span><span class="total-amount-blue" style="color: ${info.warna_modern};">Rp ${formatCurrency(info.total_harga)}</span></div><div class="total-row"><span class="total-label">Uang Pembayaran</span><span class="total-amount">Rp ${formatCurrency(info.uang_pembayaran)}</span></div><div class="total-row"><span class="total-label">Kembalian</span><span class="total-amount">Rp ${formatCurrency(info.kembalian)}</span></div></div>`,
                        footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
                    },
                    nota: {
                        header: (info) => `<div class="header" style="background-color: ${info.warna_nota};"><div class="store-info"><h2>${info.nama_toko}</h2><p>${info.alamat_toko}<br>${info.telepon_toko}</p><p>ID: #${info.id_transaksi}</p></div><div class="invoice-title"><h1>NOTA</h1></div></div>`,
                        info: (info) => `<div class="details-section"><div class="info-block"><h3>Untuk:</h3><p>${info.nama_mitra}</p></div><div class="info-block text-right"><h3>Tanggal:</h3><p>${new Date(info.tanggal_transaksi).toLocaleDateString('id-ID', { year: 'numeric', month: 'long', day: 'numeric' })}</p></div></div>`,
                        items: (info) => `<div class="p-8"><table class="items-table"><thead><tr><th>Deskripsi</th><th>Berat</th><th>Harga Satuan</th><th>Total</th></tr></thead><tbody>${info.items.map(item => `<tr><td>${item.nama_barang}</td><td>${item.kuantitas}</td><td>${formatCurrency(item.harga_satuan)}</td><td>${formatCurrency(item.total_harga)}</td></tr>`).join('')}</tbody></table></div>`,
                        total: (info) => `<div class="summary-section"><table><tr><td class="total-label">Subtotal</td><td class="total-amount">${formatCurrency(info.total_harga)}</td></tr><tr class="grand-total"><td class="total-label">TOTAL</td><td class="total-amount">${formatCurrency(info.total_harga)}</td></tr></table></div>`,
                        footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
            }
        };
        
        const builder = elementBuilders[type];
        let contentHtml = '';

        // Logika pembangun HTML yang menghormati visibilitas dari pengaturan
        if (isVisible('header')) contentHtml += builder.header(info);
        if (type === 'thermal' && isVisible('header') && (isVisible('info') || isVisible('items'))) contentHtml += '<div class="divider"></div>';
        if (type === 'modern' && (isVisible('info') || isVisible('items') || isVisible('total'))) contentHtml += '<div class="card">';
        if (isVisible('info')) contentHtml += builder.info(info);
        if (type === 'thermal' && isVisible('info') && isVisible('items')) contentHtml += '<div class="divider"></div>';
        if (type === 'modern' && isVisible('info') && isVisible('items')) contentHtml += '<div class="divider"></div>';
        if (isVisible('items')) contentHtml += builder.items(info);
        if (type === 'thermal' && isVisible('items') && isVisible('total')) contentHtml += '<div class="divider"></div>';
        if (type === 'modern' && isVisible('items') && isVisible('total')) contentHtml += '<div class="divider"></div>';
        if (isVisible('total')) contentHtml += builder.total(info);
        if (type === 'modern' && (isVisible('info') || isVisible('items') || isVisible('total'))) contentHtml += '</div>';
        if (builder.footer && isVisible('footer')) contentHtml += builder.footer(info);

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
        printWindow.document.write('<html><head><title>Cetak Struk</title>');
        printWindow.document.write('<style>');
        printWindow.document.write('@media print { body { -webkit-print-color-adjust: exact; } .no-print { display: none; } }');
        printWindow.document.write(`
            .struk-cetak { width: 80mm; padding: 5mm; font-family: 'Courier New', monospace; font-size: 10px; line-height: 1.4; box-sizing: border-box; color: #000;}
            .struk-cetak .header { text-align: center; margin-bottom: 5mm; }
            .struk-cetak .header h1 { font-size: 14px; font-weight: bold; margin: 0; }
            .struk-cetak .info { font-size: 10px; padding: 2mm 0; }
            .struk-cetak .divider { border-top: 1px dashed black; margin: 5px 0; }
            .struk-cetak .info-row { display: flex; justify-content: space-between; }
            .struk-cetak .items-table { margin-top: 5mm; }
            .struk-cetak .items-table .info-row { display: flex; justify-content: space-between; }
            .struk-cetak .total-section { padding-top: 5mm; margin-top: 5mm; }
            .struk-cetak .total-section .info-row { display: flex; justify-content: space-between; }
            .struk-cetak .footer { text-align: center; font-size: 10px; margin-top: 10mm; }
        `);
        printWindow.document.write('</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write(html);
        printWindow.document.write('</body></html>');
        printWindow.document.close();
        printWindow.focus();
        printWindow.print();
    }

    document.getElementById('modal-close-x').addEventListener('click', () => toggleModal('modal-opsi-struk', false));
    document.getElementById('modal-close-print-x').addEventListener('click', () => toggleModal('modal-opsi-cetak', false));
    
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
        printReceipt(getReceiptHTML(currentStrukData, 'thermal'));
        toggleModal('modal-opsi-cetak', false);
    });
});
</script>
</body>
</html>
