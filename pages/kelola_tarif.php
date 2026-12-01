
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

function tanggalValid($tanggal) {

    if (!is_string($tanggal)) {
        return false;
    }

    $obj = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $tanggal
    );

    return $obj &&
        $obj->format('Y-m-d') === $tanggal;
}

// ==========================================
// KONFIGURASI
// ==========================================

$idVilla = 'V001';

$jenisTarif = [
    'weekday',
    'weekend',
    'high season'
];

if (empty($_SESSION['csrf_tarif'])) {

    $_SESSION['csrf_tarif'] =
        bin2hex(random_bytes(32));
}

$error = '';

$pesan = $_SESSION['pesan_tarif'] ?? '';

unset($_SESSION['pesan_tarif']);

// ==========================================
// FUNGSI CEK RESERVASI
// ==========================================

function periodeDigunakan(
    $pdo,
    $idVilla,
    $mulai,
    $selesai
) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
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

          AND r.status_reservasi <> 'dibatalkan'

          AND CAST(r.check_in AS date)
              <= CAST(:selesai AS date)

          AND CAST(
              GREATEST(
                  r.check_out,
                  COALESCE(
                      p.checkout_terakhir,
                      r.check_out
                  )
              ) AS date
          ) > CAST(:mulai AS date)
    ");

    $stmt->execute([
        'villa' => $idVilla,
        'mulai' => $mulai,
        'selesai' => $selesai
    ]);

    return (int)$stmt->fetchColumn() > 0;
}

// ==========================================
// FUNGSI CEK PERIODE TARIF
// ==========================================

