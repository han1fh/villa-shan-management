<?php

session_start();

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/tagihan.php';

function rupiah($angka) {
    return 'Rp ' . number_format(
        (float)$angka, 0, ',', '.'
    );
}

function e($nilai) {
    return htmlspecialchars(
        (string)$nilai, ENT_QUOTES, 'UTF-8'
    );
}

// Token keamanan
if (empty($_SESSION['csrf_aksi_pembayaran'])) {

    $_SESSION['csrf_aksi_pembayaran'] =
        bin2hex(random_bytes(32));
}

// Notifikasi
$pesan = $_SESSION['pesan_pembayaran'] ?? '';
$error = $_SESSION['error_pembayaran'] ?? '';

unset($_SESSION['pesan_pembayaran']);
unset($_SESSION['error_pembayaran']);

// Mengambil reservasi
$sql = "
    SELECT
        r.id_reservasi,
        r.check_in,
        r.check_out,
        r.status_reservasi,
        t.nama_tamu,
        COALESCE(SUM(p.jumlah), 0) AS total_dibayar
    FROM reservasi r
    JOIN tamu t ON r.id_tamu = t.id_tamu
    LEFT JOIN pembayaran p
        ON r.id_reservasi = p.id_reservasi
    GROUP BY
        r.id_reservasi,
        r.check_in,
        r.check_out,
        r.status_reservasi,
        t.nama_tamu
    ORDER BY r.check_in DESC
";

$reservasi = $pdo->query($sql)->fetchAll(
    PDO::FETCH_ASSOC
);

// Mengambil riwayat transaksi
$sqlRiwayat = "
    SELECT
        p.*,
        t.nama_tamu
    FROM pembayaran p
    JOIN reservasi r
        ON p.id_reservasi = r.id_reservasi
    JOIN tamu t
        ON r.id_tamu = t.id_tamu
    ORDER BY
        p.tgl_pembayaran DESC,
        p.no_pembayaran DESC
";

$riwayat = $pdo->query($sqlRiwayat)->fetchAll(
    PDO::FETCH_ASSOC
);

// Ringkasan pembayaran
$totalTagihan = 0;
$totalDibayar = 0;
$totalSisa = 0;
$totalLebihBayar = 0;
$jumlahLunas = 0;
$jumlahGagal = 0;

$dataTagihan = [];

