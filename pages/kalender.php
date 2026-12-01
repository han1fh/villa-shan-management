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

// Nama bulan dalam bahasa Indonesia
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

$hariIni = date('Y-m-d');

// Mengambil bulan dan tahun
$bulan = filter_var(
    $_GET['bulan'] ?? date('n'),
    FILTER_VALIDATE_INT
);

$tahun = filter_var(
    $_GET['tahun'] ?? date('Y'),
    FILTER_VALIDATE_INT
);

// Validasi bulan dan tahun
if (
    !$bulan ||
    $bulan < 1 ||
    $bulan > 12 ||
    !$tahun ||
    $tahun < 2000 ||
    $tahun > 2100
) {
    $bulan = (int)date('n');
    $tahun = (int)date('Y');
}

// Menentukan awal dan akhir bulan
$awalBulan = new DateTimeImmutable(
    sprintf('%04d-%02d-01', $tahun, $bulan)
);

$akhirBulan = $awalBulan->modify(
    'last day of this month'
);

$awalBulanBerikutnya = $awalBulan->modify(
    '+1 month'
);

$jumlahHari = (int)$awalBulan->format('t');

// Senin = 1, Minggu = 7
$hariPertama = (int)$awalBulan->format('N');

// Navigasi kalender
$bulanSebelumnya = $awalBulan->modify(
    '-1 month'
);

$bulanBerikutnya = $awalBulan->modify(
    '+1 month'
);

// Mengambil data reservasi Villa Shan
// Check-out akhir memperhitungkan perpanjangan inap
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
    'awal' => $awalBulan->format('Y-m-d'),
    'akhir' => $awalBulanBerikutnya->format('Y-m-d')
]);

$reservasi = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// Menyiapkan data kalender
$dataKalender = [];

$hariTerisi = 0;
$hariTersedia = 0;
$jumlahCheckIn = 0;
$jumlahCheckOut = 0;

// Mengelompokkan reservasi berdasarkan tanggal
for ($hari = 1; $hari <= $jumlahHari; $hari++) {

    $tanggal = sprintf(
        '%04d-%02d-%02d',
        $tahun,
        $bulan,
        $hari
    );

    $dataKalender[$tanggal] = [
        'tanggal' => $tanggal,
        'terisi' => false,
        'check_in' => false,
        'check_out' => false,
        'reservasi' => []
    ];

    foreach ($reservasi as $r) {

        $checkIn = substr(
            $r['check_in'], 0, 10
        );

        $checkOut = substr(
            $r['check_out_akhir'], 0, 10
        );

        // Malam menginap:
        // check-in termasuk, check-out tidak termasuk
        $menginap = (
            $tanggal >= $checkIn &&
            $tanggal < $checkOut
        );

        $isCheckIn = $tanggal === $checkIn;

        $isCheckOut = $tanggal === $checkOut;

        if ($menginap) {
            $dataKalender[$tanggal]['terisi'] = true;
        }

        if ($isCheckIn) {

            $dataKalender[$tanggal]['check_in'] = true;

            $jumlahCheckIn++;
        }

        if ($isCheckOut) {

            $dataKalender[$tanggal]['check_out'] = true;

            $jumlahCheckOut++;
        }

        if ($menginap || $isCheckOut) {

            $r['aktivitas'] = $isCheckIn
                ? 'Check-in'
                : ($isCheckOut
                    ? 'Check-out'
                    : 'Menginap');

            $dataKalender[$tanggal]['reservasi'][] = $r;
        }
    }

    if ($dataKalender[$tanggal]['terisi']) {

        $hariTerisi++;

    } else {

        $hariTersedia++;
    }
}

