<?php
require 'vendor/autoload.php'; // pastikan path ini sesuai lokasi autoload.php

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// --- Koneksi Database ---
$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);
if ($koneksi->connect_error) {
    die("Koneksi database gagal: " . $koneksi->connect_error);
}

$spreadsheet = new Spreadsheet();

// === Helper function buat isi sheet ===
function buatSheet($spreadsheet, $index, $title, $header, $query, $koneksi) {
    if ($index == 0) {
        $sheet = $spreadsheet->getActiveSheet();
    } else {
        $sheet = $spreadsheet->createSheet();
    }
    $sheet->setTitle($title);

    // header
    $sheet->fromArray([$header], NULL, 'A1');

    // data
    $result = $koneksi->query($query);
    if ($result && $result->num_rows > 0) {
        $rowNum = 2;
        while ($row = $result->fetch_assoc()) {
            $sheet->fromArray(array_values($row), NULL, 'A' . $rowNum);
            $rowNum++;
        }
    }
}

// === Buat semua sheet ===
buatSheet($spreadsheet, 0, 'Transaksi',
    ['ID Transaksi','ID Pengguna','ID Pihak','Jenis Transaksi','Tanggal','Total Harga','Catatan','Status'],
    "SELECT id_transaksi,id_pengguna,id_pihak,jenis_transaksi,tanggal_transaksi,total_harga_transaksi,catatan,status_transaksi FROM transaksi ORDER BY tanggal_transaksi DESC",
    $koneksi);

buatSheet($spreadsheet, 1, 'Saldo Kas',
    ['ID Kas','Tanggal','Keterangan','Jenis','Jumlah','Saldo Akhir','ID Pengguna','Status'],
    "SELECT id_kas,tanggal,keterangan,jenis,jumlah,saldo_akhir,id_pengguna,status FROM saldo_kas ORDER BY tanggal DESC",
    $koneksi);

buatSheet($spreadsheet, 2, 'Detail Transaksi',
    ['ID Detail','ID Transaksi','ID Barang','Kuantitas','Harga Satuan'],
    "SELECT id_detail,id_transaksi,id_barang,kuantitas,harga_satuan FROM detail_transaksi",
    $koneksi);

buatSheet($spreadsheet, 3, 'Barang',
    ['ID Barang','Nama Barang','ID Kategori','Harga Beli','Harga Jual','Stok'],
    "SELECT id_barang,nama_barang,id_kategori,harga_beli,harga_jual,stok FROM barang",
    $koneksi);

buatSheet($spreadsheet, 4, 'Mitra',
    ['ID Pihak','Nama','Jenis Pihak','Alamat','Kontak'],
    "SELECT id_pihak,nama,jenis_pihak,alamat,kontak FROM pihak_lain",
    $koneksi);

buatSheet($spreadsheet, 5, 'Detail Sortir',
    ['ID Detail Sortir','ID Sortir','ID Barang Hasil','Kuantitas Hasil'],
    "SELECT id_detail_sortir,id_sortir,id_barang_hasil,kuantitas_hasil FROM detail_sortir",
    $koneksi);

buatSheet($spreadsheet, 6, 'Proses Sortir',
    ['ID Sortir','ID Barang Sumber','Kuantitas Sumber','Tanggal Sortir','ID Pengguna','Tanggal Proses'],
    "SELECT id_sortir,id_barang_sumber,kuantitas_sumber,tanggal_sortir,id_pengguna,tanggal_proses FROM proses_sortir",
    $koneksi);

buatSheet($spreadsheet, 7, 'Absensi',
    ['ID','NIK','Tanggal','Waktu Masuk','Waktu Keluar','Status'],
    "SELECT id,NIK,tanggal,waktu_masuk,waktu_keluar,status FROM absensi",
    $koneksi);

buatSheet($spreadsheet, 8, 'Gaji Karyawan',
    ['ID Gaji','ID Karyawan','Nama Karyawan','Jenis Gaji','Jumlah','Tanggal','Username'],
    "SELECT id_gaji,id_karyawan,nama_karyawan,jenis_gaji,jumlah,tanggal,username FROM gaji",
    $koneksi);

buatSheet($spreadsheet, 9, 'Karyawan',
    ['NIK','Nama','Jabatan','Status'],
    "SELECT NIK,nama,jabatan,status FROM karyawan",
    $koneksi);

buatSheet($spreadsheet, 10, 'Statistik Harga Mitra',
    ['ID Statistik','ID Pihak','ID Barang','Harga Tertinggi','Harga Terendah','Total Akumulasi Harga','Jumlah Transaksi','Harga Terakhir','Tanggal Update Terakhir'],
    "SELECT id_statistik,id_pihak,id_barang,harga_tertinggi,harga_terendah,total_akumulasi_harga,jumlah_transaksi,harga_terakhir,tanggal_update_terakhir FROM statistik_harga_mitra",
    $koneksi);

// === Simpan file Excel ===
$writer = new Xlsx($spreadsheet);
$filename = "export_data.xlsx";

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment; filename=\"$filename\"");
header('Cache-Control: max-age=0');

$writer->save('php://output');
exit;
