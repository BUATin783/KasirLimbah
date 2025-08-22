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

// --- Mengambil Hak Akses Pengguna ---
$hak_akses_pengguna = '';
if (isset($_SESSION['id_pengguna'])) {
    $stmt_hak_akses = $koneksi->prepare("SELECT hak_akses FROM Pengguna WHERE id_pengguna = ?");
    $stmt_hak_akses->bind_param("s", $_SESSION['id_pengguna']);
    $stmt_hak_akses->execute();
    $result_hak_akses = $stmt_hak_akses->get_result();
    if ($user_data = $result_hak_akses->fetch_assoc()) {
        $hak_akses_pengguna = $user_data['hak_akses'];
    }
    $stmt_hak_akses->close();
}


// --- Bagian 2: Memproses Aksi (Tambah, Edit, & Hapus) ---

// Proses Hapus (via GET)
if ($_SERVER["REQUEST_METHOD"] == "GET" && isset($_GET['action'])) {
    // Hanya admin yang bisa menghapus
    if ($hak_akses_pengguna !== 'admin') {
        header("Location: data_barang.php?status=error&message=" . urlencode("Anda tidak memiliki izin untuk melakukan aksi ini."));
        exit();
    }

    $action = $_GET['action'];

    // Hapus Barang dengan Logika Penggabungan Stok & Pemindahan Transaksi
    if ($action === 'delete_barang' && isset($_GET['id'])) {
        $id_barang_to_delete = $_GET['id'];
        
        $koneksi->begin_transaction();
        try {
            // 1. Ambil nama dan stok barang yang akan dihapus
            $stmt_get = $koneksi->prepare("SELECT nama_barang, stok FROM Barang WHERE id_barang = ?");
            $stmt_get->bind_param("s", $id_barang_to_delete);
            $stmt_get->execute();
            $result_get = $stmt_get->get_result();
            if ($result_get->num_rows === 0) {
                throw new Exception("Barang tidak ditemukan.");
            }
            $barang_to_delete = $result_get->fetch_assoc();
            $nama_barang_to_delete = $barang_to_delete['nama_barang'];
            $stok_to_transfer = $barang_to_delete['stok'];
            $stmt_get->close();

            // 2. Cari barang lain dengan nama yang sama (case-insensitive) tapi ID berbeda
            $stmt_find_duplicate = $koneksi->prepare("SELECT id_barang FROM Barang WHERE LOWER(nama_barang) = LOWER(?) AND id_barang != ? LIMIT 1");
            $stmt_find_duplicate->bind_param("ss", $nama_barang_to_delete, $id_barang_to_delete);
            $stmt_find_duplicate->execute();
            $result_duplicate = $stmt_find_duplicate->get_result();
            
            if ($result_duplicate->num_rows > 0) {
                // JIKA ADA DUPLIKAT: Pindahkan transaksi & stok
                $duplicate_barang = $result_duplicate->fetch_assoc();
                $id_barang_tujuan = $duplicate_barang['id_barang'];
                $stmt_find_duplicate->close();

                // 3a. Pindahkan semua riwayat transaksi ke barang tujuan
                $stmt_move_transaksi = $koneksi->prepare("UPDATE detail_transaksi SET id_barang = ? WHERE id_barang = ?");
                $stmt_move_transaksi->bind_param("ss", $id_barang_tujuan, $id_barang_to_delete);
                $stmt_move_transaksi->execute();
                $stmt_move_transaksi->close();

                // 3b. Transfer stoknya
                $stmt_update_stok = $koneksi->prepare("UPDATE Barang SET stok = stok + ? WHERE id_barang = ?");
                $stmt_update_stok->bind_param("ds", $stok_to_transfer, $id_barang_tujuan);
                $stmt_update_stok->execute();
                $stmt_update_stok->close();

            } else {
                // JIKA TIDAK ADA DUPLIKAT: Cek transaksi, jika ada, batalkan hapus
                $stmt_find_duplicate->close();
                $stmt_check_transaksi = $koneksi->prepare("SELECT COUNT(*) as count FROM detail_transaksi WHERE id_barang = ?");
                $stmt_check_transaksi->bind_param("s", $id_barang_to_delete);
                $stmt_check_transaksi->execute();
                $transaksi_count = $stmt_check_transaksi->get_result()->fetch_assoc()['count'];
                $stmt_check_transaksi->close();

                if ($transaksi_count > 0) {
                    throw new Exception("Barang tidak dapat dihapus karena sudah tercatat dalam transaksi dan tidak ada barang sejenis untuk menampung riwayatnya.");
                }
            }

            // 4. Hapus barang asli
            $stmt_delete = $koneksi->prepare("DELETE FROM Barang WHERE id_barang = ?");
            $stmt_delete->bind_param("s", $id_barang_to_delete);
            $stmt_delete->execute();
            $stmt_delete->close();
            
            $koneksi->commit();
            header("Location: data_barang.php?status=success_delete_barang");
        } catch (Exception $e) {
            $koneksi->rollback();
            header("Location: data_barang.php?status=error&message=" . urlencode($e->getMessage()));
        }
        exit();
    }
}