$persentaseTerisi = round(
    ($hariTerisi / $jumlahHari) * 100,
    1
);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Kalender Reservasi - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=15">

    <style>

        .calendar-summary {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .calendar-stat {
            background: white;
            padding: 20px;
            border: 1px solid #EEECF6;
            border-radius: 14px;
        }

        .calendar-stat p {
            font-size: 12px;
            color: #85839A;
            margin-bottom: 10px;
        }

        .calendar-stat h2 {
            font-size: 24px;
            color: #0A2353;
        }

        .calendar-card {
            background: white;
            padding: 24px;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            margin-bottom: 25px;
        }

        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 24px;
        }

        .calendar-header h2 {
            font-size: 21px;
            color: #0A2353;
        }

        .calendar-navigation {
            display: flex;
            gap: 8px;
        }

        .nav-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 15px;
            background: #F0EEFF;
            color: #5B58EB;
            text-decoration: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
        }

        .nav-button:hover {
            background: #E2DEFF;
        }

        .calendar-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 22px;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 11px;
            color: #77748D;
        }

        .legend-color {
            width: 13px;
            height: 13px;
            border-radius: 4px;
        }

        .calendar-scroll {
            overflow-x: auto;
        }

        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 7px;
            min-width: 650px;
        }

        .weekday {
            text-align: center;
            padding: 10px;
            font-size: 12px;
            font-weight: bold;
            color: #85839A;
        }

        .calendar-day {
            min-height: 100px;
            border: 2px solid transparent;
            border-radius: 9px;
            padding: 10px;
            text-align: left;
            font-family: Arial, sans-serif;
            color: #252344;
            cursor: pointer;
            transition: 0.2s;
            min-width: 0;
        }

        .calendar-day:hover {
            border-color: #5B58EB;
            transform: translateY(-2px);
        }

        .calendar-day.selected {
            border-color: #5B58EB;
        }

        .calendar-day.today {
            box-shadow: inset 0 0 0 1px #5B58EB;
        }

        .day-number {
            display: block;
            font-size: 15px;
            font-weight: bold;
            margin-bottom: 9px;
        }

        .day-label {
            display: block;
            font-size: 10px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .guest-name {
            display: block;
            font-size: 10px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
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

        .past {
            opacity: 0.72;
        }

        .blank-day {
            background: #F8F7FC;
            border-radius: 9px;
            min-height: 100px;
        }

        .detail-card {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 25px;
        }

        .detail-card h3 {
            color: #0A2353;
            font-size: 17px;
            margin-bottom: 15px;
        }

        .detail-description {
            font-size: 13px;
            color: #85839A;
            margin-bottom: 15px;
        }

        .reservation-item {
            background: #F6F5FC;
            border: 1px solid #EEECF6;
            padding: 18px;
            border-radius: 10px;
            margin-top: 12px;
        }

        .reservation-item h4 {
            color: #5B58EB;
            font-size: 15px;
            margin-bottom: 12px;
        }

        .reservation-info {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            font-size: 12px;
        }

        .reservation-info p {
            color: #85839A;
            margin-bottom: 5px;
        }

        .reservation-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 16px;
        }

        .calendar-action {
            display: inline-block;
            background: #5B58EB;
            color: white;
            text-decoration: none;
            padding: 10px 14px;
            border-radius: 7px;
            font-size: 12px;
        }

        .secondary-action {
            background: #EEE9FF;
            color: #6551C7;
        }

        .available-message {
            background: #E0F7EC;
            color: #16834B;
            padding: 16px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .occupancy-track {
            background: #EEECF6;
            border-radius: 10px;
            height: 7px;
            overflow: hidden;
            margin-top: 12px;
        }

        .occupancy-fill {
            background: linear-gradient(
                90deg,
                #5B58EB,
                #BB63FF
            );
            height: 100%;
            border-radius: 10px;
        }

        @media (max-width: 1100px) {

            .calendar-summary {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {

            .calendar-summary {
                grid-template-columns: 1fr;
            }

            .reservation-info {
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

            <a href="kalender.php" class="menu active">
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

    <!-- KONTEN UTAMA -->

    <main class="main-content">

        <header class="topbar">

            <div>

                <h2>Kalender Reservasi</h2>

                <p>
                    Pantau jadwal dan ketersediaan
                    Villa Shan.
                </p>

            </div>

            <a href="tambah_reservasi.php?tanggal=${encodeURIComponent(tanggal)}"
class="calendar-action">

                + Tambah Reservasi

            </a>

        </header>

        <!-- RINGKASAN BULANAN -->

        <div class="calendar-summary">

            <div class="calendar-stat">

                <p>Malam Terisi</p>

                <h2>
                    <?= $hariTerisi ?> malam
                </h2>

            </div>

            <div class="calendar-stat">

                <p>Malam Tidak Terisi</p>

                <h2>
                    <?= $hariTersedia ?> malam
                </h2>

            </div>

            <div class="calendar-stat">

                <p>Jadwal Check-in</p>

                <h2>
                    <?= $jumlahCheckIn ?> reservasi
                </h2>

            </div>

            <div class="calendar-stat">

                <p>Tingkat Hunian Terjadwal</p>

                <h2>
                    <?= $persentaseTerisi ?>%
                </h2>

                <div class="occupancy-track">

                    <div
                        class="occupancy-fill"
                        style="width: <?= $persentaseTerisi ?>%"
                    ></div>

                </div>

            </div>

        </div>

        <!-- KALENDER BULANAN -->

        <section class="calendar-card">

            <div class="calendar-header">

                <h2>

                    <?= e($namaBulan[$bulan]) ?>

                    <?= $tahun ?>

                </h2>

                <div class="calendar-navigation">

                    <a
                        href="?bulan=<?= $bulanSebelumnya->format('n') ?>&amp;tahun=<?= $bulanSebelumnya->format('Y') ?>"
                        class="nav-button"
                    >
                        &#10094;
                    </a>

                    <a
                        href="kalender.php"
                        class="nav-button"
                    >
                        Hari Ini
                    </a>

                    <a
                        href="?bulan=<?= $bulanBerikutnya->format('n') ?>&amp;tahun=<?= $bulanBerikutnya->format('Y') ?>"
                        class="nav-button"
                    >
                        &#10095;
                    </a>

                </div>

            </div>

            <!-- KETERANGAN WARNA -->

            <div class="calendar-legend">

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

                    Check-out & Check-in

                </div>

            </div>

            <!-- GRID KALENDER -->

            <div class="calendar-scroll">

                <div class="calendar-grid">

                    <?php foreach (
                        [
                            'Senin',
                            'Selasa',
                            'Rabu',
                            'Kamis',
                            'Jumat',
                            'Sabtu',
                            'Minggu'
                        ] as $namaHari
                    ): ?>

                        <div class="weekday">

                            <?= e($namaHari) ?>

                        </div>

                    <?php endforeach; ?>

                    <!-- Kotak kosong sebelum tanggal 1 -->

                    <?php for (
                        $i = 1;
                        $i < $hariPertama;
                        $i++
                    ): ?>

                        <div class="blank-day"></div>

                    <?php endfor; ?>

                    <!-- Tanggal dalam satu bulan -->

                    <?php foreach (
                        $dataKalender as $tanggal => $data
                    ): ?>

                        <?php

                        $class = 'available';

                        $label = 'Tidak Terisi';

                        if (
                            $data['check_in'] &&
                            $data['check_out']
                        ) {

                            $class = 'turnover';

                            $label = 'IN & OUT';

                        } elseif ($data['check_in']) {

                            $class = 'checkin';

                            $label = 'Check-in';

                        } elseif ($data['check_out']) {

                            $class = 'checkout';

                            $label = 'Check-out';

                        } elseif ($data['terisi']) {

                            $class = 'occupied';

                            $label = 'Menginap';
                        }

                        if ($tanggal === $hariIni) {

                            $class .= ' today';
                        }

                        if ($tanggal < $hariIni) {

                            $class .= ' past';
                        }

                        ?>

                        <button
                            type="button"
                            class="calendar-day <?= e($class) ?>"
                            data-tanggal="<?= e($tanggal) ?>"
                            onclick="pilihTanggal(this.dataset.tanggal)"
                        >

                            <span class="day-number">

                                <?= (int)substr($tanggal, 8, 2) ?>

                            </span>

                            <span class="day-label">

                                <?= e($label) ?>

                            </span>

                            <?php foreach (
                                $data['reservasi'] as $r
                            ): ?>

                                <span class="guest-name">

                                    <?= e($r['nama_tamu']) ?> <span style="display:block;font-size:10px;color:<?= $r['jenis_tamu']==='Broker'?'#8242A8':'#5140B6' ?>"><?= e($r['jenis_tamu']) ?><?= $r['nama_broker'] ? ' · '.e($r['nama_broker']) : '' ?></span>

                                </span>

                            <?php endforeach; ?>

                        </button>

                    <?php endforeach; ?>

                    <!-- Kotak kosong akhir bulan -->

                    <?php

                    $totalKotak =
                        ($hariPertama - 1)
                        + $jumlahHari;

                    $sisaKotak =
                        (7 - ($totalKotak % 7)) % 7;

                    ?>

                    <?php for (
                        $i = 0;
                        $i < $sisaKotak;
                        $i++
                    ): ?>

                        <div class="blank-day"></div>

                    <?php endfor; ?>

                </div>

            </div>

        </section>

        <!-- DETAIL TANGGAL -->

        <section class="detail-card"
                 id="detailTanggal">

            <h3 id="judulTanggal">

                Detail Reservasi

            </h3>

            <div id="isiDetail">

                <p class="detail-description">

                    Klik salah satu tanggal pada kalender
                    untuk melihat detail reservasi.

                </p>

            </div>

        </section>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

<script>

// Mengambil data kalender dari PHP
const dataKalender = <?= json_encode(
    $dataKalender,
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

// Mengamankan teks sebelum ditampilkan
function escapeHTML(nilai) {

    const elemen = document.createElement('div');

    elemen.textContent = String(nilai ?? '');

    return elemen.innerHTML;
}

// Format tanggal Indonesia
function formatTanggal(tanggal) {

    const bagian = tanggal.substring(0, 10).split('-');

    return Number(bagian[2])
        + ' '
        + namaBulan[Number(bagian[1]) - 1]
        + ' '
        + bagian[0];
}

// Format tanggal dan waktu
function formatWaktu(tanggal) {

    return formatTanggal(tanggal)
        + ' • '
        + tanggal.substring(11, 16);
}

// Menampilkan detail tanggal
function pilihTanggal(tanggal) {

    const data = dataKalender[tanggal];

    if (!data) {
        return;
    }

    // Menghapus penanda tanggal sebelumnya
    document.querySelectorAll(
        '.calendar-day'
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
    ).textContent = formatTanggal(tanggal);

    let html = '';

    // Tidak ada reservasi
    if (data.reservasi.length === 0) {

        if (tanggal < hariIni) {

            html = `
                <div class="available-message">
                    Tidak ada reservasi tercatat
                    pada tanggal ini.
                </div>
            `;

        } else {

            html = `
                <div class="available-message">
                    Tidak ada jadwal menginap
                    pada tanggal ini.
                </div>

                <a href="tambah_reservasi.php"
                   class="calendar-action">
                    + Buat Reservasi
                </a>
            `;
        }

    } else {

        // Menampilkan seluruh reservasi terkait
        data.reservasi.forEach(function (r) {

            const id = encodeURIComponent(
                r.id_reservasi
            );

            html += `

                <div class="reservation-item">

                    <h4>

                        ${escapeHTML(r.id_reservasi)}
                        —
                        ${escapeHTML(r.nama_tamu)}

                    </h4><p style="margin:8px 0;color:${r.jenis_tamu === 'Broker' ? '#8242A8' : '#5140B6'};font-weight:bold">Jenis: ${escapeHTML(r.jenis_tamu)} ${r.nama_broker ? ' · Broker: '+escapeHTML(r.nama_broker) : ''}</p>
                    <p style="margin-bottom:10px"><a class="edit-button" href="edit_tamu.php?id=${encodeURIComponent(r.id_tamu)}">Edit jenis tamu / broker</a> <a class="edit-button" href="kelola_broker.php">Kelola broker</a></p>

                    <div class="reservation-info">

                        <div>

                            <p>Aktivitas</p>

                            <strong>
                                ${escapeHTML(r.aktivitas)}
                            </strong>

                        </div>

                        <div>

                            <p>Jumlah Tamu</p>

                            <strong>
                                ${Number(r.jumlah_tamu)} orang
                            </strong>

                        </div>

                        <div>

                            <p>Check-in</p>

                            <strong>
                                ${escapeHTML(formatWaktu(r.check_in))}
                            </strong>

                        </div>

                        <div>

                            <p>Check-out Akhir</p>

                            <strong>
                                ${escapeHTML(formatWaktu(r.check_out_akhir))}
                            </strong>

                        </div>

                        <div>

                            <p>Nama Villa</p>

                            <strong>
                                ${escapeHTML(r.nama_villa)}
                            </strong>

                        </div>

                        <div>

                            <p>Status Reservasi</p>

                            <strong>
                                ${escapeHTML(r.status_reservasi)}
                            </strong>

                        </div>

                    </div>

                    <div class="reservation-actions">

                        <a
                            href="reservasi.php"
                            class="calendar-action secondary-action"
                        >
                            Lihat Reservasi
                        </a>

                        <a
                            href="detail_tagihan.php?id=${id}"
                            class="calendar-action secondary-action"
                        >
                            Detail Tagihan
                        </a>

                    </div>

                </div>
            `;
        });

        // Tanggal check-out dapat menerima
        // reservasi baru setelah tamu keluar
        if (
            !data.terisi &&
            tanggal >= hariIni
        ) {

            html += `

                <div class="reservation-actions">

                    <a
                        href="tambah_reservasi.php"
                        class="calendar-action"
                    >
                        + Buat Reservasi
                    </a>

                </div>
            `;
        }
    }

    document.getElementById(
        'isiDetail'
    ).innerHTML = html;
}

// Menampilkan detail hari ini secara otomatis
if (dataKalender[hariIni]) {

    pilihTanggal(hariIni);

} else {

    const tanggalPertama = Object.keys(
        dataKalender
    )[0];

    if (tanggalPertama) {

        pilihTanggal(tanggalPertama);
    }
}

</script>

</body>

</html>