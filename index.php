<?php

session_start();

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/config/database.php';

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
// 1. STATISTIK DASHBOARD
// ==========================================

$totalTamu = (int)$pdo->query("
    SELECT COUNT(*) FROM tamu
")->fetchColumn();

$totalReservasi = (int)$pdo->query("
    SELECT COUNT(*) FROM reservasi
")->fetchColumn();

$totalVilla = (int)$pdo->query("
    SELECT COUNT(*) FROM villa
")->fetchColumn();

$totalTransaksi = (int)$pdo->query("
    SELECT COUNT(*) FROM pembayaran
")->fetchColumn();

$totalPembayaran = (float)$pdo->query("
    SELECT COALESCE(SUM(jumlah), 0)
    FROM pembayaran
")->fetchColumn();

// ==========================================
// 2. MENENTUKAN MINGGU KALENDER
// ==========================================

$hariIni = date('Y-m-d');

$namaHari = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu'
];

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

$minggu = filter_var(
    $_GET['minggu'] ?? 0,
    FILTER_VALIDATE_INT
);

if (
    $minggu === false ||
    $minggu < -520 ||
    $minggu > 520
) {
    $minggu = 0;
}

$awalMinggu = new DateTimeImmutable(
    'monday this week'
);

$awalMinggu = $awalMinggu->setTime(0, 0);

$awalMinggu = $awalMinggu->modify(
    sprintf('%+d weeks', $minggu)
);

$akhirMinggu = $awalMinggu->modify('+6 days');

$batasMinggu = $awalMinggu->modify('+7 days');

function tanggalIndonesia($tanggal, $namaBulan) {

    return $tanggal->format('j')
        . ' '
        . $namaBulan[(int)$tanggal->format('n')]
        . ' '
        . $tanggal->format('Y');
}

// ==========================================
// 3. MENGAMBIL RESERVASI MINGGUAN
// ==========================================

$sql = "
    SELECT
        r.id_reservasi,
        r.check_in,
        r.check_out,
        r.jumlah_tamu,
        r.status_reservasi,
        t.nama_tamu, t.id_tamu, CASE WHEN tb.id_tamu IS NOT NULL THEN 'Broker' WHEN tl.id_tamu IS NOT NULL THEN 'Langsung' ELSE 'Belum ditentukan' END AS jenis_tamu, pb.nama_pengguna AS nama_broker, tb.id_broker,
        v.nama_villa,

        GREATEST(
            r.check_out,
            COALESCE(
                p.checkout_terakhir,
                r.check_out
            )
        ) AS check_out_akhir

    FROM reservasi r

    JOIN tamu t
        ON r.id_tamu = t.id_tamu

    LEFT JOIN tamu_broker tb ON tb.id_tamu = t.id_tamu
    LEFT JOIN tamu_langsung tl ON tl.id_tamu = t.id_tamu
    LEFT JOIN pengguna pb ON pb.id_pengguna = tb.id_broker

    JOIN villa v
        ON r.id_villa = v.id_villa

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

      AND r.status_reservasi <> 'dibatalkan'

      AND r.check_in <
          CAST(:akhir AS timestamp)

      AND GREATEST(
          r.check_out,
          COALESCE(
              p.checkout_terakhir,
              r.check_out
          )
      ) >= CAST(:awal AS timestamp)

    ORDER BY r.check_in ASC
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    'villa' => 'V001',
    'awal' => $awalMinggu->format('Y-m-d'),
    'akhir' => $batasMinggu->format('Y-m-d')
]);

$reservasiMingguan = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// ==========================================
// 4. MENYUSUN DATA KALENDER
// ==========================================

$dataMingguan = [];

$malamTerisi = 0;

for ($i = 0; $i < 7; $i++) {

    $objTanggal = $awalMinggu->modify(
        '+' . $i . ' days'
    );

    $tanggal = $objTanggal->format('Y-m-d');

    $dataMingguan[$tanggal] = [
        'tanggal' => $tanggal,
        'hari' => $namaHari[$i],
        'nomor' => $objTanggal->format('j'),
        'terisi' => false,
        'check_in' => false,
        'check_out' => false,
        'reservasi' => []
    ];

    foreach ($reservasiMingguan as $r) {

        $checkIn = substr(
            $r['check_in'], 0, 10
        );

        $checkOut = substr(
            $r['check_out_akhir'], 0, 10
        );

        $menginap = (
            $tanggal >= $checkIn &&
            $tanggal < $checkOut
        );

        $isCheckIn = $tanggal === $checkIn;

        $isCheckOut = $tanggal === $checkOut;

        if ($menginap) {
            $dataMingguan[$tanggal]['terisi'] = true;
        }

        if ($isCheckIn) {
            $dataMingguan[$tanggal]['check_in'] = true;
        }

        if ($isCheckOut) {
            $dataMingguan[$tanggal]['check_out'] = true;
        }

        if ($menginap || $isCheckOut) {

            $r['aktivitas'] = $isCheckIn
                ? 'Check-in'
                : ($isCheckOut
                    ? 'Check-out'
                    : 'Menginap');

            $dataMingguan[$tanggal]['reservasi'][] = $r;
        }
    }

    if ($dataMingguan[$tanggal]['terisi']) {
        $malamTerisi++;
    }
}

$malamKosong = 7 - $malamTerisi;

$tingkatHunian = round(
    ($malamTerisi / 7) * 100,
    1
);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard - Villa Shan</title>

    <link rel="stylesheet"
          href="assets/css/style.css?v=16">

    <style>

        /* HEADER */

        .dashboard-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 25px;
        }

        .dashboard-topbar h2 {
            font-size: 23px;
            color: #252344;
        }

        .dashboard-topbar p {
            font-size: 12px;
            color: #85839A;
            margin-top: 6px;
        }

        .admin-label {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 9px;
            padding: 11px 16px;
            font-size: 12px;
            font-weight: bold;
            color: #5B58EB;
        }

        /* WELCOME */

        .dashboard-welcome {
            background: linear-gradient(
                120deg,
                #0A2353,
                #5B58EB,
                #8C62E9
            );
            border-radius: 16px;
            padding: 30px;
            color: white;
            margin-bottom: 25px;
        }

        .dashboard-welcome h1 {
            font-size: 28px;
            margin-bottom: 12px;
        }

        .dashboard-welcome p {
            font-size: 13px;
            line-height: 1.8;
            color: #EEECFF;
        }

        .welcome-button {
            display: inline-block;
            background: white;
            color: #5B58EB;
            padding: 11px 17px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 12px;
            font-weight: bold;
            margin-top: 18px;
        }

        /* STATISTIK */

        .dashboard-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .dashboard-stat {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 13px;
            padding: 20px;
        }

        .dashboard-stat p {
            color: #85839A;
            font-size: 12px;
            margin: 12px 0 8px;
        }

        .dashboard-stat h2 {
            font-size: 27px;
            color: #252344;
        }

        .dashboard-stat a {
            display: inline-block;
            font-size: 11px;
            color: #5B58EB;
            text-decoration: none;
            margin-top: 12px;
        }

        .stat-symbol {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            background: #EEE9FF;
            color: #5B58EB;
            border-radius: 10px;
            font-size: 20px;
        }

        .dashboard-income {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .dashboard-income p {
            font-size: 12px;
            color: #85839A;
            margin-bottom: 10px;
        }

        .dashboard-income h2 {
            font-size: 28px;
            color: #5B58EB;
        }

        .primary-link {
            display: inline-block;
            background: #5B58EB;
            color: white;
            padding: 11px 15px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 12px;
        }

        /* KALENDER MINGGUAN */

        .weekly-card {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 25px;
        }

        .weekly-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
        }

        .weekly-heading h3 {
            font-size: 18px;
            color: #0A2353;
        }

        .weekly-heading p {
            font-size: 12px;
            color: #85839A;
            margin-top: 6px;
        }

        .week-navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }

        .week-navigation h4 {
            font-size: 14px;
            color: #252344;
        }

        .week-buttons {
            display: flex;
            gap: 7px;
        }

        .week-button {
            background: #F0EEFF;
            color: #5B58EB;
            padding: 9px 13px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 12px;
            font-weight: bold;
        }

        .week-button:hover {
            background: #E2DEFF;
        }

        .week-scroll {
            overflow-x: auto;
        }

        .week-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 8px;
            min-width: 590px;
        }

        .week-day {
            border: 2px solid transparent;
            border-radius: 10px;
            min-height: 135px;
            padding: 12px 7px;
            cursor: pointer;
            font-family: Arial, sans-serif;
            text-align: center;
            color: #252344;
            transition: 0.2s;
            min-width: 0;
        }

        .week-day:hover {
            border-color: #5B58EB;
        }

        .week-day.selected {
            border-color: #5B58EB;
        }

        .week-day.today {
            box-shadow: inset 0 0 0 1px #5B58EB;
        }

        .week-name {
            display: block;
            font-size: 11px;
            color: #77748D;
            margin-bottom: 10px;
        }

        .week-number {
            display: block;
            font-size: 23px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .week-status {
            display: block;
            font-size: 10px;
            font-weight: bold;
            margin-bottom: 7px;
        }

        .week-guest {
            display: block;
            font-size: 10px;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        .available {
            background: #DDF5E9;
        }

        .occupied {
            background: #E8E2FF;
        }

        .checkin {
            background: #C9B8FF;
        }

        .checkout {
            background: #FFE7B9;
        }

        .turnover {
            background: linear-gradient(
                135deg,
                #FFE7B9 50%,
                #C9B8FF 50%
            );
        }

        .week-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 18px;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 11px;
            color: #77748D;
        }

        .legend-color {
            width: 12px;
            height: 12px;
            border-radius: 3px;
        }

        /* DETAIL TANGGAL */

        .weekly-detail {
            background: #F6F5FC;
            border: 1px solid #EEECF6;
            border-radius: 11px;
            padding: 20px;
            margin-top: 22px;
        }

        .weekly-detail h4 {
            color: #252344;
            font-size: 15px;
            margin-bottom: 14px;
        }

        .weekly-reservation {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 9px;
            padding: 16px;
            margin-top: 10px;
        }

        .weekly-reservation h5 {
            font-size: 14px;
            color: #5B58EB;
            margin-bottom: 14px;
        }

        .weekly-info {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 14px;
            font-size: 12px;
        }

        .weekly-info p {
            color: #85839A;
            margin-bottom: 5px;
        }

        .weekly-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 16px;
        }

        .detail-link {
            display: inline-block;
            background: #EEE9FF;
            color: #6551C7;
            padding: 9px 12px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 11px;
            font-weight: bold;
        }

        .available-text {
            color: #16834B;
            font-size: 13px;
            line-height: 1.6;
        }

        /* STATISTIK MINGGUAN */

        .week-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-top: 20px;
        }

        .week-summary-item {
            background: #F6F5FC;
            border-radius: 9px;
            padding: 15px;
        }

        .week-summary-item p {
            font-size: 11px;
            color: #85839A;
            margin-bottom: 7px;
        }

        .week-summary-item strong {
            font-size: 19px;
            color: #5B58EB;
        }

        @media (max-width: 1100px) {

            .dashboard-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {

            .dashboard-stats {
                grid-template-columns: 1fr;
            }

            .week-summary {
                grid-template-columns: 1fr;
            }

            .weekly-info {
                grid-template-columns: 1fr;
            }

            .dashboard-welcome {
                padding: 22px;
            }

            .weekly-card {
                padding: 15px;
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

            <a href="index.php" class="menu active">
                <span>▦</span> Dashboard
            </a>

            <a href="pages/reservasi.php" class="menu">
                <span>▣</span> Reservasi
            </a>

            <a href="pages/kalender.php" class="menu">
                <span>▦</span> Kalender
            </a>

            <a href="pages/tamu.php" class="menu">
                <span>♙</span> Data Tamu
            </a>

            <a href="pages/pembayaran.php" class="menu">
                <span>▤</span> Pembayaran
            </a>

            <p class="menu-title">MANAJEMEN</p>

            <a href="pages/tarif_layanan.php" class="menu">
    <span>◇</span> Tarif & Layanan
</a>

            <a href="pages/pengeluaran.php" class="menu">
    <span>▧</span> Pengeluaran
</a>

            <a href="pages/laporan.php" class="menu">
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

        <header class="dashboard-topbar">

            <div>

                <h2>Dashboard</h2>

                <p>
                    Sistem Manajemen Penyewaan Villa Shan
                </p>

            </div>

            <div class="admin-label">

                ♙ Administrator

            </div>

        </header>

        <!-- WELCOME -->

        <section class="dashboard-welcome">

            <h1>Halo, Admin!</h1>

            <p>

                Selamat datang di Villa Shan
                Property Management.

                <br>

                Kelola reservasi, data tamu,
                pembayaran, dan jadwal villa
                dalam satu sistem.

            </p>

            <a href="pages/tambah_reservasi.php"
               class="welcome-button">

                + Buat Reservasi Baru

            </a>

        </section>

        <!-- STATISTIK UTAMA -->

        <section class="dashboard-stats">

            <div class="dashboard-stat">

                <div class="stat-symbol">♙</div>

                <p>Total Tamu</p>

                <h2><?= $totalTamu ?></h2>

                <a href="pages/tamu.php">

                    Lihat Data Tamu →

                </a>

            </div>

            <div class="dashboard-stat">

                <div class="stat-symbol">▣</div>

                <p>Total Reservasi</p>

                <h2><?= $totalReservasi ?></h2>

                <a href="pages/reservasi.php">

                    Lihat Reservasi →

                </a>

            </div>

            <div class="dashboard-stat">

                <div class="stat-symbol">⌂</div>

                <p>Unit Villa</p>

                <h2><?= $totalVilla ?></h2>

            </div>

            <div class="dashboard-stat">

                <div class="stat-symbol">▤</div>

                <p>Transaksi Pembayaran</p>

                <h2><?= $totalTransaksi ?></h2>

                <a href="pages/pembayaran.php">

                    Lihat Transaksi →

                </a>

            </div>

        </section>

        <!-- TOTAL PEMBAYARAN -->

        <section class="dashboard-income">

            <div>

                <p>Total Pembayaran Tercatat</p>

                <h2>

                    <?= rupiah($totalPembayaran) ?>

                </h2>

            </div>

            <a href="pages/pembayaran.php"
               class="primary-link">

                Kelola Pembayaran

            </a>

        </section>

        <!-- KALENDER MINGGUAN -->

        <section class="weekly-card">

            <div class="weekly-heading">

                <div>

                    <h3>Jadwal Villa Mingguan</h3>

                    <p>
                        Pantau jadwal menginap
                        dan ketersediaan villa.
                    </p>

                </div>

                <a
                    href="pages/kalender.php?bulan=<?= $awalMinggu->format('n') ?>&amp;tahun=<?= $awalMinggu->format('Y') ?>"
                    class="primary-link"
                >

                    Kalender Bulanan →

                </a>

            </div>

            <!-- NAVIGASI MINGGU -->

            <div class="week-navigation">

                <h4>

                    <?= e(tanggalIndonesia(
                        $awalMinggu,
                        $namaBulan
                    )) ?>

                    —

                    <?= e(tanggalIndonesia(
                        $akhirMinggu,
                        $namaBulan
                    )) ?>

                </h4>

                <div class="week-buttons">

                    <a
                        href="?minggu=<?= $minggu - 1 ?>"
                        class="week-button"
                    >

                        &#10094;

                    </a>

                    <a href="index.php"
                       class="week-button">

                        Minggu Ini

                    </a>

                    <a
                        href="?minggu=<?= $minggu + 1 ?>"
                        class="week-button"
                    >

                        &#10095;

                    </a>

                </div>

            </div>

            <!-- GRID KALENDER -->

            <div class="week-scroll">

                <div class="week-grid">

                    <?php foreach (
                        $dataMingguan as $tanggal => $d
                    ): ?>

                        <?php

                        $class = 'available';

                        $label = 'Tidak Terisi';

                        if (
                            $d['check_in'] &&
                            $d['check_out']
                        ) {

                            $class = 'turnover';

                            $label = 'IN & OUT';

                        } elseif ($d['check_in']) {

                            $class = 'checkin';

                            $label = 'Check-in';

                        } elseif ($d['check_out']) {

                            $class = 'checkout';

                            $label = 'Check-out';

                        } elseif ($d['terisi']) {

                            $class = 'occupied';

                            $label = 'Menginap';
                        }

                        if ($tanggal === $hariIni) {
                            $class .= ' today';
                        }

                        ?>

                        <button
                            type="button"
                            class="week-day <?= e($class) ?>"
                            data-tanggal="<?= e($tanggal) ?>"
                            onclick="pilihTanggal(this.dataset.tanggal)"
                        >

                            <span class="week-name">

                                <?= e($d['hari']) ?>

                            </span>

                            <span class="week-number">

                                <?= e($d['nomor']) ?>

                            </span>

                            <span class="week-status">

                                <?= e($label) ?>

                            </span>

                            <?php foreach (
                                $d['reservasi'] as $r
                            ): ?>

                                <span class="week-guest">

                                    <?= e($r['nama_tamu']) ?> <span style="display:block;font-size:10px;color:<?= $r['jenis_tamu']==='Broker'?'#8242A8':'#5140B6' ?>"><?= e($r['jenis_tamu']) ?><?= $r['nama_broker'] ? ' · '.e($r['nama_broker']) : '' ?></span>

                                </span>

                            <?php endforeach; ?>

                        </button>

                    <?php endforeach; ?>

                </div>

            </div>

            <!-- LEGENDA -->

            <div class="week-legend">

                <div class="legend-item">

                    <span class="legend-color available"></span>

                    Tidak Terisi

                </div>

                <div class="legend-item">

                    <span class="legend-color occupied"></span>

                    Menginap

                </div>

                <div class="legend-item">

                    <span class="legend-color checkin"></span>

                    Check-in

                </div>

                <div class="legend-item">

                    <span class="legend-color checkout"></span>

                    Check-out

                </div>

                <div class="legend-item">

                    <span class="legend-color turnover"></span>

                    IN & OUT

                </div>

            </div>

            <!-- DETAIL TANGGAL -->

            <div class="weekly-detail">

                <h4 id="judulTanggal">

                    Detail Jadwal

                </h4>

                <div id="isiDetail"></div>

            </div>

            <!-- RINGKASAN MINGGUAN -->

            <div class="week-summary">

                <div class="week-summary-item">

                    <p>Malam Terisi</p>

                    <strong>

                        <?= $malamTerisi ?> malam

                    </strong>

                </div>

                <div class="week-summary-item">

                    <p>Malam Tidak Terisi</p>

                    <strong>

                        <?= $malamKosong ?> malam

                    </strong>

                </div>

                <div class="week-summary-item">

                    <p>Tingkat Hunian Terjadwal</p>

                    <strong>

                        <?= $tingkatHunian ?>%

                    </strong>

                </div>

            </div>

        </section>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

<script>

// ==========================================
// DATA KALENDER DARI PHP
// ==========================================

const dataMingguan = <?= json_encode(
    $dataMingguan,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>;

const hariIni = <?= json_encode($hariIni) ?>;

const namaBulan = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember'
];

// Mengamankan teks
function escapeHTML(nilai) {

    const elemen = document.createElement('div');

    elemen.textContent = String(nilai ?? '');

    return elemen.innerHTML;
}

// Format tanggal
function formatTanggal(tanggal) {

    const bagian = tanggal
        .substring(0, 10)
        .split('-');

    return Number(bagian[2])
        + ' '
        + namaBulan[Number(bagian[1]) - 1]
        + ' '
        + bagian[0];
}

function formatWaktu(tanggal) {

    return formatTanggal(tanggal)
        + ' • '
        + tanggal.substring(11, 16);
}

// ==========================================
// MENAMPILKAN DETAIL TANGGAL
// ==========================================

function pilihTanggal(tanggal) {

    const data = dataMingguan[tanggal];

    if (!data) {
        return;
    }

    // Menghapus penanda pilihan sebelumnya
    document.querySelectorAll(
        '.week-day'
    ).forEach(function (elemen) {

        elemen.classList.remove('selected');
    });

    // Menandai tanggal yang dipilih
    const tombol = document.querySelector(
        '[data-tanggal="' + tanggal + '"]'
    );

    if (tombol) {
        tombol.classList.add('selected');
    }

    document.getElementById(
        'judulTanggal'
    ).textContent =
        data.hari + ', ' + formatTanggal(tanggal);

    let html = '';

    // Tidak ada reservasi
    if (data.reservasi.length === 0) {

        html = `
            <p class="available-text">

                Tidak ada jadwal menginap
                pada tanggal ini.

            </p>
        `;

    } else {

        data.reservasi.forEach(function (r) {

            const id = encodeURIComponent(
                r.id_reservasi
            );

            html += `

                <div class="weekly-reservation">

                    <h5>

                        ${escapeHTML(r.id_reservasi)}
                        —
                        ${escapeHTML(r.nama_tamu)}

                    </h5><p style="margin:8px 0;color:${r.jenis_tamu === 'Broker' ? '#8242A8' : '#5140B6'};font-weight:bold">Jenis: ${escapeHTML(r.jenis_tamu)} ${r.nama_broker ? ' · Broker: '+escapeHTML(r.nama_broker) : ''}</p>
                    <p style="margin-bottom:10px"><a class="edit-button" href="pages/edit_tamu.php?id=${encodeURIComponent(r.id_tamu)}">Edit jenis tamu / broker</a> <a class="edit-button" href="pages/kelola_broker.php">Kelola broker</a></p>

                    <div class="weekly-info">

                        <div>

                            <p>Aktivitas</p>

                            <strong>

                                ${escapeHTML(r.aktivitas)}

                            </strong>

                        </div>

                        <div>

                            <p>Jumlah Tamu</p>

                            <strong>

                                ${Number(r.jumlah_tamu)}
                                orang

                            </strong>

                        </div>

                        <div>

                            <p>Check-in</p>

                            <strong>

                                ${escapeHTML(
                                    formatWaktu(r.check_in)
                                )}

                            </strong>

                        </div>

                        <div>

                            <p>Check-out Akhir</p>

                            <strong>

                                ${escapeHTML(
                                    formatWaktu(
                                        r.check_out_akhir
                                    )
                                )}

                            </strong>

                        </div>

                        <div>

                            <p>Status Reservasi</p>

                            <strong>

                                ${escapeHTML(
                                    r.status_reservasi
                                )}

                            </strong>

                        </div>

                    </div>

                    <div class="weekly-actions">

                        <a
                            href="pages/reservasi.php"
                            class="detail-link"
                        >

                            Lihat Reservasi

                        </a>

                        <a
                            href="pages/detail_tagihan.php?id=${id}"
                            class="detail-link"
                        >

                            Detail Tagihan

                        </a>

                    </div>

                </div>
            `;
        });
    }

    // Tombol tambah reservasi
    // hanya untuk tanggal yang belum terisi
    // dan bukan tanggal lampau

    if (
        !data.terisi &&
        tanggal >= hariIni
    ) {

        html += `

            <div class="weekly-actions">

                <a
                    href="pages/tambah_reservasi.php?tanggal=${encodeURIComponent(tanggal)}"
class="primary-link"
                >

                    + Buat Reservasi

                </a>

            </div>
        `;
    }

    document.getElementById(
        'isiDetail'
    ).innerHTML = html;
}

// Menampilkan hari ini secara otomatis
if (dataMingguan[hariIni]) {

    pilihTanggal(hariIni);

} else {

    const tanggalPertama = Object.keys(
        dataMingguan
    )[0];

    if (tanggalPertama) {

        pilihTanggal(tanggalPertama);
    }
}

</script>

</body>

</html>