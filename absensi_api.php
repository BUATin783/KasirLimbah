<?php
// Set header untuk mengizinkan CORS (Cross-Origin Resource Sharing)
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// --- Bagian 1: Konfigurasi dan Koneksi Database ---
// Gantilah dengan informasi database Anda yang sebenarnya
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);

// Cek koneksi
if ($koneksi->connect_error) {
    http_response_code(500); // Internal Server Error
    echo json_encode(array("status" => "error", "message" => "Koneksi database gagal: " . $koneksi->connect_error));
    exit();
}

// Menerima data JSON dari body request
$data = json_decode(file_get_contents("php://input"));

// Cek apakah data valid dan memiliki properti NIK
if (!isset($data->NIK)) {
    http_response_code(400); // Bad Request
    echo json_encode(array("status" => "error", "message" => "Data yang diterima tidak lengkap. Properti NIK tidak ditemukan."));
    exit();
}

$nik = $koneksi->real_escape_string($data->NIK);

// --- Bagian 2: Logika Absensi ---
date_default_timezone_set('Asia/Jakarta');
$hari_ini = date("Y-m-d");

// Cek apakah data absensi sudah ada untuk NIK dan tanggal hari ini
$sql_cek_absensi = "SELECT waktu_masuk, waktu_keluar FROM absensi WHERE NIK = '$nik' AND tanggal = '$hari_ini' LIMIT 1";
$result = $koneksi->query($sql_cek_absensi);
$absen_tercatat = $result->num_rows > 0 ? $result->fetch_assoc() : null;

if (isset($data->waktu_masuk)) {
    // Logika untuk absen masuk
    if ($absen_tercatat) {
        // Absensi masuk sudah tercatat
        http_response_code(409); // Conflict
        echo json_encode(array("status" => "error", "message" => "Anda sudah melakukan absensi masuk hari ini."));
    } else {
        // Absensi masuk belum tercatat, lakukan INSERT
        $waktu_masuk = $koneksi->real_escape_string($data->waktu_masuk);
        $sql_insert = "INSERT INTO absensi (NIK, tanggal, waktu_masuk) VALUES ('$nik', '$hari_ini', '$waktu_masuk')";
        
        if ($koneksi->query($sql_insert) === TRUE) {
            http_response_code(200); // OK
            echo json_encode(array("status" => "success", "message" => "Absensi masuk berhasil dicatat."));
        } else {
            http_response_code(500); // Internal Server Error
            echo json_encode(array("status" => "error", "message" => "Gagal mencatat absensi masuk: " . $koneksi->error));
        }
    }
} elseif (isset($data->waktu_keluar)) {
    // Logika untuk absen keluar
    if (!$absen_tercatat) {
        // Absensi masuk belum tercatat, tidak bisa absen keluar
        http_response_code(400); // Bad Request
        echo json_encode(array("status" => "error", "message" => "Anda belum melakukan absensi masuk hari ini."));
    } elseif (!empty($absen_tercatat['waktu_keluar'])) {
        // Absensi keluar sudah tercatat dan tidak kosong
        http_response_code(409); // Conflict
        echo json_encode(array("status" => "error", "message" => "Anda sudah melakukan absensi keluar hari ini."));
    } else {
        // Absensi masuk sudah tercatat, lakukan UPDATE untuk waktu keluar
        $waktu_keluar = $koneksi->real_escape_string($data->waktu_keluar);
        $sql_update = "UPDATE absensi SET waktu_keluar = '$waktu_keluar' WHERE NIK = '$nik' AND tanggal = '$hari_ini'";
        
        if ($koneksi->query($sql_update) === TRUE) {
            http_response_code(200); // OK
            echo json_encode(array("status" => "success", "message" => "Absensi keluar berhasil dicatat."));
        } else {
            http_response_code(500); // Internal Server Error
            echo json_encode(array("status" => "error", "message" => "Gagal mencatat absensi keluar: " . $koneksi->error));
        }
    }
} else {
    // Jika tidak ada properti waktu_masuk atau waktu_keluar
    http_response_code(400);
    echo json_encode(array("status" => "error", "message" => "Data absensi tidak lengkap."));
}

$koneksi->close();
?>