// Proses Tambah & Edit (via POST)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    // Hanya admin yang bisa menambah/mengedit
    if ($hak_akses_pengguna !== 'admin') {
        header("Location: data_barang.php?status=error&message=" . urlencode("Anda tidak memiliki izin untuk melakukan aksi ini."));
        exit();
    }
    
    $action = $_POST['action'];

    // SOLUSI FINAL: PERBAIKAN LOGIKA TAMBAH BARANG
    if ($action === 'tambah_barang') {
        $kategori_option = $_POST['kategori_option'] ?? 'pilih';
        $id_kategori = '';
        $nama_barang_baru = trim($_POST['nama_barang_baru'] ?? '');

        if (empty($nama_barang_baru)) {
            header("Location: data_barang.php?status=error&message=" . urlencode("Nama barang tidak boleh kosong."));
            exit();
        }

        // PENGECEKAN 1: Pastikan nama barang belum ada (case-insensitive)
        $sql_cek_barang = "SELECT id_barang FROM Barang WHERE LOWER(nama_barang) = LOWER(?)";
        $stmt_cek_barang = $koneksi->prepare($sql_cek_barang);
        $stmt_cek_barang->bind_param("s", $nama_barang_baru);
        $stmt_cek_barang->execute();
        $result_cek_barang = $stmt_cek_barang->get_result();
        if ($result_cek_barang->num_rows > 0) {
            header("Location: data_barang.php?status=error&message=" . urlencode("Nama barang '$nama_barang_baru' sudah ada."));
            exit();
        }
        $stmt_cek_barang->close();

        // Logika untuk menangani kategori
        if ($kategori_option === 'tambah') {
            $nama_kategori_baru = trim($_POST['nama_kategori_baru'] ?? '');
            if (empty($nama_kategori_baru)) {
                header("Location: data_barang.php?status=error&message=" . urlencode("Nama kategori baru tidak boleh kosong."));
                exit();
            }
            
            // Cek duplikat kategori
            $sql_cek_kategori = "SELECT id_kategori FROM kategori_barang WHERE LOWER(nama_kategori) = LOWER(?)";
            $stmt_cek_kategori = $koneksi->prepare($sql_cek_kategori);
            $stmt_cek_kategori->bind_param("s", $nama_kategori_baru);
            $stmt_cek_kategori->execute();
            $result_cek_kategori = $stmt_cek_kategori->get_result();

            if ($result_cek_kategori->num_rows > 0) {
                // Jika sudah ada, gunakan ID yang ada
                $id_kategori = $result_cek_kategori->fetch_assoc()['id_kategori'];
            } else {
                // Jika belum ada, buat kategori baru
                $sql_last_kategori = "SELECT MAX(CAST(SUBSTRING(id_kategori, 2) AS UNSIGNED)) as max_num FROM kategori_barang WHERE id_kategori LIKE 'K%'";
                $result_last_kategori = $koneksi->query($sql_last_kategori);
                $last_num = $result_last_kategori->fetch_assoc()['max_num'] ?? 0;
                $new_kategori_id = "K" . str_pad($last_num + 1, 3, '0', STR_PAD_LEFT);

                $sql_insert_kategori = "INSERT INTO kategori_barang (id_kategori, nama_kategori) VALUES (?, ?)";
                $stmt_insert_kategori = $koneksi->prepare($sql_insert_kategori);
                $stmt_insert_kategori->bind_param("ss", $new_kategori_id, $nama_kategori_baru);
                $stmt_insert_kategori->execute();
                $id_kategori = $new_kategori_id;
            }
            $stmt_cek_kategori->close();

        } else {
            $id_kategori = $_POST['id_kategori'] ?? '';
        }

        // Pastikan Kategori valid sebelum melanjutkan
        if (empty($id_kategori)) {
            header("Location: data_barang.php?status=error&message=Kategori tidak valid atau tidak dipilih.");
            exit();
        }

        // PERBAIKAN FINAL: Logika pembuatan ID Barang baru yang lebih andal
        $sql_last_barang = "SELECT MAX(CAST(SUBSTRING(id_barang, 2) AS UNSIGNED)) as max_num FROM Barang WHERE id_barang LIKE 'B%'";
        $result_last_barang = $koneksi->query($sql_last_barang);
        $last_num = $result_last_barang->fetch_assoc()['max_num'] ?? 0;
        $new_barang_id = "B" . str_pad($last_num + 1, 3, '0', STR_PAD_LEFT);

        // Tambahkan barang baru ke database
        $sql_insert_barang = "INSERT INTO Barang (id_barang, nama_barang, id_kategori, stok) VALUES (?, ?, ?, 0)";
        $stmt_insert_barang = $koneksi->prepare($sql_insert_barang);
        $stmt_insert_barang->bind_param("sss", $new_barang_id, $nama_barang_baru, $id_kategori);
        
        if ($stmt_insert_barang->execute()) {
            header("Location: data_barang.php?status=success_add");
            exit();
        } else {
            header("Location: data_barang.php?status=error&message=" . urlencode($stmt_insert_barang->error));
            exit();
        }
    }


    // Aksi Edit Barang
    if ($action === 'edit_barang') {
        $id_barang_to_edit = $_POST['edit_id_barang'];
        $nama_barang_edit = trim($_POST['edit_nama_barang']);
        $id_kategori_edit = $_POST['edit_id_kategori'];

        // Optional: Cek apakah nama baru sudah digunakan oleh barang lain
        $sql_check_edit = "SELECT id_barang FROM Barang WHERE LOWER(nama_barang) = LOWER(?) AND id_barang != ?";
        $stmt_check_edit = $koneksi->prepare($sql_check_edit);
        $stmt_check_edit->bind_param("ss", $nama_barang_edit, $id_barang_to_edit);
        $stmt_check_edit->execute();
        if ($stmt_check_edit->get_result()->num_rows > 0) {
            header("Location: data_barang.php?status=error&message=" . urlencode("Nama barang '$nama_barang_edit' sudah digunakan oleh barang lain."));
            exit();
        }
        $stmt_check_edit->close();


        $stmt_edit = $koneksi->prepare("UPDATE Barang SET nama_barang = ?, id_kategori = ? WHERE id_barang = ?");
        $stmt_edit->bind_param("sss", $nama_barang_edit, $id_kategori_edit, $id_barang_to_edit);

        if ($stmt_edit->execute()) {
            header("Location: data_barang.php?status=success_edit");
        } else {
            header("Location: data_barang.php?status=error&message=" . urlencode($stmt_edit->error));
        }
        exit();
    }
}


