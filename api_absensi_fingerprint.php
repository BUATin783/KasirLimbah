<?php
// Atur header untuk menerima dan mengembalikan data JSON
header('Content-Type: application/json');

// --- Bagian 1: Konfigurasi dan Koneksi Database ---
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

if ($koneksi->connect_error) {
    die(json_encode(["status" => "error", "message" => "Koneksi gagal: " . $koneksi->connect_error]));
}

// --- Bagian 2: Memproses Data dari Fingerprint ---
// Pastikan metode request adalah POST dan ada data JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    // Validasi data yang diterima
    if (isset($data['nik']) && isset($data['waktu'])) {
        $nik = $koneksi->real_escape_string($data['nik']);
        $waktu = $koneksi->real_escape_string($data['waktu']);
        $tanggal = date('Y-m-d', strtotime($waktu));
        $jam = date('H:i:s', strtotime($waktu));

        // Cek apakah sudah ada data absensi untuk NIK dan tanggal hari ini
        $sql_cek = "SELECT id, waktu_masuk, waktu_keluar FROM absensi WHERE NIK = '{$nik}' AND tanggal = '{$tanggal}'";
        $result_cek = $koneksi->query($sql_cek);

        if ($result_cek->num_rows > 0) {
            $row = $result_cek->fetch_assoc();
            // Jika sudah ada, cek apakah ini waktu keluar
            if ($row['waktu_keluar'] === null || $row['waktu_keluar'] === '00:00:00') {
                // Ini adalah waktu keluar, update record
                $sql_update = "UPDATE absensi SET waktu_keluar = '{$jam}' WHERE id = {$row['id']}";
                if ($koneksi->query($sql_update) === TRUE) {
                    echo json_encode(["status" => "sukses", "message" => "Absensi Keluar berhasil diperbarui."]);
                } else {
                    echo json_encode(["status" => "error", "message" => "Gagal memperbarui absensi keluar: " . $koneksi->error]);
                }
            } else {
                // Absensi untuk masuk dan keluar sudah ada, tidak perlu update
                echo json_encode(["status" => "sukses", "message" => "Absensi hari ini sudah lengkap."]);
            }
        } else {
            // Jika belum ada, ini adalah waktu masuk
            $sql_insert = "INSERT INTO absensi (NIK, tanggal, waktu_masuk, status) VALUES ('{$nik}', '{$tanggal}', '{$jam}', 'Hadir')";
            if ($koneksi->query($sql_insert) === TRUE) {
                echo json_encode(["status" => "sukses", "message" => "Absensi Masuk berhasil dicatat."]);
            } else {
                echo json_encode(["status" => "error", "message" => "Gagal mencatat absensi masuk: " . $koneksi->error]);
            }
        }
    } else {
        echo json_encode(["status" => "error", "message" => "Data NIK atau waktu tidak ditemukan."]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Metode request tidak diizinkan."]);
}

$koneksi->close();
?>