function periodeBentrok(
    $pdo,
    $idVilla,
    $jenis,
    $mulai,
    $selesai,
    $idTarif = null
) {

    $sql = "
        SELECT COUNT(*)
        FROM tarif
        WHERE id_villa = :villa

          AND LOWER(jenis_tarif) = :jenis

          AND tgl_mulai <= CAST(:selesai AS date)

          AND tgl_selesai >= CAST(:mulai AS date)
    ";

    $parameter = [
        'villa' => $idVilla,
        'jenis' => $jenis,
        'mulai' => $mulai,
        'selesai' => $selesai
    ];

    if ($idTarif !== null) {

        $sql .= " AND id_tarif <> :id";

        $parameter['id'] = $idTarif;
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute($parameter);

    return (int)$stmt->fetchColumn() > 0;
}

// ==========================================
// PROSES TAMBAH, EDIT, DAN HAPUS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals(
                $_SESSION['csrf_tarif'],
                $token
            )
        ) {
            throw new Exception(
                'Token keamanan tidak valid.'
            );
        }

        $aksi = $_POST['aksi'] ?? '';

        if (!in_array(
            $aksi,
            ['tambah', 'edit', 'hapus'],
            true
        )) {

            throw new Exception(
                'Aksi tidak valid.'
            );
        }

        $pdo->beginTransaction();

        // Mengunci villa selama perubahan tarif.
        $stmt = $pdo->prepare("
            SELECT id_villa
            FROM villa
            WHERE id_villa = :id
            FOR UPDATE
        ");

        $stmt->execute([
            'id' => $idVilla
        ]);

        if (!$stmt->fetchColumn()) {

            throw new Exception(
                'Data villa tidak ditemukan.'
            );
        }

        $idTarif = $_POST['id_tarif'] ?? '';

        $tarifLama = null;

        // Mengambil data lama untuk edit dan hapus.
        if ($aksi === 'edit' || $aksi === 'hapus') {

            if (!is_string($idTarif) || !$idTarif) {

                throw new Exception(
                    'ID tarif tidak valid.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT *
                FROM tarif
                WHERE id_tarif = :id
                  AND id_villa = :villa
                FOR UPDATE
            ");

            $stmt->execute([
                'id' => $idTarif,
                'villa' => $idVilla
            ]);

            $tarifLama = $stmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$tarifLama) {

                throw new Exception(
                    'Data tarif tidak ditemukan.'
                );
            }

            // Melindungi tagihan reservasi lama.
            if (periodeDigunakan(
                $pdo,
                $idVilla,
                $tarifLama['tgl_mulai'],
                $tarifLama['tgl_selesai']
            )) {

                throw new Exception(
                    'Tarif tidak dapat diubah atau '
                    . 'dihapus karena periodenya '
                    . 'sudah memiliki reservasi.'
                );
            }
        }

        // ==================================
        // HAPUS TARIF
        // ==================================

        if ($aksi === 'hapus') {

            $stmt = $pdo->prepare("
                DELETE FROM tarif
                WHERE id_tarif = :id
                  AND id_villa = :villa
            ");

            $stmt->execute([
                'id' => $idTarif,
                'villa' => $idVilla
            ]);

            $pdo->commit();

            $_SESSION['pesan_tarif'] =
                'Tarif berhasil dihapus.';

            header('Location: kelola_tarif.php');
            exit;
        }

        // ==================================
        // VALIDASI TAMBAH DAN EDIT
        // ==================================

        $jenis = $_POST['jenis_tarif'] ?? '';

        $hargaInput = $_POST['harga_per_malam'] ?? '';

        $mulai = $_POST['tgl_mulai'] ?? '';

        $selesai = $_POST['tgl_selesai'] ?? '';

        if (!in_array(
            $jenis,
            $jenisTarif,
            true
        )) {

            throw new Exception(
                'Jenis tarif tidak valid.'
            );
        }

        if (
            !is_numeric($hargaInput) ||
            !is_finite((float)$hargaInput) ||
            (float)$hargaInput <= 0
        ) {

            throw new Exception(
                'Harga tarif harus lebih dari Rp0.'
            );
        }

        $harga = round((float)$hargaInput, 2);

        if ($harga <= 0) {

            throw new Exception(
                'Harga tarif tidak valid.'
            );
        }

        if (
            !tanggalValid($mulai) ||
            !tanggalValid($selesai)
        ) {

            throw new Exception(
                'Tanggal periode tidak valid.'
            );
        }

        if ($selesai < $mulai) {

            throw new Exception(
                'Tanggal selesai tidak boleh '
                . 'sebelum tanggal mulai.'
            );
        }

        if ($mulai < date('Y-m-d')) {

            throw new Exception(
                'Periode tarif baru tidak boleh '
                . 'dimulai sebelum hari ini.'
            );
        }

        // Cek benturan dengan tarif sejenis.
        if (periodeBentrok(
            $pdo,
            $idVilla,
            $jenis,
            $mulai,
            $selesai,
            $aksi === 'edit' ? $idTarif : null
        )) {

            throw new Exception(
                'Periode bertabrakan dengan '
                . 'tarif sejenis yang sudah ada.'
            );
        }

        // Tarif baru juga tidak boleh mengubah
        // perhitungan reservasi yang sudah tercatat.
        if (periodeDigunakan(
            $pdo,
            $idVilla,
            $mulai,
            $selesai
        )) {

            throw new Exception(
                'Periode tersebut sudah memiliki '
                . 'reservasi. Perubahan tarif dapat '
                . 'memengaruhi tagihan yang ada.'
            );
        }

        // ==================================
        // TAMBAH TARIF
        // ==================================

        if ($aksi === 'tambah') {

            // Mengunci tabel agar pembuatan ID
            // tidak bertabrakan dengan transaksi lain.
            $pdo->exec("
                LOCK TABLE tarif
                IN SHARE ROW EXCLUSIVE MODE
            ");

            $nomorTerakhir = (int)$pdo->query("
                SELECT COALESCE(
                    MAX(
                        CAST(
                            SUBSTRING(id_tarif FROM 4)
                            AS INTEGER
                        )
                    ),
                    0
                )
                FROM tarif
                WHERE id_tarif ~ '^TAR[0-9]+$'
            ")->fetchColumn();

            $idBaru = 'TAR' . str_pad(
                (string)($nomorTerakhir + 1),
                3,
                '0',
                STR_PAD_LEFT
            );

            $stmt = $pdo->prepare("
                INSERT INTO tarif (
                    id_tarif,
                    jenis_tarif,
                    harga_per_malam,
                    tgl_mulai,
                    tgl_selesai,
                    id_villa
                )

                VALUES (
                    :id,
                    :jenis,
                    :harga,
                    :mulai,
                    :selesai,
                    :villa
                )
            ");

            $stmt->execute([
                'id' => $idBaru,
                'jenis' => $jenis,
                'harga' => $harga,
                'mulai' => $mulai,
                'selesai' => $selesai,
                'villa' => $idVilla
            ]);

            $_SESSION['pesan_tarif'] =
                'Tarif baru berhasil ditambahkan.';
        }

        // ==================================
        // EDIT TARIF
        // ==================================

        if ($aksi === 'edit') {

            $stmt = $pdo->prepare("
                UPDATE tarif

                SET jenis_tarif = :jenis,
                    harga_per_malam = :harga,
                    tgl_mulai = :mulai,
                    tgl_selesai = :selesai

                WHERE id_tarif = :id
                  AND id_villa = :villa
            ");

            $stmt->execute([
                'jenis' => $jenis,
                'harga' => $harga,
                'mulai' => $mulai,
                'selesai' => $selesai,
                'id' => $idTarif,
                'villa' => $idVilla
            ]);

            $_SESSION['pesan_tarif'] =
                'Tarif berhasil diperbarui.';
        }

        $pdo->commit();

        header('Location: kelola_tarif.php');
        exit;

    } catch (PDOException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        unset($_SESSION['pesan_tarif']);

        error_log($ex->getMessage());

        $error = 'Perubahan gagal disimpan. '
            . 'Periksa data atau keterkaitan '
            . 'tarif dengan tabel lainnya.';

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        unset($_SESSION['pesan_tarif']);

        $error = $ex->getMessage();
    }
}

// ==========================================
// MENGAMBIL DATA TARIF
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM tarif
    WHERE id_villa = :villa
    ORDER BY tgl_mulai, id_tarif
");

$stmt->execute([
    'villa' => $idVilla
]);

$daftarTarif = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// ==========================================
// MODE FORMULIR
// ==========================================

$mode = 'tambah';

$dataForm = [
    'id_tarif' => '',
    'jenis_tarif' => 'weekday',
    'harga_per_malam' => '',
    'tgl_mulai' => date('Y-m-d'),
    'tgl_selesai' => date('Y-m-d')
];

$idEdit = $_GET['edit'] ?? '';

if (is_string($idEdit) && $idEdit !== '') {

    $stmt = $pdo->prepare("
        SELECT *
        FROM tarif
        WHERE id_tarif = :id
          AND id_villa = :villa
    ");

    $stmt->execute([
        'id' => $idEdit,
        'villa' => $idVilla
    ]);

    $hasil = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($hasil) {

        $mode = 'edit';

        $dataForm = $hasil;

    } else {

        $error = 'Data tarif tidak ditemukan.';
    }
}

// Mempertahankan input jika penyimpanan gagal.
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    in_array(
        $_POST['aksi'] ?? '',
        ['tambah', 'edit'],
        true
    )
) {

    $mode = $_POST['aksi'];

    foreach ($dataForm as $key => $nilai) {

        if (
            isset($_POST[$key]) &&
            is_scalar($_POST[$key])
        ) {
            $dataForm[$key] = $_POST[$key];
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

    <title>Kelola Tarif - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=18">

    <style>

        .tarif-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
        }

        .tarif-header h3 {
            color: #0A2353;
            font-size: 18px;
        }

        .tarif-form {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 25px;
        }

        .tarif-form h3 {
            color: #0A2353;
            margin-bottom: 10px;
        }

        .form-description {
            color: #85839A;
            font-size: 12px;
            margin-bottom: 22px;
            line-height: 1.7;
        }

        .tarif-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .tarif-field label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 9px;
            color: #252344;
        }

        .tarif-field input,
        .tarif-field select {
            width: 100%;
            border: 1px solid #DCE2EE;
            border-radius: 8px;
            padding: 12px;
            background: white;
            font-family: Arial, sans-serif;
            font-size: 13px;
        }

        .tarif-field input:focus,
        .tarif-field select:focus {
            outline: none;
            border-color: #5B58EB;
        }

        .tarif-actions {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 23px;
        }

        .tarif-button {
            display: inline-block;
            background: #5B58EB;
            color: white;
            padding: 11px 16px;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
        }

        .tarif-secondary {
            background: #EEE9FF;
            color: #5B58EB;
        }

        .tarif-table {
            width: 100%;
            min-width: 820px;
            border-collapse: collapse;
        }

        .tarif-table th {
            background: #F6F5FC;
            padding: 14px;
            font-size: 12px;
            color: #77748D;
            text-align: left;
        }

        .tarif-table td {
            padding: 15px 14px;
            font-size: 12px;
            border-bottom: 1px solid #EEECF6;
            white-space: nowrap;
        }

        .tarif-table tbody tr:hover {
            background: #FAF9FF;
        }

        .tarif-table-heading {
            padding: 22px;
            border-bottom: 1px solid #EEECF6;
        }

        .tarif-table-heading h3 {
            color: #0A2353;
            font-size: 17px;
            margin-bottom: 8px;
        }

        .tarif-table-heading p {
            color: #85839A;
            font-size: 12px;
        }

        .tarif-price {
            color: #5B58EB;
            font-weight: bold;
        }

        .jenis-label {
            display: inline-block;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 11px;
            font-weight: bold;
        }

        .weekday {
            background: #DDF5E9;
            color: #16834B;
        }

        .weekend {
            background: #EEE9FF;
            color: #6551C7;
        }

        .high-season {
            background: #FFE7B9;
            color: #A76B00;
        }

        .tarif-row-actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .tarif-edit,
        .tarif-delete {
            display: inline-block;
            padding: 7px 10px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-size: 11px;
            font-weight: bold;
            text-decoration: none;
        }

        .tarif-edit {
            background: #EEE9FF;
            color: #5B58EB;
        }

        .tarif-delete {
            background: #FFE5EB;
            color: #C44265;
        }

        .tarif-locked {
            color: #85839A;
            font-size: 11px;
        }

        .tarif-message {
            padding: 15px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 13px;
            line-height: 1.6;
        }

        .tarif-success {
            background: #DDF5E9;
            color: #16834B;
        }

        .tarif-error {
            background: #FFE5EB;
            color: #B02E4C;
        }

        .tarif-note {
            background: #EEE9FF;
            color: #6551C7;
            border-radius: 9px;
            padding: 16px;
            margin-top: 20px;
            font-size: 12px;
            line-height: 1.8;
        }

        @media (max-width: 650px) {

            .tarif-grid {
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

                <h2>Manajemen Tarif Menginap</h2>

                <p>
                    Kelola harga sewa Villa Shan
                    berdasarkan jenis hari dan periode.
                </p>

            </div>

        </header>

        <div class="tarif-header">

            <a
                href="tarif_layanan.php?tab=tarif"
                class="tarif-button tarif-secondary"
            >

                ← Kembali ke Tarif & Layanan

            </a>

            <a href="kelola_tarif.php"
               class="tarif-button">

                + Tambah Tarif

            </a>

        </div>

        <!-- NOTIFIKASI -->

        <?php if ($pesan): ?>

            <div class="tarif-message tarif-success">

                <?= e($pesan) ?>

            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="tarif-message tarif-error">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <!-- FORMULIR TAMBAH DAN EDIT -->

        <section class="tarif-form" id="formTarif">

            <h3>

                <?= $mode === 'edit'
                    ? 'Edit Tarif Menginap'
                    : 'Tambah Tarif Menginap' ?>

            </h3>

            <p class="form-description">

                Masukkan jenis tarif, harga per malam,
                dan periode berlakunya tarif.

            </p>

            <form method="POST"
                  action="kelola_tarif.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_tarif']) ?>"
                >

                <input
                    type="hidden"
                    name="aksi"
                    value="<?= e($mode) ?>"
                >

                <input
                    type="hidden"
                    name="id_tarif"
                    value="<?= e($dataForm['id_tarif']) ?>"
                >

                <div class="tarif-grid">

                    <!-- JENIS TARIF -->

                    <div class="tarif-field">

                        <label>Jenis Tarif</label>

                        <select name="jenis_tarif"
                                required>

                            <?php foreach (
                                $jenisTarif as $jenis
                            ): ?>

                                <option
                                    value="<?= e($jenis) ?>"
                                    <?= $dataForm['jenis_tarif'] === $jenis
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= e(ucwords($jenis)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- HARGA -->

                    <div class="tarif-field">

                        <label>
                            Harga per Malam (Rp)
                        </label>

                        <input
                            type="number"
                            name="harga_per_malam"
                            min="1"
                            step="1"
                            placeholder="Contoh: 2500000"
                            value="<?= e($dataForm['harga_per_malam']) ?>"
                            required
                        >

                    </div>

                    <!-- TANGGAL MULAI -->

                    <div class="tarif-field">

                        <label>Tanggal Mulai</label>

                        <input
                            type="date"
                            name="tgl_mulai"
                            id="tglMulai"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= e($dataForm['tgl_mulai']) ?>"
                            required
                        >

                    </div>

                    <!-- TANGGAL SELESAI -->

                    <div class="tarif-field">

                        <label>Tanggal Selesai</label>

                        <input
                            type="date"
                            name="tgl_selesai"
                            id="tglSelesai"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= e($dataForm['tgl_selesai']) ?>"
                            required
                        >

                    </div>

                </div>

                <div class="tarif-actions">

                    <?php if ($mode === 'edit'): ?>

                        <a href="kelola_tarif.php"
                           class="tarif-button tarif-secondary">

                            Batal Edit

                        </a>

                    <?php endif; ?>

                    <button
                        type="submit"
                        class="tarif-button"
                    >

                        <?= $mode === 'edit'
                            ? 'Simpan Perubahan'
                            : 'Simpan Tarif' ?>

                    </button>

                </div>

            </form>

        </section>

        <!-- TABEL TARIF -->

        <section class="table-card">

            <div class="tarif-table-heading">

                <h3>Daftar Tarif Menginap</h3>

                <p>

                    Total <?= count($daftarTarif) ?>
                    data tarif tersedia.

                </p>

            </div>

            <div class="table-responsive">

                <table class="tarif-table">

                    <thead>

                        <tr>

                            <th>ID Tarif</th>

                            <th>Jenis Tarif</th>

                            <th>Harga per Malam</th>

                            <th>Tanggal Mulai</th>

                            <th>Tanggal Selesai</th>

                            <th>Status Periode</th>

                            <th>Aksi</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (
                            empty($daftarTarif)
                        ): ?>

                            <tr>

                                <td colspan="7"
                                    class="empty-data">

                                    Belum ada data tarif.

                                </td>

                            </tr>

                        <?php endif; ?>

                        <?php foreach (
                            $daftarTarif as $t
                        ): ?>

                            <?php

                            $kelas = str_replace(
                                ' ',
                                '-',
                                strtolower($t['jenis_tarif'])
                            );

                            $terkunci = periodeDigunakan(
                                $pdo,
                                $idVilla,
                                $t['tgl_mulai'],
                                $t['tgl_selesai']
                            );

                            $hariIni = date('Y-m-d');

                            if ($hariIni < $t['tgl_mulai']) {

                                $status = 'Akan Datang';

                            } elseif (
                                $hariIni > $t['tgl_selesai']
                            ) {

                                $status = 'Berakhir';

                            } else {

                                $status = 'Dalam Periode';
                            }

                            ?>

                            <tr>

                                <td>

                                    <?= e($t['id_tarif']) ?>

                                </td>

                                <td>

                                    <span class="jenis-label <?= e($kelas) ?>">

                                        <?= e(ucwords($t['jenis_tarif'])) ?>

                                    </span>

                                </td>

                                <td class="tarif-price">

                                    <?= rupiah($t['harga_per_malam']) ?>

                                </td>

                                <td>

                                    <?= date(
                                        'd/m/Y',
                                        strtotime($t['tgl_mulai'])
                                    ) ?>

                                </td>

                                <td>

                                    <?= date(
                                        'd/m/Y',
                                        strtotime($t['tgl_selesai'])
                                    ) ?>

                                </td>

                                <td>

                                    <?= e($status) ?>

                                </td>

                                <td>

                                    <?php if ($terkunci): ?>

                                        <span
                                            class="tarif-locked"
                                            title="Periode sudah memiliki reservasi"
                                        >

                                            🔒 Digunakan

                                        </span>

                                    <?php else: ?>

                                        <div class="tarif-row-actions">

                                            <a
                                                href="?edit=<?= urlencode($t['id_tarif']) ?>#formTarif"
                                                class="tarif-edit"
                                            >

                                                Edit

                                            </a>

                                            <form
                                                method="POST"
                                                action="kelola_tarif.php"
                                                onsubmit="return confirm('Yakin ingin menghapus tarif ini?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION['csrf_tarif']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="aksi"
                                                    value="hapus"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id_tarif"
                                                    value="<?= e($t['id_tarif']) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="tarif-delete"
                                                >

                                                    Hapus

                                                </button>

                                            </form>

                                        </div>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- KETERANGAN -->

        <div class="tarif-note">

            <strong>Ketentuan Pengelolaan Tarif:</strong>

            <br>

            1. Weekday berlaku pada Senin–Jumat.

            <br>

            2. Weekend berlaku pada Sabtu–Minggu.

            <br>

            3. High season diprioritaskan
            dibandingkan tarif biasa.

            <br>

            4. Tarif dengan periode yang sudah
            memiliki reservasi dikunci untuk
            menjaga konsistensi tagihan.

            <br>

            5. Pastikan setiap tanggal yang dapat
            dipesan memiliki tarif yang sesuai.

        </div>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

<script>

const tanggalMulai =
    document.getElementById('tglMulai');

const tanggalSelesai =
    document.getElementById('tglSelesai');

function aturPeriode() {

    if (!tanggalMulai.value) {
        return;
    }

    tanggalSelesai.min = tanggalMulai.value;

    if (
        tanggalSelesai.value <
        tanggalMulai.value
    ) {

        tanggalSelesai.value =
            tanggalMulai.value;
    }
}

tanggalMulai.addEventListener(
    'change',
    aturPeriode
);

aturPeriode();

</script>

</body>

</html>
