<?php
// =============================================================================
// FILE: backup.php
// DESKRIPSI: Skrip untuk melakukan backup seluruh database 'kasir' ke dalam 
//            sebuah file .sql yang dapat diunduh oleh pengguna.
// =============================================================================

session_start();

// Keamanan: Pastikan hanya pengguna yang sudah login yang bisa mengakses
if (!isset($_SESSION['id_pengguna'])) {
    die("Akses ditolak. Silakan login terlebih dahulu.");
}

// --- Konfigurasi Database ---
$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "kasir";

// --- Fungsi untuk melakukan backup ---
function backup_database($host, $user, $pass, $name) {
    
    // Koneksi ke database
    $mysqli = new mysqli($host, $user, $pass, $name);
    if ($mysqli->connect_error) {
        die("Koneksi gagal: " . $mysqli->connect_error);
    }
    $mysqli->set_charset("utf8");

    // Mengambil daftar semua tabel di database
    $tables = array();
    $result = $mysqli->query("SHOW TABLES");
    while ($row = $result->fetch_row()) {
        $tables[] = $row[0];
    }

    $sql_script = "";
    
    // Header untuk file SQL
    $sql_script .= "-- Backup Database: `{$name}`\n";
    $sql_script .= "-- Tanggal: " . date('Y-m-d H:i:s') . "\n";
    $sql_script .= "-- ------------------------------------------------------\n\n";

    // Iterasi melalui setiap tabel
    foreach ($tables as $table) {
        
        // 1. Dapatkan struktur tabel (CREATE TABLE)
        $result = $mysqli->query("SHOW CREATE TABLE `{$table}`");
        $row = $result->fetch_row();
        
        $sql_script .= "\n\n--\n-- Struktur tabel `{$table}`\n--\n\n";
        $sql_script .= "DROP TABLE IF EXISTS `{$table}`;\n";
        $sql_script .= $row[1] . ";\n\n";
        
        // 2. Dapatkan data dari tabel (INSERT INTO)
        $result = $mysqli->query("SELECT * FROM `{$table}`");
        $num_fields = $result->field_count;
        
        if($result->num_rows > 0) {
            $sql_script .= "--\n-- Memasukkan data untuk tabel `{$table}`\n--\n\n";
            
            while ($row = $result->fetch_row()) {
                $sql_script .= "INSERT INTO `{$table}` VALUES(";
                for ($j = 0; $j < $num_fields; $j++) {
                    // Membersihkan data agar aman untuk dimasukkan ke dalam query
                    $row[$j] = addslashes($row[$j]);
                    $row[$j] = preg_replace("/\n/", "\\n", $row[$j]);
                    
                    if (isset($row[$j])) {
                        $sql_script .= '"' . $row[$j] . '"';
                    } else {
                        $sql_script .= '""';
                    }
                    if ($j < ($num_fields - 1)) {
                        $sql_script .= ',';
                    }
                }
                $sql_script .= ");\n";
            }
        }
    }

    $mysqli->close();
    return $sql_script;
}

// --- Eksekusi dan Download ---

// Panggil fungsi backup
$backup_content = backup_database($db_host, $db_user, $db_pass, $db_name);

// Siapkan nama file
$file_name = $db_name . '_backup_' . date('Y-m-d_H-i-s') . '.sql';

// Atur header HTTP untuk memaksa browser mengunduh file
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($file_name) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . strlen($backup_content));

// Cetak konten SQL ke output, yang akan diunduh oleh browser
echo $backup_content;
exit();

?>
