<?php
// =============================================================================
// FILE: manage_transaksi.php
// DESKRIPSI: Mengelola aksi pada transaksi (restore & hapus permanen)
// =============================================================================

session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['id_pengguna'])) {
    echo json_encode(["success" => false, "message" => "Anda belum login."]);
    exit();
}

$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);
if ($koneksi->connect_error) {
    echo json_encode(["success" => false, "message" => "Koneksi gagal: " . $koneksi->connect_error]);
    exit();
}

// Validasi parameter
if (!isset($_GET['id']) || !isset($_GET['action'])) {
    echo json_encode(["success" => false, "message" => "Permintaan tidak valid."]);
    exit();
}

$id_transaksi = intval($_GET['id']);
$action = $_GET['action'];

if ($action === "restore") {
    $sql = "UPDATE Transaksi SET status_transaksi = 'selesai' WHERE id_transaksi = ?";
    $stmt = $koneksi->prepare($sql);
    $stmt->bind_param("i", $id_transaksi);
    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Transaksi berhasil dikembalikan."]);
    } else {
        echo json_encode(["success" => false, "message" => "Gagal mengembalikan transaksi."]);
    }
    $stmt->close();

} elseif ($action === "perma-delete") {
    // Hapus detail transaksi dulu (foreign key constraint)
    $sql_detail = "DELETE FROM Detail_Transaksi WHERE id_transaksi = ?";
    $stmt_detail = $koneksi->prepare($sql_detail);
    $stmt_detail->bind_param("i", $id_transaksi);
    $stmt_detail->execute();
    $stmt_detail->close();

    // Hapus transaksi utama
    $sql = "DELETE FROM Transaksi WHERE id_transaksi = ?";
    $stmt = $koneksi->prepare($sql);
    $stmt->bind_param("i", $id_transaksi);
    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Transaksi berhasil dihapus permanen."]);
    } else {
        echo json_encode(["success" => false, "message" => "Gagal menghapus transaksi."]);
    }
    $stmt->close();

} else {
    echo json_encode(["success" => false, "message" => "Aksi tidak dikenal."]);
}

$koneksi->close();