foreach ($reservasi as $r) {

    $totalDibayar += (float)$r['total_dibayar'];

    try {

        $hasil = hitungTagihan(
            $pdo,
            $r['id_reservasi']
        );

        $dataTagihan[] = $hasil;

        if ($hasil['status_pembayaran'] !== 'Dibatalkan') {

            $totalTagihan += $hasil['total_tagihan'];

            $totalSisa += $hasil['sisa_tagihan'];

            $totalLebihBayar +=
                $hasil['kelebihan_bayar'];

            if ($hasil['status_pembayaran'] === 'Lunas') {

                $jumlahLunas++;
            }
        }

    } catch (RuntimeException $ex) {

        $jumlahGagal++;

        $dataTagihan[] = [

            'reservasi' => $r,

            'total_dibayar' => $r['total_dibayar'],

            'error' => $ex->getMessage()
        ];
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Pembayaran - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=13">

    <style>

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header h1 {
            font-size: 25px;
            color: #0A2353;
            margin-bottom: 7px;
        }

        .page-header p {
            font-size: 13px;
            color: #85839A;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            padding: 20px;
        }

        .summary-card p {
            color: #85839A;
            font-size: 12px;
            margin-bottom: 10px;
        }

        .summary-card h2 {
            color: #0A2353;
            font-size: 20px;
        }

        .table-card {
            background: white;
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 25px;
            overflow: hidden;
        }

        .table-card h2 {
            font-size: 17px;
            color: #0A2353;
            margin-bottom: 8px;
        }

        .table-description {
            font-size: 12px;
            color: #85839A;
            margin-bottom: 18px;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        .table-card table {
            width: 100%;
            min-width: 800px;
            border-collapse: collapse;
        }

        .table-card th,
        .table-card td {
            padding: 13px 10px;
            text-align: left;
            font-size: 12px;
            border-bottom: 1px solid #EEECF6;
        }

        .table-card th {
            background: #F3F5FF;
            color: #0A2353;
            white-space: nowrap;
        }

        .nominal {
            white-space: nowrap;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status-lunas {
            background: #E0F7EC;
            color: #16834B;
        }

        .status-belum-lunas {
            background: #FFF0D8;
            color: #A76B00;
        }

        .status-belum-bayar {
            background: #FCEBEC;
            color: #C24D59;
        }

        .status-lebih-bayar {
            background: #E3F0FF;
            color: #2764B0;
        }

        .status-dibatalkan {
            background: #EEEEF3;
            color: #77748D;
        }

        .btn-primary {
            display: inline-block;
            background: #5B58EB;
            color: white;
            padding: 12px 17px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 12px;
        }

        .payment-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .payment-actions form {
            margin: 0;
        }

        .payment-edit,
        .detail-button {
            display: inline-block;
            background: #EEE9FF;
            color: #6551C7;
            padding: 8px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .payment-delete {
            background: #FCEBEC;
            color: #C24D59;
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            font-size: 11px;
            font-weight: bold;
            cursor: pointer;
        }

        .success-message,
        .error-message {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .success-message {
            background: #E0F7EC;
            color: #16834B;
        }

        .error-message {
            background: #FCEBEC;
            color: #C24D59;
        }

        .empty {
            text-align: center !important;
            padding: 25px !important;
            color: #888;
        }

        @media (max-width: 1100px) {

            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {

            .summary-grid {
                grid-template-columns: 1fr;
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

            <a href="tamu.php" class="menu">
                <span>♙</span> Data Tamu
            </a>

            <a href="pembayaran.php" class="menu active">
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

        <header class="page-header">

            <div>

                <h1>Manajemen Pembayaran</h1>

                <p>
                    Kelola tagihan dan transaksi pembayaran
                    Villa Shan.
                </p>

            </div>

            <a href="tambah_pembayaran.php"
               class="btn-primary">

                + Tambah Pembayaran

            </a>

        </header>

        <!-- NOTIFIKASI -->

        <?php if (isset($_GET['berhasil'])): ?>

            <div class="success-message">
                Pembayaran berhasil ditambahkan.
            </div>

        <?php endif; ?>

        <?php if ($pesan !== ''): ?>

            <div class="success-message">
                <?= e($pesan) ?>
            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="error-message">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($jumlahGagal > 0): ?>

            <div class="error-message">

                <?= $jumlahGagal ?> tagihan belum dapat dihitung.
                Ringkasan tagihan dan sisa pembayaran
                belum mencakup reservasi tersebut.

            </div>

        <?php endif; ?>

        <!-- RINGKASAN -->

        <div class="summary-grid">

            <div class="summary-card">

                <p>Total Tagihan Terhitung</p>

                <h2><?= rupiah($totalTagihan) ?></h2>

            </div>

            <div class="summary-card">

                <p>Total Pembayaran Tercatat</p>

                <h2><?= rupiah($totalDibayar) ?></h2>

            </div>

            <div class="summary-card">

                <p>Total Sisa Tagihan</p>

                <h2><?= rupiah($totalSisa) ?></h2>

            </div>

            <div class="summary-card">

                <p>Reservasi Lunas</p>

                <h2><?= $jumlahLunas ?></h2>

            </div>

        </div>

        <!-- RINGKASAN TAGIHAN -->

        <section class="table-card">

            <h2>Ringkasan Tagihan Reservasi</h2>

            <p class="table-description">
                Total tagihan, pembayaran, dan status
                pelunasan setiap reservasi.
            </p>

            <div class="table-responsive">

                <table>

                    <thead>

                        <tr>

                            <th>ID Reservasi</th>
                            <th>Nama Tamu</th>
                            <th>Total Tagihan</th>
                            <th>Total Dibayar</th>
                            <th>Sisa Tagihan</th>
                            <th>Lebih Bayar</th>
                            <th>Status</th>
                            <th>Aksi</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($dataTagihan as $d): ?>

                            <tr>

                                <td>
                                    <?= e($d['reservasi']['id_reservasi']) ?>
                                </td>

                                <td>
                                    <?= e($d['reservasi']['nama_tamu']) ?>
                                </td>

                                <?php if (isset($d['error'])): ?>

                                    <td colspan="5">

                                        <?= e($d['error']) ?>

                                    </td>

                                <?php else: ?>

                                    <td class="nominal">

                                        <?= rupiah($d['total_tagihan']) ?>

                                    </td>

                                    <td class="nominal">

                                        <?= rupiah($d['total_dibayar']) ?>

                                    </td>

                                    <td class="nominal">

                                        <?= rupiah($d['sisa_tagihan']) ?>

                                    </td>

                                    <td class="nominal">

                                        <?= rupiah($d['kelebihan_bayar']) ?>

                                    </td>

                                    <td>

                                        <?php

                                        $statusClass = strtolower(
                                            str_replace(
                                                ' ',
                                                '-',
                                                $d['status_pembayaran']
                                            )
                                        );

                                        ?>

                                        <span class="status status-<?= e($statusClass) ?>">

                                            <?= e($d['status_pembayaran']) ?>

                                        </span>

                                    </td>

                                <?php endif; ?>

                                <td>

                                    <a
                                        href="detail_tagihan.php?id=<?= urlencode($d['reservasi']['id_reservasi']) ?>"
                                        class="detail-button"
                                    >

                                        Detail

                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (count($dataTagihan) === 0): ?>

                            <tr>

                                <td colspan="8" class="empty">

                                    Belum ada reservasi.

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- RIWAYAT TRANSAKSI -->

        <section class="table-card">

            <h2>Riwayat Transaksi Pembayaran</h2>

            <p class="table-description">
                Daftar seluruh transaksi pembayaran
                yang tercatat.
            </p>

            <div class="table-responsive">

                <table>

                    <thead>

                        <tr>

                            <th>ID Reservasi</th>
                            <th>Nama Tamu</th>
                            <th>No. Pembayaran</th>
                            <th>Jenis</th>
                            <th>Tanggal</th>
                            <th>Jumlah</th>
                            <th>Metode</th>
                            <th>Aksi</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($riwayat as $p): ?>

                            <tr>

                                <td>
                                    <?= e($p['id_reservasi']) ?>
                                </td>

                                <td>
                                    <?= e($p['nama_tamu']) ?>
                                </td>

                                <td>
                                    <?= (int)$p['no_pembayaran'] ?>
                                </td>

                                <td>
                                    <?= e($p['jenis_pembayaran']) ?>
                                </td>

                                <td>
                                    <?= date(
                                        'd-m-Y H:i',
                                        strtotime($p['tgl_pembayaran'])
                                    ) ?>
                                </td>

                                <td class="nominal">
                                    <?= rupiah($p['jumlah']) ?>
                                </td>

                                <td>
                                    <?= e($p['metode']) ?>
                                </td>

                                <td>

                                    <div class="payment-actions">

                                        <a
                                            href="edit_pembayaran.php?id_reservasi=<?= urlencode($p['id_reservasi']) ?>&amp;no_pembayaran=<?= (int)$p['no_pembayaran'] ?>"
                                            class="payment-edit"
                                        >

                                            Edit

                                        </a>

                                        <form
                                            method="POST"
                                            action="hapus_pembayaran.php"
                                            onsubmit="return confirm('Yakin ingin menghapus pembayaran ini?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_aksi_pembayaran']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="id_reservasi"
                                                value="<?= e($p['id_reservasi']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="no_pembayaran"
                                                value="<?= (int)$p['no_pembayaran'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="payment-delete"
                                            >

                                                Hapus

                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (count($riwayat) === 0): ?>

                            <tr>

                                <td colspan="8" class="empty">

                                    Belum ada transaksi pembayaran.

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

</body>

</html>