<?php
session_start();

// Atur zona waktu default ke Asia/Jakarta
date_default_timezone_set('Asia/Jakarta');

// Cek jika pengguna belum login, alihkan ke halaman login
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

// Konfigurasi dan Koneksi Database
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Cek hak akses pengguna
$hak_akses = $_SESSION['hak_akses'] ?? '';

// Hanya periksa untuk kasir, admin bisa langsung logout
if ($hak_akses == 'kasir') {
    // Cek apakah ada saldo kas yang belum "ditutup shift" pada hari ini
    $sql_check_tutup_shift = "SELECT id_kas FROM saldo_kas WHERE keterangan = 'Tutup Shift' AND DATE(tanggal) = CURDATE() ORDER BY id_kas DESC LIMIT 1";
    $result_check = $koneksi->query($sql_check_tutup_shift);

    if ($result_check->num_rows == 0) {
        // Jika belum ada entri "Tutup Shift" hari ini, alihkan ke halaman tutup_shift.php
        $_SESSION['pesan'] = 'Harap tutup shift Anda sebelum keluar dari aplikasi.';
        $_SESSION['tipe_pesan'] = 'error';
        header("Location: tutup_shift.php");
        exit();
    }
}

// Jika pengguna adalah admin atau kasir sudah tutup shift, lanjutkan proses logout
session_destroy();
header("Location: login.php");
exit();
?>
