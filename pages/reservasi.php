
<?php
session_start();
require_once '../config/database.php';

function aman($teks) {
    return htmlspecialchars((string)($teks ?? ''), ENT_QUOTES, 'UTF-8');
}

// Token keamanan untuk proses hapus
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Mengambil data reservasi
$sql = "
    SELECT
        r.id_reservasi,
        r.id_tamu,
        r.check_in,
        r.check_out,
        r.jumlah_tamu,
        r.status_reservasi,
        t.nama_tamu,
        v.nama_villa,
        p.nama_pengguna
    FROM reservasi r
    JOIN tamu t ON r.id_tamu = t.id_tamu
    JOIN villa v ON r.id_villa = v.id_villa
    JOIN pengguna p ON r.id_pengguna = p.id_pengguna
    ORDER BY r.check_in DESC
";

$stmt = $pdo->query($sql);
$dataReservasi = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pesan notifikasi
$pesan = $_SESSION['pesan_reservasi'] ?? '';
$jenisPesan = $_SESSION['jenis_pesan_reservasi'] ?? 'success';

unset($_SESSION['pesan_reservasi']);
unset($_SESSION['jenis_pesan_reservasi']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservasi - Villa Shan</title>

    <link rel="stylesheet" href="../assets/css/style.css">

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
            min-width: 1100px;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            background: #E9E8FF;
            color: #514BD0;
            white-space: nowrap;
        }

        .status.selesai {
            background: #E9F8F0;
            color: #187345;
        }

        .status.dibatalkan {
            background: #FCEBEC;
            color: #B53C48;
        }

        .empty {
            text-align: center;
            color: #888;
            padding: 25px;
        }

        .message {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 12px;
        }

        .message.success {
            background: #E9F8F0;
            color: #187345;
        }

        .message.error {
            background: #FCEBEC;
            color: #B53C48;
        }

        .action-buttons {
            display: flex;
            align-items: center;
            gap: 7px;
            white-space: nowrap;
        }

        .edit-action,
        .delete-action {
            border: none;
            border-radius: 6px;
            padding: 7px 11px;
            font-size: 11px;
            text-decoration: none;
            cursor: pointer;
        }

        .edit-action {
            background: #E9E8FF;
            color: #514BD0;
        }

        .edit-action:hover {
            background: #DAD8FF;
        }

        .delete-action {
            background: #FCEBEC;
            color: #B53C48;
        }

        .delete-action:hover {
            background: #F8D9DC;
        }

        .delete-form {
            margin: 0;
        }
    </style>
</head>

<body>

<div class="container">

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

            <a href="reservasi.php" class="menu active">
                <span>▣</span> Reservasi
            </a>

            <a href="kalender.php" class="menu">
    <span>▦</span> Kalender
</a>

            <a href="tamu.php" class="menu">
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

    <main class="main-content">

        <header class="page-header">
            <h1>Reservasi</h1>
            <p>Kelola pemesanan dan jadwal menginap Villa Shan.</p>
        </header>

        <?php if ($pesan !== ''): ?>
            <div class="message <?= aman($jenisPesan) ?>">
                <?= aman($pesan) ?>
            </div>
        <?php endif; ?>

        <div class="table-card">

            <div class="table-top">
                <div>
                    <strong>Daftar Reservasi</strong>
                    <p>Informasi seluruh pemesanan Villa Shan.</p>
                </div>

                <a href="tambah_reservasi.php" class="add-button">
                    + Tambah Reservasi
                </a>
            </div>

            <div class="table-responsive">

                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>ID Reservasi</th>
                            <th>Nama Tamu</th>
                            <th>Villa</th>
                            <th>Check-in</th>
                            <th>Check-out</th>
                            <th>Jumlah Tamu</th>
                            <th>Staf</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($dataReservasi) > 0): ?>

                            <?php foreach ($dataReservasi as $i => $r): ?>

                                <?php
                                $statusClass = strtolower($r['status_reservasi']);
                                ?>

                                <tr>
                                    <td><?= $i + 1 ?></td>

                                    <td>
                                        <?= aman($r['id_reservasi']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= aman($r['nama_tamu']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= aman($r['nama_villa']) ?>
                                    </td>

                                    <td>
                                        <?= date('d-m-Y H:i', strtotime($r['check_in'])) ?>
                                    </td>

                                    <td>
                                        <?= date('d-m-Y H:i', strtotime($r['check_out'])) ?>
                                    </td>

                                    <td>
                                        <?= aman($r['jumlah_tamu']) ?> orang
                                    </td>

                                    <td>
                                        <?= aman($r['nama_pengguna']) ?>
                                    </td>

                                    <td>
                                        <span class="status <?= aman($statusClass) ?>">
                                            <?= aman($r['status_reservasi']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="action-buttons">

                                            <a
                                                href="edit_reservasi.php?id=<?= urlencode($r['id_reservasi']) ?>"
                                                class="edit-action">
                                                Edit
                                            </a>

                                            <form
                                                action="hapus_reservasi.php"
                                                method="POST"
                                                class="delete-form"
                                                onsubmit="return confirm('Yakin ingin menghapus reservasi <?= aman($r['id_reservasi']) ?>? Data yang masih memiliki transaksi terkait tidak dapat dihapus.');">

                                                <input
                                                    type="hidden"
                                                    name="id_reservasi"
                                                    value="<?= aman($r['id_reservasi']) ?>">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= aman($_SESSION['csrf_token']) ?>">

                                                <button
                                                    type="submit"
                                                    class="delete-action">
                                                    Hapus
                                                </button>

                                            </form>

                                        </div>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="10" class="empty">
                                    Belum ada data reservasi.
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
