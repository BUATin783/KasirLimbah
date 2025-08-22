<?php
// =============================================================================
// FILE: get_transaksi_detail.php
// DESKRIPSI: Mengambil detail lengkap transaksi untuk struk/nota. (Versi Final)
// =============================================================================

header('Content-Type: application/json');

if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo json_encode(['error' => 'ID Transaksi tidak valid.']);
    http_response_code(400);
    exit();
}

$id_transaksi = $_GET['id'];

$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);
if ($koneksi->connect_error) {
    echo json_encode(['error' => 'Koneksi database gagal.']);
    http_response_code(500);
    exit();
}

// Query utama yang sudah memiliki logika untuk menentukan nama supplier
$sql_main = "
    SELECT 
        T.id_transaksi,
        T.tanggal_transaksi,
        T.id_pihak,
        T.catatan,
        P.username AS nama_pengguna,
        CASE 
            WHEN T.id_pihak = 'S999' OR T.id_pihak = 'B999' THEN T.catatan
            ELSE PL.nama 
        END AS nama_supplier
    FROM Transaksi AS T
    JOIN Pengguna AS P ON T.id_pengguna = P.id_pengguna
    LEFT JOIN Pihak_Lain AS PL ON T.id_pihak = PL.id_pihak
    WHERE T.id_transaksi = ?
";

$stmt_main = $koneksi->prepare($sql_main);
$stmt_main->bind_param("s", $id_transaksi);
$stmt_main->execute();
$result_main = $stmt_main->get_result();

if ($result_main->num_rows === 0) {
    echo json_encode(['error' => 'Transaksi tidak ditemukan.']);
    http_response_code(404);
    exit();
}

$transaksi = $result_main->fetch_assoc();

// Query untuk mengambil item-item transaksi
$sql_items = "
    SELECT 
        B.nama_barang,
        DT.kuantitas,
        DT.harga_satuan,
        (DT.kuantitas * DT.harga_satuan) AS total_harga
    FROM Detail_Transaksi AS DT
    JOIN Barang AS B ON DT.id_barang = B.id_barang
    WHERE DT.id_transaksi = ?
";

$stmt_items = $koneksi->prepare($sql_items);
$stmt_items->bind_param("s", $id_transaksi);
$stmt_items->execute();
$result_items = $stmt_items->get_result();

$items = [];
$total_harga_dihitung = 0;
while ($row = $result_items->fetch_assoc()) {
    $items[] = $row;
    $total_harga_dihitung += $row['total_harga'];
}

// Gabungkan semua data menjadi satu
$transaksi['items'] = $items;
$transaksi['total_harga'] = $total_harga_dihitung;
// Tambahkan nilai default agar sesuai dengan yang diharapkan JavaScript
$transaksi['uang_pembayaran'] = $total_harga_dihitung; 
$transaksi['kembalian'] = 0;

echo json_encode($transaksi);

$stmt_main->close();
$stmt_items->close();
$koneksi->close();
?>