// --- Bagian 3: Mengambil data kategori dari database ---
$sql_kategori = "SELECT id_kategori, nama_kategori FROM kategori_barang ORDER BY nama_kategori ASC;";
$result_kategori = $koneksi->query($sql_kategori);

// --- Bagian 4: Mengambil data barang dengan filter dan pencarian ---
$filter_kategori = $_GET['kategori'] ?? 'all';
$search_query = trim($_GET['search'] ?? '');

$sql_barang_base = "
    SELECT
        B.id_barang,
        B.nama_barang,
        B.id_kategori,
        IFNULL(KB.nama_kategori, 'Tidak Terkategori') AS nama_kategori,
        B.stok
    FROM
        Barang AS B
    LEFT JOIN
        kategori_barang AS KB ON B.id_kategori = KB.id_kategori
    WHERE 1=1
";

$params = [];
$types = '';

if ($filter_kategori !== 'all') {
    $sql_barang_base .= " AND B.id_kategori = ?";
    $params[] = $filter_kategori;
    $types .= 's';
}

if (!empty($search_query)) {
    $sql_barang_base .= " AND B.nama_barang LIKE ?";
    $params[] = '%' . $search_query . '%';
    $types .= 's';
}

$sql_barang_base .= " ORDER BY B.nama_barang ASC;";
$stmt_barang = $koneksi->prepare($sql_barang_base);

if (!empty($params)) {
    $stmt_barang->bind_param($types, ...$params);
}

$stmt_barang->execute();
$result_barang = $stmt_barang->get_result();
// Mengambil semua data barang ke dalam array untuk digunakan di tampilan mobile
$barang_data = [];
if ($result_barang->num_rows > 0) {
    while($row = $result_barang->fetch_assoc()) {
        $barang_data[] = $row;
    }
    // Setel ulang pointer untuk tabel desktop
    $result_barang->data_seek(0);
}


// --- Bagian 5: Mengambil data riwayat proses sortir ---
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
        'tanggal' => date('d M Y', strtotime($data['tanggal'])), // Menghilangkan waktu
        'sumber' => $data['sumber'],
        'hasil' => $data['hasil'],
        'selisih' => $selisih
    ];
}


