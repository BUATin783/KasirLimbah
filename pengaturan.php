<?php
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

$pesan_sukses = "";
$pesan_error = "";
$active_tab = "toko";

if (isset($_GET['status'])) {
    $active_tab = "data";
    if ($_GET['status'] === 'sukses') {
        $pesan_sukses = "Semua data transaksi berhasil dihapus!";
    } elseif ($_GET['status'] === 'gagal') {
        $pesan_error = "Gagal menghapus data transaksi. Terjadi kesalahan.";
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    
    if ($_POST['action'] === 'simpan_pengaturan_toko') {
        $active_tab = "toko";
        try {
            $nama_toko = $_POST['nama_toko'];
            $alamat_toko = $_POST['alamat_toko'];
            $telepon_toko = $_POST['telepon_toko'];
            $warna_nota = $_POST['warna_nota'];
            $warna_modern = $_POST['warna_modern'];

            $template_structure = [
                ['key' => 'header', 'label' => 'Header Toko'],
                ['key' => 'info', 'label' => 'Info Transaksi'],
                ['key' => 'items', 'label' => 'Daftar Barang'],
                ['key' => 'total', 'label' => 'Total Pembayaran']
            ];

            function create_template_json($post_key, $structure) {
                $template_array = [];
                foreach ($structure as $item) {
                    $template_array[] = [
                        'key' => $item['key'],
                        'visible' => isset($_POST[$post_key][$item['key']])
                    ];
                }
                return json_encode($template_array);
            }

            $template_thermal = create_template_json('template_thermal', $template_structure);
            $template_modern = create_template_json('template_modern', $template_structure);
            $template_nota = create_template_json('template_nota', $template_structure);

            $sql_update = "UPDATE pengaturan_toko SET nama_toko = ?, alamat_toko = ?, telepon_toko = ?, template_thermal = ?, template_modern = ?, template_nota = ?, warna_nota = ?, warna_modern = ? WHERE id = 1";
            $stmt = $koneksi->prepare($sql_update);
            $stmt->bind_param("ssssssss", $nama_toko, $alamat_toko, $telepon_toko, $template_thermal, $template_modern, $template_nota, $warna_nota, $warna_modern);
            
            if ($stmt->execute()) {
                $pesan_sukses = "Pengaturan toko & struk berhasil diperbarui!";
            } else {
                throw new Exception("Gagal memperbarui pengaturan toko.");
            }
            $stmt->close();

        } catch (Exception $e) {
            $pesan_error = "Terjadi kesalahan: " . $e->getMessage();
        }
    }

    if ($_POST['action'] === 'ganti_password') {
        $active_tab = "akun";
        try {
            $password_lama = $_POST['password_lama'];
            $password_baru = $_POST['password_baru'];
            $konfirmasi_password = $_POST['konfirmasi_password'];
            $id_pengguna = $_SESSION['id_pengguna'];

            if ($password_baru !== $konfirmasi_password) {
                throw new Exception("Password baru dan konfirmasi tidak cocok.");
            }
            if (strlen($password_baru) < 6) {
                throw new Exception("Password baru minimal harus 6 karakter.");
            }

            $stmt_cek = $koneksi->prepare("SELECT password FROM Pengguna WHERE id_pengguna = ?");
            $stmt_cek->bind_param("s", $id_pengguna);
            $stmt_cek->execute();
            $result_cek = $stmt_cek->get_result();
            if ($result_cek->num_rows === 0) {
                throw new Exception("Pengguna tidak ditemukan.");
            }
            $user = $result_cek->fetch_assoc();

            if (!password_verify($password_lama, $user['password'])) {
                throw new Exception("Password lama yang Anda masukkan salah.");
            }

            $hash_password_baru = password_hash($password_baru, PASSWORD_DEFAULT);
            $stmt_update = $koneksi->prepare("UPDATE Pengguna SET password = ? WHERE id_pengguna = ?");
            $stmt_update->bind_param("ss", $hash_password_baru, $id_pengguna);

            if ($stmt_update->execute()) {
                $pesan_sukses = "Password berhasil diubah!";
            } else {
                throw new Exception("Gagal mengubah password.");
            }
            $stmt_update->close();

        } catch (Exception $e) {
            $pesan_error = "Gagal mengubah password: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'simpan_pengaturan_tampilan') {
        $active_tab = "tampilan";
        try {
            $all_sections = ['ringkasan_hari_ini', 'aktivitas_utama', 'data_analisis', 'riwayat_transaksi'];
            $layout_settings = ['desktop' => [], 'mobile' => []];
            
            foreach (['desktop', 'mobile'] as $view) {
                $dashboard_settings = [];
                $post_key_sections = 'dashboard_sections_' . $view;
                
                foreach ($all_sections as $key) {
                    $settings = $_POST[$post_key_sections][$key] ?? [];
                    $dashboard_settings[$key]['title'] = isset($settings['title']) ? filter_var($settings['title'], FILTER_SANITIZE_STRING) : '';
                    $dashboard_settings[$key]['visible'] = isset($settings['visible']);
                    
                    if (isset($settings['buttons'])) {
                        $dashboard_settings[$key]['buttons'] = [];
                        foreach ($settings['buttons'] as $btn_key => $btn_settings) {
                            $dashboard_settings[$key]['buttons'][$btn_key] = [
                                'title' => isset($btn_settings['title']) ? filter_var($btn_settings['title'], FILTER_SANITIZE_STRING) : '',
                                'visible' => isset($btn_settings['visible']),
                                'icon' => isset($btn_settings['icon']) ? filter_var($btn_settings['icon'], FILTER_SANITIZE_STRING) : 'fa-question-circle',
                                'color' => isset($btn_settings['color']) ? filter_var($btn_settings['color'], FILTER_SANITIZE_STRING) : 'blue'
                            ];
                        }
                        $button_order_key = 'button_order_' . $view . '_' . $key;
                        $dashboard_settings[$key]['button_order'] = isset($_POST[$button_order_key]) ? explode(',', $_POST[$button_order_key]) : [];
                    }
                }
                
                $post_key_order = 'section_order_' . $view;
                $order = isset($_POST[$post_key_order]) && !empty($_POST[$post_key_order]) ? explode(',', $_POST[$post_key_order]) : $all_sections;
                
                $layout_settings[$view] = [
                    'sections' => $dashboard_settings,
                    'order' => $order
                ];
            }

            $json_settings = json_encode($layout_settings);

            $sql_update_layout = "UPDATE pengaturan_toko SET layout_dashboard = ? WHERE id = 1";
            $stmt = $koneksi->prepare($sql_update_layout);
            $stmt->bind_param("s", $json_settings);

            if ($stmt->execute()) {
                $pesan_sukses = "Pengaturan tampilan berhasil diperbarui!";
            } else {
                throw new Exception("Gagal memperbarui pengaturan tampilan.");
            }
            $stmt->close();

        } catch (Exception $e) {
            $pesan_error = "Terjadi kesalahan: " . $e->getMessage();
        }
    }
}

$sql_get_settings = "SELECT * FROM pengaturan_toko WHERE id = 1";
$result_settings = $koneksi->query($sql_get_settings);
$pengaturan_toko = $result_settings->fetch_assoc();

$template_thermal_data = json_decode($pengaturan_toko['template_thermal'] ?? '[]', true);
$template_modern_data = json_decode($pengaturan_toko['template_modern'] ?? '[]', true);
$template_nota_data = json_decode($pengaturan_toko['template_nota'] ?? '[]', true);

$layout_dashboard_data = json_decode($pengaturan_toko['layout_dashboard'] ?? '{}', true);
if (!is_array($layout_dashboard_data)) $layout_dashboard_data = [];

$sections_default = [
    'ringkasan_hari_ini' => ['title' => 'Ringkasan Hari Ini'],
    'aktivitas_utama' => [
        'title' => 'Aktivitas Utama',
        'buttons' => [
            'beli_limbah' => ['title' => 'Beli Limbah', 'visible' => true, 'icon' => 'fa-cart-plus', 'color' => 'blue'],
            'jual_limbah' => ['title' => 'Jual Limbah', 'visible' => true, 'icon' => 'fa-hand-holding-usd', 'color' => 'blue'],
            'proses_sortir' => ['title' => 'Proses Sortir', 'visible' => true, 'icon' => 'fa-recycle', 'color' => 'blue'],
            'laporan_harian' => ['title' => 'Laporan Harian', 'visible' => true, 'icon' => 'fa-clipboard-list', 'color' => 'blue']
        ]
    ],
    'data_analisis' => [
        'title' => 'Data & Analisis',
        'buttons' => [
            'stok_barang' => ['title' => 'Stok Barang', 'visible' => true, 'icon' => 'fa-list-check', 'color' => 'teal'],
            'saldo_kas' => ['title' => 'Saldo Kas', 'visible' => true, 'icon' => 'fa-wallet', 'color' => 'teal'],
            'grafik_penjualan' => ['title' => 'Grafik Penjualan', 'visible' => true, 'icon' => 'fa-chart-line', 'color' => 'teal'],
            'data_mitra' => ['title' => 'Data Mitra', 'visible' => true, 'icon' => 'fa-users', 'color' => 'teal']
        ]
    ],
    'riwayat_transaksi' => ['title' => 'Riwayat Transaksi']
];

function merge_default_sections($view_data, $defaults) {
    $current_sections = $view_data['sections'] ?? [];
    $current_order = $view_data['order'] ?? [];

    foreach ($defaults as $key => $default_data) {
        if (!isset($current_sections[$key])) {
            $current_sections[$key] = ['title' => $default_data['title'], 'visible' => true];
        }
        if (!in_array($key, $current_order)) {
            $current_order[] = $key;
        }
        
        if (isset($default_data['buttons'])) {
            $current_buttons = $current_sections[$key]['buttons'] ?? [];
            $current_button_order = $current_sections[$key]['button_order'] ?? [];
            
            foreach ($default_data['buttons'] as $btn_key => $btn_default) {
                if (!isset($current_buttons[$btn_key])) {
                    $current_buttons[$btn_key] = $btn_default;
                }
                if (!in_array($btn_key, $current_button_order)) {
                    $current_button_order[] = $btn_key;
                }
            }
            $current_sections[$key]['buttons'] = array_replace_recursive($default_data['buttons'], $current_buttons);
            $current_sections[$key]['button_order'] = $current_button_order;
        }
    }
    
    $current_sections = array_intersect_key($current_sections, $defaults);
    $current_order = array_values(array_intersect($current_order, array_keys($defaults)));

    return ['sections' => $current_sections, 'order' => $current_order];
}

$desktop_data = $layout_dashboard_data['desktop'] ?? [];
$mobile_data = $layout_dashboard_data['mobile'] ?? [];

$layout_dashboard_data['desktop'] = merge_default_sections($desktop_data, $sections_default);
$layout_dashboard_data['mobile'] = merge_default_sections($mobile_data, $sections_default);

$desktop_order = $layout_dashboard_data['desktop']['order'];
$mobile_order = $layout_dashboard_data['mobile']['order'];

$items_contoh = [
    ['nama_barang' => 'Barang Contoh 1', 'kuantitas' => 10.5, 'harga_satuan' => 2000, 'total_harga' => 21000],
    ['nama_barang' => 'Barang Contoh 2', 'kuantitas' => 5.0, 'harga_satuan' => 5000, 'total_harga' => 25000]
];
$total_harga_contoh = 46000;
$uang_pembayaran_contoh = 50000;

$transaction_data_preview = [
    'id_transaksi' => 'T000',
    'tanggal_transaksi' => date('Y-m-d H:i:s'),
    'nama_mitra' => 'Mitra Contoh',
    'items' => $items_contoh,
    'total_harga' => $total_harga_contoh,
    'uang_pembayaran' => $uang_pembayaran_contoh,
    'kembalian' => $uang_pembayaran_contoh - $total_harga_contoh
];

$color_map_php = [
    'blue' => ['bg' => 'bg-blue-100', 'text' => 'text-blue-600'],
    'teal' => ['bg' => 'bg-teal-100', 'text' => 'text-teal-600'],
    'green' => ['bg' => 'bg-green-100', 'text' => 'text-green-600'],
    'red' => ['bg' => 'bg-red-100', 'text' => 'text-red-600'],
    'purple' => ['bg' => 'bg-purple-100', 'text' => 'text-purple-600'],
    'orange' => ['bg' => 'bg-orange-100', 'text' => 'text-orange-600'],
    'pink' => ['bg' => 'bg-pink-100', 'text' => 'text-pink-600'],
    'yellow' => ['bg' => 'bg-yellow-100', 'text' => 'text-yellow-600'],
    'indigo' => ['bg' => 'bg-indigo-100', 'text' => 'text-indigo-600'],
    'gray' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-600'],
];

$koneksi->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Aplikasi</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f0f4f8; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #334155; }
        .form-input { width: 100%; padding: 0.75rem 1rem; border: 1px solid #e2e8f0; border-radius: 0.75rem; transition: all 0.2s ease-in-out; }
        .form-input:focus { border-color: #4f46e5; box-shadow: 0 0 0 2px rgba(79, 70, 229, 0.3); }
        .form-checkbox { height: 1.25rem; width: 1.25rem; }
        .tab-button.active { color: #4f46e5; background-color: #eef2ff; font-weight: 700; }
        @media (min-width: 1024px) {
            .tab-button.active { background-color: #f8fafc; position: relative; z-index: 1; }
            .tab-content.active > form > div:first-child,
            .tab-content.active > div:first-child { border-top-left-radius: 0; }
        }
        .tab-content, .layout-content, .layout-view-content { display: none; }
        .tab-content.active, .layout-content.active, .layout-view-content.active { display: block; }
        
        .preview-wrapper { width: 100%; display: flex; justify-content: center; align-items: flex-start; padding: 1rem; overflow-x: hidden; }
        .preview-container { transition: height 0.3s ease-in-out; }
        .preview-content { transform-origin: top center; transition: transform 0.3s ease-in-out; flex-shrink: 0; }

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

        .struk-modern { width: 480px; padding: 30px; background-color: #ffffff; border-radius: 1rem; box-shadow: 0 8px 24px rgba(0,0,0,0.1); font-family: 'Poppins', sans-serif; color: #1f2937; box-sizing: border-box; border: 1px solid #e5e7eb; }
        .struk-modern .header { text-align: center; margin-bottom: 5px; }
        .struk-modern .header .store-name { font-size: 28px; font-weight: 800; color: #000000ff; margin-bottom: 15px; line-height: 1; }
        .struk-modern .header .transaction-status { font-size: 14px; color: #0f9c08ff; line-height: 1.4; }
        .struk-modern .card { background-color: #f9fafb; border-radius: 1rem; padding: 20px; margin-top: 10px; }
        .struk-modern .info-group, .struk-modern .items-list { margin-bottom: 15px; }
        .struk-modern .info-row, .struk-modern .item-line, .struk-modern .total-row { margin-bottom: 8px; }
        .struk-modern .info-label, .struk-modern .total-label { font-size: 16px; font-weight: 600; color: #4b5563; }
        .struk-modern .info-value, .struk-modern .item-total-price, .struk-modern .total-amount { text-align: right; color: #1f2937; font-size: 16px; }
        .struk-modern .divider { height: 1px; background-color: #d1d5db; margin: 10px 0; }
        .struk-modern .item-name-label { font-size: 16px; font-weight: 600; color: #1f2937; }
        .struk-modern .item-details-row { font-size: 14px; color: #6b7280; }
        .struk-modern .total-section { text-align: right; margin-top: 10px; }
        .struk-modern .total-amount { font-weight: 600; }
        .struk-modern .total-amount-blue { font-size: 20px; font-weight: 800; color: #2563eb; }
        .struk-modern .footer { margin-top: 20px; }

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
        .nota-landscape .footer { padding: 2rem; font-size: 12px; color: #9ca3af; }

        .sortable-ghost { background: #eef2ff; opacity: 0.7; }
        .handle { cursor: move; }

        .layout-view-tab { color: #4b5563; border-bottom: 2px solid transparent; }
        .layout-view-tab.active { color: #4f46e5; border-bottom-color: #4f46e5; font-weight: 700; }
        
        .checkbox-card.is-checked { background-color: #eef2ff; border-color: #a5b4fc; }

        .icon-picker-modal { transition: opacity 0.3s ease, visibility 0.3s ease; }
        .icon-picker-modal.hidden { opacity: 0; visibility: hidden; }

        .color-palette { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .color-swatch { width: 2.5rem; height: 2.5rem; border-radius: 9999px; cursor: pointer; border: 3px solid transparent; transition: all 0.2s; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .color-swatch:hover { transform: scale(1.1); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
        .color-swatch.selected { border-color: #4338ca; transform: scale(1.1); }
        #icon-grid .selected { background-color: #eef2ff; }
    </style>
</head>
<body class="p-4 md:p-8">

<div class="container mx-auto max-w-7xl p-6 md:p-10 ">
    <div class="flex justify-between items-center gap-4 mb-8 pb-4 border-b">
        <div class="flex-grow">
            <h1 class="text-3xl md:text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-gray-700 to-gray-900">Pengaturan</h1>
            <p class="text-gray-500 mt-1">Kelola preferensi aplikasi Anda di sini.</p>
        </div>
        <div class="flex-shrink-0 flex items-center gap-2">
            <button onclick="confirmLogout()" title="Logout" class="w-12 h-12 md:w-auto md:px-6 md:py-3 flex items-center justify-center bg-red-600 text-white font-bold rounded-full shadow-lg hover:bg-red-700 transition-all duration-200 ease-in-out transform hover:scale-105">
                <i class="fas fa-sign-out-alt text-lg"></i>
                <span class="hidden md:inline md:ml-2">Logout</span>
            </button>
            <a href="javascript:void(0);" onclick="confirmAndGoBack('dashboard.php')" title="Kembali ke Dashboard" class="w-12 h-12 md:w-auto md:px-6 md:py-3 flex items-center justify-center bg-gray-700 text-white font-bold rounded-full shadow-lg hover:bg-gray-800 transition-all duration-200 ease-in-out transform hover:scale-105">
                <i class="fas fa-arrow-left text-lg"></i>
                <span class="hidden md:inline md:ml-2">Dashboard</span>
            </a>
        </div>
    </div>

    <?php if (!empty($pesan_sukses)): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-xl mb-6" role="alert">
            <span class="block sm:inline"><?php echo htmlspecialchars($pesan_sukses); ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($pesan_error)): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-xl mb-6" role="alert">
            <span class="block sm:inline"><?php echo htmlspecialchars($pesan_error); ?></span>
        </div>
    <?php endif; ?>

    <div class="flex flex-col lg:flex-row gap-8">
        <aside class="lg:w-1/4">
            <nav class="grid grid-cols-4 gap-2 lg:flex lg:flex-col lg:space-y-2">
                <button class="tab-button <?php echo ($active_tab === 'toko' ? 'active' : ''); ?> p-3 font-semibold text-gray-600 hover:bg-gray-100 rounded-lg transition-colors flex flex-col items-center justify-center lg:flex-row lg:justify-start text-center lg:text-left lg:w-full" data-tab="toko">
                    <i class="fas fa-store fa-fw text-xl lg:mr-2"></i> 
                    <span class="text-xs sm:text-sm hidden lg:inline">Toko & Struk</span>
                </button>
                <button class="tab-button <?php echo ($active_tab === 'tampilan' ? 'active' : ''); ?> p-3 font-semibold text-gray-600 hover:bg-gray-100 rounded-lg transition-colors flex flex-col items-center justify-center lg:flex-row lg:justify-start text-center lg:text-left lg:w-full" data-tab="tampilan">
                    <i class="fas fa-desktop fa-fw text-xl lg:mr-2"></i> 
                    <span class="text-xs sm:text-sm hidden lg:inline">Tampilan</span>
                </button>
                <button class="tab-button <?php echo ($active_tab === 'akun' ? 'active' : ''); ?> p-3 font-semibold text-gray-600 hover:bg-gray-100 rounded-lg transition-colors flex flex-col items-center justify-center lg:flex-row lg:justify-start text-center lg:text-left lg:w-full" data-tab="akun">
                    <i class="fas fa-user-cog fa-fw text-xl lg:mr-2"></i> 
                    <span class="text-xs sm:text-sm hidden lg:inline">Akun</span>
                </button>
                <button class="tab-button <?php echo ($active_tab === 'data' ? 'active' : ''); ?> p-3 font-semibold text-gray-600 hover:bg-gray-100 rounded-lg transition-colors flex flex-col items-center justify-center lg:flex-row lg:justify-start text-center lg:text-left lg:w-full" data-tab="data">
                    <i class="fas fa-database fa-fw text-xl lg:mr-2"></i> 
                    <span class="text-xs sm:text-sm hidden lg:inline">Data</span>
                </button>
            </nav>
        </aside>

        <main class="lg:w-3/4">
            <div id="toko" class="tab-content <?php echo ($active_tab === 'toko' ? 'active' : ''); ?>">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="simpan_pengaturan_toko">
                    <div class="bg-slate-50 p-8 rounded-2xl border border-slate-200 mb-8">
                        <h2 class="text-2xl font-bold text-gray-800 mb-6">Informasi Toko</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="nama_toko" class="form-label">Nama Toko</label>
                                <input type="text" id="nama_toko" name="nama_toko" class="form-input" value="<?php echo htmlspecialchars($pengaturan_toko['nama_toko'] ?? ''); ?>" required>
                            </div>
                            <div>
                                <label for="telepon_toko" class="form-label">Nomor Telepon</label>
                                <input type="text" id="telepon_toko" name="telepon_toko" class="form-input" value="<?php echo htmlspecialchars($pengaturan_toko['telepon_toko'] ?? ''); ?>">
                            </div>
                            <div class="md:col-span-2">
                                <label for="alamat_toko" class="form-label">Alamat Toko</label>
                                <textarea id="alamat_toko" name="alamat_toko" class="form-input" rows="2"><?php echo htmlspecialchars($pengaturan_toko['alamat_toko'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="bg-slate-50 p-6 rounded-2xl border border-slate-200 mb-8">
                        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6">
                            <h2 class="text-2xl font-bold text-gray-800 mb-4 sm:mb-0">Pengaturan Struk</h2>
                            <button type="submit" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white font-bold rounded-full shadow-lg hover:shadow-xl transition-all text-sm">
                                <i class="fas fa-save"></i>
                                <span>Simpan Pengaturan</span>
                            </button>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-1 rounded-full p-1 mb-6 max-w-lg mx-auto">
                            <label class="flex-1 text-center py-2 px-4 rounded-full cursor-pointer transition-all duration-300 font-semibold has-[:checked]:bg-white has-[:checked]:text-indigo-600 has-[:checked]:shadow">
                                <input type="radio" name="layout_choice" value="thermal" class="sr-only" checked>
                                Struk Cetak
                            </label>
                            <label class="flex-1 text-center py-2 px-4 rounded-full cursor-pointer transition-all duration-300 font-semibold has-[:checked]:bg-white has-[:checked]:text-indigo-600 has-[:checked]:shadow">
                                <input type="radio" name="layout_choice" value="modern" class="sr-only">
                                Struk Modern
                            </label>
                            <label class="flex-1 text-center py-2 px-4 rounded-full cursor-pointer transition-all duration-300 font-semibold has-[:checked]:bg-white has-[:checked]:text-indigo-600 has-[:checked]:shadow">
                                <input type="radio" name="layout_choice" value="nota" class="sr-only">
                                Nota
                            </label>
                        </div>
                        
                        <div id="layout-thermal" class="layout-content active">
                            <?php
                            $structure = [['key' => 'header', 'label' => 'Header Toko'], ['key' => 'info', 'label' => 'Info Transaksi'], ['key' => 'items', 'label' => 'Daftar Barang'], ['key' => 'total', 'label' => 'Total Pembayaran']];
                            foreach ($structure as $item) {
                                $is_checked = false;
                                foreach ($template_thermal_data as $data) { if ($data['key'] === $item['key'] && $data['visible']) { $is_checked = true; break; } }
                                echo '<label class="checkbox-card p-3 rounded-lg border transition-colors flex items-center gap-3 mb-3 cursor-pointer"><input type="checkbox" name="template_thermal[' . $item['key'] . ']" class="form-checkbox template-checkbox" data-type="thermal"' . ($is_checked ? ' checked' : '') . '><span>' . $item['label'] . '</span></label>';
                            }
                            ?>
                        </div>
                        <div id="layout-modern" class="layout-content">
                             <?php
                            foreach ($structure as $item) {
                                $is_checked = false;
                                foreach ($template_modern_data as $data) { if ($data['key'] === $item['key'] && $data['visible']) { $is_checked = true; break; } }
                                echo '<label class="checkbox-card p-3 rounded-lg border transition-colors flex items-center gap-3 mb-3 cursor-pointer"><input type="checkbox" name="template_modern[' . $item['key'] . ']" class="form-checkbox template-checkbox" data-type="modern"' . ($is_checked ? ' checked' : '') . '><span>' . $item['label'] . '</span></label>';
                            }
                            ?>
                            
                        </div>
                        <div id="layout-nota" class="layout-content">
                            <?php
                            foreach ($structure as $item) {
                                $is_checked = false;
                                foreach ($template_nota_data as $data) { if ($data['key'] === $item['key'] && $data['visible']) { $is_checked = true; break; } }
                                echo '<label class="checkbox-card p-3 rounded-lg border transition-colors flex items-center gap-3 mb-3 cursor-pointer"><input type="checkbox" name="template_nota[' . $item['key'] . ']" class="form-checkbox template-checkbox" data-type="nota"' . ($is_checked ? ' checked' : '') . '><span>' . $item['label'] . '</span></label>';
                            }
                            ?>
                        </div>
                        <div id="warna-nota-wrapper" class="mt-6 hidden">
                            <label for="warna_nota" class="block font-semibold mb-2">Warna Header Nota</label>
                            <input type="color" id="warna_nota" name="warna_nota" class="w-full h-12 p-1 border border-gray-300 rounded-lg cursor-pointer" value="<?php echo htmlspecialchars($pengaturan_toko['warna_nota'] ?? '#3B82F6'); ?>">
                        </div>
                        <div id="warna-modern-wrapper" class="mt-6 hidden">
                            <label for="warna_modern" class="block font-semibold mb-2">Warna Aksen Struk Modern</label>
                            <input type="color" id="warna_modern" name="warna_modern" class="w-full h-12 p-1 border border-gray-300 rounded-lg cursor-pointer" value="<?php echo htmlspecialchars($pengaturan_toko['warna_modern'] ?? '#2563eb'); ?>">
                        </div>
                    </div>
                    
                    <div class="bg-slate-50 p-6 rounded-2xl border border-slate-200 mb-8">
                        <div class="preview-wrapper">
                            <div id="preview-thermal" class="preview-container"></div>
                            <div id="preview-modern" class="preview-container hidden"></div>
                            <div id="preview-nota" class="preview-container hidden"></div>
                        </div>
                    </div>
                </form>
            </div>
            
            <div id="tampilan" class="tab-content <?php echo ($active_tab === 'tampilan' ? 'active' : ''); ?>">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="simpan_pengaturan_tampilan">
                    <div class="bg-slate-50 p-6 rounded-2xl border border-slate-200">
                        <div class="flex flex-col sm:flex-row justify-between items-center mb-6">
                            <h2 class="text-2xl font-bold text-gray-800">Kustomisasi Tampilan Dashboard</h2>
                            <button type="submit" class="w-full mt-4 sm:mt-0 sm:w-auto inline-flex justify-center items-center gap-2 px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white font-bold rounded-full shadow-lg hover:shadow-xl transition-all text-sm">
                                <i class="fas fa-save"></i>
                                <span>Simpan Tampilan</span>
                            </button>
                        </div>
                        <p class="text-gray-600 mb-6 -mt-4">Kamu pegang kendali! Pilih & atur kartu sesuka hati.</p>
                        <div class="flex border-b mb-6">
                        <button type="button" class="layout-view-tab active px-4 py-2 font-semibold text-sm hidden md:inline-flex" data-view="desktop">
                            <i class="fas fa-desktop mr-2"></i>Desktop
                        </button>
                            <button type="button" class="layout-view-tab px-4 py-2 font-semibold text-sm" data-view="mobile">
                                <i class="fas fa-mobile-alt mr-2"></i>Ponsel
                            </button>
                        </div>

<!-- Pengaturan Desktop (hanya tampil di desktop, tersembunyi di mobile) -->
<div id="view-desktop" class="layout-view-content active hidden md:block">
    <input type="hidden" name="section_order_desktop" id="section_order_desktop" value="">
    <div id="dashboard-sections-editor-desktop" class="space-y-4">
        <?php foreach ($desktop_order as $key):
            if (!isset($sections_default[$key])) continue;
            $settings = $layout_dashboard_data['desktop']['sections'][$key] ?? [];
            $title = htmlspecialchars($settings['title'] ?? $sections_default[$key]['title']);
            $is_visible = $settings['visible'] ?? true;
        ?>
        <div class="checkbox-card p-4 border rounded-lg bg-white shadow-sm transition-colors hidden md:block" data-section-key="<?php echo $key; ?>">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <div class="flex items-center flex-grow min-w-[150px]">
                    <i class="fas fa-grip-vertical handle text-gray-400 mr-4 cursor-move"></i>
                    <input type="text" name="dashboard_sections_desktop[<?php echo $key; ?>][title]" value="<?php echo $title; ?>" class="form-input font-semibold text-gray-800 w-full">
                </div>
                <label class="flex items-center gap-2 cursor-pointer flex-shrink-0">
                    <input type="checkbox" name="dashboard_sections_desktop[<?php echo $key; ?>][visible]" class="form-checkbox h-5 w-5 text-indigo-600" <?php echo $is_visible ? 'checked' : ''; ?>>
                    <span class="text-gray-600">Tampilkan</span>
                </label>
            </div>

            <?php if (isset($sections_default[$key]['buttons'])): 
                $buttons = $settings['buttons'] ?? $sections_default[$key]['buttons'];
                $button_order = $settings['button_order'] ?? array_keys($buttons);
            ?>
            <div class="pl-0 sm:pl-8 pt-4 mt-4 border-t w-full">
                <h4 class="text-sm font-semibold text-gray-500 mb-3">Tombol</h4>
                <input type="hidden" name="button_order_desktop_<?php echo $key; ?>" id="button_order_desktop_<?php echo $key; ?>" value="">
                <div class="space-y-2 button-sortable" id="button-editor-desktop-<?php echo $key; ?>">
                    <?php foreach ($button_order as $btn_key): 
                        if (!isset($buttons[$btn_key])) continue;
                        $btn_settings = $buttons[$btn_key];
                        $btn_title = htmlspecialchars($btn_settings['title'] ?? '');
                        $btn_is_visible = $btn_settings['visible'] ?? true;
                        $btn_icon = htmlspecialchars($btn_settings['icon'] ?? 'fa-question-circle');
                        $btn_color = htmlspecialchars($btn_settings['color'] ?? 'blue');
                        $color_classes_btn = $color_map_php[$btn_color] ?? $color_map_php['blue'];
                    ?>
                    <div class="flex items-start gap-2 bg-gray-50 p-2 rounded hidden md:flex" data-button-key="<?php echo $btn_key; ?>">
                        <i class="fas fa-grip-vertical handle text-gray-400 cursor-move pt-3"></i>
                        <div class="flex-grow flex flex-wrap items-center gap-x-3 gap-y-2">
                            <button type="button" class="icon-picker-trigger flex-shrink-0 w-10 h-10 <?php echo $color_classes_btn['bg']; ?> rounded flex items-center justify-center hover:opacity-80 transition-opacity">
                                <i class="fas <?php echo $btn_icon; ?> <?php echo $color_classes_btn['text']; ?>"></i>
                            </button>
                            <input type="hidden" name="dashboard_sections_desktop[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][icon]" value="<?php echo $btn_icon; ?>">
                            <input type="hidden" name="dashboard_sections_desktop[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][color]" value="<?php echo $btn_color; ?>">
                            <span class="font-semibold text-gray-700 flex-grow min-w-[150px] button-title-display"><?php echo $btn_title; ?></span>
                            <input type="hidden" name="dashboard_sections_desktop[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][title]" value="<?php echo $btn_title; ?>">
                            <label class="flex items-center gap-2 cursor-pointer p-2 ml-auto">
                                <input type="checkbox" name="dashboard_sections_desktop[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][visible]" class="form-checkbox h-4 w-4" <?php echo $btn_is_visible ? 'checked' : ''; ?>>
                                <span>Tampil</span>
                            </label>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>

                        <!-- Pengaturan Ponsel -->
                        <div id="view-mobile" class="layout-view-content">
                            <input type="hidden" name="section_order_mobile" id="section_order_mobile" value="">
                            <div id="dashboard-sections-editor-mobile" class="space-y-4">
                                <?php foreach ($mobile_order as $key):
                                    if (!isset($sections_default[$key])) continue;
                                    $settings = $layout_dashboard_data['mobile']['sections'][$key] ?? [];
                                    $title = htmlspecialchars($settings['title'] ?? $sections_default[$key]['title']);
                                    $is_visible = $settings['visible'] ?? true;
                                ?>
                                <div class="checkbox-card p-4 border rounded-lg bg-white shadow-sm transition-colors" data-section-key="<?php echo $key; ?>">
                                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                        <div class="flex items-center flex-grow min-w-[150px]">
                                            <i class="fas fa-grip-vertical handle text-gray-400 mr-4 cursor-move"></i>
                                            <input type="text" name="dashboard_sections_mobile[<?php echo $key; ?>][title]" value="<?php echo $title; ?>" class="form-input font-semibold text-gray-800 w-full">
                                        </div>
                                        <label class="flex items-center gap-2 cursor-pointer flex-shrink-0">
                                            <input type="checkbox" name="dashboard_sections_mobile[<?php echo $key; ?>][visible]" class="form-checkbox h-5 w-5 text-indigo-600" <?php echo $is_visible ? 'checked' : ''; ?>>
                                            <span class="text-gray-600">Tampilkan</span>
                                        </label>
                                    </div>
                                    
                                    <?php if (isset($sections_default[$key]['buttons'])): 
                                        $buttons = $settings['buttons'] ?? $sections_default[$key]['buttons'];
                                        $button_order = $settings['button_order'] ?? array_keys($buttons);
                                    ?>
                                    <div class="pl-0 sm:pl-8 pt-4 mt-4 border-t w-full">
                                        <h4 class="text-sm font-semibold text-gray-500 mb-3">Tombol</h4>
                                        <input type="hidden" name="button_order_mobile_<?php echo $key; ?>" id="button_order_mobile_<?php echo $key; ?>" value="">
                                        <div class="space-y-2 button-sortable" id="button-editor-mobile-<?php echo $key; ?>">
                                            <?php foreach ($button_order as $btn_key): 
                                                if (!isset($buttons[$btn_key])) continue;
                                                $btn_settings = $buttons[$btn_key];
                                                $btn_title = htmlspecialchars($btn_settings['title'] ?? '');
                                                $btn_is_visible = $btn_settings['visible'] ?? true;
                                                $btn_icon = htmlspecialchars($btn_settings['icon'] ?? 'fa-question-circle');
                                                $btn_color = htmlspecialchars($btn_settings['color'] ?? 'blue');
                                                $color_classes_btn = $color_map_php[$btn_color] ?? $color_map_php['blue'];
                                            ?>
                                            <div class="flex items-start gap-2 bg-gray-50 p-2 rounded" data-button-key="<?php echo $btn_key; ?>">
                                                <i class="fas fa-grip-vertical handle text-gray-400 cursor-move pt-3"></i>
                                                <div class="flex-grow flex flex-wrap items-center gap-x-3 gap-y-2">
                                                    <button type="button" class="icon-picker-trigger flex-shrink-0 w-10 h-10 <?php echo $color_classes_btn['bg']; ?> rounded flex items-center justify-center hover:opacity-80 transition-opacity">
                                                        <i class="fas <?php echo $btn_icon; ?> <?php echo $color_classes_btn['text']; ?>"></i>
                                                    </button>
                                                    <input type="hidden" name="dashboard_sections_mobile[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][icon]" value="<?php echo $btn_icon; ?>">
                                                    <input type="hidden" name="dashboard_sections_mobile[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][color]" value="<?php echo $btn_color; ?>">
                                                    <span class="hidden md:inline font-semibold text-gray-700 flex-grow min-w-[150px] button-title-display"><?php echo $btn_title; ?></span>
                                                    <input type="hidden" name="dashboard_sections_mobile[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][title]" value="<?php echo $btn_title; ?>">
                                                    <label class="flex items-center gap-2 cursor-pointer p-2 ml-auto">
                                                        <input type="checkbox" name="dashboard_sections_mobile[<?php echo $key; ?>][buttons][<?php echo $btn_key; ?>][visible]" class="form-checkbox h-4 w-4" <?php echo $btn_is_visible ? 'checked' : ''; ?>>
                                                        <span>Tampil</span>
                                                    </label>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div id="akun" class="tab-content <?php echo ($active_tab === 'akun' ? 'active' : ''); ?>">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="ganti_password">
                    <div class="bg-slate-50 p-6 rounded-2xl border border-slate-200">
                        <h2 class="text-2xl font-bold text-gray-800 mb-6">Ganti Password</h2>
                        <div class="space-y-4 max-w-md">
                            <div>
                                <label for="password_lama" class="block font-semibold mb-2">Password Lama</label>
                                <input type="password" id="password_lama" name="password_lama" class="form-input" required>
                            </div>
                            <div>
                                <label for="password_baru" class="block font-semibold mb-2">Password Baru</label>
                                <input type="password" id="password_baru" name="password_baru" class="form-input" required>
                            </div>
                            <div>
                                <label for="konfirmasi_password" class="block font-semibold mb-2">Konfirmasi Password Baru</label>
                                <input type="password" id="konfirmasi_password" name="konfirmasi_password" class="form-input" required>
                            </div>
                            <div class="pt-4">
                                <button type="submit" class="w-full inline-flex justify-center items-center gap-2 px-10 py-4 bg-gradient-to-r from-blue-500 to-indigo-600 text-white font-bold rounded-full shadow-lg hover:shadow-xl transition-all">
                                    <i class="fas fa-key"></i>
                                    <span>Ubah Password</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div id="data" class="tab-content <?php echo ($active_tab === 'data' ? 'active' : ''); ?>">
                <div class="bg-slate-50 p-6 rounded-2xl border border-slate-200">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6">Manajemen Data</h2>
                    <div class="space-y-6">
                        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-lg flex flex-col sm:flex-row items-center gap-6">
                            <div class="flex-shrink-0">
                                <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center">
                                    <i class="fa-solid fa-file-excel text-4xl text-green-600"></i>
                                </div>
                            </div>
                            <div class="flex-grow text-center sm:text-left">
                                <h3 class="text-xl font-bold text-gray-800">Ekspor Laporan Transaksi</h3>
                                <p class="text-gray-600 mt-1 mb-4">Unduh semua data transaksi dalam format .xls.</p>
                            </div>
                            <a href="export_excel.php" class="w-full sm:w-auto inline-flex justify-center items-center gap-3 px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white font-bold rounded-full shadow-lg hover:shadow-xl hover:scale-105 transition-all">
                                <i class="fas fa-file-export"></i>
                                <span>Ekspor</span>
                            </a>
                                </a>
                            </div>
                        </div>

                        <div class="bg-red-50 p-6 rounded-2xl border-2 border-dashed border-red-300">
                           <div class="flex flex-col sm:flex-row items-center gap-6">
                                <div class="flex-shrink-0">
                                    <div class="w-20 h-20 bg-red-100 rounded-full flex items-center justify-center">
                                        <i class="fas fa-exclamation-triangle text-4xl text-red-600"></i>
                                    </div>
                                </div>
                                <div class="flex-grow text-center sm:text-left">
                                    <h3 class="text-xl font-bold text-red-800">Zona Berbahaya: Hapus Data</h3>
                                    <p class="text-red-700 mt-1 mb-4">Tindakan ini akan **menghapus semua data transaksi dan detailnya secara permanen**. Data tidak dapat dipulihkan.</p>
                                </div>
                                <div class="flex-shrink-0 w-full sm:w-auto">
                                    <button onclick="confirmDelete()" class="w-full sm:w-auto inline-flex justify-center items-center gap-3 px-6 py-3 bg-gradient-to-r from-red-600 to-red-800 text-white font-bold rounded-full shadow-lg hover:shadow-xl hover:scale-105 transition-all">
                                        <i class="fas fa-trash-alt"></i>
                                        <span>Hapus Data</span>
                                    </button>
                                </div>
                           </div>
                        </div>

                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<div id="icon-picker-modal" class="icon-picker-modal hidden fixed inset-0 z-50 bg-black bg-opacity-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-lg shadow-xl w-full max-w-3xl max-h-[90vh] flex flex-col">
        <div class="p-4 border-b flex justify-between items-center sticky top-0 bg-white z-10">
            <input type="text" id="modal-title-input" class="form-input text-xl font-bold text-gray-800 w-full">
            <button id="close-icon-modal" class="text-gray-400 hover:text-gray-800 text-2xl ml-4">&times;</button>
        </div>
        <div class="p-4 border-b">
             <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-center">
                <div>
                    <h4 class="text-sm font-semibold text-gray-500 mb-2">Warna Terpilih</h4>
                    <div class="flex items-center gap-3">
                        <div id="selected-color-swatch-modal" class="w-10 h-10 rounded-full border-2 border-white shadow-md"></div>
                        <span id="selected-color-name-modal" class="font-semibold capitalize text-lg text-gray-700"></span>
                    </div>
                </div>
                <div>
                    <h4 class="text-sm font-semibold text-gray-500 mb-2">Pilih Warna Baru</h4>
                    <div id="color-palette-modal" class="color-palette"></div>
                </div>
            </div>
        </div>
        <div class="p-4 overflow-y-auto">
            <div id="icon-grid" class="grid grid-cols-6 sm:grid-cols-8 md:grid-cols-10 lg:grid-cols-12 gap-2 text-center mt-4">
            </div>
        </div>
        <div class="p-4 border-t flex justify-end gap-3 sticky bottom-0 bg-white z-10">
            <button type="button" id="cancel-icon-changes" class="px-6 py-2 bg-gray-200 text-gray-800 font-bold rounded-full hover:bg-gray-300">Batal</button>
            <button type="button" id="save-icon-changes" class="px-6 py-2 bg-blue-600 text-white font-bold rounded-full hover:bg-blue-700">Simpan</button>
        </div>
    </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    let formHasChanged = false;

    function confirmLogout() {
        Swal.fire({
            title: 'Konfirmasi Logout', text: "Apakah Anda yakin ingin keluar?", icon: 'warning',
            showCancelButton: true, confirmButtonColor: '#d33', cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Keluar', cancelButtonText: 'Batal'
        }).then((result) => { if (result.isConfirmed) { window.location.href = 'tutup_shift.php'; } });
    }

    function confirmDelete() {
        Swal.fire({
            title: 'Anda Yakin?', text: "Semua data transaksi & Kas akan dihapus permanen. Aksi ini tidak bisa dibatalkan!", icon: 'error',
            showCancelButton: true, confirmButtonColor: '#d33', cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus Semua!', cancelButtonText: 'Batal'
        }).then((result) => { if (result.isConfirmed) { window.location.href = 'hapus_data.php'; } });
    }
    
    function confirmAndGoBack(url) {
        if (formHasChanged) {
            Swal.fire({
                title: 'Tunggu Sebentar 👋!', text: "Anda memiliki perubahan yang belum disimpan. Yakin mau kembali?", icon: 'warning',
                showCancelButton: true, confirmButtonColor: '#ef4444', cancelButtonColor: '#e2e8f0',
                confirmButtonText: 'Ya, Kembali', cancelButtonText: 'Tidak',
                customClass: { popup: 'rounded-2xl', confirmButton: 'font-bold', cancelButton: 'font-bold text-slate-700' }
            }).then((result) => { if (result.isConfirmed) { window.location.href = url; } });
        } else { window.location.href = url; }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const mainContent = document.querySelector('main');
        if(mainContent) {
            mainContent.addEventListener('change', (e) => {
                if (e.target.matches('input, textarea, select')) { formHasChanged = true; }
            });
        }

        const tabs = document.querySelectorAll('.tab-button');
        const contents = document.querySelectorAll('.tab-content');
        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                tabs.forEach(t => t.classList.remove('active'));
                contents.forEach(c => c.classList.remove('active'));
                tab.classList.add('active');
                document.getElementById(tab.dataset.tab).classList.add('active');
            });
        });

        const transactionData = <?php echo json_encode($transaction_data_preview); ?>;
        const formatRupiah = (number) => new Intl.NumberFormat('id-ID').format(number);

        const elementBuilders = {
            thermal: {
                header: (info) => `<div class="header"><h1>${info.nama_toko}</h1><p>${info.alamat_toko}</p><p>${info.telepon_toko}</p></div>`,
                info: (info) => `<div class="info"><div class="info-row"><span>ID:</span><span>#${info.id_transaksi}</span></div><div class="info-row"><span>Tanggal:</span><span>${new Date(info.tanggal_transaksi).toLocaleString('id-ID')}</span></div><div class="info-row"><span>Mitra:</span><span>${info.nama_mitra}</span></div></div>`,
                items: (info) => `<div class="items-table">${info.items.map(item => `<div>${item.nama_barang}</div><div class="info-row"><span>${item.kuantitas} x ${formatRupiah(item.harga_satuan)}</span><span>${formatRupiah(item.total_harga)}</span></div>`).join('')}</div>`,
                total: (info) => `<div class="total-section"><div class="info-row"><span>Total:</span><span>Rp ${formatRupiah(info.total_harga)}</span></div><div class="info-row"><span>Tunai:</span><span>Rp ${formatRupiah(info.uang_pembayaran)}</span></div><div class="info-row"><span>Kembali:</span><span>Rp ${formatRupiah(info.kembalian)}</span></div></div>`,
                footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
            },
            modern: {
                header: (info) => `<div class="header"><h3 class="store-name" style="color: ${info.warna_modern};">${info.nama_toko}</h3><p class="transaction-status">Transaksi Berhasil</p></div>`,
                info: (info) => `<div class="info-group"><div class="info-row"><span class="info-label">Tanggal</span><span class="info-value">${new Date(info.tanggal_transaksi).toLocaleDateString('id-ID')}</span></div><div class="info-row"><span class="info-label">Nama Mitra</span><span class="info-value">${info.nama_mitra}</span></div><div class="info-row"><span class="info-label">ID Transaksi</span><span class="info-value">#${info.id_transaksi}</span></div></div>`,
                items: (info) => `<div class="items-list">${info.items.map(item => `<div class="item-line"><div class="item-name-row"><span class="item-name-label">${item.nama_barang}</span><span class="item-total-price">Rp ${formatRupiah(item.total_harga)}</span></div><div class="item-details-row"><span class="item-qty">${item.kuantitas} kg</span><span class="item-unit-price">Rp ${formatRupiah(item.harga_satuan)}/kg</span></div></div>`).join('')}</div>`,
                total: (info) => `<div class="total-section"><div class="total-row"><span class="total-label">Total Transaksi</span><span class="total-amount-blue" style="color: ${info.warna_modern};">Rp ${formatRupiah(info.total_harga)}</span></div><div class="total-row"><span class="total-label">Uang Pembayaran</span><span class="total-amount">Rp ${formatRupiah(info.uang_pembayaran)}</span></div><div class="total-row"><span class="total-label">Kembalian</span><span class="total-amount">Rp ${formatRupiah(info.kembalian)}</span></div></div>`,
                footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
            },
            nota: {
                header: (info) => `<div class="header" style="background-color: ${info.warna_nota};"><div class="store-info"><h2>${info.nama_toko}</h2><p>${info.alamat_toko}<br>${info.telepon_toko}</p><p class="mt-2">No. Nota: #${info.id_transaksi}</p></div><div class="invoice-title"><h1>NOTA</h1></div></div>`,
                info: (info) => `<div class="details-section"><div class="info-block"><h3>DITERBITKAN UNTUK:</h3><p>${info.nama_mitra}</p></div><div class="info-block text-right"><h3>TANGGAL NOTA:</h3><p>${new Date(info.tanggal_transaksi).toLocaleDateString('id-ID', { year: 'numeric', month: 'long', day: 'numeric' })}</p></div></div>`,
                items: (info) => `<table class="items-table"><thead><tr><th>Deskripsi Barang</th><th>Berat</th><th>Harga/Kg</th><th>Jumlah</th></tr></thead><tbody>${info.items.map(item => `<tr><td>${item.nama_barang}</td><td>${item.kuantitas}</td><td>Rp ${formatRupiah(item.harga_satuan)}</td><td>Rp ${formatRupiah(item.total_harga)}</td></tr>`).join('')}</tbody></table>`,
                total: (info) => `<div class="summary-section"><table><tr><td class="total-label">Subtotal</td><td class="total-amount">Rp ${formatRupiah(info.total_harga)}</td></tr><tr class="grand-total"><td class="total-label">TOTAL</td><td class="total-amount">Rp ${formatRupiah(info.total_harga)}</td></tr></table></div>`,
                footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
            }
        };

        function updatePreview() {
            const info = { ...transactionData,
                nama_toko: document.getElementById('nama_toko').value,
                alamat_toko: document.getElementById('alamat_toko').value,
                telepon_toko: document.getElementById('telepon_toko').value,
                warna_nota: document.getElementById('warna_nota').value,
                warna_modern: document.getElementById('warna_modern').value
            };

            ['thermal', 'modern', 'nota'].forEach(type => {
                const previewEl = document.getElementById(`preview-${type}`);
                if (!previewEl) return;
                
                const structure = Array.from(document.querySelectorAll(`.template-checkbox[data-type="${type}"]`)).map(cb => ({
                    key: cb.name.match(/\[(.*?)\]/)[1],
                    visible: cb.checked
                }));
                const isVisible = (key) => structure.find(item => item.key === key)?.visible ?? false;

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
                previewEl.innerHTML = `<div class="preview-content ${mainClass}">${contentHtml}</div>`;
            });
            scalePreviews();
        }
        
        function scalePreviews() {
            const wrapper = document.querySelector('.preview-wrapper');
            if (!wrapper) return;
            const wrapperWidth = wrapper.offsetWidth - 32; 

            ['thermal', 'modern', 'nota'].forEach(type => {
                const previewContainer = document.getElementById(`preview-${type}`);
                if (!previewContainer) return;
                const content = previewContainer.querySelector('.preview-content');
                if (!content) return;

                content.style.transform = 'scale(1)';
                previewContainer.style.height = 'auto';

                let originalWidth = (type === 'thermal') ? 300 : (type === 'modern') ? 480 : 1123;
                const originalHeight = content.offsetHeight;

                if (wrapperWidth < originalWidth) {
                    const scale = wrapperWidth / originalWidth;
                    content.style.transform = `scale(${scale})`;
                    previewContainer.style.height = `${originalHeight * scale}px`;
                } else {
                    content.style.transform = 'scale(1)';
                    previewContainer.style.height = `${originalHeight}px`;
                }
            });
        }
        
        function toggleLayoutAndPreview() {
            const selectedLayout = document.querySelector('input[name="layout_choice"]:checked').value;
            
            document.querySelectorAll('.layout-content').forEach(el => el.classList.remove('active'));
            document.getElementById(`layout-${selectedLayout}`).classList.add('active');
            
            document.getElementById('warna-nota-wrapper').classList.toggle('hidden', selectedLayout !== 'nota');
            document.getElementById('warna-modern-wrapper').classList.toggle('hidden', selectedLayout !== 'modern');

            document.querySelectorAll('.preview-container').forEach(el => el.classList.add('hidden'));
            document.getElementById(`preview-${selectedLayout}`).classList.remove('hidden');
            
            scalePreviews();
        }

        document.querySelectorAll('#nama_toko, #alamat_toko, #telepon_toko, #warna_nota, #warna_modern').forEach(el => el?.addEventListener('input', updatePreview));
        document.querySelectorAll('.template-checkbox').forEach(cb => cb.addEventListener('change', updatePreview));
        document.querySelectorAll('input[name="layout_choice"]').forEach(radio => radio.addEventListener('change', toggleLayoutAndPreview));
        window.addEventListener('resize', scalePreviews);

        const viewTabs = document.querySelectorAll('.layout-view-tab');
        const viewContents = document.querySelectorAll('.layout-view-content');
        viewTabs.forEach(tab => {
            tab.addEventListener('click', () => {
                viewTabs.forEach(t => t.classList.remove('active'));
                viewContents.forEach(c => c.classList.remove('active'));
                tab.classList.add('active');
                document.getElementById(`view-${tab.dataset.view}`).classList.add('active');
            });
        });

        function initializeSortable(view) {
            const editor = document.getElementById(`dashboard-sections-editor-${view}`);
            if (editor) {
                Sortable.create(editor, {
                    handle: '.handle', animation: 150, ghostClass: 'sortable-ghost',
                    onEnd: () => {
                        const order = Array.from(editor.children).map(item => item.dataset.sectionKey);
                        document.getElementById(`section_order_${view}`).value = order.join(',');
                    }
                });
                document.getElementById(`section_order_${view}`).value = Array.from(editor.children).map(item => item.dataset.sectionKey).join(',');
                
                editor.querySelectorAll('.button-sortable').forEach(buttonEditor => {
                    const sectionKey = buttonEditor.closest('[data-section-key]').dataset.sectionKey;
                    const hiddenInput = document.getElementById(`button_order_${view}_${sectionKey}`);
                    if (hiddenInput) {
                        Sortable.create(buttonEditor, {
                            handle: '.handle', animation: 150, ghostClass: 'sortable-ghost',
                            onEnd: () => {
                                const order = Array.from(buttonEditor.children).map(item => item.dataset.buttonKey);
                                hiddenInput.value = order.join(',');
                            }
                        });
                        hiddenInput.value = Array.from(buttonEditor.children).map(item => item.dataset.buttonKey).join(',');
                    }
                });
            }
        }
        initializeSortable('desktop');
        initializeSortable('mobile');

        function setupCheckboxCards() {
            document.querySelectorAll('.checkbox-card').forEach(card => {
                const checkbox = card.querySelector('input[type="checkbox"]');
                if (checkbox) {
                    const updateState = () => card.classList.toggle('is-checked', checkbox.checked);
                    updateState();
                    checkbox.addEventListener('change', updateState);
                }
            });
        }
        setupCheckboxCards();

        if (document.querySelector('.tab-button.active[data-tab="toko"]')) {
            updatePreview();
            toggleLayoutAndPreview();
        }

        const iconPickerModal = document.getElementById('icon-picker-modal');
        const iconGrid = document.getElementById('icon-grid');
        const closeIconModalBtn = document.getElementById('close-icon-modal');
        const colorPaletteModal = document.getElementById('color-palette-modal');
        const selectedColorSwatch = document.getElementById('selected-color-swatch-modal');
        const selectedColorName = document.getElementById('selected-color-name-modal');
        const saveIconChangesBtn = document.getElementById('save-icon-changes');
        const cancelIconChangesBtn = document.getElementById('cancel-icon-changes');
        const modalTitleInput = document.getElementById('modal-title-input');
        let currentIconButton = null;
        let tempSelectedIcon = null;
        let tempSelectedColor = null;
        let tempSelectedTitle = null;

        const themeColors = {
            'blue': '#3b82f6', 'teal': '#14b8a6', 'green': '#22c55e', 
            'red': '#ef4444', 'purple': '#8b5cf6', 'orange': '#f97316',
            'pink': '#ec4899', 'yellow': '#f59e0b', 'indigo': '#6366f1', 'gray': '#6b7280'
        };
        
        const colorClasses = {
            'blue': { bg: 'bg-blue-100', text: 'text-blue-600' },
            'teal': { bg: 'bg-teal-100', text: 'text-teal-600' },
            'green': { bg: 'bg-green-100', text: 'text-green-600' },
            'red': { bg: 'bg-red-100', text: 'text-red-600' },
            'purple': { bg: 'bg-purple-100', text: 'text-purple-600' },
            'orange': { bg: 'bg-orange-100', text: 'text-orange-600' },
            'pink': { bg: 'bg-pink-100', text: 'text-pink-600' },
            'yellow': { bg: 'bg-yellow-100', text: 'text-yellow-600' },
            'indigo': { bg: 'bg-indigo-100', text: 'text-indigo-600' },
            'gray': { bg: 'bg-gray-100', text: 'text-gray-600' }
        };

        const faIcons = [
            // General & UI
            'fa-info-circle', 'fa-question-circle', 'fa-exclamation-triangle', 'fa-home', 'fa-sync-alt', 'fa-download', 
            'fa-upload', 'fa-cog', 'fa-cogs', 'fa-ellipsis-v', 'fa-calendar-alt', 'fa-clock', 'fa-print', 'fa-search',
            'fa-plus', 'fa-minus', 'fa-pen', 'fa-save', 'fa-times', 'fa-check', 'fa-trash-alt', 'fa-sign-out-alt',
            'fa-chevron-left', 'fa-chevron-right', 'fa-chevron-up', 'fa-chevron-down', 'fa-arrow-left', 'fa-arrow-right',
            'fa-arrow-up', 'fa-arrow-down', 'fa-external-link-alt', 'fa-filter', 'fa-sort', 'fa-grip-vertical',

            // Business & Finance
            'fa-cash-register', 'fa-receipt', 'fa-tags', 'fa-store', 'fa-building', 'fa-briefcase', 'fa-wallet',
            'fa-money-bill-wave', 'fa-credit-card', 'fa-file-invoice-dollar', 'fa-money-check-alt', 'fa-coins', 
            'fa-piggy-bank', 'fa-file-invoice', 'fa-percent', 'fa-balance-scale', 'fa-calculator', 
            'fa-chart-bar', 'fa-chart-pie', 'fa-chart-line', 'fa-hand-holding-usd',

            // Inventory & Items
            'fa-box-open', 'fa-boxes', 'fa-dolly', 'fa-truck', 'fa-archive', 'fa-barcode', 'fa-qrcode', 
            'fa-tag', 'fa-cubes', 'fa-sitemap', 'fa-recycle', 'fa-list-check', 'fa-tasks', 'fa-warehouse', 'fa-truck-loading',
            
            // Users
            'fa-users', 'fa-user', 'fa-user-plus', 'fa-user-friends', 'fa-id-card', 'fa-user-cog',
            'fa-phone', 'fa-envelope', 'fa-map-marker-alt',

            // Others
            'fa-database', 'fa-file-export', 'fa-file-csv', 'fa-history', 'fa-clipboard-list', 'fa-shopping-cart',
            'fa-star', 'fa-heart', 'fa-bell', 'fa-bookmark', 'fa-folder', 'fa-file', 'fa-image', 'fa-video', 'fa-music',
            'fa-gift', 'fa-key', 'fa-lightbulb', 'fa-rocket', 'fa-shopping-bag'
        ];

        function renderIcons() {
            iconGrid.innerHTML = '';
            faIcons.forEach(iconClass => {
                const iconWrapper = document.createElement('div');
                iconWrapper.className = 'p-3 rounded-lg hover:bg-gray-200 cursor-pointer transition-colors';
                iconWrapper.dataset.icon = iconClass;
                if (iconClass === tempSelectedIcon) {
                    iconWrapper.classList.add('selected');
                }
                iconWrapper.innerHTML = `<i class="fas ${iconClass} text-2xl text-gray-700"></i>`;
                iconGrid.appendChild(iconWrapper);
            });
        }

        function renderColorPalette() {
            colorPaletteModal.innerHTML = '';
            for (const colorName in themeColors) {
                const swatch = document.createElement('div');
                swatch.className = 'color-swatch';
                swatch.style.backgroundColor = themeColors[colorName];
                swatch.dataset.color = colorName;
                colorPaletteModal.appendChild(swatch);
            }
        }

        function updateSelectedColorDisplay(colorName) {
            selectedColorSwatch.style.backgroundColor = themeColors[colorName];
            selectedColorName.textContent = colorName;
        }

        document.querySelectorAll('.icon-picker-trigger').forEach(button => {
            button.addEventListener('click', () => {
                currentIconButton = button;
                const iconInput = button.nextElementSibling;
                const colorInput = iconInput.nextElementSibling;
                const titleInput = button.parentElement.querySelector('input[type="hidden"][name*="[title]"]');
                
                tempSelectedIcon = iconInput.value;
                tempSelectedColor = colorInput.value;
                tempSelectedTitle = titleInput.value;
                
                modalTitleInput.value = tempSelectedTitle;
                
                updateSelectedColorDisplay(tempSelectedColor);

                document.querySelectorAll('#color-palette-modal .color-swatch').forEach(sw => {
                    sw.classList.toggle('selected', sw.dataset.color === tempSelectedColor);
                });

                iconPickerModal.classList.remove('hidden');
                renderIcons();
            });
        });

        function closeModal() {
            iconPickerModal.classList.add('hidden');
            tempSelectedIcon = null;
            tempSelectedColor = null;
            tempSelectedTitle = null;
            currentIconButton = null;
        }

        closeIconModalBtn.addEventListener('click', closeModal);
        cancelIconChangesBtn.addEventListener('click', closeModal);
        iconPickerModal.addEventListener('click', (e) => {
            if (e.target === iconPickerModal) {
                closeModal();
            }
        });

        iconGrid.addEventListener('click', (e) => {
            const iconWrapper = e.target.closest('[data-icon]');
            if (iconWrapper) {
                tempSelectedIcon = iconWrapper.dataset.icon;
                document.querySelectorAll('#icon-grid .selected').forEach(el => el.classList.remove('selected'));
                iconWrapper.classList.add('selected');
            }
        });

        colorPaletteModal.addEventListener('click', (e) => {
            const swatch = e.target.closest('.color-swatch');
            if (swatch) {
                tempSelectedColor = swatch.dataset.color;
                updateSelectedColorDisplay(tempSelectedColor);
                document.querySelectorAll('#color-palette-modal .color-swatch').forEach(s => s.classList.remove('selected'));
                swatch.classList.add('selected');
            }
        });
        
        saveIconChangesBtn.addEventListener('click', () => {
            if (currentIconButton && tempSelectedIcon && tempSelectedColor) {
                const iconElement = currentIconButton.querySelector('i');
                const iconInput = currentIconButton.nextElementSibling;
                const colorInput = iconInput.nextElementSibling;
                const titleDisplay = currentIconButton.parentElement.querySelector('.button-title-display');
                const titleInput = currentIconButton.parentElement.querySelector('input[type="hidden"][name*="[title]"]');

                // Update Title
                const newTitle = modalTitleInput.value;
                titleDisplay.textContent = newTitle;
                titleInput.value = newTitle;

                // Update Icon
                const oldIconClass = Array.from(iconElement.classList).find(c => c.startsWith('fa-'));
                if (oldIconClass) iconElement.classList.remove(oldIconClass);
                iconElement.classList.add(tempSelectedIcon);
                iconInput.value = tempSelectedIcon;

                // Update Color
                colorInput.value = tempSelectedColor;
                Object.values(colorClasses).forEach(c => {
                    currentIconButton.classList.remove(c.bg);
                    iconElement.classList.remove(c.text);
                });
                currentIconButton.classList.add(colorClasses[tempSelectedColor].bg);
                iconElement.classList.add(colorClasses[tempSelectedColor].text);

                formHasChanged = true;
                closeModal();
            }
        });

        renderColorPalette();
    });
</script>

</body>
</html>
