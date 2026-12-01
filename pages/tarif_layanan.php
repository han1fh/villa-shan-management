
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

function formatTanggal($tanggal) {
    if (empty($tanggal)) {
        return '-';
    }

    return date('d/m/Y', strtotime($tanggal));
}

// ==========================================
// 1. DATA VILLA
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM villa
    WHERE id_villa = :id
");

$stmt->execute(['id' => 'V001']);

$villa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$villa) {
    exit('Data Villa Shan tidak ditemukan.');
}

// ==========================================
// 2. DATA TARIF
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM tarif
    WHERE id_villa = :id
    ORDER BY tgl_mulai, id_tarif
");

$stmt->execute(['id' => 'V001']);

$tarif = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// 3. DATA FASILITAS
// ==========================================

$stmt = $pdo->prepare("
    SELECT *,
        CASE
            WHEN berbayar = TRUE
            THEN 'Berbayar'
            ELSE 'Gratis'
        END AS jenis_fasilitas
    FROM fasilitas
    WHERE id_villa = :id
    ORDER BY id_fasilitas
");

$stmt->execute(['id' => 'V001']);

$fasilitas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// 4. DATA LAYANAN TAMBAHAN
// ==========================================

$layanan = $pdo->query("
    SELECT *
    FROM layanan_tambahan
    ORDER BY id_layanan
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// 5. DATA ATURAN DISKON
// ==========================================

$diskon = $pdo->query("
    SELECT *
    FROM aturan_diskon
    ORDER BY id_diskon
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// 6. DATA DENDA KAPASITAS
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM denda_kapasitas
    WHERE id_villa = :id
    ORDER BY id_denda
");

$stmt->execute(['id' => 'V001']);

$denda = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// 7. TAB AKTIF
// ==========================================

$daftarTab = [
    'tarif' => 'Tarif Menginap',
    'fasilitas' => 'Fasilitas',
    'layanan' => 'Layanan Tambahan',
    'diskon' => 'Aturan Diskon',
    'denda' => 'Denda Kapasitas'
];

$tab = $_GET['tab'] ?? 'tarif';

if (
    !is_string($tab) ||
    !array_key_exists($tab, $daftarTab)
) {
    $tab = 'tarif';
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Tarif & Layanan - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=17">

    <style>

        .management-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .management-stat {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 13px;
            padding: 22px;
        }

        .management-stat p {
            font-size: 12px;
            color: #85839A;
            margin-bottom: 10px;
        }

        .management-stat h2 {
            font-size: 24px;
            color: #0A2353;
        }

        .management-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            background: #EEE9FF;
            color: #5B58EB;
            border-radius: 9px;
            font-size: 20px;
            margin-bottom: 15px;
        }

        .management-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 22px;
        }

        .management-tab {
            display: inline-block;
            background: white;
            border: 1px solid #EEECF6;
            color: #77748D;
            text-decoration: none;
            font-size: 12px;
            font-weight: bold;
            padding: 13px 18px;
            border-radius: 9px;
            transition: 0.2s;
        }

        .management-tab:hover {
            background: #EEE9FF;
            color: #5B58EB;
        }

        .management-tab.active {
            background: #5B58EB;
            border-color: #5B58EB;
            color: white;
        }

        .management-heading {
            padding: 22px;
            border-bottom: 1px solid #EEECF6;
        }

        .management-heading h3 {
            font-size: 18px;
            color: #0A2353;
            margin-bottom: 8px;
        }

        .management-heading p {
            font-size: 12px;
            color: #85839A;
            line-height: 1.6;
        }

        .management-table {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        .management-table th {
            background: #F6F5FC;
            color: #77748D;
            padding: 15px;
            font-size: 12px;
            text-align: left;
            white-space: nowrap;
        }

        .management-table td {
            padding: 16px 15px;
            font-size: 12px;
            border-bottom: 1px solid #EEECF6;
            line-height: 1.6;
        }

        .management-table tr:last-child td {
            border-bottom: none;
        }

        .management-table tbody tr:hover {
            background: #FAF9FF;
        }

        .price-text {
            color: #5B58EB;
            font-weight: bold;
            white-space: nowrap;
        }

        .type-label {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .weekday-label {
            background: #E0F7EC;
            color: #16834B;
        }

        .weekend-label {
            background: #EEE9FF;
            color: #6551C7;
        }

        .season-label {
            background: #FFE7B9;
            color: #A76B00;
        }

        .free-label {
            background: #E0F7EC;
            color: #16834B;
        }

        .paid-label {
            background: #EEE9FF;
            color: #6551C7;
        }

        .active-label {
            background: #E0F7EC;
            color: #16834B;
        }

        .future-label {
            background: #EEE9FF;
            color: #6551C7;
        }

        .expired-label {
            background: #F0EFF4;
            color: #77748D;
        }

        .management-note {
            margin-top: 20px;
            background: #EEE9FF;
            color: #6551C7;
            padding: 17px;
            border-radius: 9px;
            font-size: 12px;
            line-height: 1.8;
        }

        @media (max-width: 900px) {

            .management-summary {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {

            .management-summary {
                grid-template-columns: 1fr;
            }

            .management-tab {
                padding: 10px 12px;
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

            <a href="tarif_layanan.php"
               class="menu active">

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

                <h2>Tarif & Layanan</h2>

                <p>
                    Kelola tarif menginap, fasilitas,
                    layanan tambahan, diskon,
                    dan denda kapasitas.
                </p>

            </div>

        </header>

        <!-- RINGKASAN -->

        <section class="management-summary">

            <div class="management-stat">

                <div class="management-icon">♙</div>

                <p>Jumlah Tamu Minimum</p>

                <h2>

                    <?= e($villa['kapasitas_dasar']) ?>
                    orang

                </h2>

            </div>

            <div class="management-stat">

                <div class="management-icon">♙</div>

                <p>Batas Kapasitas Normal</p>

                <h2>

                    <?= e($villa['kapasitas_maks']) ?>
                    orang

                </h2>

            </div>

            <div class="management-stat">

                <div class="management-icon">◇</div>

                <p>Jumlah Layanan Tambahan</p>

                <h2>

                    <?= count($layanan) ?> layanan

                </h2>

            </div>

        </section>

        <!-- NAVIGASI TAB -->

        <div class="management-tabs">

            <?php foreach (
                $daftarTab as $key => $judul
            ): ?>

                <a
                    href="?tab=<?= e($key) ?>"
                    class="management-tab <?= $tab === $key ? 'active' : '' ?>"
                >

                    <?= e($judul) ?>

                </a>

            <?php endforeach; ?>

        </div>

        <!-- TAB TARIF MENGINAP -->

        <?php if ($tab === 'tarif'): ?>

            <section class="table-card">

                <div class="management-heading">

                    <div style="
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 12px;
">

    <h3>Daftar Tarif Menginap</h3>

    <a href="kelola_tarif.php"
       style="
           background: #5B58EB;
           color: white;
           padding: 11px 16px;
           border-radius: 8px;
           text-decoration: none;
           font-size: 12px;
           font-weight: bold;
       ">

        Kelola Tarif →

    </a>

</div>

                    <p>
                        Tarif sewa villa per malam
                        berdasarkan jenis hari dan periode.
                    </p>

                </div>

                <div class="table-responsive">

                    <table class="management-table">

                        <thead>

                            <tr>
                                <th>ID Tarif</th>
                                <th>Jenis Tarif</th>
                                <th>Harga per Malam</th>
                                <th>Tanggal Mulai</th>
                                <th>Tanggal Selesai</th>
                                <th>Periode</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($tarif)): ?>

                                <tr>
                                    <td colspan="6"
                                        class="empty-data">

                                        Belum ada data tarif.

                                    </td>
                                </tr>

                            <?php endif; ?>

                            <?php foreach ($tarif as $t): ?>

                                <?php

                                $jenis = strtolower(
                                    $t['jenis_tarif']
                                );

                                $kelas = 'weekday-label';

                                if ($jenis === 'weekend') {
                                    $kelas = 'weekend-label';
                                }

                                if ($jenis === 'high season') {
                                    $kelas = 'season-label';
                                }

                                $hariIni = date('Y-m-d');

                                if ($hariIni < $t['tgl_mulai']) {

                                    $status = 'Akan Datang';
                                    $kelasStatus = 'future-label';

                                } elseif (
                                    $hariIni > $t['tgl_selesai']
                                ) {

                                    $status = 'Berakhir';
                                    $kelasStatus = 'expired-label';

                                } else {

                                    $status = 'Dalam Periode';
                                    $kelasStatus = 'active-label';
                                }

                                ?>

                                <tr>

                                    <td>
                                        <?= e($t['id_tarif']) ?>
                                    </td>

                                    <td>

                                        <span class="type-label <?= e($kelas) ?>">

                                            <?= e(ucwords($t['jenis_tarif'])) ?>

                                        </span>

                                    </td>

                                    <td class="price-text">

                                        <?= rupiah($t['harga_per_malam']) ?>

                                    </td>

                                    <td>

                                        <?= formatTanggal($t['tgl_mulai']) ?>

                                    </td>

                                    <td>

                                        <?= formatTanggal($t['tgl_selesai']) ?>

                                    </td>

                                    <td>

                                        <span class="type-label <?= e($kelasStatus) ?>">

                                            <?= e($status) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <div class="management-note">

                <strong>Ketentuan Tarif:</strong>

                Weekday berlaku pada Senin–Jumat,
                weekend berlaku pada Sabtu–Minggu,
                dan high season diprioritaskan
                apabila tanggal menginap berada
                dalam periode high season.

            </div>

        <!-- TAB FASILITAS -->

        <?php elseif ($tab === 'fasilitas'): ?>

            <section class="table-card">

                <div class="management-heading">

                    <div style="
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 12px;
">

    <h3>Daftar Fasilitas Villa</h3>

    <a href="kelola_fasilitas_layanan.php?tab=fasilitas"
       style="
           background: #5B58EB;
           color: white;
           padding: 11px 16px;
           border-radius: 8px;
           text-decoration: none;
           font-size: 12px;
           font-weight: bold;
       ">

        Kelola Fasilitas →

    </a>

</div>



                    <p>
                        Informasi fasilitas yang tersedia,
                        baik gratis maupun berbayar.
                    </p>

                </div>

                <div class="table-responsive">

                    <table class="management-table">

                        <thead>

                            <tr>
                                <th>ID Fasilitas</th>
                                <th>Nama Fasilitas</th>
                                <th>Jenis</th>
                                <th>Biaya</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($fasilitas)): ?>

                                <tr>
                                    <td colspan="4"
                                        class="empty-data">

                                        Belum ada data fasilitas.

                                    </td>
                                </tr>

                            <?php endif; ?>

                            <?php foreach ($fasilitas as $f): ?>

                                <tr>

                                    <td>

                                        <?= e($f['id_fasilitas']) ?>

                                    </td>

                                    <td>

                                        <?= e($f['nama_fasilitas']) ?>

                                    </td>

                                    <td>

                                        <span class="type-label <?= $f['jenis_fasilitas'] === 'Berbayar' ? 'paid-label' : 'free-label' ?>">

                                            <?= e($f['jenis_fasilitas']) ?>

                                        </span>

                                    </td>

                                    <td class="price-text">

                                        <?= $f['jenis_fasilitas'] === 'Berbayar'
                                            ? rupiah($f['biaya'])
                                            : 'Gratis' ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <div class="management-note">

                <strong>Ketentuan Fasilitas:</strong>

                Fasilitas gratis sudah termasuk
                dalam harga sewa villa.
                Hanya fasilitas berbayar yang dapat
                dipilih sebagai tambahan pada
                formulir reservasi.

            </div>

        <!-- TAB LAYANAN TAMBAHAN -->

        <?php elseif ($tab === 'layanan'): ?>

            <section class="table-card">

                <div class="management-heading">

                    <div style="
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 12px;
">

    <h3>Daftar Layanan Tambahan</h3>

    <a href="kelola_fasilitas_layanan.php?tab=layanan"
       style="
           background: #5B58EB;
           color: white;
           padding: 11px 16px;
           border-radius: 8px;
           text-decoration: none;
           font-size: 12px;
           font-weight: bold;
       ">

        Kelola Layanan →

    </a>

</div>

                    <p>
                        Layanan opsional yang dapat
                        ditambahkan pada reservasi.
                    </p>

                </div>

                <div class="table-responsive">

                    <table class="management-table">

                        <thead>

                            <tr>
                                <th>ID Layanan</th>
                                <th>Nama Layanan</th>
                                <th>Harga Satuan</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($layanan)): ?>

                                <tr>
                                    <td colspan="3"
                                        class="empty-data">

                                        Belum ada data layanan.

                                    </td>
                                </tr>

                            <?php endif; ?>

                            <?php foreach ($layanan as $l): ?>

                                <tr>

                                    <td>

                                        <?= e($l['id_layanan']) ?>

                                    </td>

                                    <td>

                                        <?= e($l['nama_layanan']) ?>

                                    </td>

                                    <td class="price-text">

                                        <?= rupiah($l['harga_satuan']) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <div class="management-note">

                <strong>Ketentuan Layanan:</strong>

                Biaya layanan tambahan dihitung
                berdasarkan harga satuan dikalikan
                jumlah layanan yang dipesan.

            </div>

        <!-- TAB ATURAN DISKON -->

        <?php elseif ($tab === 'diskon'): ?>

            <section class="table-card">

                <div class="management-heading">

                    <div style="
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 12px;
">

    <h3>Daftar Aturan Diskon</h3>

    <a href="kelola_diskon_denda.php?tab=diskon"
       style="
           background: #5B58EB;
           color: white;
           padding: 11px 16px;
           border-radius: 8px;
           text-decoration: none;
           font-size: 12px;
           font-weight: bold;
       ">

        Kelola Diskon →

    </a>

</div>

                    <p>
                        Informasi potongan harga
                        berdasarkan syarat dan periode.
                    </p>

                </div>

                <div class="table-responsive">

                    <table class="management-table">

                        <thead>

                            <tr>
                                <th>ID Diskon</th>
                                <th>Jenis Diskon</th>
                                <th>Periode Mulai</th>
                                <th>Periode Selesai</th>
                                <th>Syarat</th>
                                <th>Nilai Diskon</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($diskon)): ?>

                                <tr>
                                    <td colspan="6"
                                        class="empty-data">

                                        Belum ada aturan diskon.

                                    </td>
                                </tr>

                            <?php endif; ?>

                            <?php foreach ($diskon as $d): ?>

                                <tr>

                                    <td>

                                        <?= e($d['id_diskon']) ?>

                                    </td>

                                    <td>

                                        <?= e($d['jenis_diskon']) ?>

                                    </td>

                                    <td>

                                        <?= formatTanggal($d['periode_mulai']) ?>

                                    </td>

                                    <td>

                                        <?= formatTanggal($d['periode_selesai']) ?>

                                    </td>

                                    <td>

                                        <?= e($d['syarat']) ?>

                                    </td>

                                    <td class="price-text">

                                        <?= rupiah($d['nilai_diskon']) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <div class="management-note">

                <strong>Ketentuan Diskon:</strong>

                Diskon diberikan berdasarkan
                syarat yang berlaku.
                Potongan tagihan mengikuti nominal
                diskon yang tercatat pada reservasi.

            </div>

        <!-- TAB DENDA KAPASITAS -->

        <?php elseif ($tab === 'denda'): ?>

            <section class="table-card">

                <div class="management-heading">

                    <div style="
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 12px;
">

    <h3>Aturan Denda Kapasitas</h3>

    <a href="kelola_diskon_denda.php?tab=denda"
       style="
           background: #5B58EB;
           color: white;
           padding: 11px 16px;
           border-radius: 8px;
           text-decoration: none;
           font-size: 12px;
           font-weight: bold;
       ">

        Kelola Denda →

    </a>

</div>

                    <p>
                        Biaya tambahan apabila jumlah
                        tamu melebihi batas kapasitas normal villa.
                    </p>

                </div>

                <div class="table-responsive">

                    <table class="management-table">

                        <thead>

                            <tr>
                                <th>ID Denda</th>
                                <th>Denda Tetap per Reservasi</th>
                                <th>Keterangan</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($denda)): ?>

                                <tr>
                                    <td colspan="3"
                                        class="empty-data">

                                        Belum ada aturan denda.

                                    </td>
                                </tr>

                            <?php endif; ?>

                            <?php foreach ($denda as $dn): ?>

                                <tr>

                                    <td>

                                        <?= e($dn['id_denda']) ?>

                                    </td>

                                    <td class="price-text">

                                        <?= rupiah($dn['tarif_denda']) ?>

                                    </td>

                                    <td>

                                        <?= e($dn['keterangan']) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <div class="management-note">

                <strong>Ketentuan Kapasitas:</strong>

                Jumlah tamu minimal <?= e($villa['kapasitas_dasar']) ?> orang.
                Batas kapasitas normal <?= e($villa['kapasitas_maks']) ?> orang.
                Jika jumlah tamu melebihi batas normal, denda tetap dikenakan
                satu kali per reservasi, bukan per orang.

            </div>

        <?php endif; ?>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

</body>

</html>
