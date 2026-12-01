<?php

session_start();

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/tagihan.php';

function e($nilai) {
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka) {
    return 'Rp ' . number_format(
        (float)$angka, 0, ',', '.'
    );
}

$id = $_GET['id'] ?? '';

if (!is_string($id) || $id === '') {

    header('Location: pembayaran.php');
    exit;
}

$error = '';
$data = null;

try {

    $data = hitungTagihan($pdo, $id);

} catch (RuntimeException $ex) {

    $error = $ex->getMessage();
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Detail Tagihan - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=13">

    <style>

        .invoice-card {
            background: white;
            padding: 25px;
            border-radius: 14px;
            border: 1px solid #EEECF6;
            margin-bottom: 22px;
        }

        .invoice-card h3 {
            font-size: 17px;
            color: #0A2353;
            margin-bottom: 18px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .info-item p {
            color: #85839A;
            font-size: 12px;
            margin-bottom: 6px;
        }

        .info-item strong {
            font-size: 14px;
        }

        .invoice-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 13px 0;
            border-bottom: 1px solid #EEECF6;
            font-size: 13px;
        }

        .invoice-row strong {
            white-space: nowrap;
        }

        .total-box {
            background: #F0EEFF;
            border-radius: 10px;
            padding: 18px;
            margin-top: 18px;
        }

        .total-box .invoice-row {
            border-bottom: none;
        }

        .total-box h2 {
            color: #5B58EB;
            font-size: 23px;
        }

        .back-button {
            display: inline-block;
            background: #5B58EB;
            color: white;
            padding: 11px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 12px;
        }

        .section-note {
            color: #85839A;
            font-size: 12px;
            margin-bottom: 15px;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        .invoice-card table {
            min-width: 450px;
        }

        .empty-note {
            color: #85839A;
            font-size: 13px;
        }

        @media (max-width: 650px) {

            .info-grid {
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

        <header class="topbar">

            <div>

                <h2>Detail Tagihan</h2>

                <p>
                    Rincian biaya reservasi Villa Shan.
                </p>

            </div>

            <a href="pembayaran.php" class="back-button">

                Kembali

            </a>

        </header>

        <?php if ($error !== ''): ?>

            <div class="message error">

                <?= e($error) ?>

            </div>

        <?php else: ?>

            <?php $r = $data['reservasi']; ?>

            <!-- INFORMASI RESERVASI -->

            <section class="invoice-card">

                <h3>Informasi Reservasi</h3>

                <div class="info-grid">

                    <div class="info-item">

                        <p>ID Reservasi</p>

                        <strong>
                            <?= e($r['id_reservasi']) ?>
                        </strong>

                    </div>

                    <div class="info-item">

                        <p>Nama Tamu</p>

                        <strong>
                            <?= e($r['nama_tamu']) ?>
                        </strong>

                    </div>

                    <div class="info-item">

                        <p>Check-in</p>

                        <strong>
                            <?= date(
                                'd-m-Y',
                                strtotime($r['check_in'])
                            ) ?>
                        </strong>

                    </div>

                    <div class="info-item">

                        <p>Check-out Akhir</p>

                        <strong>
                            <?= date(
                                'd-m-Y',
                                strtotime($data['check_out_akhir'])
                            ) ?>
                        </strong>

                    </div>

                    <div class="info-item">

                        <p>Jumlah Malam</p>

                        <strong>
                            <?= $data['jumlah_malam'] ?> malam
                        </strong>

                    </div>

                    <div class="info-item">

                        <p>Jumlah Tamu</p>

                        <strong>
                            <?= (int)$r['jumlah_tamu'] ?> orang
                        </strong>

                    </div>

                </div>

            </section>

            <!-- RINCIAN TARIF -->

            <section class="invoice-card">

                <h3>Rincian Tarif Menginap</h3>

                <div class="table-responsive">

                    <table>

                        <thead>

                            <tr>
                                <th>Tanggal</th>
                                <th>Jenis Tarif</th>
                                <th>Harga</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($data['rincian_tarif'] as $t): ?>

                                <tr>

                                    <td>

                                        <?= date(
                                            'd-m-Y',
                                            strtotime($t['tanggal'])
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= e(ucwords($t['jenis_tarif'])) ?>

                                    </td>

                                    <td>

                                        <?= rupiah($t['harga']) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div class="invoice-row">

                    <strong>Total Biaya Menginap Awal</strong>

                    <strong>
                        <?= rupiah($data['biaya_menginap']) ?>
                    </strong>

                </div>

            </section>

            <!-- PERPANJANGAN INAP -->

            <?php if (count($data['rincian_perpanjangan']) > 0): ?>

                <section class="invoice-card">

                    <h3>Perpanjangan Inap</h3>

                    <?php foreach ($data['rincian_perpanjangan'] as $p): ?>

                        <div class="invoice-row">

                            <span>

                                Tambahan
                                <?= (int)$p['jumlah_malam'] ?>
                                malam

                            </span>

                            <strong>
                                <?= rupiah($p['biaya']) ?>
                            </strong>

                        </div>

                    <?php endforeach; ?>

                </section>

            <?php endif; ?>

            <!-- FASILITAS DAN LAYANAN -->

            <section class="invoice-card">

                <h3>Fasilitas Berbayar dan Layanan Tambahan</h3>

                <?php foreach ($data['rincian_fasilitas'] as $f): ?>

                    <div class="invoice-row">

                        <span>

                            <?= e($f['nama_fasilitas']) ?>

                            (<?= (int)$f['jumlah'] ?>)

                        </span>

                        <strong>
                            <?= rupiah($f['biaya']) ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

                <?php foreach ($data['rincian_layanan'] as $l): ?>

                    <div class="invoice-row">

                        <span>

                            <?= e($l['nama_layanan']) ?>

                            (<?= (int)$l['jumlah'] ?>)

                        </span>

                        <strong>
                            <?= rupiah($l['subtotal']) ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

                <?php if (
                    count($data['rincian_fasilitas']) === 0 &&
                    count($data['rincian_layanan']) === 0
                ): ?>

                    <p class="empty-note">
                        Tidak ada fasilitas berbayar
                        atau layanan tambahan.
                    </p>

                <?php endif; ?>

            </section>

            <!-- DISKON -->

            <?php if (count($data['rincian_diskon']) > 0): ?>

                <section class="invoice-card">

                    <h3>Diskon Reservasi</h3>

                    <?php foreach ($data['rincian_diskon'] as $d): ?>

                        <div class="invoice-row">

                            <span>
                                <?= e($d['jenis_diskon']) ?>
                            </span>

                            <strong>
                                - <?= rupiah($d['nilai_diskon']) ?>
                            </strong>

                        </div>

                    <?php endforeach; ?>

                </section>

            <?php endif; ?>

            <!-- TOTAL TAGIHAN -->

            <section class="invoice-card">

                <h3>Ringkasan Tagihan</h3>

                <div class="invoice-row">

                    <span>Biaya Menginap Awal</span>

                    <strong>
                        <?= rupiah($data['biaya_menginap']) ?>
                    </strong>

                </div>

                <div class="invoice-row">

                    <span>Biaya Perpanjangan</span>

                    <strong>
                        <?= rupiah($data['biaya_perpanjangan']) ?>
                    </strong>

                </div>

                <div class="invoice-row">

                    <span>Fasilitas Berbayar</span>

                    <strong>
                        <?= rupiah($data['biaya_fasilitas']) ?>
                    </strong>

                </div>

                <div class="invoice-row">

                    <span>Layanan Tambahan</span>

                    <strong>
                        <?= rupiah($data['biaya_layanan']) ?>
                    </strong>

                </div>

                <div class="invoice-row">

                    <span>

                        Denda Kapasitas

                        (<?= $data['kelebihan_tamu'] ?> orang melebihi batas normal; denda sekali)

                    </span>

                    <strong>
                        <?= rupiah($data['biaya_denda']) ?>
                    </strong>

                </div>

                <div class="invoice-row">

                    <span>Subtotal</span>

                    <strong>
                        <?= rupiah($data['subtotal']) ?>
                    </strong>

                </div>

                <div class="invoice-row">

                    <span>Total Diskon</span>

                    <strong>
                        - <?= rupiah($data['total_diskon']) ?>
                    </strong>

                </div>

                <div class="total-box">

                    <div class="invoice-row">

                        <strong>Total Tagihan</strong>

                        <h2>
                            <?= rupiah($data['total_tagihan']) ?>
                        </h2>

                    </div>

                </div>

                <div class="invoice-row">

                    <span>Total Pembayaran Tercatat</span>

                    <strong>
                        <?= rupiah($data['total_dibayar']) ?>
                    </strong>

                </div>

                <div class="invoice-row">

                    <strong>Sisa Tagihan</strong>

                    <strong>
                        <?= rupiah($data['sisa_tagihan']) ?>
                    </strong>

                </div>

                <?php if ($data['kelebihan_bayar'] > 0): ?>

                    <div class="invoice-row">

                        <span>Kelebihan Pembayaran</span>

                        <strong>

                            <?= rupiah($data['kelebihan_bayar']) ?>

                        </strong>

                    </div>

                <?php endif; ?>

                <div class="invoice-row">

                    <strong>Status Pembayaran</strong>

                    <strong>

                        <?= e($data['status_pembayaran']) ?>

                    </strong>

                </div>

            </section>

            <!-- DEPOSIT -->

            <section class="invoice-card">

                <h3>Informasi Deposit</h3>

                <p class="section-note">
                    Deposit dicatat secara terpisah
                    dan tidak mengurangi tagihan sewa.
                </p>

                <div class="table-responsive">

                    <table>

                        <thead>

                            <tr>

                                <th>No.</th>
                                <th>Jumlah</th>
                                <th>Potongan</th>
                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($data['rincian_deposit'] as $d): ?>

                                <tr>

                                    <td>
                                        <?= (int)$d['no_deposit'] ?>
                                    </td>

                                    <td>
                                        <?= rupiah($d['jumlah']) ?>
                                    </td>

                                    <td>
                                        <?= rupiah($d['potongan']) ?>
                                    </td>

                                    <td>
                                        <?= e(ucfirst($d['status_deposit'])) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (
                                count($data['rincian_deposit']) === 0
                            ): ?>

                                <tr>

                                    <td colspan="4">

                                        Belum ada deposit.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        <?php endif; ?>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

</body>

</html>