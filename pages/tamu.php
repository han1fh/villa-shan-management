
<?php
session_start();
require_once '../config/database.php';

// Membuat token keamanan untuk form hapus
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Mengambil data tamu
$sql = "SELECT t.*, CASE WHEN tb.id_tamu IS NOT NULL THEN 'Broker' WHEN tl.id_tamu IS NOT NULL THEN 'Langsung' ELSE 'Belum ditentukan' END AS jenis_tamu, pb.nama_pengguna AS nama_broker, tb.id_broker
        FROM tamu t
        LEFT JOIN tamu_broker tb ON tb.id_tamu = t.id_tamu
    LEFT JOIN tamu_langsung tl ON tl.id_tamu = t.id_tamu
    LEFT JOIN pengguna pb ON pb.id_pengguna = tb.id_broker
        ORDER BY nama_tamu ASC";

$stmt = $pdo->query($sql);
$dataTamu = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fungsi untuk mengamankan teks yang ditampilkan
function aman($teks) {
    return htmlspecialchars($teks ?? '', ENT_QUOTES, 'UTF-8');
}

// Pesan notifikasi
$pesan = $_SESSION['pesan_tamu'] ?? '';
unset($_SESSION['pesan_tamu']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Tamu - Villa Shan</title>

    <!-- Menggunakan CSS utama Villa Shan -->
    <link rel="stylesheet" href="../assets/css/style.css">

    <!-- CSS khusus halaman Data Tamu -->
    <style>
        .page-header {
            margin-bottom: 28px;
        }

        .page-header h1 {
            font-size: 23px;
            margin-bottom: 8px;
            color: #252344;
        }

        .page-header p {
            color: #85839A;
            font-size: 12px;
        }

        .add-button {
            display: inline-block;
            background: #5B58EB;
            color: white;
            padding: 11px 17px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 12px;
            white-space: nowrap;
            transition: 0.2s;
        }

        .add-button:hover {
            background: #4642C9;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        .table-card table {
            min-width: 750px;
        }

        .message {
            background: #E9F8F0;
            color: #187345;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 12px;
        }

        .empty {
            text-align: center;
            color: #888;
            padding: 25px;
        }

        .action-buttons {
            white-space: nowrap;
        }

        @media (max-width: 650px) {
            .table-top {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="brand">
            <div class="brand-icon">V</div>
            <div>
                <h2>VILLA SHAN</h2>
                <p>Property Management</p>
            </div>
        </div>

        <p class="menu-title">MENU UTAMA</p>

        <nav>
            <a href="../index.php" class="menu">
                <span>▦</span> Dashboard
            </a>

            <a href="reservasi.php" class="menu">
                <span>▣</span> Reservasi
            </a>

            <a href="kalender.php" class="menu">
    <span>▦</span> Kalender
</a>

            <a href="tamu.php" class="menu active">
                <span>♙</span> Data Tamu
            </a>

           <a href="pembayaran.php" class="menu">
    <span>▤</span> Pembayaran
</a>

            <p class="menu-title">MANAJEMEN</p>

            <a href="tarif_layanan.php" class="menu">
    <span>◇</span> Tarif & Layanan
</a>
            <a href="pengeluaran.php" class="menu">
    <span>▧</span> Pengeluaran
</a>

            <a href="laporan.php" class="menu">
    <span>▥</span> Laporan
</a>
        </nav>

        <div class="sidebar-bottom">
            <p>Villa Shan Management</p>
            <small>Version 1.0</small>
        </div>

    </aside>


    <!-- KONTEN UTAMA -->
    <main class="main-content">

        <!-- HEADER -->
        <header class="page-header">
            <h1>Data Tamu</h1>
            <p>Kelola informasi tamu Villa Shan.</p>
        </header>


        <!-- NOTIFIKASI -->
        <?php if ($pesan !== ''): ?>
            <div class="message">
                <?= aman($pesan) ?>
            </div>
        <?php endif; ?>


        <!-- TABEL DATA TAMU -->
        <div class="table-card">

            <div class="table-top">
                <div>
                    <strong>Daftar Tamu</strong>
                    <p>Informasi seluruh tamu yang terdaftar di Villa Shan.</p>
                </div>

                <a href="kelola_broker.php" class="add-button">Kelola Broker</a>
                <a href="tambah_tamu.php" class="add-button">
                    + Tambah Tamu
                </a>
            </div>

            <div class="table-responsive">

                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>ID Tamu</th>
                            <th>Nama Tamu</th>
                            <th>No. Telepon</th>
                            <th>Alamat</th><th>Jenis Tamu</th><th>Broker</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($dataTamu) > 0): ?>

                            <?php foreach ($dataTamu as $index => $tamu): ?>

                                <tr>
                                    <td><?= $index + 1 ?></td>

                                    <td>
                                        <?= aman($tamu['id_tamu']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= aman($tamu['nama_tamu']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= aman($tamu['no_telepon']) ?>
                                    </td>

                                    <td>
                                        <?= aman($tamu['alamat']) ?>
                                    </td>

                                    <td>
                                        <?= aman($tamu['jenis_tamu']) ?></td><td><?= aman($tamu['nama_broker'] ?? '—') ?></td><td><div class="action-buttons">

                                            <a
                                                href="edit_tamu.php?id=<?= urlencode($tamu['id_tamu']) ?>"
                                                class="edit-button">
                                                Edit
                                            </a>

                                            <form
                                                action="hapus_tamu.php"
                                                method="POST"
                                                class="delete-form"
                                                onsubmit="return confirm('Yakin ingin menghapus data tamu ini?');">

                                                <input
                                                    type="hidden"
                                                    name="id_tamu"
                                                    value="<?= aman($tamu['id_tamu']) ?>">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= aman($_SESSION['csrf_token']) ?>">

                                                <button
                                                    type="submit"
                                                    class="delete-button">
                                                    Hapus
                                                </button>

                                            </form>

                                        </div>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8" class="empty">
                                    Belum ada data tamu.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>
                </table>

            </div>
        </div>

        <footer>
            © 2026 Villa Shan Management System
        </footer>

    </main>

</div>

</body>
</html>
