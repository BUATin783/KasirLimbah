<?php
// =============================================================================
// FILE: sampah.php
// DESKRIPSI: Menampilkan riwayat transaksi yang sudah dihapus sementara
//            dan memungkinkan pemulihan atau penghapusan permanen.
// =============================================================================

session_start();

if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit();
}

$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "kasir";

$koneksi = new mysqli($servername, $username, $password, $dbname);
if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Fungsi untuk mendeteksi perangkat seluler
function isMobileDevice() {
    return preg_match("/(android|avantgo|blackberry|bolt|boost|cricket|docomo|fone|hiptop|mini|mobi|palm|phone|pie|tablet|up\\.browser|up\\.link|webos|wos)/i", $_SERVER["HTTP_USER_AGENT"]);
}
$is_mobile = isMobileDevice();

// Mengambil semua transaksi yang berstatus 'dihapus'
$sql_transaksi = "SELECT T.id_transaksi, T.tanggal_transaksi, T.jenis_transaksi, P.username AS nama_pengguna, PL.nama AS nama_buyer_supplier, T.id_pihak FROM Transaksi AS T JOIN Pengguna AS P ON T.id_pengguna = P.id_pengguna LEFT JOIN Pihak_Lain AS PL ON T.id_pihak = PL.id_pihak WHERE T.status_transaksi = 'dihapus' ORDER BY T.tanggal_transaksi DESC";
$stmt_transaksi = $koneksi->prepare($sql_transaksi);
$stmt_transaksi->execute();
$result_transaksi = $stmt_transaksi->get_result();
$rows = [];
if ($result_transaksi) {
    while ($row = $result_transaksi->fetch_assoc()) {
        $rows[] = $row;
    }
}

// Mengambil detail item untuk setiap transaksi yang dihapus
$grouped_transactions = [];
if (!empty($rows)) {
    $transaction_ids = array_column($rows, 'id_transaksi');
    $placeholders = implode(',', array_fill(0, count($transaction_ids), '?'));
    $sql_details = "SELECT DT.id_transaksi, DT.kuantitas, DT.harga_satuan, (DT.kuantitas * DT.harga_satuan) AS total_harga_item, B.nama_barang FROM Detail_Transaksi AS DT JOIN Barang AS B ON DT.id_barang = B.id_barang WHERE DT.id_transaksi IN ($placeholders)";
    $stmt_details = $koneksi->prepare($sql_details);
    $stmt_details->bind_param(str_repeat('s', count($transaction_ids)), ...$transaction_ids);
    $stmt_details->execute();
    $result_details = $stmt_details->get_result();

    $details_map = [];
    while ($detail_row = $result_details->fetch_assoc()) {
        $details_map[$detail_row['id_transaksi']][] = $detail_row;
    }

    foreach ($rows as $row) {
        $id = $row['id_transaksi'];
        $grouped_transactions[$id] = $row;
        $grouped_transactions[$id]['items'] = $details_map[$id] ?? [];
        $grouped_transactions[$id]['total_transaksi'] = array_sum(array_column($grouped_transactions[$id]['items'], 'total_harga_item'));
    }
}