function format_number_id($number) {
    if (is_numeric($number) && floor($number) == $number) {
        return number_format($number, 0, '', '.');
    }
    return number_format($number, 2, ',', '.');
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Barang & Kategori</title>
    <!-- Memuat Tailwind CSS dan Font Awesome -->
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f1f5f9; /* Soft gray-200 background */
        }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #1e293b; }
        .modal-overlay { opacity: 0; visibility: hidden; transition: opacity 0.4s ease, visibility 0.4s ease; }
        .modal-overlay.open { opacity: 1; visibility: visible; }
        .modal-card { transform: scale(0.9); transition: transform 0.4s ease; }
        .modal-overlay.open .modal-card { transform: scale(1); }
        #riwayat-table-container,
        #barang-table-container {
            max-height: 60vh; /* Mengurangi max-height untuk layar kecil */
            overflow-y: auto;
        }
        #riwayat-table-container thead,
        #barang-table-container thead {
            position: sticky;
            top: 0;
            z-index: 1;
            background-color: #3b82f6;
        }
        #riwayat-table-container table,
        #barang-table-container table {
            width: 100%;
            border-collapse: collapse;
        }
        /* Gaya baru untuk membatasi tinggi tampilan kartu di ponsel */
        .card-scroll-area {
            max-height: 30rem; /* Tampilan maksimal sekitar 3 kartu */
            overflow-y: auto;
        }
        /* Tambahan untuk memastikan konten tidak meluber pada ukuran layar yang sangat kecil */
        .card-scroll-area .card-item {
            min-height: 10rem;
        }
    </style>
</head>

