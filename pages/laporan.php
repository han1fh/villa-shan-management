
<?php

session_start();

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';

function e($nilai) {
    return htmlspecialchars(
        (string)($nilai ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka) {
    return 'Rp ' . number_format(
        (float)$angka, 0, ',', '.'
    );
}

// ==========================================
// 1. KONFIGURASI PERIODE
// ==========================================

$idVilla = 'V001';

$bulan = filter_var(
    $_GET['bulan'] ?? date('n'),
    FILTER_VALIDATE_INT
);

$tahun = filter_var(
    $_GET['tahun'] ?? date('Y'),
    FILTER_VALIDATE_INT
);

if ($bulan < 1 || $bulan > 12) {
    $bulan = (int)date('n');
}

if ($tahun < 2000 || $tahun > 2100) {
    $tahun = (int)date('Y');
}

$namaBulan = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

$awal = new DateTimeImmutable(
    sprintf('%04d-%02d-01', $tahun, $bulan)
);

$akhir = $awal->modify('+1 month');

$tanggalAwal = $awal->format('Y-m-d');

$tanggalAkhir = $akhir->format('Y-m-d');

$jumlahHari = (int)$awal->format('t');

$periode = $namaBulan[$bulan] . ' ' . $tahun;

// ==========================================
// 2. FUNGSI RINGKASAN KEUANGAN
// ==========================================

function ringkasanKeuangan(
    $pdo,
    $idVilla,
    $awal,
    $akhir
) {

    // Total pemasukan dari pembayaran.

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(p.jumlah), 0)

        FROM pembayaran p

        JOIN reservasi r
            ON p.id_reservasi = r.id_reservasi

        WHERE r.id_villa = :villa

          AND p.tgl_pembayaran >= :awal

          AND p.tgl_pembayaran < :akhir
    ");

    $stmt->execute([
        'villa' => $idVilla,
        'awal' => $awal,
        'akhir' => $akhir
    ]);

    $pemasukan = (float)$stmt->fetchColumn();

    // Total pengeluaran berdasarkan penanggung.

    $stmt = $pdo->prepare("
        SELECT

            COALESCE(SUM(jumlah), 0)
                AS total_pengeluaran,

            COALESCE(
                SUM(
                    CASE
                        WHEN LOWER(TRIM(penanggung_biaya))
                            = 'pemilik'
                        THEN jumlah
                        ELSE 0
                    END
                ), 0
            ) AS beban_pemilik,

            COALESCE(
                SUM(
                    CASE
                        WHEN LOWER(TRIM(penanggung_biaya))
                            = 'tamu'
                        THEN jumlah
                        ELSE 0
                    END
                ), 0
            ) AS beban_tamu

        FROM pengeluaran

        WHERE id_villa = :villa

          AND tgl_pengeluaran >= :awal

          AND tgl_pengeluaran < :akhir
    ");

    $stmt->execute([
        'villa' => $idVilla,
        'awal' => $awal,
        'akhir' => $akhir
    ]);

    $pengeluaran = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $total = (float)$pengeluaran['total_pengeluaran'];

    $pemilik = (float)$pengeluaran['beban_pemilik'];

    $tamu = (float)$pengeluaran['beban_tamu'];

    return [
        'pemasukan' => $pemasukan,
        'pengeluaran' => $total,
        'beban_pemilik' => $pemilik,
        'beban_tamu' => $tamu,
        'beban_lain' => $total - $pemilik - $tamu,
        'selisih' => $pemasukan - $pemilik
    ];
}

// ==========================================
// 3. RINGKASAN BULAN TERPILIH
// ==========================================

$keuangan = ringkasanKeuangan(
    $pdo,
    $idVilla,
    $tanggalAwal,
    $tanggalAkhir
);

// ==========================================
// 4. JUMLAH RESERVASI
// ==========================================

$stmt = $pdo->prepare("
    SELECT

        COUNT(*) AS total_reservasi,

        COUNT(*) FILTER (
            WHERE LOWER(status_reservasi)
                = 'selesai'
        ) AS selesai,

        COUNT(*) FILTER (
            WHERE LOWER(status_reservasi)
                = 'dikonfirmasi'
        ) AS dikonfirmasi,

        COUNT(*) FILTER (
            WHERE LOWER(status_reservasi)
                = 'dibatalkan'
        ) AS dibatalkan,

        COALESCE(
            SUM(jumlah_tamu) FILTER (
                WHERE LOWER(status_reservasi)
                    <> 'dibatalkan'
            ), 0
        ) AS total_tamu

    FROM reservasi

    WHERE id_villa = :villa

      AND check_in >= :awal

      AND check_in < :akhir
");

$stmt->execute([
    'villa' => $idVilla,
    'awal' => $tanggalAwal,
    'akhir' => $tanggalAkhir
]);

$statReservasi = $stmt->fetch(
    PDO::FETCH_ASSOC
);

// ==========================================
// 5. TINGKAT HUNIAN VILLA
// ==========================================

// Mengambil tanggal checkout terakhir,
// termasuk perpanjangan inap.

$stmt = $pdo->prepare("
    SELECT

        r.id_reservasi,

        r.check_in,

        GREATEST(
            r.check_out,
            COALESCE(
                p.checkout_terakhir,
                r.check_out
            )
        ) AS check_out_akhir

    FROM reservasi r

    LEFT JOIN (

        SELECT

            id_reservasi,

            MAX(tgl_checkout_baru)
                AS checkout_terakhir

        FROM perpanjangan_inap

        GROUP BY id_reservasi

    ) p

        ON r.id_reservasi = p.id_reservasi

    WHERE r.id_villa = :villa

      AND LOWER(r.status_reservasi)
          <> 'dibatalkan'

      AND r.check_in < :akhir

      AND GREATEST(
          r.check_out,
          COALESCE(
              p.checkout_terakhir,
              r.check_out
          )
      ) > :awal
");

$stmt->execute([
    'villa' => $idVilla,
    'awal' => $tanggalAwal,
    'akhir' => $tanggalAkhir
]);

$dataHunian = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// Menghitung malam terisi tanpa
// menghitung tanggal yang sama dua kali.

$malamTerisi = [];

foreach ($dataHunian as $r) {

    $checkIn = new DateTimeImmutable(
        substr($r['check_in'], 0, 10)
    );

    $checkOut = new DateTimeImmutable(
        substr($r['check_out_akhir'], 0, 10)
    );

    $mulai = $checkIn > $awal
        ? $checkIn
        : $awal;

    $selesai = $checkOut < $akhir
        ? $checkOut
        : $akhir;

    for (
        $tanggal = $mulai;
        $tanggal < $selesai;
        $tanggal = $tanggal->modify('+1 day')
    ) {

        $malamTerisi[
            $tanggal->format('Y-m-d')
        ] = true;
    }
}

$jumlahMalamTerisi = count($malamTerisi);

$jumlahMalamKosong =
    $jumlahHari - $jumlahMalamTerisi;

$tingkatHunian = round(
    $jumlahMalamTerisi / $jumlahHari * 100,
    1
);

// ==========================================
// 6. GRAFIK KEUANGAN ENAM BULAN
// ==========================================

$dataGrafik = [];

$nilaiMaksimum = 1;

for ($i = 5; $i >= 0; $i--) {

    $awalGrafik = $awal->modify(
        '-' . $i . ' months'
    );

    $akhirGrafik = $awalGrafik->modify(
        '+1 month'
    );

    $hasil = ringkasanKeuangan(
        $pdo,
        $idVilla,
        $awalGrafik->format('Y-m-d'),
        $akhirGrafik->format('Y-m-d')
    );

    $hasil['label'] =
        substr(
            $namaBulan[
                (int)$awalGrafik->format('n')
            ],
            0,
            3
        )
        . ' '
        . $awalGrafik->format('y');

    $dataGrafik[] = $hasil;

    $nilaiMaksimum = max(
        $nilaiMaksimum,
        $hasil['pemasukan'],
        $hasil['beban_pemilik']
    );
}

// ==========================================
// 7. PENGELUARAN PER KATEGORI
// ==========================================

$stmt = $pdo->prepare("
    SELECT

        k.nama_kategori,

        COUNT(*) AS jumlah_transaksi,

        SUM(p.jumlah) AS total

    FROM pengeluaran p

    JOIN kategori_pengeluaran k

        ON p.id_kategori = k.id_kategori

    WHERE p.id_villa = :villa

      AND p.tgl_pengeluaran >= :awal

      AND p.tgl_pengeluaran < :akhir

    GROUP BY k.id_kategori, k.nama_kategori

    ORDER BY total DESC
");

$stmt->execute([
    'villa' => $idVilla,
    'awal' => $tanggalAwal,
    'akhir' => $tanggalAkhir
]);

$dataKategori = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// ==========================================
// 8. RIWAYAT PEMASUKAN
// ==========================================

$stmt = $pdo->prepare("
    SELECT

        p.id_reservasi,

        t.nama_tamu,

        p.tgl_pembayaran,

        p.jenis_pembayaran,

        p.jumlah,

        p.metode

    FROM pembayaran p

    JOIN reservasi r

        ON p.id_reservasi = r.id_reservasi

    JOIN tamu t

        ON r.id_tamu = t.id_tamu

    WHERE r.id_villa = :villa

      AND p.tgl_pembayaran >= :awal

      AND p.tgl_pembayaran < :akhir

    ORDER BY p.tgl_pembayaran DESC
");

$stmt->execute([
    'villa' => $idVilla,
    'awal' => $tanggalAwal,
    'akhir' => $tanggalAkhir
]);

$dataPemasukan = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// ==========================================
// 9. RIWAYAT PENGELUARAN
// ==========================================

$stmt = $pdo->prepare("
    SELECT

        p.id_pengeluaran,

        p.tgl_pengeluaran,

        k.nama_kategori,

        p.keterangan,

        p.penanggung_biaya,

        p.jumlah

    FROM pengeluaran p

    JOIN kategori_pengeluaran k

        ON p.id_kategori = k.id_kategori

    WHERE p.id_villa = :villa

      AND p.tgl_pengeluaran >= :awal

      AND p.tgl_pengeluaran < :akhir

    ORDER BY p.tgl_pengeluaran DESC
");

$stmt->execute([
    'villa' => $idVilla,
    'awal' => $tanggalAwal,
    'akhir' => $tanggalAkhir
]);

$dataPengeluaran = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Laporan - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=22">

    <style>

        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .report-filter {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            background: white;
            padding: 18px;
            border-radius: 12px;
            border: 1px solid #EEECF6;
            margin-bottom: 25px;
        }

        .report-filter select {
            padding: 11px 15px;
            border: 1px solid #DCE2EE;
            border-radius: 8px;
            color: #252344;
            background: white;
        }

        .report-button {
            background: #5B58EB;
            color: white;
            padding: 12px 17px;
            border-radius: 8px;
            border: none;
            font-weight: bold;
            font-size: 12px;
            cursor: pointer;
            text-decoration: none;
        }

        .report-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 25px;
        }

        .report-stat {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 13px;
            padding: 22px;
            min-width: 0;
        }

        .report-stat p {
            color: #85839A;
            font-size: 12px;
            margin: 12px 0;
        }

        .report-stat h2 {
            font-size: 22px;
            color: #0A2353;
            overflow-wrap: anywhere;
        }

        .report-stat small {
            display: block;
            font-size: 11px;
            color: #85839A;
            margin-top: 10px;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #EEE9FF;
            color: #5B58EB;
            border-radius: 10px;
            font-size: 20px;
        }

        .report-card {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 13px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .report-card h3 {
            color: #0A2353;
            font-size: 17px;
            margin-bottom: 10px;
        }

        .report-description {
            color: #85839A;
            font-size: 12px;
            line-height: 1.7;
            margin-bottom: 25px;
        }

        .chart-scroll {
            overflow-x: auto;
        }

        .chart-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 20px;
            min-width: 500px;
        }

        .chart-column {
            text-align: center;
        }

        .chart-bars {
            height: 230px;
            display: flex;
            justify-content: center;
            align-items: flex-end;
            gap: 7px;
            border-bottom: 1px solid #DCE2EE;
            background: repeating-linear-gradient(
                to top,
                transparent 0,
                transparent 56px,
                #F0EDF9 56px,
                #F0EDF9 57px
            );
        }

        .chart-bar {
            width: 32%;
            max-width: 35px;
            border-radius: 5px 5px 0 0;
        }

        .income-bar {
            background: #5B58EB;
        }

        .expense-bar {
            background: #BB63FF;
        }

        .chart-label {
            color: #85839A;
            font-size: 11px;
            margin-top: 12px;
        }

        .chart-legend {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 20px;
            margin-top: 25px;
            font-size: 12px;
        }

        .legend-color {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 3px;
            margin-right: 5px;
        }

        .report-two-columns {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .category-item {
            margin-bottom: 20px;
        }

        .category-label {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 12px;
            margin-bottom: 9px;
        }

        .progress-track {
            height: 11px;
            background: #EEE9FF;
            border-radius: 8px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(
                90deg,
                #5B58EB,
                #BB63FF
            );
            border-radius: 8px;
        }

        .category-percent {
            color: #85839A;
            font-size: 11px;
            margin-top: 6px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #EEECF6;
            font-size: 13px;
        }

        .summary-row strong {
            color: #0A2353;
        }

        .occupancy-number {
            color: #5B58EB;
            font-size: 38px;
            font-weight: bold;
            margin: 18px 0;
        }

        .occupancy-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 7px;
            margin-top: 22px;
        }

        .occupancy-day {
            border-radius: 6px;
            text-align: center;
            padding: 10px 2px;
            font-size: 12px;
            font-weight: bold;
        }

        .occupied-day {
            background: #D9CFFF;
            color: #5B58EB;
        }

        .empty-day {
            background: #DDF5E9;
            color: #16834B;
        }

        .report-table {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        .report-table th {
            padding: 13px;
            background: #F6F5FC;
            text-align: left;
            color: #77748D;
            font-size: 12px;
        }

        .report-table td {
            padding: 14px 13px;
            border-bottom: 1px solid #EEECF6;
            font-size: 12px;
        }

        .report-note {
            color: #85839A;
            font-size: 12px;
            line-height: 1.8;
            margin-bottom: 25px;
        }

        .positive {
            color: #16834B !important;
        }

        .negative {
            color: #C44265 !important;
        }

        .purple {
            color: #5B58EB !important;
        }

        .print-only {
            display: none;
        }

        @media (max-width: 1100px) {

            .report-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .report-two-columns {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {

            .report-grid {
                grid-template-columns: 1fr;
            }
        }

        @media print {

            @page {
                size: A4 landscape;
                margin: 12mm;
            }

            body {
                background: white;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .sidebar,
            .report-filter,
            .no-print,
            footer {
                display: none !important;
            }

            .print-only {
                display: block;
            }

            .container {
                display: block;
            }

            .main-content {
                padding: 0;
                width: 100%;
            }

            .report-grid {
                grid-template-columns: repeat(4, 1fr);
            }

            .report-card,
            .report-stat {
                break-inside: avoid;
                box-shadow: none;
            }

            .table-responsive,
            .chart-scroll {
                overflow: visible;
            }

            .report-table,
            .chart-grid {
                min-width: 0;
            }

            tr {
                break-inside: avoid;
            }

            thead {
                display: table-header-group;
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

            <a href="laporan.php" class="menu active">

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

        <header class="report-header">

            <div class="topbar" style="margin:0">

                <div>

                    <h2>Laporan Villa Shan</h2>

                    <p>

                        Ringkasan performa dan keuangan
                        villa periode <?= e($periode) ?>.

                    </p>

                </div>

            </div>

            <button
                type="button"
                class="report-button no-print"
                onclick="window.print()"
            >

                Cetak Laporan

            </button>

        </header>

        <p class="print-only report-description">

            Dicetak pada <?= date('d/m/Y H:i') ?>

        </p>

        <!-- FILTER PERIODE -->

        <form method="GET" class="report-filter">

            <strong style="font-size:13px">

                Periode Laporan

            </strong>

            <select name="bulan">

                <?php foreach ($namaBulan as $n => $nama): ?>

                    <option
                        value="<?= $n ?>"
                        <?= $bulan === $n ? 'selected' : '' ?>
                    >

                        <?= e($nama) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <select name="tahun">

                <?php for (
                    $y = max(2000, min(2020, $tahun));
                    $y <= min(2100, max((int)date('Y') + 5, $tahun));
                    $y++
                ): ?>

                    <option
                        value="<?= $y ?>"
                        <?= $tahun === $y ? 'selected' : '' ?>
                    >

                        <?= $y ?>

                    </option>

                <?php endfor; ?>

            </select>

            <button type="submit" class="report-button">

                Tampilkan

            </button>

            <a href="laporan.php"
               class="cancel-button">

                Bulan Ini

            </a>

        </form>

        <!-- RINGKASAN UTAMA -->

        <section class="report-grid">

            <div class="report-stat">

                <div class="stat-icon">↙</div>

                <p>Total Pemasukan</p>

                <h2 class="positive">

                    <?= rupiah($keuangan['pemasukan']) ?>

                </h2>

                <small>Pembayaran tercatat</small>

            </div>

            <div class="report-stat">

                <div class="stat-icon">↗</div>

                <p>Beban Pemilik</p>

                <h2 class="negative">

                    <?= rupiah($keuangan['beban_pemilik']) ?>

                </h2>

                <small>Pengeluaran ditanggung pemilik</small>

            </div>

            <div class="report-stat">

                <div class="stat-icon">▤</div>

                <p>Selisih Keuangan</p>

                <h2 class="<?= $keuangan['selisih'] >= 0 ? 'positive' : 'negative' ?>">

                    <?= rupiah($keuangan['selisih']) ?>

                </h2>

                <small>Pemasukan dikurangi beban pemilik</small>

            </div>

            <div class="report-stat">

                <div class="stat-icon">▦</div>

                <p>Tingkat Hunian Terjadwal</p>

                <h2 class="purple">

                    <?= number_format(
                        $tingkatHunian, 1, ',', '.'
                    ) ?>%

                </h2>

                <small>

                    <?= $jumlahMalamTerisi ?>

                    dari <?= $jumlahHari ?> malam

                </small>

            </div>

        </section>

        <!-- GRAFIK KEUANGAN -->

        <section class="report-card">

            <h3>Tren Keuangan Enam Bulan</h3>

            <p class="report-description">

                Perbandingan pemasukan dan beban pemilik
                selama enam bulan hingga periode terpilih.

                Arahkan kursor pada batang untuk melihat
                nominalnya.

            </p>

            <div class="chart-scroll">

                <div class="chart-grid">

                    <?php foreach ($dataGrafik as $g): ?>

                        <?php

                        $tinggiPemasukan =
                            $g['pemasukan']
                            / $nilaiMaksimum * 100;

                        $tinggiPengeluaran =
                            $g['beban_pemilik']
                            / $nilaiMaksimum * 100;

                        ?>

                        <div class="chart-column">

                            <div class="chart-bars">

                                <div
                                    class="chart-bar income-bar"
                                    style="height:<?= $tinggiPemasukan ?>%"
                                    title="Pemasukan: <?= rupiah($g['pemasukan']) ?>"
                                ></div>

                                <div
                                    class="chart-bar expense-bar"
                                    style="height:<?= $tinggiPengeluaran ?>%"
                                    title="Beban pemilik: <?= rupiah($g['beban_pemilik']) ?>"
                                ></div>

                            </div>

                            <div class="chart-label">

                                <?= e($g['label']) ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </div>

            <div class="chart-legend">

                <span>

                    <span class="legend-color income-bar"></span>

                    Pemasukan

                </span>

                <span>

                    <span class="legend-color expense-bar"></span>

                    Beban Pemilik

                </span>

            </div>

        </section>

        <!-- RINCIAN KEUANGAN -->

        <div class="report-two-columns">

            <section class="report-card">

                <h3>Ringkasan Keuangan</h3>

                <p class="report-description">

                    Periode <?= e($periode) ?>

                </p>

                <div class="summary-row">

                    <span>Total Pemasukan</span>

                    <strong class="positive">

                        <?= rupiah($keuangan['pemasukan']) ?>

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Total Pengeluaran</span>

                    <strong>

                        <?= rupiah($keuangan['pengeluaran']) ?>

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Ditanggung Pemilik</span>

                    <strong class="negative">

                        <?= rupiah($keuangan['beban_pemilik']) ?>

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Ditanggung Tamu</span>

                    <strong>

                        <?= rupiah($keuangan['beban_tamu']) ?>

                    </strong>

                </div>

                <?php if ($keuangan['beban_lain'] != 0): ?>

                    <div class="summary-row">

                        <span>Penanggung Lainnya</span>

                        <strong>

                            <?= rupiah($keuangan['beban_lain']) ?>

                        </strong>

                    </div>

                <?php endif; ?>

                <div class="summary-row">

                    <span>Selisih Keuangan</span>

                    <strong class="<?= $keuangan['selisih'] >= 0 ? 'positive' : 'negative' ?>">

                        <?= rupiah($keuangan['selisih']) ?>

                    </strong>

                </div>

            </section>

            <!-- GRAFIK KATEGORI -->

            <section class="report-card">

                <h3>Pengeluaran per Kategori</h3>

                <p class="report-description">

                    Distribusi seluruh pengeluaran tercatat.

                </p>

                <?php if (empty($dataKategori)): ?>

                    <p class="empty-data">

                        Belum ada pengeluaran pada periode ini.

                    </p>

                <?php endif; ?>

                <?php foreach ($dataKategori as $k): ?>

                    <?php

                    $persentase =
                        $keuangan['pengeluaran'] > 0

                        ? (float)$k['total']
                          / $keuangan['pengeluaran'] * 100

                        : 0;

                    ?>

                    <div class="category-item">

                        <div class="category-label">

                            <span>

                                <?= e($k['nama_kategori']) ?>

                            </span>

                            <strong>

                                <?= rupiah($k['total']) ?>

                            </strong>

                        </div>

                        <div class="progress-track">

                            <div
                                class="progress-fill"
                                style="width:<?= $persentase ?>%"
                            ></div>

                        </div>

                        <p class="category-percent">

                            <?= number_format(
                                $persentase, 1, ',', '.'
                            ) ?>%

                            · <?= e($k['jumlah_transaksi']) ?>

                            transaksi

                        </p>

                    </div>

                <?php endforeach; ?>

            </section>

        </div>

        <!-- STATISTIK RESERVASI -->

        <div class="report-two-columns">

            <section class="report-card">

                <h3>Statistik Reservasi</h3>

                <p class="report-description">

                    Berdasarkan tanggal check-in
                    pada periode terpilih.

                </p>

                <div class="summary-row">

                    <span>Total Reservasi</span>

                    <strong>

                        <?= e($statReservasi['total_reservasi']) ?>

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Reservasi Selesai</span>

                    <strong class="positive">

                        <?= e($statReservasi['selesai']) ?>

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Reservasi Dikonfirmasi</span>

                    <strong class="purple">

                        <?= e($statReservasi['dikonfirmasi']) ?>

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Reservasi Dibatalkan</span>

                    <strong class="negative">

                        <?= e($statReservasi['dibatalkan']) ?>

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Jumlah Tamu Terjadwal</span>

                    <strong>

                        <?= e($statReservasi['total_tamu']) ?>

                        orang

                    </strong>

                </div>

            </section>

            <!-- TINGKAT HUNIAN -->

            <section class="report-card">

                <h3>Tingkat Hunian Villa</h3>

                <div class="occupancy-number">

                    <?= number_format(
                        $tingkatHunian, 1, ',', '.'
                    ) ?>%

                </div>

                <div class="progress-track">

                    <div
                        class="progress-fill"
                        style="width:<?= $tingkatHunian ?>%"
                    ></div>

                </div>

                <div class="summary-row">

                    <span>Malam Terisi</span>

                    <strong>

                        <?= $jumlahMalamTerisi ?> malam

                    </strong>

                </div>

                <div class="summary-row">

                    <span>Malam Tidak Terisi</span>

                    <strong>

                        <?= $jumlahMalamKosong ?> malam

                    </strong>

                </div>

                <div class="occupancy-grid">

                    <?php for (
                        $hari = 1;
                        $hari <= $jumlahHari;
                        $hari++
                    ): ?>

                        <?php

                        $tgl = sprintf(
                            '%04d-%02d-%02d',
                            $tahun,
                            $bulan,
                            $hari
                        );

                        $terisi = isset(
                            $malamTerisi[$tgl]
                        );

                        ?>

                        <div
                            class="occupancy-day <?= $terisi ? 'occupied-day' : 'empty-day' ?>"
                            title="<?= e($tgl) ?>: <?= $terisi ? 'Terisi' : 'Tidak terisi' ?>"
                        >

                            <?= $hari ?>

                        </div>

                    <?php endfor; ?>

                </div>

                <div class="chart-legend">

                    <span>

                        <span
                            class="legend-color"
                            style="background:#D9CFFF"
                        ></span>

                        Terisi

                    </span>

                    <span>

                        <span
                            class="legend-color"
                            style="background:#DDF5E9"
                        ></span>

                        Tidak Terisi

                    </span>

                </div>

            </section>

        </div>

        <!-- RIWAYAT PEMASUKAN -->

        <section class="report-card">

            <h3>Rincian Pemasukan</h3>

            <p class="report-description">

                <?= count($dataPemasukan) ?>

                transaksi pembayaran pada

                <?= e($periode) ?>.

            </p>

            <div class="table-responsive">

                <table class="report-table">

                    <thead>

                        <tr>

                            <th>ID Reservasi</th>

                            <th>Nama Tamu</th>

                            <th>Tanggal</th>

                            <th>Jenis</th>

                            <th>Metode</th>

                            <th>Jumlah</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($dataPemasukan)): ?>

                            <tr>

                                <td colspan="6"
                                    class="empty-data">

                                    Belum ada pemasukan.

                                </td>

                            </tr>

                        <?php endif; ?>

                        <?php foreach ($dataPemasukan as $p): ?>

                            <tr>

                                <td>

                                    <?= e($p['id_reservasi']) ?>

                                </td>

                                <td>

                                    <?= e($p['nama_tamu']) ?>

                                </td>

                                <td>

                                    <?= date(
                                        'd/m/Y',
                                        strtotime($p['tgl_pembayaran'])
                                    ) ?>

                                </td>

                                <td>

                                    <?= e($p['jenis_pembayaran']) ?>

                                </td>

                                <td>

                                    <?= e($p['metode']) ?>

                                </td>

                                <td class="positive">

                                    <?= rupiah($p['jumlah']) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                    <tfoot>

                        <tr>

                            <th colspan="5">

                                Total Pemasukan

                            </th>

                            <th class="positive">

                                <?= rupiah($keuangan['pemasukan']) ?>

                            </th>

                        </tr>

                    </tfoot>

                </table>

            </div>

        </section>

        <!-- RIWAYAT PENGELUARAN -->

        <section class="report-card">

            <h3>Rincian Pengeluaran</h3>

            <p class="report-description">

                <?= count($dataPengeluaran) ?>

                transaksi pengeluaran pada

                <?= e($periode) ?>.

            </p>

            <div class="table-responsive">

                <table class="report-table">

                    <thead>

                        <tr>

                            <th>ID Pengeluaran</th>

                            <th>Tanggal</th>

                            <th>Kategori</th>

                            <th>Keterangan</th>

                            <th>Penanggung</th>

                            <th>Jumlah</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($dataPengeluaran)): ?>

                            <tr>

                                <td colspan="6"
                                    class="empty-data">

                                    Belum ada pengeluaran.

                                </td>

                            </tr>

                        <?php endif; ?>

                        <?php foreach ($dataPengeluaran as $p): ?>

                            <tr>

                                <td>

                                    <?= e($p['id_pengeluaran']) ?>

                                </td>

                                <td>

                                    <?= date(
                                        'd/m/Y',
                                        strtotime($p['tgl_pengeluaran'])
                                    ) ?>

                                </td>

                                <td>

                                    <?= e($p['nama_kategori']) ?>

                                </td>

                                <td>

                                    <?= e($p['keterangan'] ?? '-') ?>

                                </td>

                                <td>

                                    <?= e(ucfirst($p['penanggung_biaya'])) ?>

                                </td>

                                <td class="negative">

                                    <?= rupiah($p['jumlah']) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                    <tfoot>

                        <tr>

                            <th colspan="5">

                                Total Pengeluaran

                            </th>

                            <th class="negative">

                                <?= rupiah($keuangan['pengeluaran']) ?>

                            </th>

                        </tr>

                    </tfoot>

                </table>

            </div>

        </section>

        <div class="report-note">

            <strong>Catatan Laporan:</strong>

            <p>

                Pemasukan dihitung berdasarkan tanggal
                pembayaran yang tercatat, bukan tanggal
                menginap.

                Selisih keuangan belum merupakan laba bersih
                karena belum memperhitungkan seluruh
                komponen akuntansi.

            </p>

            <p>

                Tingkat hunian dihitung berdasarkan jumlah
                malam reservasi yang tidak dibatalkan,
                termasuk perpanjangan inap dan reservasi
                mendatang pada periode terpilih.

            </p>

        </div>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

</body>

</html>
