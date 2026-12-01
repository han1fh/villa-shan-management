<?php

session_start();

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/tagihan.php';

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

// Menentukan mode tambah atau edit
$modeEdit = ($mode ?? '') === 'edit';

$judul = $modeEdit
    ? 'Edit Pembayaran'
    : 'Tambah Pembayaran';

$hariIni = date('Y-m-d');

$error = '';

// Token keamanan
if (empty($_SESSION['csrf_aksi_pembayaran'])) {
    $_SESSION['csrf_aksi_pembayaran'] =
        bin2hex(random_bytes(32));
}

// Nilai awal formulir
$idReservasi = '';
$noPembayaran = 0;
$jenis = 'DP';
$tanggal = $hariIni;
$jumlah = '';
$metode = 'Transfer';

$jumlahLama = 0;
$tanggalAsli = '';
$dataLama = null;

// Mengambil transaksi lama jika mode edit
if ($modeEdit) {

    $idReservasi = $_GET['id_reservasi'] ?? '';

    $noPembayaran = filter_var(
        $_GET['no_pembayaran'] ?? '',
        FILTER_VALIDATE_INT
    );

    if (
        !is_string($idReservasi) ||
        $idReservasi === '' ||
        !$noPembayaran ||
        $noPembayaran < 1
    ) {
        header('Location: pembayaran.php');
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM pembayaran
        WHERE id_reservasi = :id
          AND no_pembayaran = :no
    ");

    $stmt->execute([
        'id' => $idReservasi,
        'no' => $noPembayaran
    ]);

    $dataLama = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$dataLama) {

        $_SESSION['error_pembayaran'] =
            'Data pembayaran tidak ditemukan.';

        header('Location: pembayaran.php');
        exit;
    }

    $jenis = $dataLama['jenis_pembayaran'];

    $tanggalAsli = substr(
        $dataLama['tgl_pembayaran'], 0, 10
    );

    $tanggal = $tanggalAsli;

    $jumlah = $dataLama['jumlah'];

    $jumlahLama = (float)$dataLama['jumlah'];

    $metode = $dataLama['metode'];
}