<body class="p-4 md:p-12">
    <div class="container mx-auto max-w-10xl">
        <div class="space-y-10">
            <!-- Header section -->
            <div class="container flex flex-row items-center justify-between">
                <h1 class="text-3xl sm:text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-blue-500 to-cyan-600">
                    Olah Barang
                </h1>
                <div class="flex flex-wrap gap-3 sm:gap-4 justify-end">
                    <?php if ($hak_akses_pengguna === 'admin'): ?>
                    <button onclick="toggleModal('addBarangModal', true)" class="flex items-center gap-2 px-4 py-2 sm:px-6 sm:py-3 text-sm bg-gradient-to-r from-emerald-500 to-teal-500 text-white font-bold rounded-full shadow-lg hover:shadow-xl transition-all duration-300 transform hover:-translate-y-1 hover:scale-105">
                        <i class="fas fa-plus"></i>
                        <span class="hidden sm:inline">Barang</span>
                    </button>
                    <?php endif; ?>
                    <a href="dashboard.php" class="inline-flex items-center gap-2 px-5 py-2 sm:px-6 sm:py-3 bg-gray-700 text-white font-bold rounded-full shadow-lg hover:bg-gray-800 transition-all text-sm sm:text-base">
                        <i class="fas fa-arrow-left"></i>
                        <span class="hidden sm:inline">Dashboard</span>
                    </a>
                </div>
            </div>

            <!-- Modal for adding new item -->
            <div id="addBarangModal" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
                <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 w-full max-w-xl">
                    <h3 class="text-2xl sm:text-3xl font-bold text-gray-900 mb-6 text-center">Form Tambah Barang</h3>
                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST">
                        <input type="hidden" name="action" value="tambah_barang">
                        <div class="mb-5">
                            <label class="block text-gray-700 text-base font-semibold mb-2">Pilih Opsi Kategori</label>
                            <div class="flex flex-col sm:flex-row gap-4">
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="radio" id="pilihKategoriRadio" name="kategori_option" value="pilih" checked onclick="toggleKategoriInputs()" class="form-radio text-cyan-600 h-4 w-4">
                                    <span class="ml-2 text-gray-700 text-sm">Pilih Kategori</span>
                                </label>
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="radio" id="tambahKategoriRadio" name="kategori_option" value="tambah" onclick="toggleKategoriInputs()" class="form-radio text-cyan-600 h-4 w-4">
                                    <span class="ml-2 text-gray-700 text-sm">Tambah Kategori Baru</span>
                                </label>
                            </div>
                        </div>
                        <div id="pilihKategoriInput" class="mb-5">
                            <label for="id_kategori" class="block text-gray-700 font-semibold mb-2">Kategori</label>
                            <select id="id_kategori" name="id_kategori" class="w-full px-4 py-2 border border-gray-300 rounded-2xl text-sm focus:ring-4 focus:ring-cyan-200 focus:border-cyan-500 transition duration-300">
                                <?php if ($result_kategori->num_rows > 0) {
                                    $result_kategori->data_seek(0);
                                    while($row = $result_kategori->fetch_assoc()) {
                                        echo "<option value='" . htmlspecialchars($row['id_kategori']) . "'>" . htmlspecialchars($row['nama_kategori']) . "</option>";
                                    }
                                } ?>
                            </select>
                        </div>
                        <div id="tambahKategoriInput" class="mb-5 hidden">
                            <label for="nama_kategori_baru" class="block text-gray-700 font-semibold mb-2">Nama Kategori Baru</label>
                            <input type="text" id="nama_kategori_baru" name="nama_kategori_baru" class="w-full px-4 py-2 border border-gray-300 rounded-2xl text-sm focus:ring-4 focus:ring-cyan-200 focus:border-cyan-500 transition duration-300" placeholder="Contoh: Plastik">
                        </div>
                        <div class="mb-6">
                            <label for="nama_barang_baru" class="block text-gray-700 font-semibold mb-2">Nama Barang Baru</label>
                            <input type="text" id="nama_barang_baru" name="nama_barang_baru" class="w-full px-4 py-2 border border-gray-300 rounded-2xl text-sm focus:ring-4 focus:ring-cyan-200 focus:border-cyan-500 transition duration-300" required placeholder="Contoh: Botol PET">
                        </div>
                        <div class="flex justify-end gap-3">
                            <button type="button" onclick="toggleModal('addBarangModal', false)" class="px-5 py-2 bg-gray-200 text-gray-800 font-bold rounded-full hover:bg-gray-300 transition-colors duration-200 text-sm">Batal</button>
                            <button type="submit" class="px-5 py-2 bg-gradient-to-r from-emerald-500 to-teal-500 text-white font-bold rounded-full hover:from-emerald-600 hover:to-teal-600 transition-colors duration-200 text-sm">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal for editing existing item -->
            <div id="editBarangModal" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-60 backdrop-blur-sm p-4">
                <div class="modal-card bg-white rounded-3xl shadow-2xl p-6 w-full max-w-xl">
                    <h3 class="text-2xl sm:text-3xl font-bold text-gray-900 mb-6 text-center">Form Edit Barang</h3>
                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST">
                        <input type="hidden" name="action" value="edit_barang">
                        <input type="hidden" id="edit_id_barang" name="edit_id_barang">
                        <div class="mb-5">
                            <label for="edit_nama_barang" class="block text-gray-700 font-semibold mb-2">Nama Barang</label>
                            <input type="text" id="edit_nama_barang" name="edit_nama_barang" class="w-full px-4 py-2 border border-gray-300 rounded-2xl text-sm focus:ring-4 focus:ring-blue-200 focus:border-blue-500 transition duration-300" required>
                        </div>
                        <div class="mb-6">
                            <label for="edit_id_kategori" class="block text-gray-700 font-semibold mb-2">Kategori</label>
                            <select id="edit_id_kategori" name="edit_id_kategori" class="w-full px-4 py-2 border border-gray-300 rounded-2xl text-sm focus:ring-4 focus:ring-blue-200 focus:border-blue-500 transition duration-300">
                                <?php if ($result_kategori->num_rows > 0) {
                                    $result_kategori->data_seek(0);
                                    while($row = $result_kategori->fetch_assoc()) {
                                        echo "<option value='" . htmlspecialchars($row['id_kategori']) . "'>" . htmlspecialchars($row['nama_kategori']) . "</option>";
                                    }
                                } ?>
                            </select>
                        </div>
                        <div class="flex justify-end gap-3">
                            <button type="button" onclick="toggleModal('editBarangModal', false)" class="px-5 py-2 bg-gray-200 text-gray-800 font-bold rounded-full hover:bg-gray-300 transition-colors duration-200 text-sm">Batal</button>
                            <button type="submit" class="px-5 py-2 bg-gradient-to-r from-blue-500 to-cyan-500 text-white font-bold rounded-full hover:from-blue-600 hover:to-cyan-600 transition-colors duration-200 text-sm">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Main Content Area -->
            <main class="w-full">
                <!-- Filter and Search Section -->
                <div class="flex flex-col sm:flex-row items-center justify-between mb-6 space-y-4 sm:space-y-0">
                    <form method="GET" action="data_barang.php" class="flex flex-col sm:flex-row items-center gap-3 w-full sm:w-auto">
                        <div class="w-full sm:w-auto">
                            <label for="filter_kategori" class="sr-only">Filter Kategori</label>
                            <select id="filter_kategori" name="kategori" class="w-full sm:w-auto px-4 py-2 border border-gray-300 rounded-2xl text-sm focus:ring-4 focus:ring-blue-200 focus:border-blue-500 transition duration-300">
                                <option value="all" <?php echo ($filter_kategori === 'all') ? 'selected' : ''; ?>>Semua Kategori</option>
                                <?php if ($result_kategori->num_rows > 0) {
                                    $result_kategori->data_seek(0);
                                    while ($row = $result_kategori->fetch_assoc()) {
                                        $selected = ($filter_kategori === $row['id_kategori']) ? 'selected' : '';
                                        echo "<option value='" . htmlspecialchars($row['id_kategori']) . "' $selected>" . htmlspecialchars($row['nama_kategori']) . "</option>";
                                    }
                                } ?>
                            </select>
                        </div>
                        <div class="w-full sm:w-auto relative">
                            <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                <i class="fas fa-search text-gray-400"></i>
                            </div>
                            <input type="text" id="search_barang" name="search" value="<?php echo htmlspecialchars($search_query); ?>" class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-2xl text-sm focus:ring-4 focus:ring-blue-200 focus:border-blue-500 transition duration-300" placeholder="Cari Barang...">
                        </div>
                        <button type="submit" class="w-full sm:w-auto px-6 py-2 bg-gradient-to-r from-blue-500 to-cyan-500 text-white font-bold rounded-full hover:from-blue-600 hover:to-cyan-600 transition-colors duration-200 text-sm">
                            Terapkan
                        </button>
                    </form>
                </div>

                <!-- Barang Section -->
                <div class="bg-white rounded-3xl shadow-xl p-4 sm:p-6 mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                    <h2 class="text-2xl font-bold text-gray-800">Daftar Barang</h2>
                </div>                   
                <!-- Tampilan Tabel (Desktop & Tablet) -->
                    <div id="barang-table-container" class="hidden md:block table-responsive">
                        <table class="w-full text-left">
                            <thead class="bg-blue-500 text-white text-sm uppercase">
                                <tr>
                                    <th scope="col" class="px-4 py-3 rounded-tl-xl">ID Barang</th>
                                    <th scope="col" class="px-4 py-3">Nama Barang</th>
                                    <th scope="col" class="px-4 py-3">Kategori</th>
                                    <th scope="col" class="px-4 py-3">Stok</th>
                                    <th scope="col" class="px-4 py-3 rounded-tr-xl text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 text-gray-700 text-sm">
                                <?php if ($result_barang->num_rows > 0): ?>
                                    <?php while ($row = $result_barang->fetch_assoc()): ?>
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-4 py-3"><?php echo htmlspecialchars($row['id_barang']); ?></td>
                                            <td class="px-4 py-3"><?php echo htmlspecialchars($row['nama_barang']); ?></td>
                                            <td class="px-4 py-3"><?php echo htmlspecialchars($row['nama_kategori']); ?></td>
                                            <td class="px-4 py-3 font-semibold">
                                                <?php
                                                // LOGIKA BARU UNTUK STOK
                                                if ($row['stok'] > 0) {
                                                    echo '<span class="text-green-600">▲Surplus (' . format_number_id($row['stok']) . ' Kg)</span>';
                                                } elseif ($row['stok'] < 0) {
                                                    echo '<span class="text-red-600">▼Defisit (' . format_number_id(abs($row['stok'])) . ' Kg)</span>';
                                                } else {
                                                    echo '<span class="text-gray-500">= Draw (' . format_number_id($row['stok']) . ')</span>';
                                                }
                                                ?>
                                            </td>
                                            <td class="px-4 py-3 text-center aksi-cell">
                                                <?php if ($hak_akses_pengguna === 'admin'): ?>
                                                    <div class="flex flex-col sm:flex-row items-center justify-center gap-2">
                                                        <button onclick="editBarang('<?php echo htmlspecialchars($row['id_barang']); ?>', '<?php echo htmlspecialchars($row['nama_barang']); ?>', '<?php echo htmlspecialchars($row['id_kategori']); ?>')" class="text-blue-500 hover:text-blue-700 transition-colors" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <a href="data_barang.php?action=delete_barang&id=<?php echo htmlspecialchars($row['id_barang']); ?>" onclick="return confirm('Apakah Anda yakin ingin menghapus barang ini? Stok dan riwayat transaksi akan digabungkan jika ada barang sejenis.')" class="text-red-500 hover:text-red-700 transition-colors" title="Hapus">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </a>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-gray-500">Tidak Ada Aksi</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="px-4 py-3 text-center text-gray-500">Tidak ada data barang ditemukan.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Tampilan Kartu (Mobile) -->
                    <div class="md:hidden space-y-4 card-scroll-area">
                        <?php if (count($barang_data) > 0): ?>
                            <?php foreach ($barang_data as $row): ?>
                                <div class="bg-gray-50 rounded-xl p-4 shadow-sm border border-gray-200 card-item">
                                    <div class="mb-4">
                                        <h3 class="text-lg font-bold text-gray-900"><?php echo htmlspecialchars($row['nama_barang']); ?></h3>
                                        <p class="text-sm text-gray-600 mt-1">
                                            <?php
                                            // LOGIKA BARU UNTUK STOK
                                            if ($row['stok'] > 0) {
                                                echo '<span class="text-green-600">▼ Surplus (' . format_number_id($row['stok']) . ' Kg)</span>';
                                            } elseif ($row['stok'] < 0) {
                                                echo '<span class="text-red-600">▼ Defisit (' . format_number_id(abs($row['stok'])) . ' Kg)</span>';
                                            } else {
                                                echo '<span class="text-gray-500">= Draw (' . format_number_id($row['stok']) . ')</span>';
                                            }
                                            ?>
                                        </p>
                                    </div>
                                    <button onclick="toggleDetails('details-<?php echo htmlspecialchars($row['id_barang']); ?>', this)" class="toggle-details-btn text-black-600 p-2 text-sm font-medium flex items-center">
                                        Lihat Detail
                                    </button>
                                    <!-- Container untuk stok dan aksi, awalnya tersembunyi -->
                                    <div id="details-<?php echo htmlspecialchars($row['id_barang']); ?>" class="hidden pt-3 mt-3 border-t border-gray-200">
                                        <span class="text-xs font-semibold px-2 py-1 bg-blue-100 text-blue-800 rounded-full">
                                            Kategori: <?php echo htmlspecialchars($row['nama_kategori']); ?>
                                        </span>
                                        </p>
                                        <div class="flex justify-end items-center gap-2">
                                            <?php if ($hak_akses_pengguna === 'admin'): ?>
                                                <button onclick="editBarang('<?php echo htmlspecialchars($row['id_barang']); ?>', '<?php echo htmlspecialchars($row['nama_barang']); ?>', '<?php echo htmlspecialchars($row['id_kategori']); ?>')" class="text-blue-500 hover:text-blue-700 transition-colors" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                    <spn class="hidden sm:inline">Edit </span>  
                                                </button>
                                                <a href="data_barang.php?action=delete_barang&id=<?php echo htmlspecialchars($row['id_barang']); ?>" onclick="return confirm('Apakah Anda yakin ingin menghapus barang ini? Stok dan riwayat transaksi akan digabungkan jika ada barang sejenis.')" class="text-red-500 hover:text-red-700 transition-colors" title="Hapus">
                                                    <i class="fas fa-trash-alt"></i>
                                                    <span class="hidden sm:inline">Hapus </span>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-gray-500 text-xs italic"></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-center text-gray-500 p-4">Tidak ada data barang ditemukan.</p>
                        <?php endif; ?>
                    </div>
                </div>


                <!-- Riwayat Proses Sortir Section -->
                <div class="bg-white rounded-3xl shadow-xl p-4 sm:p-6">
                <h2 class="text-2xl font-bold text-gray-800 mb-4 flex items-center gap-2">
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
                                            <ul class="list-disc list-inside space-y-5">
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

    <!-- JavaScript untuk fungsionalitas modal, SweetAlert, dan Export Excel -->
    <script>
        // Fungsi untuk menampilkan/menyembunyikan modal
        function toggleModal(modalId, show) {
            const modal = document.getElementById(modalId);
            if (show) {
                modal.classList.add('open');
                // Mengatur fokus ke elemen pertama yang dapat difokuskan di modal
                setTimeout(() => {
                    const focusableElement = modal.querySelector('input, select, button');
                    if (focusableElement) {
                        focusableElement.focus();
                    }
                }, 100);
            } else {
                modal.classList.remove('open');
            }
        }

        // Fungsi untuk mengisi data modal edit
        function editBarang(id, nama, kategoriId) {
            document.getElementById('edit_id_barang').value = id;
            document.getElementById('edit_nama_barang').value = nama;
            document.getElementById('edit_id_kategori').value = kategoriId;
            toggleModal('editBarangModal', true);
        }

        // Fungsi untuk mengontrol input kategori
        function toggleKategoriInputs() {
            const pilihKategoriInput = document.getElementById('pilihKategoriInput');
            const tambahKategoriInput = document.getElementById('tambahKategoriInput');
            const pilihRadio = document.getElementById('pilihKategoriRadio');

            if (pilihRadio.checked) {
                pilihKategoriInput.classList.remove('hidden');
                tambahKategoriInput.classList.add('hidden');
                document.getElementById('nama_kategori_baru').value = '';
            } else {
                pilihKategoriInput.classList.add('hidden');
                tambahKategoriInput.classList.remove('hidden');
                document.getElementById('id_kategori').value = '';
            }
        }

        // Fungsi untuk SweetAlert
        function showAlert(title, message, icon = 'success') {
            Swal.fire({
                title: title,
                text: message,
                icon: icon,
                confirmButtonColor: '#3b82f6',
                confirmButtonText: 'OK',
            });
        }
        
        // Fungsi untuk menampilkan/menyembunyikan detail kartu di ponsel
        function toggleDetails(targetId, button) {
            const detailsDiv = document.getElementById(targetId);
            if (detailsDiv.classList.contains('hidden')) {
                detailsDiv.classList.remove('hidden');
                button.innerText = 'Sembunyikan Detail';
            } else {
                detailsDiv.classList.add('hidden');
                button.innerText = 'Lihat Detail';
            }
        }

