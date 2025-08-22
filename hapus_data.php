<?php
session_start();

// Pastikan hanya pengguna yang sudah login yang bisa mengakses
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

// --- Konfigurasi dan Koneksi Database ---
$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

if ($koneksi->connect_error) {
    header("Location: pengaturan.php?status=gagal");
    exit();
}

// Nonaktifkan foreign key check
$koneksi->query("SET FOREIGN_KEY_CHECKS = 0;");

// Mulai transaksi
$koneksi->begin_transaction();

try {
    // Kosongkan tabel detail_transaksi
    $koneksi->query("TRUNCATE TABLE detail_transaksi");

    // Kosongkan tabel transaksi
    $koneksi->query("TRUNCATE TABLE transaksi");

    // Kosongkan tabel saldo_kas
    $koneksi->query("TRUNCATE TABLE saldo_kas");

    // Catat log aktivitas
    $id_pengguna = $_SESSION['id_pengguna'];
    $aksi = "Hapus semua data transaksi & saldo_kas";
    $stmt = $koneksi->prepare("INSERT INTO log_aktivitas (id_pengguna, aksi) VALUES (?, ?)");
    $stmt->bind_param("ss", $id_pengguna, $aksi);
    $stmt->execute();

    // Commit transaksi jika semua berhasil
    $koneksi->commit();

    // Aktifkan kembali foreign key check
    $koneksi->query("SET FOREIGN_KEY_CHECKS = 1;");
    $koneksi->close();

    // Redirect dengan status sukses
    header("Location: pengaturan.php?status=sukses");
    exit();

} catch (mysqli_sql_exception $exception) {
    // Rollback jika ada error
    $koneksi->rollback();
    $koneksi->query("SET FOREIGN_KEY_CHECKS = 1;");
    $koneksi->close();

    // Redirect dengan status gagal
    header("Location: pengaturan.php?status=gagal");
    exit();
}
?>