// Memproses formulir
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['csrf_aksi_pembayaran'],
            $token
        )
    ) {

        $error = 'Permintaan tidak valid.';

    } else {

        if (!$modeEdit) {
            $idReservasi = trim(
                $_POST['id_reservasi'] ?? ''
            );
        }

        $jenis = trim(
            $_POST['jenis_pembayaran'] ?? ''
        );

        $tanggal = trim(
            $_POST['tgl_pembayaran'] ?? ''
        );

        $jumlah = trim(
            $_POST['jumlah'] ?? ''
        );

        $metode = trim(
            $_POST['metode'] ?? ''
        );

        $cekTanggal = DateTime::createFromFormat(
            '!Y-m-d',
            $tanggal
        );

        // Validasi isian
        if ($idReservasi === '') {

            $error = 'Silakan pilih reservasi.';

        } elseif (
            !in_array(
                $jenis,
                ['DP', 'Pelunasan'],
                true
            )
        ) {

            $error = 'Jenis pembayaran tidak valid.';

        } elseif (
            !$cekTanggal ||
            $cekTanggal->format('Y-m-d') !== $tanggal
        ) {

            $error = 'Tanggal pembayaran tidak valid.';

        } elseif (
            $tanggal < $hariIni &&
            !($modeEdit && $tanggal === $tanggalAsli)
        ) {

            $error =
                'Tanggal pembayaran tidak boleh '
                . 'sebelum hari ini.';

        } elseif (
            !is_numeric($jumlah) ||
            !is_finite((float)$jumlah) ||
            (float)$jumlah <= 0
        ) {

            $error =
                'Nominal pembayaran harus lebih dari nol.';

        } elseif (
            !in_array(
                $metode,
                ['Transfer', 'Tunai', 'QRIS'],
                true
            )
        ) {

            $error = 'Metode pembayaran tidak valid.';

        } else {

            try {

                $pdo->beginTransaction();

                // Mengunci reservasi agar transaksi
                // tidak diproses bersamaan
                $stmt = $pdo->prepare("
                    SELECT id_reservasi
                    FROM reservasi
                    WHERE id_reservasi = :id
                    FOR UPDATE
                ");

                $stmt->execute([
                    'id' => $idReservasi
                ]);

                if (!$stmt->fetchColumn()) {

                    throw new RuntimeException(
                        'Reservasi tidak ditemukan.'
                    );
                }

                // Mengambil ulang transaksi lama
                // untuk memperoleh nominal terbaru
                $nominalLama = 0;

                if ($modeEdit) {

                    $stmt = $pdo->prepare("
                        SELECT *
                        FROM pembayaran
                        WHERE id_reservasi = :id
                          AND no_pembayaran = :no
                        FOR UPDATE
                    ");

                    $stmt->execute([
                        'id' => $idReservasi,
                        'no' => $noPembayaran
                    ]);

                    $transaksiLama =
                        $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$transaksiLama) {

                        throw new RuntimeException(
                            'Transaksi tidak ditemukan.'
                        );
                    }

                    $nominalLama =
                        (float)$transaksiLama['jumlah'];
                }

                // Menghitung ulang tagihan dari database
                $tagihan = hitungTagihan(
                    $pdo,
                    $idReservasi
                );

                if (
                    $tagihan['status_pembayaran']
                    === 'Dibatalkan'
                ) {

                    throw new RuntimeException(
                        'Reservasi sudah dibatalkan.'
                    );
                }

                // Saat edit, pembayaran lama dikeluarkan
                // terlebih dahulu dari total pembayaran
                $dibayarSebelumnya =
                    $tagihan['total_dibayar']
                    - $nominalLama;

                $batasPembayaran = max(
                    0,
                    round(
                        $tagihan['total_tagihan']
                        - $dibayarSebelumnya,
                        2
                    )
                );

                $nominalBaru = round(
                    (float)$jumlah,
                    2
                );

                if ($nominalBaru <= 0) {

                    throw new RuntimeException(
                        'Nominal pembayaran tidak valid.'
                    );
                }

                if ($batasPembayaran <= 0) {

                    throw new RuntimeException(
                        'Tidak ada sisa tagihan '
                        . 'yang dapat dibayarkan.'
                    );
                }

                if ($nominalBaru > $batasPembayaran) {

                    throw new RuntimeException(
                        'Nominal pembayaran melebihi '
                        . 'batas pembayaran sebesar '
                        . rupiah($batasPembayaran)
                    );
                }

                // Pelunasan harus sama dengan sisa tagihan
                if (
                    $jenis === 'Pelunasan' &&
                    abs(
                        $nominalBaru - $batasPembayaran
                    ) > 0.001
                ) {

                    throw new RuntimeException(
                        'Nominal pelunasan harus sebesar '
                        . rupiah($batasPembayaran)
                    );
                }

                // Mempertahankan waktu transaksi asli
                // jika tanggal tidak diubah
                if (
                    $modeEdit &&
                    $tanggal === substr(
                        $transaksiLama['tgl_pembayaran'],
                        0,
                        10
                    )
                ) {

                    $waktuPembayaran =
                        $transaksiLama['tgl_pembayaran'];

                } else {

                    $waktuPembayaran =
                        $tanggal . ' ' . date('H:i:s');
                }

                if ($modeEdit) {

                    // UPDATE pembayaran
                    $stmt = $pdo->prepare("
                        UPDATE pembayaran
                        SET
                            jenis_pembayaran = :jenis,
                            tgl_pembayaran = :tanggal,
                            jumlah = :jumlah,
                            metode = :metode
                        WHERE id_reservasi = :id
                          AND no_pembayaran = :no
                    ");

                    $stmt->execute([
                        'jenis' => $jenis,
                        'tanggal' => $waktuPembayaran,
                        'jumlah' => $nominalBaru,
                        'metode' => $metode,
                        'id' => $idReservasi,
                        'no' => $noPembayaran
                    ]);

                    $pesan =
                        'Pembayaran berhasil diperbarui.';

                } else {

                    // Membuat nomor pembayaran berikutnya
                    $stmt = $pdo->prepare("
                        SELECT
                            COALESCE(
                                MAX(no_pembayaran), 0
                            ) + 1
                        FROM pembayaran
                        WHERE id_reservasi = :id
                    ");

                    $stmt->execute([
                        'id' => $idReservasi
                    ]);

                    $noBaru = (int)$stmt->fetchColumn();

                    // INSERT pembayaran
                    $stmt = $pdo->prepare("
                        INSERT INTO pembayaran (
                            id_reservasi,
                            no_pembayaran,
                            jenis_pembayaran,
                            tgl_pembayaran,
                            jumlah,
                            metode
                        )
                        VALUES (
                            :id,
                            :no,
                            :jenis,
                            :tanggal,
                            :jumlah,
                            :metode
                        )
                    ");

                    $stmt->execute([
                        'id' => $idReservasi,
                        'no' => $noBaru,
                        'jenis' => $jenis,
                        'tanggal' => $waktuPembayaran,
                        'jumlah' => $nominalBaru,
                        'metode' => $metode
                    ]);

                    $pesan =
                        'Pembayaran berhasil ditambahkan.';
                }

                $pdo->commit();

                $_SESSION['pesan_pembayaran'] = $pesan;

                header('Location: pembayaran.php');

                exit;

            } catch (PDOException $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = 'Gagal menyimpan pembayaran.';

            } catch (RuntimeException $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = $ex->getMessage();
            }
        }
    }
}

// Mengambil daftar reservasi
$stmt = $pdo->query("
    SELECT
        r.id_reservasi,
        r.check_in,
        r.status_reservasi,
        t.nama_tamu
    FROM reservasi r
    JOIN tamu t
        ON r.id_tamu = t.id_tamu
    ORDER BY r.check_in DESC
");

$daftarReservasi = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

$informasiTagihan = [];

foreach ($daftarReservasi as $r) {

    $id = $r['id_reservasi'];

    // Saat edit, hanya tampilkan reservasi terkait
    if ($modeEdit && $id !== $idReservasi) {
        continue;
    }

    try {

        $hasil = hitungTagihan($pdo, $id);

        $total = $hasil['total_tagihan'];

        $dibayar = $hasil['total_dibayar'];

        $pembayaranLain = max(
            0,
            $dibayar - ($modeEdit ? $jumlahLama : 0)
        );

        $batas = max(
            0,
            round($total - $pembayaranLain, 2)
        );

        // Jangan tampilkan reservasi lunas
        // atau dibatalkan pada mode tambah
        if (
            !$modeEdit &&
            (
                $batas <= 0 ||
                $hasil['status_pembayaran']
                    === 'Dibatalkan'
            )
        ) {
            continue;
        }

        $informasiTagihan[$id] = [

            'nama_tamu' => $r['nama_tamu'],

            'total_tagihan' => $total,

            'total_dibayar' => $dibayar,

            'pembayaran_lain' => $pembayaranLain,

            'nominal_lama' =>
                $modeEdit ? $jumlahLama : 0,

            'sisa_tagihan' => $hasil['sisa_tagihan'],

            'batas_pembayaran' => $batas,

            'status' => $hasil['status_pembayaran']
        ];

    } catch (RuntimeException $ex) {

        if ($modeEdit) {
            $error = $ex->getMessage();
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title><?= e($judul) ?> - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=14">

    <style>

        .form-card {
            width: 100%;
            max-width: 800px;
        }

        .tagihan-box {
            background: #F0EEFF;
            border: 1px solid #E2DEFF;
            padding: 20px;
            border-radius: 12px;
            margin: 20px 0;
        }

        .tagihan-box h3 {
            color: #5B58EB;
            font-size: 15px;
            margin-bottom: 15px;
        }

        .tagihan-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 10px 0;
            font-size: 13px;
        }

        .tagihan-row span {
            color: #77748D;
        }

        .tagihan-row strong {
            color: #252344;
        }

        .sisa-box {
            border-top: 1px solid #DAD5FA;
            margin-top: 8px;
            padding-top: 15px;
        }

        .sisa-box p {
            font-size: 12px;
            color: #77748D;
            margin-bottom: 7px;
        }

        .sisa-box h2 {
            color: #5B58EB;
            font-size: 25px;
        }

        .preview-box {
            background: #F6F5FC;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
        }

        .field-note {
            color: #85839A;
            font-size: 11px;
            line-height: 1.6;
            margin-top: 7px;
        }

        .nominal-error {
            color: #C24D59;
            font-size: 12px;
            margin-top: 8px;
        }

        .form-group input[readonly] {
            background: #F4F3F9;
        }

        .save-button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .empty-note {
            background: #FFF0D8;
            color: #A76B00;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .date-option {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            font-size: 12px;
        }

        .date-option input {
            width: auto;
        }

        [hidden] {
            display: none !important;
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

                <h2><?= e($judul) ?></h2>

                <p>
                    Kelola pembayaran reservasi Villa Shan.
                </p>

            </div>

        </header>

        <div class="form-card">

            <div class="form-heading">

                <h3>Informasi Pembayaran</h3>

                <p>
                    Nominal pembayaran disesuaikan
                    dengan tagihan reservasi.
                </p>

            </div>

            <?php if ($error !== ''): ?>

                <div class="message error">

                    <?= e($error) ?>

                </div>

            <?php endif; ?>

            <?php if (count($informasiTagihan) === 0): ?>

                <div class="empty-note">

                    Tidak ada reservasi dengan tagihan
                    yang dapat diproses.

                </div>

            <?php endif; ?>

            <form method="POST" id="formPembayaran">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(
                        $_SESSION['csrf_aksi_pembayaran']
                    ) ?>"
                >

                <!-- RESERVASI -->

                <div class="form-group">

                    <label for="id_reservasi">
                        Reservasi
                    </label>

                    <?php if ($modeEdit): ?>

                        <input
                            type="text"
                            value="<?= e(
                                $idReservasi . ' - ' .
                                (
                                    $informasiTagihan[
                                        $idReservasi
                                    ]['nama_tamu'] ?? ''
                                )
                            ) ?>"
                            readonly
                        >

                        <input
                            type="hidden"
                            id="id_reservasi"
                            name="id_reservasi"
                            value="<?= e($idReservasi) ?>"
                        >

                    <?php else: ?>

                        <select
                            name="id_reservasi"
                            id="id_reservasi"
                            required
                        >

                            <option value="">
                                -- Pilih Reservasi --
                            </option>

                            <?php foreach (
                                $informasiTagihan as $id => $d
                            ): ?>

                                <option
                                    value="<?= e($id) ?>"
                                    <?= $idReservasi === $id
                                        ? 'selected' : '' ?>
                                >

                                    <?= e(
                                        $id . ' - ' .
                                        $d['nama_tamu']
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    <?php endif; ?>

                </div>

                <!-- INFORMASI TAGIHAN OTOMATIS -->

                <div class="tagihan-box"
                     id="informasiTagihan"
                     hidden>

                    <h3>Informasi Tagihan Reservasi</h3>

                    <div class="tagihan-row">

                        <span>Total Tagihan</span>

                        <strong id="totalTagihan">
                            Rp 0
                        </strong>

                    </div>

                    <div class="tagihan-row">

                        <span>Total Pembayaran Tercatat</span>

                        <strong id="totalDibayar">
                            Rp 0
                        </strong>

                    </div>

                    <?php if ($modeEdit): ?>

                        <div class="tagihan-row">

                            <span>Nominal Transaksi Lama</span>

                            <strong id="nominalLama">
                                Rp 0
                            </strong>

                        </div>

                        <div class="tagihan-row">

                            <span>Pembayaran Lainnya</span>

                            <strong id="pembayaranLain">
                                Rp 0
                            </strong>

                        </div>

                    <?php endif; ?>

                    <div class="sisa-box">

                        <p>
                            <?= $modeEdit
                                ? 'Batas Nominal Pembayaran'
                                : 'Sisa Tagihan' ?>
                        </p>

                        <h2 id="sisaTagihan">
                            Rp 0
                        </h2>

                    </div>

                </div>

                <!-- JENIS PEMBAYARAN -->

                <div class="form-group">

                    <label for="jenis_pembayaran">
                        Jenis Pembayaran
                    </label>

                    <select
                        name="jenis_pembayaran"
                        id="jenis_pembayaran"
                        required
                    >

                        <option value="DP"
                            <?= $jenis === 'DP'
                                ? 'selected' : '' ?>>

                            DP

                        </option>

                        <option value="Pelunasan"
                            <?= $jenis === 'Pelunasan'
                                ? 'selected' : '' ?>>

                            Pelunasan

                        </option>

                    </select>

                </div>

                <!-- TANGGAL PEMBAYARAN -->

                <div class="form-group">

                    <label for="tgl_pembayaran">
                        Tanggal Pembayaran
                    </label>

                    <?php if (
                        $modeEdit &&
                        $tanggalAsli < $hariIni
                    ): ?>

                        <div class="date-option">

                            <input
                                type="checkbox"
                                id="tanggalTetap"
                                <?= $tanggal === $tanggalAsli
                                    ? 'checked' : '' ?>
                            >

                            <span>
                                Pertahankan tanggal asli
                            </span>

                        </div>

                    <?php endif; ?>

                    <input
                        type="date"
                        name="tgl_pembayaran"
                        id="tgl_pembayaran"
                        value="<?= e($tanggal) ?>"
                        min="<?= e(
                            $modeEdit &&
                            $tanggal === $tanggalAsli &&
                            $tanggalAsli < $hariIni
                                ? $tanggalAsli
                                : $hariIni
                        ) ?>"
                        required
                    >

                    <p class="field-note">

                        Tanggal baru minimal hari ini.
                        Pada mode edit, tanggal asli
                        dapat dipertahankan.

                    </p>

                </div>

                <!-- NOMINAL -->

                <div class="form-group">

                    <label for="jumlah">
                        Nominal Pembayaran (Rp)
                    </label>

                    <input
                        type="number"
                        name="jumlah"
                        id="jumlah"
                        min="0.01"
                        step="0.01"
                        value="<?= e($jumlah) ?>"
                        placeholder="Masukkan nominal pembayaran"
                        required
                    >

                    <p class="field-note"
                       id="keteranganNominal">

                        Nominal tidak boleh melebihi
                        sisa tagihan.

                    </p>

                    <p class="nominal-error"
                       id="nominalError"></p>

                </div>

                <!-- METODE -->

                <div class="form-group">

                    <label for="metode">
                        Metode Pembayaran
                    </label>

                    <select
                        name="metode"
                        id="metode"
                        required
                    >

                        <?php foreach (
                            ['Transfer', 'Tunai', 'QRIS']
                            as $m
                        ): ?>

                            <option
                                value="<?= e($m) ?>"
                                <?= $metode === $m
                                    ? 'selected' : '' ?>
                            >

                                <?= e($m) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- SIMULASI SETELAH PEMBAYARAN -->

                <div class="preview-box"
                     id="previewPembayaran"
                     hidden>

                    <div class="tagihan-row">

                        <span>Sisa Setelah Pembayaran</span>

                        <strong id="sisaSetelah">
                            Rp 0
                        </strong>

                    </div>

                    <div class="tagihan-row">

                        <span>Status Setelah Pembayaran</span>

                        <strong id="statusSetelah">
                            -
                        </strong>

                    </div>

                </div>

                <!-- TOMBOL -->

                <div class="form-actions">

                    <a href="pembayaran.php"
                       class="cancel-button">

                        Batal

                    </a>

                    <button
                        type="submit"
                        class="save-button"
                        id="tombolSimpan"
                        disabled
                    >

                        <?= $modeEdit
                            ? 'Simpan Perubahan'
                            : 'Simpan Pembayaran' ?>

                    </button>

                </div>

            </form>

        </div>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

<script>

// Data tagihan dari PHP
const dataTagihan = <?= json_encode(
    $informasiTagihan,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>;

const modeEdit = <?= $modeEdit ? 'true' : 'false' ?>;

const hariIni = <?= json_encode($hariIni) ?>;

const tanggalAsli = <?= json_encode($tanggalAsli) ?>;

const reservasi = document.getElementById(
    'id_reservasi'
);

const jenis = document.getElementById(
    'jenis_pembayaran'
);

const jumlah = document.getElementById(
    'jumlah'
);

const tombolSimpan = document.getElementById(
    'tombolSimpan'
);

const nominalError = document.getElementById(
    'nominalError'
);

// Format rupiah
function formatRupiah(angka) {

    return 'Rp ' + Number(angka).toLocaleString(
        'id-ID',
        {
            maximumFractionDigits: 2
        }
    );
}

// Menghitung simulasi pembayaran
function perbaruiTagihan(isiPelunasan = false) {

    const id = reservasi.value;

    const data = dataTagihan[id];

    const box = document.getElementById(
        'informasiTagihan'
    );

    const preview = document.getElementById(
        'previewPembayaran'
    );

    if (!data) {

        box.hidden = true;

        preview.hidden = true;

        tombolSimpan.disabled = true;

        jumlah.readOnly = false;

        nominalError.textContent = '';

        return;
    }

    box.hidden = false;

    preview.hidden = false;

    const batas = Number(
        data.batas_pembayaran
    );

    document.getElementById(
        'totalTagihan'
    ).textContent = formatRupiah(
        data.total_tagihan
    );

    document.getElementById(
        'totalDibayar'
    ).textContent = formatRupiah(
        data.total_dibayar
    );

    document.getElementById(
        'sisaTagihan'
    ).textContent = formatRupiah(batas);

    if (modeEdit) {

        document.getElementById(
            'nominalLama'
        ).textContent = formatRupiah(
            data.nominal_lama
        );

        document.getElementById(
            'pembayaranLain'
        ).textContent = formatRupiah(
            data.pembayaran_lain
        );
    }

    jumlah.max = batas;

    // Pelunasan otomatis mengikuti sisa tagihan
    if (jenis.value === 'Pelunasan') {

        if (isiPelunasan || jumlah.value === '') {

            jumlah.value = batas.toFixed(2);
        }

        // Pada edit, nominal lama tetap ditampilkan
        // sampai admin memilih ulang jenis pembayaran
        jumlah.readOnly = !modeEdit;

        document.getElementById(
            'keteranganNominal'
        ).textContent =
            'Nominal pelunasan harus sama dengan '
            + 'batas pembayaran.';

    } else {

        jumlah.readOnly = false;

        document.getElementById(
            'keteranganNominal'
        ).textContent =
            'Nominal DP tidak boleh melebihi '
            + 'batas pembayaran.';
    }

    const nominal = Number(jumlah.value) || 0;

    const sisa = Math.max(
        0,
        Math.round((batas - nominal) * 100) / 100
    );

    document.getElementById(
        'sisaSetelah'
    ).textContent = formatRupiah(sisa);

    const status = document.getElementById(
        'statusSetelah'
    );

    let pesanError = '';

    if (data.status === 'Dibatalkan') {

        pesanError = 'Reservasi sudah dibatalkan.';

    } else if (batas <= 0) {

        pesanError = 'Tidak ada sisa tagihan.';

    } else if (nominal <= 0) {

        pesanError =
            'Masukkan nominal lebih dari nol.';

    } else if (nominal > batas) {

        pesanError =
            'Nominal melebihi batas pembayaran.';

    } else if (
        jenis.value === 'Pelunasan' &&
        Math.abs(nominal - batas) > 0.001
    ) {

        pesanError =
            'Nominal pelunasan harus sebesar '
            + formatRupiah(batas);
    }

    nominalError.textContent = pesanError;

    tombolSimpan.disabled = pesanError !== '';

    if (pesanError !== '') {

        status.textContent = '-';

        status.style.color = '#85839A';

    } else if (sisa === 0) {

        status.textContent = 'Lunas';

        status.style.color = '#16834B';

    } else {

        status.textContent = 'Belum Lunas';

        status.style.color = '#A76B00';
    }
}

// Event ketika reservasi berubah
reservasi.addEventListener('change', function () {

    jumlah.value = '';

    perbaruiTagihan(true);
});

// Event ketika jenis pembayaran berubah
jenis.addEventListener('change', function () {

    perbaruiTagihan(true);
});

// Event ketika nominal berubah
jumlah.addEventListener('input', function () {

    perbaruiTagihan(false);
});

// Pengaturan tanggal lama saat edit
const tanggalTetap = document.getElementById(
    'tanggalTetap'
);

const inputTanggal = document.getElementById(
    'tgl_pembayaran'
);

function perbaruiTanggal() {

    if (!tanggalTetap) {
        return;
    }

    if (tanggalTetap.checked) {

        inputTanggal.min = tanggalAsli;

        inputTanggal.value = tanggalAsli;

        inputTanggal.readOnly = true;

    } else {

        inputTanggal.readOnly = false;

        inputTanggal.min = hariIni;

        if (inputTanggal.value < hariIni) {

            inputTanggal.value = hariIni;
        }
    }
}

if (tanggalTetap) {

    tanggalTetap.addEventListener(
        'change',
        perbaruiTanggal
    );

    perbaruiTanggal();
}

// Menampilkan data saat halaman pertama dibuka
perbaruiTagihan(!modeEdit);

</script>

</body>

</html>