function exportToExcel() {
    const table = document.querySelector('#barang-table-container table');
    
    // Clone tabel supaya tidak merusak tabel asli
    let tempTable = table.cloneNode(true);

    // Hapus kolom aksi jika ada
    tempTable.querySelectorAll('.aksi-cell').forEach(cell => cell.remove());
    tempTable.querySelectorAll('thead th:last-child').forEach(th => th.remove());

    // Tambahkan header baru "Berat" dan "Keterangan"
    const thead = tempTable.querySelector('thead tr');
    const beratTh = document.createElement('th');
    beratTh.textContent = 'Berat';
    const keteranganTh = document.createElement('th');
    keteranganTh.textContent = 'Keterangan';
    thead.appendChild(beratTh);
    thead.appendChild(keteranganTh);

    // Proses setiap baris untuk memisahkan Stok, Berat, dan Keterangan
    tempTable.querySelectorAll('tbody tr').forEach(tr => {
        const stokCell = tr.querySelector('td:last-child'); // kolom Stok asli
        let stokValue = '';
        let beratValue = 'Kg'; // tetap menampilkan "Kg"
        let keteranganValue = '';

        if (stokCell) {
            const text = stokCell.textContent.trim();

            // Ekstrak angka untuk Stok
            const matchAngka = text.match(/(\d+)/);
            stokValue = matchAngka ? matchAngka[1] : '';

            // Ekstrak status (Surplus / Defisit / Draw)
            const matchKet = text.match(/(Surplus|Defisit|Draw)/i);
            keteranganValue = matchKet ? matchKet[1] : '';

            // Update sel Stok hanya dengan angka
            stokCell.textContent = stokValue;
        }

        // Tambahkan kolom Berat (hanya menampilkan "Kg")
        const beratTd = document.createElement('td');
        beratTd.textContent = beratValue;
        tr.appendChild(beratTd);

        // Tambahkan kolom Keterangan
        const keteranganTd = document.createElement('td');
        keteranganTd.textContent = keteranganValue;
        tr.appendChild(keteranganTd);
    });

    // Buat nama file
    const now = new Date();
    const filename = `data_barang_${now.getFullYear()}-${(now.getMonth() + 1)
        .toString().padStart(2, '0')}-${now.getDate().toString().padStart(2, '0')}.xls`;

    // Download
    const link = document.createElement('a');
    link.href = 'data:application/vnd.ms-excel;charset=utf-8,' + encodeURIComponent(tempTable.outerHTML);
    link.download = filename;
    link.click();
}

        // Event listener saat DOM dimuat
        document.addEventListener('DOMContentLoaded', function() {
            // Cek jika tombol export ada, tambahkan event listener
            const exportExcelBtn = document.getElementById('exportExcelBtn');
            if (exportExcelBtn) {
                exportExcelBtn.addEventListener('click', exportToExcel);
            }

            const urlParams = new URLSearchParams(window.location.search);
            const status = urlParams.get('status');
            const message = urlParams.get('message');
            
            // Set filter dan pencarian dari URL
            const kategoriFilter = urlParams.get('kategori');
            const searchInput = urlParams.get('search');
            if (kategoriFilter) {
                document.getElementById('filter_kategori').value = kategoriFilter;
            }
            if (searchInput) {
                document.getElementById('search_barang').value = searchInput;
            }

            if (status === 'success_add') {
                showAlert('Berhasil!', 'Barang baru berhasil ditambahkan.');
            } else if (status === 'success_edit') {
                showAlert('Berhasil!', 'Barang berhasil diperbarui.');
            } else if (status === 'success_delete_barang') {
                showAlert('Berhasil!', 'Barang berhasil dihapus. Stok dan riwayat transaksi telah digabungkan.');
            } else if (status === 'success_delete_kategori') {
                showAlert('Berhasil!', 'Kategori berhasil dihapus.');
            } else if (status === 'error') {
                showAlert('Oops...', message || 'Terjadi kesalahan.', 'error');
            }
        });
    </script>

</body>
</html>
<?php
$koneksi->close();
?>