// Menutup koneksi database
$stmt_transaksi->close();
if (isset($stmt_details)) $stmt_details->close();
$koneksi->close();

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keranjang Sampah - Riwayat Transaksi Dihapus</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; }
        /* Style untuk modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgb(0,0,0);
            background-color: rgba(0,0,0,0.4);
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background-color: #fefefe;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            width: 90%;
            max-width: 400px;
            text-align: center;
        }
        .close-button {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
        }
        .close-button:hover, .close-button:focus {
            color: #000;
            text-decoration: none;
            cursor: pointer;
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">

<div class="container mx-auto p-4 sm:p-6 lg:p-8">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Keranjang Sampah</h1>
        <a href="riwayat.php" class="inline-flex items-center px-4 py-2 text-sm font-medium text-indigo-600 border border-indigo-600 rounded-full hover:bg-indigo-50 transition-colors">
            <i class="fas fa-arrow-left mr-2"></i>
            Kembali ke Riwayat
        </a>
    </div>

    <?php if (empty($grouped_transactions)): ?>
        <div class="text-center py-10 border border-gray-200 rounded-lg bg-white shadow-sm">
            <p class="text-gray-500 text-lg">Tidak ada transaksi di keranjang sampah.</p>
        </div>
    <?php else: ?>
        <div id="trash-container">
            <?php if ($is_mobile): ?>
                <div class="space-y-4">
                    <?php foreach ($grouped_transactions as $id_transaksi => $transaction_data): ?>
                    <div class="bg-white rounded-lg shadow-sm p-4 border border-gray-100">
                        <div class="flex justify-between items-start pb-3 mb-3 border-b border-dashed">
                            <div>
                                <div class="text-sm font-semibold text-gray-900">#<?php echo htmlspecialchars($id_transaksi); ?></div>
                                <div class="text-xs text-gray-500"><?php echo date('d M Y, H:i', strtotime($transaction_data['tanggal_transaksi'])); ?></div>
                            </div>
                            <?php if ($transaction_data['jenis_transaksi'] == 'Jual'): ?>
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">Jual</span>
                            <?php else: ?>
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">Beli</span>
                            <?php endif; ?>
                        </div>
                        <div class="space-y-2 mb-3">
                             <?php foreach($transaction_data['items'] as $item): ?>
                                <div class="flex justify-between items-center text-sm">
                                    <span class="text-gray-700 flex-1 pr-2"><?php echo htmlspecialchars($item['nama_barang']); ?> <span class="text-xs">(<?php echo htmlspecialchars($item['kuantitas']); ?> x <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?>)</span></span>
                                    <span class="font-medium text-gray-800">Rp <?php echo number_format($item['total_harga_item'], 0, ',', '.'); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="flex justify-between items-center mb-2">
                             <span class="text-sm font-bold text-gray-900">Total</span>
                             <span class="text-sm font-bold text-gray-900">Rp <?php echo number_format($transaction_data['total_transaksi'], 0, ',', '.'); ?></span>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" class="restore-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full hover:bg-green-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                <i class="fas fa-undo"></i>
                                <span>Kembalikan</span>
                            </button>
                            <button type="button" class="perma-delete-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-red-700 bg-red-100 rounded-full hover:bg-red-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                <i class="fas fa-trash-alt"></i>
                                <span>Hapus Permanen</span>
                            </button>
                        </div>
                        <div class="text-xs text-gray-500 text-right mt-2">
                            Oleh: <?php echo htmlspecialchars($transaction_data['nama_pengguna']); ?> | Mitra: <?php echo htmlspecialchars($transaction_data['nama_buyer_supplier'] ?? 'N/A'); ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto bg-white rounded-lg shadow-sm border border-gray-100">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50 sticky top-0">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID Transaksi</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tanggal</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Detail Item</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Total Transaksi</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Info Lain</th>
                                <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($grouped_transactions as $id_transaksi => $transaction_data): ?>
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap align-top">
                                        <div class="text-sm font-semibold text-gray-900">#<?php echo htmlspecialchars($id_transaksi); ?></div>
                                        <?php if ($transaction_data['jenis_transaksi'] == 'Jual'): ?>
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">Jual</span>
                                        <?php else: ?>
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">Beli</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 align-top"><?php echo date('d M Y, H:i', strtotime($transaction_data['tanggal_transaksi'])); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 align-top">
                                        <?php foreach($transaction_data['items'] as $item): ?>
                                            <div class="mb-1">
                                                <span class="font-medium text-gray-800"><?php echo htmlspecialchars($item['nama_barang']); ?></span>
                                                <span class="text-xs">(<?php echo htmlspecialchars($item['kuantitas']); ?> x <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?>)</span>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-bold text-gray-800 align-top">Rp <?php echo number_format($transaction_data['total_transaksi'], 0, ',', '.'); ?></td>
                                     <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 align-top">
                                        <div>Oleh: <span class="font-medium text-gray-800"><?php echo htmlspecialchars($transaction_data['nama_pengguna']); ?></span></div>
                                        <div>Mitra: <span class="font-medium text-gray-800"><?php echo htmlspecialchars($transaction_data['nama_buyer_supplier'] ?? 'N/A'); ?></span></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-medium align-top">
                                        <div class="flex justify-center items-center gap-2">
                                            <button type="button" class="restore-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full hover:bg-green-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                                <i class="fas fa-undo"></i>
                                                <span>Kembalikan</span>
                                            </button>
                                            <button type="button" class="perma-delete-btn flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-red-700 bg-red-100 rounded-full hover:bg-red-200 transition-colors" data-id="<?php echo htmlspecialchars($id_transaksi); ?>">
                                                <i class="fas fa-trash-alt"></i>
                                                <span>Hapus Permanen</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal untuk konfirmasi hapus permanen -->
<div id="permaDeleteModal" class="modal">
    <div class="modal-content">
        <span class="close-button">&times;</span>
        <h3 class="text-xl font-bold mb-4">Hapus Permanen</h3>
        <p class="mb-6">
            Anda yakin ingin menghapus transaksi ini secara <span class="font-bold text-red-600">permanen</span>?
            Aksi ini tidak dapat diurungkan.
        </p>
        <div class="flex justify-end gap-3">
            <button id="cancelDelete" type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-200 rounded-lg hover:bg-gray-300">Batal</button>
            <button id="confirmDelete" type="button" class="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700">Ya, Hapus Permanen</button>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const trashContainer = document.getElementById('trash-container');
        const modal = document.getElementById('permaDeleteModal');
        const confirmBtn = document.getElementById('confirmDelete');
        const cancelBtn = document.getElementById('cancelDelete');
        const closeBtn = document.querySelector('.close-button');
        let transactionIdToDelete = null;

        if (trashContainer) {
            trashContainer.addEventListener('click', async function(e) {
                const restoreBtn = e.target.closest('.restore-btn');
                const permaDeleteBtn = e.target.closest('.perma-delete-btn');

                if (restoreBtn) {
                    const transactionId = restoreBtn.dataset.id;
                    const row = restoreBtn.closest('tr') || restoreBtn.closest('.bg-white.rounded-lg');
                    try {
                        const response = await fetch(`manage_transaksi.php?id=${transactionId}&action=restore`);
                        const result = await response.json();
                        if (result.success) {
                            alert('Transaksi berhasil dikembalikan.');
                            if (row) {
                                row.remove();
                            }
                        } else {
                            throw new Error(result.message || 'Gagal mengembalikan transaksi.');
                        }
                    } catch (error) {
                        console.error('Error:', error);
                        alert('Terjadi kesalahan saat mencoba mengembalikan transaksi. ' + error.message);
                    }
                    return;
                }

                if (permaDeleteBtn) {
                    transactionIdToDelete = permaDeleteBtn.dataset.id;
                    modal.style.display = "flex";
                }
            });
        }

        // Handle modal button clicks
        confirmBtn.addEventListener('click', async () => {
            if (transactionIdToDelete) {
                const row = document.querySelector(`[data-id="${transactionIdToDelete}"]`).closest('tr') || document.querySelector(`[data-id="${transactionIdToDelete}"]`).closest('.bg-white.rounded-lg');
                modal.style.display = "none";
                try {
                    const response = await fetch(`manage_transaksi.php?id=${transactionIdToDelete}&action=perma-delete`);
                    const result = await response.json();
                    if (result.success) {
                        alert('Transaksi berhasil dihapus permanen.');
                        if (row) {
                            row.remove();
                        }
                    } else {
                        throw new Error(result.message || 'Gagal menghapus transaksi.');
                    }
                } catch (error) {
                    console.error('Error:', error);
                    alert('Terjadi kesalahan saat mencoba menghapus permanen transaksi. ' + error.message);
                }
                transactionIdToDelete = null;
            }
        });

        cancelBtn.addEventListener('click', () => {
            modal.style.display = "none";
            transactionIdToDelete = null;
        });

        closeBtn.addEventListener('click', () => {
            modal.style.display = "none";
            transactionIdToDelete = null;
        });

        window.onclick = function(event) {
            if (event.target == modal) {
                modal.style.display = "none";
                transactionIdToDelete = null;
            }
        }
    });
</script>

</body>
</html>
