<?php
    // =============================================================================
    // FILE: jual_limbah.php
    // DESKRIPSI: Mengelola transaksi penjualan limbah dengan layout responsif.
    // =============================================================================

    session_start();

    if (!isset($_SESSION['id_pengguna'])) {
        header("Location: login.php");
        exit();
    }
    // Atur zona waktu default ke Asia/Jakarta
    date_default_timezone_set('Asia/Jakarta');

    // Mencegah browser menyimpan cache halaman ini
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Cache-control: post-check=0, pre-check=0", false);
    header("Pragma: no-cache");
    
    // Mengaktifkan pelaporan error SQL untuk debugging
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $servername = "localhost";
    $username   = "root";
    $password   = "";
    $dbname     = "kasir";

    try {
        $koneksi = new mysqli($servername, $username, $password, $dbname);
    } catch (mysqli_sql_exception $e) {
        die("Koneksi gagal: " . $e->getMessage());
    }

    // --- Fungsi Helper Saldo ---
    function getSaldoTerakhir($koneksi) {
        $sql = "SELECT saldo_akhir FROM saldo_kas ORDER BY tanggal DESC LIMIT 1";
        $result = $koneksi->query($sql);
        if ($result && $result->num_rows > 0) {
            return (float) $result->fetch_assoc()['saldo_akhir'];
        }
        return 0.0;
    }

    // Mengambil nama pengguna yang sedang login untuk ditampilkan di struk
    $nama_pengguna = 'N/A';
    if (isset($_SESSION['id_pengguna'])) {
        $sql_user = "SELECT username FROM Pengguna WHERE id_pengguna = ?";
        $stmt_user = $koneksi->prepare($sql_user);
        $stmt_user->bind_param("s", $_SESSION['id_pengguna']);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        if ($user_data = $result_user->fetch_assoc()) {
            $nama_pengguna = $user_data['username'];
        }
    }

    $sql_buyers = "SELECT id_pihak, nama FROM Pihak_Lain WHERE id_pihak LIKE 'B%' ORDER BY nama ASC";
    $result_buyers = $koneksi->query($sql_buyers);

    $sql_barang = "SELECT id_barang, nama_barang, stok FROM Barang ORDER BY nama_barang ASC";
    $result_barang = $koneksi->query($sql_barang);

    $sql_kategori = "SELECT id_kategori, nama_kategori FROM kategori_barang ORDER BY nama_kategori ASC";
    $result_kategori = $koneksi->query($sql_kategori);

    $sql_get_settings = "SELECT * FROM pengaturan_toko WHERE id = 1";
    $result_settings = $koneksi->query($sql_get_settings);
    $pengaturan_toko = $result_settings->fetch_assoc();
    
    // Decode template JSON agar bisa dibaca oleh JavaScript
    $pengaturan_toko['template_thermal'] = json_decode($pengaturan_toko['template_thermal'] ?? '[]', true);
    $pengaturan_toko['template_modern'] = json_decode($pengaturan_toko['template_modern'] ?? '[]', true);
    $pengaturan_toko['template_nota'] = json_decode($pengaturan_toko['template_nota'] ?? '[]', true);

    $pesan_sukses = "";
    $pesan_error  = "";
    $data_struk   = null;

    // Cek apakah ada data transaksi dari redirect
    if (isset($_GET['success']) && isset($_SESSION['last_transaction'])) {
        $data_struk = $_SESSION['last_transaction'];
        unset($_SESSION['last_transaction']);
    }

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        if (isset($_POST['action']) && $_POST['action'] == 'jual_limbah') {
            
            $buyer_option = $_POST['buyer_option'] ?? 'pilih';
            $simpan_permanen = isset($_POST['simpan_permanen']);
            $id_pihak        = $_POST['id_pembeli'] ?? null;
            $catatan         = null;
            $tanggal_transaksi = date('Y-m-d H:i:s');
            $items           = json_decode($_POST['items'], true);

            $koneksi->begin_transaction();

            try {
                $nama_pembeli = "";
                if ($buyer_option === 'tambah') {
                    $nama_pembeli_baru = $_POST['nama_pembeli_baru'] ?? '';
                    if ($simpan_permanen && !empty($nama_pembeli_baru)) {
                        $sql_cek_pembeli = "SELECT id_pihak FROM Pihak_Lain WHERE nama = ?";
                        $stmt_cek_pembeli = $koneksi->prepare($sql_cek_pembeli);
                        $stmt_cek_pembeli->bind_param("s", $nama_pembeli_baru);
                        $stmt_cek_pembeli->execute();
                        $result_cek_pembeli = $stmt_cek_pembeli->get_result();

                        if ($result_cek_pembeli->num_rows === 0) {
                            $sql_last_buyer = "SELECT id_pihak FROM Pihak_Lain WHERE id_pihak LIKE 'B%' ORDER BY id_pihak DESC LIMIT 1";
                            $result_last_buyer = $koneksi->query($sql_last_buyer);
                            $new_buyer_id = "B001";
                            if ($result_last_buyer->num_rows > 0) {
                                $last_buyer_id = $result_last_buyer->fetch_assoc()['id_pihak'];
                                $last_num = (int)substr($last_buyer_id, 1);
                                $new_buyer_id = "B" . str_pad($last_num + 1, 3, '0', STR_PAD_LEFT);
                            }
                            $sql_insert_buyer = "INSERT INTO Pihak_Lain (id_pihak, nama) VALUES (?, ?)";
                            $stmt_insert_buyer = $koneksi->prepare($sql_insert_buyer);
                            $stmt_insert_buyer->bind_param("ss", $new_buyer_id, $nama_pembeli_baru);
                            $stmt_insert_buyer->execute();
                            $id_pihak = $new_buyer_id;
                        } else {
                            $id_pihak = $result_cek_pembeli->fetch_assoc()['id_pihak'];
                        }
                        $nama_pembeli = $nama_pembeli_baru;
                    } else {
                        $id_pihak = 'B999';
                        $catatan = $nama_pembeli_baru;
                        $nama_pembeli = $nama_pembeli_baru;
                    }
                } else {
                    $id_pihak = $_POST['id_pembeli'] ?? '';
                    $sql_get_buyer_name = "SELECT nama FROM Pihak_Lain WHERE id_pihak = ?";
                    $stmt_get_buyer_name = $koneksi->prepare($sql_get_buyer_name);
                    $stmt_get_buyer_name->bind_param("s", $id_pihak);
                    $stmt_get_buyer_name->execute();
                    $result_get_buyer_name = $stmt_get_buyer_name->get_result();
                    $nama_pembeli = $result_get_buyer_name->fetch_assoc()['nama'] ?? 'Tidak Diketahui';
                }

                $sql_last_transaksi = "SELECT id_transaksi FROM Transaksi ORDER BY id_transaksi DESC LIMIT 1";
                $result_last_transaksi = $koneksi->query($sql_last_transaksi);
                $last_num = 0;
                if ($result_last_transaksi->num_rows > 0) {
                    $last_transaksi_id = $result_last_transaksi->fetch_assoc()['id_transaksi'];
                    $last_num = (int)substr($last_transaksi_id, 1);
                }
                
                $new_transaksi_id = "";
                $is_unique = false;
                do {
                    $last_num++;
                    $new_transaksi_id = "T" . str_pad($last_num, 3, '0', STR_PAD_LEFT);
                    $sql_check_id = "SELECT id_transaksi FROM Transaksi WHERE id_transaksi = ?";
                    $stmt_check_id = $koneksi->prepare($sql_check_id);
                    $stmt_check_id->bind_param("s", $new_transaksi_id);
                    $stmt_check_id->execute();
                    $result_check_id = $stmt_check_id->get_result();
                    if ($result_check_id->num_rows === 0) {
                        $is_unique = true;
                    }
                } while (!$is_unique);

                $sql_transaksi = "INSERT INTO Transaksi (id_transaksi, jenis_transaksi, tanggal_transaksi, id_pengguna, id_pihak, catatan) VALUES (?, 'Jual', ?, ?, ?, ?)";
                $stmt_transaksi = $koneksi->prepare($sql_transaksi);
                $stmt_transaksi->bind_param("sssss", $new_transaksi_id, $tanggal_transaksi, $_SESSION['id_pengguna'], $id_pihak, $catatan);
                $stmt_transaksi->execute();

                $total_harga_transaksi = 0;
                $items_struk = [];

                foreach ($items as $item) {
                    $id_barang = $item['id_barang'];
                    $nama_barang = $item['nama_barang'];
                    $kuantitas = $item['kuantitas'];
                    $harga_satuan = $item['harga_satuan'];
                    $total_harga_item = $kuantitas * $harga_satuan;
                    $total_harga_transaksi += $total_harga_item;

                    $sql_detail = "INSERT INTO Detail_Transaksi (id_transaksi, id_barang, kuantitas, harga_satuan) VALUES (?, ?, ?, ?)";
                    $stmt_detail = $koneksi->prepare($sql_detail);
                    $stmt_detail->bind_param("ssdd", $new_transaksi_id, $id_barang, $kuantitas, $harga_satuan);
                    $stmt_detail->execute();

                    $sql_update_stok = "UPDATE Barang SET stok = stok - ? WHERE id_barang = ?";
                    $stmt_update_stok = $koneksi->prepare($sql_update_stok);
                    $stmt_update_stok->bind_param("ds", $kuantitas, $id_barang);
                    $stmt_update_stok->execute();
                    
                    $items_struk[] = [
                        'nama_barang' => $nama_barang,
                        'kuantitas'   => $kuantitas,
                        'harga_satuan'=> $harga_satuan,
                        'total_harga' => $total_harga_item
                    ];
                }

                $sql_update_total = "UPDATE Transaksi SET total_harga_transaksi = ? WHERE id_transaksi = ?";
                $stmt_update_total = $koneksi->prepare($sql_update_total);
                $stmt_update_total->bind_param("ds", $total_harga_transaksi, $new_transaksi_id);
                $stmt_update_total->execute();

                // ==> [PERUBAHAN] Mencatat pemasukan ke dalam tabel saldo_kas
                $saldo_terakhir = getSaldoTerakhir($koneksi);
                $saldo_baru = $saldo_terakhir + $total_harga_transaksi;
                $keterangan_pemasukan = "Penjualan Transaksi #" . $new_transaksi_id;

                $sql_kas = "INSERT INTO saldo_kas (tanggal, keterangan, jenis, jumlah, saldo_akhir) VALUES (?, ?, 'Masuk', ?, ?)";
                $stmt_kas = $koneksi->prepare($sql_kas);
                $stmt_kas->bind_param("ssdd", $tanggal_transaksi, $keterangan_pemasukan, $total_harga_transaksi, $saldo_baru);
                $stmt_kas->execute();
                // <== [AKHIR PERUBAHAN]

                $koneksi->commit();
                
                $data_struk = [
                    'id_transaksi'    => $new_transaksi_id,
                    'tanggal_transaksi' => $tanggal_transaksi,
                    'nama_pembeli'   => $nama_pembeli,
                    'items'           => $items_struk,
                    'total_harga'     => $total_harga_transaksi,
                    'uang_pembayaran' => $total_harga_transaksi,
                    'kembalian'       => 0,
                    'nama_pengguna'   => $nama_pengguna
                ];

                $_SESSION['last_transaction'] = $data_struk;
                header("Location: jual_limbah.php?success=1");
                exit();
                
            } catch (Exception $e) {
                $koneksi->rollback();
                $pesan_error = "Transaksi gagal: " . $e->getMessage();
            }
        }
    }
    $koneksi->close();

    $toast_script = '';
    if (!empty($pesan_error)) {
        $toast_script = "<script>document.addEventListener('DOMContentLoaded', () => showToast('" . addslashes($pesan_error) . "', 'error'));</script>";
    }
    ?>

    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Jual Limbah</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
        <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
        
        <style>
            body { font-family: 'Poppins', sans-serif; background-color: #f0f4f8; }
            .modal-overlay { opacity: 0; visibility: hidden; transition: opacity 0.4s ease, visibility 0.4s ease; }
            .modal-overlay.open { opacity: 1; visibility: visible; }
            .modal-card { transform: scale(0.9); transition: transform 0.4s ease; }
            .modal-overlay.open .modal-card { transform: scale(1); }
            .toggle-details-btn i.rotate-180 { transform: rotate(180deg); }
            #toast-notification { transition: opacity 0.3s, transform 0.3s; }
            #toast-notification.show { opacity: 1; transform: translateX(0); }
            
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
            
            /* Sembunyikan panah pada input number */
            input[type=number]::-webkit-inner-spin-button, 
            input[type=number]::-webkit-outer-spin-button { 
              -webkit-appearance: none; 
              margin: 0; 
            }
            input[type=number] {
              -moz-appearance: textfield;
            }

            /* Perbaikan untuk Tampilan Responsif */
            @media (max-width: 768px) {
                .responsive-table thead { display: none; }
                .modal-card { max-height: 90vh; overflow-y: auto; }
            }
        </style>
        <script>
            const strukData = <?php echo json_encode($data_struk); ?>;
            const pengaturanToko = <?php echo json_encode($pengaturan_toko); ?>;
        </script>
    </head>
    <body class="p-4 sm:p-6 md:p-8">

    <!-- Toast Notification -->
    <div id="toast-notification" class="fixed top-5 right-5 z-[100] flex items-center w-full max-w-xs p-4 space-x-3 text-gray-500 bg-white rounded-xl shadow-lg opacity-0 transform translate-x-10">
        <div id="toast-icon" class="text-2xl w-12 h-12 flex items-center justify-center rounded-xl"></div>
        <div class="flex-1">
            <div id="toast-title" class="font-bold text-gray-800"></div>
            <div class="text-sm font-normal" id="toast-message"></div>
        </div>
    </div>

    <!-- Modal Transaksi Berhasil -->
    <div id="modal-transaksi-berhasil" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
        <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
            <button id="modal-tutup" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times text-xl"></i>
            </button>
            <div class="w-20 h-20 bg-green-100 rounded-full mx-auto flex items-center justify-center mb-4">
                <span class="text-5xl">🎉</span>
            </div>
            <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-2">Transaksi Berhasil!</h3>
            <p class="text-gray-700 mb-8">Penjualan Anda telah berhasil dicatat.</p>
            <div class="flex flex-col gap-4">
                <button type="button" id="modal-cetak-struk" class="px-6 py-3 bg-sky-600 text-white font-bold rounded-full hover:bg-sky-700 transition-colors">Cetak Struk</button>
                <button type="button" id="modal-unduh-bukti" class="px-6 py-3 bg-blue-600 text-white font-bold rounded-full hover:bg-blue-700 transition-colors">Unduh Bukti</button>
            </div>
        </div>
    </div>

    <!-- Modal Opsi Unduh -->
    <div id="modal-opsi-unduh" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
        <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
             <button id="modal-close-unduh-x" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times text-xl"></i>
            </button>
            <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">Pilih Format Unduhan</h3>
            <div class="flex flex-col gap-4 mt-8">
                <button type="button" id="modal-download-struk" class="px-6 py-3 bg-blue-600 text-white font-bold rounded-full hover:bg-blue-700 transition-colors">Unduh Struk (PNG)</button>
                <button type="button" id="modal-download-nota" class="px-6 py-3 bg-indigo-600 text-white font-bold rounded-full hover:bg-indigo-700 transition-colors">Unduh Nota (PNG)</button>
            </div>
        </div>
    </div>


    <!-- Modal Opsi Cetak -->
    <div id="modal-opsi-cetak" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
        <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-sm text-center relative">
            <button id="modal-close-print-x" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times text-xl"></i>
            </button>
            <div id="modal-content-print">
                <h3 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">Pratinjau Struk Termal</h3>
                <p class="text-gray-700 mb-4">Pastikan terhubung dengan printer termal Anda.</p>
                <div class="print-preview-container mb-4">
                    <div id="print-preview-area"></div>
                </div>
                <button type="button" id="modal-print-button" class="w-full px-6 py-3 bg-green-600 text-white font-bold rounded-full hover:bg-green-700 transition-colors">Cetak Struk</button>
            </div>
        </div>
    </div>

    <div class="container mx-auto max-w-10xl bg-white p-4 sm:p-6 lg:p-10 rounded-2xl shadow-lg">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 sm:mb-8 pb-4 border-b ">
        <h2 class="text-3xl sm:text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-emerald-500 to-emerald-700 mb-4 sm:mb-0">
            Penjualan
        </h2>
        <div class="flex gap-2">
            <a href="riwayat.php" class="inline-flex items-center gap-2 px-5 py-2 sm:px-6 sm:py-3 bg-green-600 text-white font-bold rounded-full shadow-lg hover:bg-indigo-700 transition-all text-sm sm:text-base">
                <i class="fas fa-history"></i>
                <span class="hidden sm:inline">Riwayat</span>
            </a>
            <a href="dashboard.php" class="inline-flex items-center gap-2 px-5 py-2 sm:px-6 sm:py-3 bg-gray-700 text-white font-bold rounded-full shadow-lg hover:bg-gray-800 transition-all text-sm sm:text-base">
                <i class="fas fa-arrow-left"></i>
                <span class="hidden sm:inline">Dashboard</span>
            </a>
        </div>
        </div>

        <form id="purchase-form" method="POST" action="">
            <input type="hidden" name="action" value="jual_limbah">
            <input type="hidden" name="items" id="items-json-input">

            <div class="p-4 sm:p-6 bg-slate-50 rounded-2xl border border-slate-200 shadow-sm mb-8">
                <div class="form-group">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Opsi Pembeli</label>
                    <div class="flex flex-col sm:flex-row gap-4 sm:gap-6 mb-4">
                        <label class="inline-flex items-center cursor-pointer p-3 rounded-lg hover:bg-slate-100 transition-colors">
                            <input type="radio" name="buyer_option" value="pilih" checked class="form-radio text-indigo-600 h-5 w-5">
                            <span class="ml-2 text-gray-700 font-medium">Pilih Pembeli</span>
                        </label>
                        <label class="inline-flex items-center cursor-pointer p-3 rounded-lg hover:bg-slate-100 transition-colors">
                            <input type="radio" name="buyer_option" value="tambah" class="form-radio text-indigo-600 h-5 w-5">
                            <span class="ml-2 text-gray-700 font-medium">Tambah Pembeli Baru</span>
                        </label>
                    </div>
                </div>
                
                <div id="pilihPembeliInput" class="form-group">
                    <label for="id_pembeli" class="block text-sm font-medium text-gray-700 mb-1">Pembeli</label>
                    <select id="id_pembeli" name="id_pembeli" class="block w-full ml-2 text-gray-700 font-medium rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 px-3 py-2">
                        <option value="">Pilih Pembeli</option>
                        <?php 
                        $result_buyers->data_seek(0);
                        while($row = $result_buyers->fetch_assoc()) {
                            echo "<option value='" . htmlspecialchars($row['id_pihak']) . "'>" . htmlspecialchars($row['nama']) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                
                <div id="tambahPembeliInput" class="form-group hidden">
                    <label for="nama_pembeli_baru" class="block text-sm font-medium text-gray-700 mb-1">Nama Pembeli Baru</label>
                    <input type="text" id="nama_pembeli_baru" name="nama_pembeli_baru" class="block w-full ml-2 text-gray-700 font-medium rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 px-3 py-2" placeholder="Contoh: PT. Sejahtera">
                    <div class="mt-4">
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="simpan_permanen" value="1" class="form-checkbox text-indigo-600 h-5 w-5 rounded">
                            <span class="ml-2 text-gray-700 text-sm font-medium">Simpan sebagai Pembeli Tetap</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="p-4 sm:p-6 bg-slate-50 rounded-2xl border border-slate-200 shadow-sm mb-8">
                <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-6">Keranjang Penjualan</h3>
                <div class="w-full overflow-x-auto">
                    <table class="w-full responsive-table">
                        <thead class="bg-slate-100">
                            <tr class="text-left font-semibold text-gray-600 uppercase text-sm">
                                <th class="w-5/12 px-4 py-3 sm:px-6 sm:py-4">Nama Barang</th>
                                <th class="w-3/12 px-4 py-3 sm:px-6 sm:py-4">Berat (Kg)</th>
                                <th class="w-2/12 px-4 py-3 sm:px-6 sm:py-4">Harga Satuan</th>
                                <th class="w-2/12 px-4 py-3 sm:px-6 sm:py-4">Total Harga</th>
                                <th class="px-4 py-3 sm:px-6 sm:py-4"></th>
                            </tr>
                        </thead>
                        <tbody id="items-container">
                        </tbody>
                    </table>
                </div>
                
                <div class="flex flex-col sm:flex-row gap-4 mt-6">
                    <button type="button" id="add-item-btn" class="flex items-center justify-center gap-2 w-full sm:w-auto px-6 py-3 bg-blue-100 text-blue-700 font-bold rounded-full hover:bg-blue-200 transition-colors">
                        <i class="fas fa-plus"></i>
                        <span>Keranjang</span>
                    </button>
                </div>
            </div>

            <div class="p-4 sm:p-6 bg-slate-50 rounded-2xl border border-slate-200 shadow-sm mt-8">
                <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-6">Ringkasan Pembayaran</h3>
                <div class="flex flex-col md:items-end w-full gap-4">
                    <div class="w-full">
                        <p class="text-lg font-bold text-gray-800">Total Transaksi:</p>
                        <p class="text-2xl sm:text-3xl font-extrabold text-indigo-600 mt-1">Rp <span id="total-transaksi">0</span></p>
                    </div>
                </div>
            </div>
            
            <div class="flex flex-col sm:flex-row sm:justify-end gap-4 mt-8">
                <button type="submit" id="simpan-transaksi-btn" class="inline-flex items-center justify-center gap-2 px-8 sm:px-10 py-3 sm:py-4 bg-gradient-to-r from-emerald-500 to-teal-500 text-white font-bold rounded-full shadow-lg hover:from-emerald-600 hover:to-teal-600 transition-all">
                <input type="hidden" name="total_transaksi" id="totalTransaksiInput">
                    <i class="fas fa-save"></i>
                    <span>Simpan Transaksi</span>
                </button>
            </div>
        </form>
    </div>

    <div id="add-item-modal" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
        <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 sm:p-8 w-full max-w-2xl">
            <h3 class="text-2xl sm:text-3xl font-bold text-gray-900 mb-8 text-center">Keranjang</h3>
            <form id="add-item-form">
                <div class="mb-6 border-b border-gray-200">
                    <nav class="-mb-px flex gap-6" aria-label="Tabs">
                        <button type="button" data-tab="pilih-barang-tab" class="tab-button shrink-0 border-b-2 border-indigo-500 px-1 py-4 text-sm font-medium text-indigo-600">Pilih Barang</button>
                    </nav>
                </div>

                <div id="pilih-barang-tab" class="tab-content">
                    <div class="mb-4">
                        <label for="modal-id-barang" class="block text-sm font-medium text-gray-700 mb-1">Barang</label>
                        <select id="modal-id-barang" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-base p-3">
                            <option value="">Pilih Barang</option>
                            <?php 
                            $result_barang->data_seek(0);
                            while($row = $result_barang->fetch_assoc()) {
                                echo "<option value='" . htmlspecialchars($row['id_barang']) . "' data-stok='" . htmlspecialchars($row['stok']) . "'>" . htmlspecialchars($row['nama_barang']) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-6">
                    <div>
                        <label for="modal-kuantitas" class="block text-sm font-medium text-gray-700 mb-1">Berat (Kg)</label>
                        <input type="number" id="modal-kuantitas" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-base p-3" placeholder="0.0" step="any">
                    </div>
                    <div>
                        <label for="modal-harga-satuan" class="block text-sm font-medium text-gray-700 mb-1">Harga Satuan (Rp)</label>
                        <input type="text" id="modal-harga-satuan" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-base p-3" placeholder="0">
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row justify-end gap-4 mt-8">
                    <button type="button" id="batal-tambah-item" class="px-8 py-3 sm:py-4 bg-gray-200 text-gray-800 font-bold rounded-full hover:bg-gray-300 transition-colors">Batal</button>
                    <button type="submit" class="px-8 py-3 sm:py-4 bg-gradient-to-r from-emerald-500 to-teal-500 text-white font-bold rounded-full hover:from-emerald-600 hover:to-teal-600 transition-colors">Tambahkan</button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="receipt-render-area" class="hidden fixed top-0 left-[-9999px]"></div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            let cartItems = [];
            const elements = {
                purchaseForm: document.getElementById('purchase-form'),
                buyerOptionRadios: document.querySelectorAll('input[name="buyer_option"]'),
                pilihPembeliInput: document.getElementById('pilihPembeliInput'),
                tambahPembeliInput: document.getElementById('tambahPembeliInput'),
                itemsContainer: document.getElementById('items-container'),
                addItemBtn: document.getElementById('add-item-btn'),
                totalTransaksiElement: document.getElementById('total-transaksi'),
                itemsJsonInput: document.getElementById('items-json-input'),
                addItemModal: document.getElementById('add-item-modal'),
                addItemForm: document.getElementById('add-item-form'),
                pilihBarangTab: document.getElementById('pilih-barang-tab'),
                modalIdBarang: document.getElementById('modal-id-barang'),
                modalKuantitas: document.getElementById('modal-kuantitas'),
                modalHargaSatuan: document.getElementById('modal-harga-satuan'),
                batalTambahItem: document.getElementById('batal-tambah-item'),
                successModal: document.getElementById('modal-transaksi-berhasil'),
                modalTutup: document.getElementById('modal-tutup'),
                receiptRenderArea: document.getElementById('receipt-render-area'),
                printModal: document.getElementById('modal-opsi-cetak'),
                printPreviewArea: document.getElementById('print-preview-area'),
                printModalButton: document.getElementById('modal-print-button'),
                printModalClose: document.getElementById('modal-close-print-x'),
                simpanBtn: document.getElementById('simpan-transaksi-btn'),
                modalCetakStruk: document.getElementById('modal-cetak-struk'),
                modalUnduhBukti: document.getElementById('modal-unduh-bukti'),
                opsiUnduhModal: document.getElementById('modal-opsi-unduh'),
                modalCloseUnduhX: document.getElementById('modal-close-unduh-x'),
                modalDownloadStruk: document.getElementById('modal-download-struk'),
                modalDownloadNota: document.getElementById('modal-download-nota'),
            };

            const formatCurrency = (amount, prefix = '') => new Intl.NumberFormat('id-ID').format(Math.round(amount) || 0);
            const unformatCurrency = (formattedAmount) => parseInt(String(formattedAmount).replace(/[^0-9]/g, ''), 10) || 0;
            const toggleModal = (open, modalId) => document.getElementById(modalId).classList.toggle('open', open);
            
            const formatInputPrice = (input) => {
                let value = input.value.replace(/[^0-9]/g, '');
                input.value = value ? new Intl.NumberFormat('id-ID').format(value) : '';
            };

            function showToast(message, type = 'success') {
                const toast = document.getElementById('toast-notification');
                const toastIcon = document.getElementById('toast-icon');
                const toastTitle = document.getElementById('toast-title');
                const toastMessage = document.getElementById('toast-message');

                toastMessage.textContent = message;
                toastIcon.className = 'text-2xl w-12 h-12 flex items-center justify-center rounded-xl'; // Reset classes

                if (type === 'success') {
                    toastIcon.classList.add('bg-green-100');
                    toastIcon.innerHTML = '🎉';
                    toastTitle.textContent = 'Berhasil!';
                    toastTitle.className = 'font-bold text-green-800';
                } else {
                    toastIcon.classList.add('bg-red-100');
                    toastIcon.innerHTML = '😥';
                    toastTitle.textContent = 'Gagal!';
                    toastTitle.className = 'font-bold text-red-800';
                }

                toast.classList.add('show');

                setTimeout(() => {
                    toast.classList.remove('show');
                }, 4000); // Hide after 4 seconds
            }

            function updateTotals() {
                const total = cartItems.reduce((sum, item) => sum + (item.kuantitas * item.harga_satuan), 0);
                elements.totalTransaksiElement.textContent = formatCurrency(total, '');
                elements.itemsJsonInput.value = JSON.stringify(cartItems);
            }

            function renderCart() {
                elements.itemsContainer.innerHTML = cartItems.length === 0 
                ? `<tr><td colspan="5" class="text-center py-4 text-gray-400">Keranjang kosong.</td></tr>` 
                : cartItems.map((item, index) => `
                    <!-- Mobile View -->
                    <tr class="md:hidden bg-white border-b">
                        <td colspan="5" class="p-4">
                            <div class="flex justify-between items-center">
                                <div>
                                    <p class="font-bold text-gray-800">${item.nama_barang}</p>
                                    <p class="text-sm text-gray-500">Berat: ${item.kuantitas} Kg</p>
                                </div>
                                <button type="button" data-index="${index}" class="toggle-details-btn text-indigo-600 p-2"><i class="fas fa-chevron-down transition-transform"></i></button>
                            </div>
                            <div class="item-details mt-3 pt-3 border-t border-gray-200" style="display: none;">
                                <div class="flex justify-between text-sm mb-1">
                                    <span class="text-gray-600">Harga Satuan</span>
                                    <span class="font-medium">Rp ${formatCurrency(item.harga_satuan)}</span>
                                </div>
                                <div class="flex justify-between text-sm mb-3">
                                    <span class="text-gray-600">Total Harga</span>
                                    <span class="font-bold text-gray-800">Rp ${formatCurrency(item.kuantitas * item.harga_satuan)}</span>
                                </div>
                                <div class="flex justify-end">
                                     <button type="button" data-index="${index}" class="remove-item-btn text-red-500 hover:text-red-700 text-sm font-medium flex items-center gap-1">
                                        <i class="fas fa-trash-alt"></i> Hapus
                                    </button>
                                </div>
                            </div>
                        </td>
                    </tr>

                    <!-- Desktop View -->
                    <tr class="hidden md:table-row item-row bg-white border-b hover:bg-gray-50">
                        <td data-label="Nama Barang" class="px-6 py-4 font-medium text-gray-900 w-5/12">${item.nama_barang}</td>
                        <td data-label="Berat (Kg)" class="px-6 py-4 w-3/12">${item.kuantitas}</td>
                        <td data-label="Harga Satuan" class="px-6 py-4 w-2/12">Rp ${formatCurrency(item.harga_satuan)}</td>
                        <td data-label="Total Harga" class="px-6 py-4 font-semibold w-2/12">Rp ${formatCurrency(item.kuantitas * item.harga_satuan)}</td>
                        <td data-label="Aksi" class="px-6 py-4 text-center">
                            <button type="button" data-index="${index}" class="remove-item-btn text-red-500 hover:text-red-700"><i class="fas fa-trash-alt"></i></button>
                        </td>
                    </tr>
                `).join('');
            }

            function handleAddItem(event) {
                event.preventDefault();
                const selectedOption = elements.modalIdBarang.options[elements.modalIdBarang.selectedIndex];
                
                let itemData = {
                    id_barang: elements.modalIdBarang.value,
                    nama_barang: selectedOption.text,
                    kuantitas: parseFloat(elements.modalKuantitas.value) || 0,
                    harga_satuan: unformatCurrency(elements.modalHargaSatuan.value)
                };

                if (!itemData.id_barang) { showToast('Silakan pilih barang.', 'error'); return; }
                if (itemData.kuantitas <= 0) { showToast('Berat harus lebih dari 0.', 'error'); return; }
                if (itemData.harga_satuan <= 0) { showToast('Harga satuan harus lebih dari 0.', 'error'); return; }

                cartItems.push(itemData);
                renderCart();
                updateTotals();
                toggleModal(false, 'add-item-modal');
                elements.addItemForm.reset();
            }

            function handleFormSubmit(event) {
                const buyerOption = document.querySelector('input[name="buyer_option"]:checked').value;
                const idBuyer = document.getElementById('id_pembeli').value;
                const namaBuyerBaru = document.getElementById('nama_pembeli_baru').value.trim();
                if ((buyerOption === 'pilih' && !idBuyer) || (buyerOption === 'tambah' && !namaBuyerBaru)) {
                    event.preventDefault(); showToast('Pembeli wajib diisi.', 'error'); return;
                }
                if (cartItems.length === 0) {
                    event.preventDefault(); showToast('Keranjang penjualan tidak boleh kosong.', 'error'); return;
                }
            }
            
            function getReceiptHTML(data, type) {
                const templateConfig = pengaturanToko[`template_${type}`] || [];
                const isVisible = (key) => templateConfig.find(item => item.key === key)?.visible ?? false;
                
                const info = { ...data, ...pengaturanToko, nama_mitra: data.nama_pembeli };
                
                const elementBuilders = {
                    thermal: {
                        header: (info) => `<div class="header"><h1>${info.nama_toko}</h1><p>${info.alamat_toko}</p><p>${info.telepon_toko}</p></div>`,
                        info: (info) => `<div class="info"><div class="info-row"><span>ID:</span><span>#${info.id_transaksi}</span></div><div class="info-row"><span>Tanggal:</span><span>${new Date(info.tanggal_transaksi).toLocaleString('id-ID')}</span></div><div class="info-row"><span>Kasir:</span><span>${info.nama_pengguna}</span></div><div class="info-row"><span>Mitra:</span><span>${info.nama_mitra}</span></div></div>`,
                        items: (info) => `<div class="items-table">${info.items.map(item => `<div>${item.nama_barang}</div><div class="info-row"><span>${item.kuantitas} x ${formatCurrency(item.harga_satuan)}</span><span>${formatCurrency(item.total_harga)}</span></div>`).join('')}</div>`,
                        total: (info) => `<div class="total-section"><div class="info-row"><span>Total:</span><span>Rp ${formatCurrency(info.total_harga)}</span></div></div>`,
                        footer: (info) => `<div class="footer"><p>© 2025 BUATin. All Rights Reserved.</p></div>`
                    },
                    modern: {
                        header: (info) => `<div class="header"><h1 class="store-name" style="color: ${info.warna_modern};">${info.nama_toko}</h1><p class="transaction-status">Transaksi Berhasil</p></div>`,
                        info: (info) => `<div class="info-group"><div class="info-row"><span class="info-label">Tanggal</span><span class="info-value">${new Date(info.tanggal_transaksi).toLocaleDateString('id-ID')}</span></div><div class="info-row"><span class="info-label">Nama Mitra</span><span class="info-value">${info.nama_mitra}</span></div><div class="info-row"><span class="info-label">ID Transaksi</span><span class="info-value">#${info.id_transaksi}</span></div></div>`,
                        items: (info) => `<div class="items-list">${info.items.map(item => `<div class="item-line"><div class="item-name-row"><span class="item-name-label">${item.nama_barang}</span><span class="item-total-price">Rp ${formatCurrency(item.total_harga)}</span></div><div class="item-details-row"><span class="item-qty">${item.kuantitas} kg</span><span class="item-unit-price">Rp ${formatCurrency(item.harga_satuan)}/kg</span></div></div>`).join('')}</div>`,
                        total: (info) => `<div class="total-section"><div class="total-row"><span class="total-label">Total Transaksi</span><span class="total-amount-blue" style="color: ${info.warna_modern};">Rp ${formatCurrency(info.total_harga)}</span></div></div>`,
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
                    showToast('Gagal membuat PNG. Silakan coba lagi.', 'error');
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
                `);
                printWindow.document.write('</style></head><body>');
                printWindow.document.write(html);
                printWindow.document.write('</body></html>');
                printWindow.document.close();
                printWindow.focus();
                printWindow.print();
            }

            elements.addItemBtn.addEventListener('click', () => toggleModal(true, 'add-item-modal'));
            elements.batalTambahItem.addEventListener('click', () => toggleModal(false, 'add-item-modal'));
            elements.addItemForm.addEventListener('submit', handleAddItem);
            elements.purchaseForm.addEventListener('submit', handleFormSubmit);
            elements.modalHargaSatuan.addEventListener('input', () => formatInputPrice(elements.modalHargaSatuan));
            
            elements.itemsContainer.addEventListener('click', (e) => {
                const removeBtn = e.target.closest('.remove-item-btn');
                if (removeBtn) {
                    const index = removeBtn.dataset.index;
                    cartItems.splice(index, 1);
                    renderCart();
                    updateTotals();
                    return;
                }

                const toggleBtn = e.target.closest('.toggle-details-btn');
                if (toggleBtn) {
                    const detailsDiv = toggleBtn.parentElement.nextElementSibling;
                    const icon = toggleBtn.querySelector('i');
                    
                    if (detailsDiv.style.display === 'none') {
                        detailsDiv.style.display = 'block';
                        icon.classList.add('rotate-180');
                    } else {
                        detailsDiv.style.display = 'none';
                        icon.classList.remove('rotate-180');
                    }
                }
            });

            // Show success modal automatically if transaction data is available
            if (strukData) {
                toggleModal(true, 'modal-transaksi-berhasil');
                
                elements.modalCetakStruk.addEventListener('click', () => {
                    if (!strukData) return;
                    const printHtml = getReceiptHTML(strukData, 'thermal');
                    elements.printPreviewArea.innerHTML = printHtml;
                    toggleModal(false, 'modal-transaksi-berhasil');
                    toggleModal(true, 'modal-opsi-cetak');
                });

                elements.modalUnduhBukti.addEventListener('click', () => {
                    toggleModal(false, 'modal-transaksi-berhasil');
                    toggleModal(true, 'modal-opsi-unduh');
                });
                
                elements.modalDownloadStruk.addEventListener('click', (event) => {
                    elements.receiptRenderArea.innerHTML = getReceiptHTML(strukData, 'modern');
                    downloadAsImage('receipt-render-area', `struk-${strukData.id_transaksi}.png`, event);
                });
                
                elements.modalDownloadNota.addEventListener('click', (event) => {
                    elements.receiptRenderArea.innerHTML = getReceiptHTML(strukData, 'nota');
                    downloadAsImage('receipt-render-area', `nota-${strukData.id_transaksi}.png`, event);
                });
                
                elements.modalTutup.addEventListener('click', () => {
                    toggleModal(false, 'modal-transaksi-berhasil');
                    window.location.href = 'jual_limbah.php';
                });

                elements.modalCloseUnduhX.addEventListener('click', () => {
                    toggleModal(false, 'modal-opsi-unduh');
                });

                elements.printModalButton.addEventListener('click', () => {
                    if (!strukData) return;
                    const printHtml = getReceiptHTML(strukData, 'thermal');
                    printReceipt(printHtml);
                    toggleModal(false, 'modal-opsi-cetak');
                });

                elements.printModalClose.addEventListener('click', () => {
                    toggleModal(false, 'modal-opsi-cetak');
                });
            }

            renderCart();
            updateTotals();
            elements.buyerOptionRadios.forEach(radio => {
                radio.addEventListener('change', (e) => {
                    elements.pilihPembeliInput.classList.toggle('hidden', e.target.value !== 'pilih');
                    elements.tambahPembeliInput.classList.toggle('hidden', e.target.value !== 'tambah');
                });
            });
        });
    </script>
    <?php echo $toast_script; ?>
    </body>
    </html>
