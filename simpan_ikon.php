<?php
session_start();
header('Content-Type: application/json');

// --- Validasi dan Keamanan Dasar ---
if (!isset($_SESSION['id_pengguna']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Akses ditolak']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);

if (
    !isset($input['gridId']) || !isset($input['itemId']) ||
    !isset($input['icon']) || !isset($input['view'])
) {
    echo json_encode(['success' => false, 'error' => 'Data tidak lengkap']);
    exit();
}

$gridId = $input['gridId'];
$itemId = $input['itemId'];
$newIcon = $input['icon'];
$view = $input['view']; // 'desktop' atau 'mobile'

// --- Koneksi Database ---
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);
if ($koneksi->connect_error) {
    echo json_encode(['success' => false, 'error' => 'Koneksi database gagal: ' . $koneksi->connect_error]);
    exit();
}

// --- Logika untuk Memperbarui JSON di Database ---
try {
    // 1. Ambil JSON yang ada saat ini
    $sql_get = "SELECT layout_dashboard FROM pengaturan_toko WHERE id = 1";
    $result = $koneksi->query($sql_get);
    if (!$result) {
        throw new Exception("Gagal mengambil layout dari DB.");
    }
    $row = $result->fetch_assoc();
    $layout_json = $row['layout_dashboard'] ?? '{}';
    $layout_data = json_decode($layout_json, true);

    // Inisialisasi struktur jika belum ada
    if (!isset($layout_data[$view])) {
        $layout_data[$view] = [];
    }
    if (!isset($layout_data[$view]['item_details'])) {
        $layout_data[$view]['item_details'] = [];
    }
    if (!isset($layout_data[$view]['item_details'][$gridId])) {
        $layout_data[$view]['item_details'][$gridId] = [];
    }
    if (!isset($layout_data[$view]['item_details'][$gridId][$itemId])) {
        $layout_data[$view]['item_details'][$gridId][$itemId] = [];
    }

    // 2. Perbarui ikon di dalam struktur data PHP
    $layout_data[$view]['item_details'][$gridId][$itemId]['icon'] = $newIcon;

    // 3. Encode kembali ke JSON
    $new_layout_json = json_encode($layout_data, JSON_PRETTY_PRINT);

    // 4. Simpan kembali ke database
    $sql_update = "UPDATE pengaturan_toko SET layout_dashboard = ? WHERE id = 1";
    $stmt = $koneksi->prepare($sql_update);
    if (!$stmt) {
        throw new Exception("Gagal mempersiapkan statement update.");
    }
    $stmt->bind_param("s", $new_layout_json);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        throw new Exception("Gagal mengeksekusi statement: " . $stmt->error);
    }
    $stmt->close();

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$koneksi->close();
?>
