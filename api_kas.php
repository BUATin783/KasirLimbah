<?php
// api_kas.php

// Atur header untuk memastikan output adalah JSON
header('Content-Type: application/json');

// Error handler kustom untuk mengubah semua error PHP menjadi exception
set_error_handler(function($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Mulai sesi
session_start();

// Atur zona waktu
date_default_timezone_set('Asia/Jakarta');

// Konfigurasi Database
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

// Buat koneksi
$koneksi = new mysqli($servername, $username, $password, $dbname);

// Cek koneksi
if ($koneksi->connect_error) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Koneksi database gagal: ' . $koneksi->connect_error]);
    exit();
}

try {
    // Cek sesi login untuk semua permintaan API
    if (!isset($_SESSION['id_pengguna'])) {
        throw new Exception("Sesi tidak valid. Silakan login kembali.");
    }
    $id_pengguna_login = $_SESSION['id_pengguna'];
    
    // Ambil aksi dari parameter GET atau POST
    $action = $_REQUEST['action'] ?? '';
    if (empty($action)) {
        throw new Exception('Aksi tidak ditentukan.');
    }

    // --- Rute API ---
    switch ($action) {
        // --- API Karyawan ---
        case 'get_karyawan':
            $result = $koneksi->query("SELECT NIK, nama, jabatan, status, foto FROM karyawan ORDER BY nama ASC");
            $karyawan = $result->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $karyawan]);
            break;

        case 'add_karyawan':
        case 'update_karyawan':
            $nik = $_POST['nik'] ?? '';
            $nama = $_POST['nama'] ?? '';
            $jabatan = $_POST['jabatan'] ?? '';
            $status = $_POST['status'] ?? 'Aktif';
            $foto = $_POST['foto'] ?? 'default.png';

            if (empty($nik) || empty($nama) || empty($jabatan)) throw new Exception("NIK, Nama, dan Jabatan wajib diisi.");

            if ($action == 'add_karyawan') {
                $stmt = $koneksi->prepare("INSERT INTO karyawan (NIK, nama, jabatan, status, foto) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssss", $nik, $nama, $jabatan, $status, $foto);
            } else {
                $stmt = $koneksi->prepare("UPDATE karyawan SET nama=?, jabatan=?, status=?, foto=? WHERE NIK=?");
                $stmt->bind_param("sssss", $nama, $jabatan, $status, $foto, $nik);
            }
            if (!$stmt->execute()) throw new Exception("Gagal menyimpan data karyawan: " . $stmt->error);
            echo json_encode(['status' => 'success', 'message' => 'Data karyawan berhasil disimpan.']);
            break;

        case 'delete_karyawan':
            $nik = $_POST['nik'] ?? '';
            if (empty($nik)) throw new Exception("NIK Karyawan tidak valid.");
            $stmt = $koneksi->prepare("DELETE FROM karyawan WHERE NIK = ?");
            $stmt->bind_param("s", $nik);
            if (!$stmt->execute()) throw new Exception("Gagal menghapus data karyawan.");
            echo json_encode(['status' => 'success', 'message' => 'Data karyawan berhasil dihapus.']);
            break;

        // --- API Pengeluaran ---
        case 'add_pengeluaran':
             $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
             $keterangan = $_POST['keterangan'] ?? '';
             $jumlah_raw = $_POST['jumlah_formatted'] ?? '0';
             $jumlah = floatval(str_replace(['.', ','], ['', '.'], $jumlah_raw));
             $jenis = $_POST['jenis_pengeluaran'] ?? 'Umum';
             $nik_karyawan = ($jenis === 'Karyawan' && !empty($_POST['nik_karyawan'])) ? $_POST['nik_karyawan'] : NULL;

             if (empty($keterangan) || !is_numeric($jumlah) || $jumlah <= 0) {
                 throw new Exception("Keterangan dan jumlah harus diisi dengan benar.");
             }
             if ($jenis === 'Karyawan' && empty($nik_karyawan)) {
                 throw new Exception("Silakan pilih karyawan.");
             }
             
             // Generate ID Pengeluaran: TTTTBB001
             $prefix = date('Ym', strtotime($tanggal));
             $stmt_id = $koneksi->prepare("SELECT id_pengeluaran FROM pengeluaran WHERE id_pengeluaran LIKE ? ORDER BY id_pengeluaran DESC LIMIT 1");
             $prefix_like = $prefix . '%';
             $stmt_id->bind_param("s", $prefix_like);
             $stmt_id->execute();
             $last_id_result = $stmt_id->get_result()->fetch_assoc();
             $next_num = 1;
             if ($last_id_result) {
                 $next_num = intval(substr($last_id_result['id_pengeluaran'], 6)) + 1;
             }
             $new_id = $prefix . sprintf('%03d', $next_num);

             $stmt = $koneksi->prepare("INSERT INTO pengeluaran (id_pengeluaran, tanggal, keterangan, jumlah, username, NIK_Karyawan) VALUES (?, ?, ?, ?, ?, ?)");
             $stmt->bind_param("sssds", $new_id, $tanggal, $keterangan, $jumlah, $id_pengguna_login, $nik_karyawan);
             if (!$stmt->execute()) throw new Exception("Gagal menyimpan pengeluaran: " . $stmt->error);
             echo json_encode(['status' => 'success', 'message' => 'Pengeluaran berhasil dicatat.']);
             break;

        default:
            throw new Exception('Aksi tidak dikenal.');
            break;
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

// Kembalikan error handler ke default
restore_error_handler();
// Tutup koneksi
$koneksi->close();
?>
