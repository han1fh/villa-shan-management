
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
// 1. KONFIGURASI
// ==========================================

$idVilla = 'V001';

$tab = $_GET['tab'] ?? 'fasilitas';

if (!in_array($tab, ['fasilitas', 'layanan'], true)) {
    $tab = 'fasilitas';
}

if (empty($_SESSION['csrf_fasilitas_layanan'])) {
    $_SESSION['csrf_fasilitas_layanan'] =
        bin2hex(random_bytes(32));
}

$error = '';

$pesan = $_SESSION['pesan_fasilitas_layanan'] ?? '';

unset($_SESSION['pesan_fasilitas_layanan']);

// ==========================================
// 2. FUNGSI MEMBUAT ID OTOMATIS
// ==========================================

function buatId($pdo, $tab) {

    if ($tab === 'fasilitas') {

        $nomor = $pdo->query("
            SELECT COALESCE(
                MAX(
                    CAST(
                        SUBSTRING(id_fasilitas FROM 2)
                        AS INTEGER
                    )
                ), 0
            )
            FROM fasilitas
            WHERE id_fasilitas ~ '^F[0-9]+$'
        ")->fetchColumn();

        $prefix = 'F';

    } else {

        $nomor = $pdo->query("
            SELECT COALESCE(
                MAX(
                    CAST(
                        SUBSTRING(id_layanan FROM 2)
                        AS INTEGER
                    )
                ), 0
            )
            FROM layanan_tambahan
            WHERE id_layanan ~ '^L[0-9]+$'
        ")->fetchColumn();

        $prefix = 'L';
    }

    return $prefix . str_pad(
        (string)((int)$nomor + 1),
        3,
        '0',
        STR_PAD_LEFT
    );
}

// ==========================================
// 3. FUNGSI CEK PENGGUNAAN DATA
// ==========================================

function sudahDigunakan($pdo, $tab, $id) {

    if ($tab === 'fasilitas') {

        $sql = "
            SELECT COUNT(*)
            FROM detail_fasilitas
            WHERE id_fasilitas = :id
        ";

    } else {

        $sql = "
            SELECT COUNT(*)
            FROM detail_layanan
            WHERE id_layanan = :id
        ";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute(['id' => $id]);

    return (int)$stmt->fetchColumn() > 0;
}

// ==========================================
// 4. PROSES TAMBAH, EDIT, HAPUS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals(
                $_SESSION['csrf_fasilitas_layanan'],
                $token
            )
        ) {
            throw new Exception(
                'Token keamanan tidak valid.'
            );
        }

        $tab = $_POST['tab'] ?? '';

        $aksi = $_POST['aksi'] ?? '';

        $id = $_POST['id'] ?? '';

        if (!in_array(
            $tab,
            ['fasilitas', 'layanan'],
            true
        )) {
            $tab = 'fasilitas';

            throw new Exception(
                'Kategori tidak valid.'
            );
        }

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

        // Mengunci villa agar perubahan konsisten
        // dengan transaksi reservasi.

        $stmt = $pdo->prepare("
            SELECT id_villa
            FROM villa
            WHERE id_villa = :id
            FOR UPDATE
        ");

        $stmt->execute(['id' => $idVilla]);

        if (!$stmt->fetchColumn()) {
            throw new Exception(
                'Data villa tidak ditemukan.'
            );
        }

        // Mengunci tabel untuk mencegah ID ganda.

        if ($tab === 'fasilitas') {

            $pdo->exec("
                LOCK TABLE fasilitas
                IN SHARE ROW EXCLUSIVE MODE
            ");

        } else {

            $pdo->exec("
                LOCK TABLE layanan_tambahan
                IN SHARE ROW EXCLUSIVE MODE
            ");
        }

        $dataLama = null;

        // Mengambil data sebelum edit atau hapus.

        if ($aksi !== 'tambah') {

            if (!is_string($id) || $id === '') {
                throw new Exception(
                    'ID data tidak valid.'
                );
            }

            if ($tab === 'fasilitas') {

                $stmt = $pdo->prepare("
                    SELECT *,
                        CASE
                            WHEN berbayar = TRUE
                            THEN 'berbayar'
                            ELSE 'gratis'
                        END AS jenis
                    FROM fasilitas
                    WHERE id_fasilitas = :id
                      AND id_villa = :villa
                    FOR UPDATE
                ");

                $stmt->execute([
                    'id' => $id,
                    'villa' => $idVilla
                ]);

            } else {

                $stmt = $pdo->prepare("
                    SELECT *
                    FROM layanan_tambahan
                    WHERE id_layanan = :id
                    FOR UPDATE
                ");

                $stmt->execute(['id' => $id]);
            }

            $dataLama = $stmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$dataLama) {
                throw new Exception(
                    'Data tidak ditemukan.'
                );
            }
        }

        // ==================================
        // HAPUS DATA
        // ==================================

        if ($aksi === 'hapus') {

            if (sudahDigunakan($pdo, $tab, $id)) {

                throw new Exception(
                    'Data tidak dapat dihapus karena '
                    . 'sudah digunakan dalam reservasi.'
                );
            }

            if ($tab === 'fasilitas') {

                $stmt = $pdo->prepare("
                    DELETE FROM fasilitas
                    WHERE id_fasilitas = :id
                      AND id_villa = :villa
                ");

                $stmt->execute([
                    'id' => $id,
                    'villa' => $idVilla
                ]);

            } else {

                $stmt = $pdo->prepare("
                    DELETE FROM layanan_tambahan
                    WHERE id_layanan = :id
                ");

                $stmt->execute(['id' => $id]);
            }

            $pdo->commit();

            $_SESSION['pesan_fasilitas_layanan'] =
                'Data berhasil dihapus.';

            header(
                'Location: kelola_fasilitas_layanan.php?tab='
                . $tab
            );

            exit;
        }

        // ==================================
        // VALIDASI NAMA DAN HARGA
        // ==================================

        $namaInput = $_POST['nama'] ?? '';

        if (!is_string($namaInput)) {
            throw new Exception('Nama tidak valid.');
        }

        $nama = trim($namaInput);

        $hargaInput = $_POST['harga'] ?? '';

        $jenis = $_POST['jenis'] ?? 'gratis';

        if ($nama === '') {
            throw new Exception(
                'Nama wajib diisi.'
            );
        }

        if ($tab === 'fasilitas') {

            if (!in_array(
                $jenis,
                ['gratis', 'berbayar'],
                true
            )) {
                throw new Exception(
                    'Jenis fasilitas tidak valid.'
                );
            }

            if ($jenis === 'gratis') {

                $harga = 0;

            } else {

                if (
                    !is_numeric($hargaInput) ||
                    !is_finite((float)$hargaInput) ||
                    (float)$hargaInput <= 0
                ) {
                    throw new Exception(
                        'Biaya fasilitas berbayar '
                        . 'harus lebih dari Rp0.'
                    );
                }

                $harga = round(
                    (float)$hargaInput, 2
                );
            }

        } else {

            if (
                !is_numeric($hargaInput) ||
                !is_finite((float)$hargaInput) ||
                (float)$hargaInput <= 0
            ) {
                throw new Exception(
                    'Harga layanan harus lebih dari Rp0.'
                );
            }

            $harga = round(
                (float)$hargaInput, 2
            );
        }

        if (
            ($tab === 'layanan' ||
             $jenis === 'berbayar') &&
            $harga <= 0
        ) {
            throw new Exception(
                'Nominal harga tidak valid.'
            );
        }

        // ==================================
        // VALIDASI NAMA GANDA
        // ==================================

        if ($tab === 'fasilitas') {

            $sql = "
                SELECT COUNT(*)
                FROM fasilitas
                WHERE LOWER(nama_fasilitas)
                    = LOWER(:nama)
                  AND id_villa = :villa
            ";

            $parameter = [
                'nama' => $nama,
                'villa' => $idVilla
            ];

            if ($aksi === 'edit') {

                $sql .= " AND id_fasilitas <> :id";

                $parameter['id'] = $id;
            }

        } else {

            $sql = "
                SELECT COUNT(*)
                FROM layanan_tambahan
                WHERE LOWER(nama_layanan)
                    = LOWER(:nama)
            ";

            $parameter = ['nama' => $nama];

            if ($aksi === 'edit') {

                $sql .= " AND id_layanan <> :id";

                $parameter['id'] = $id;
            }
        }

        $stmt = $pdo->prepare($sql);

        $stmt->execute($parameter);

        if ((int)$stmt->fetchColumn() > 0) {

            throw new Exception(
                'Nama tersebut sudah terdaftar.'
            );
        }

        // Melindungi jenis fasilitas yang
        // sudah digunakan dalam reservasi.

        if (
            $tab === 'fasilitas' &&
            $aksi === 'edit' &&
            $jenis !== $dataLama['jenis'] &&
            sudahDigunakan($pdo, $tab, $id)
        ) {

            throw new Exception(
                'Jenis fasilitas tidak dapat diubah '
                . 'karena sudah digunakan dalam reservasi.'
            );
        }

        // ==================================
        // TAMBAH DATA
        // ==================================

        if ($aksi === 'tambah') {

            $idBaru = buatId($pdo, $tab);

            if ($tab === 'fasilitas') {

                $stmt = $pdo->prepare("
                    INSERT INTO fasilitas (
                        id_fasilitas,
                        nama_fasilitas,
                        berbayar,
                        biaya,
                        id_villa
                    )

                    VALUES (
                        :id,
                        :nama,
                        CAST(:berbayar AS boolean),
                        :harga,
                        :villa
                    )
                ");

                $stmt->execute([
                    'id' => $idBaru,
                    'nama' => $nama,
                    'berbayar' => $jenis === 'berbayar'
                        ? 'true' : 'false',
                    'harga' => $harga,
                    'villa' => $idVilla
                ]);

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO layanan_tambahan (
                        id_layanan,
                        nama_layanan,
                        harga_satuan
                    )

                    VALUES (
                        :id,
                        :nama,
                        :harga
                    )
                ");

                $stmt->execute([
                    'id' => $idBaru,
                    'nama' => $nama,
                    'harga' => $harga
                ]);
            }
        }

        // ==================================
        // EDIT DATA
        // ==================================

        if ($aksi === 'edit') {

            if ($tab === 'fasilitas') {

                $stmt = $pdo->prepare("
                    UPDATE fasilitas

                    SET nama_fasilitas = :nama,
                        berbayar =
                            CAST(:berbayar AS boolean),
                        biaya = :harga

                    WHERE id_fasilitas = :id
                      AND id_villa = :villa
                ");

                $stmt->execute([
                    'nama' => $nama,
                    'berbayar' => $jenis === 'berbayar'
                        ? 'true' : 'false',
                    'harga' => $harga,
                    'id' => $id,
                    'villa' => $idVilla
                ]);

            } else {

                $stmt = $pdo->prepare("
                    UPDATE layanan_tambahan

                    SET nama_layanan = :nama,
                        harga_satuan = :harga

                    WHERE id_layanan = :id
                ");

                $stmt->execute([
                    'nama' => $nama,
                    'harga' => $harga,
                    'id' => $id
                ]);
            }
        }

        $pdo->commit();

        $_SESSION['pesan_fasilitas_layanan'] =
            $aksi === 'tambah'
            ? 'Data berhasil ditambahkan.'
            : 'Data berhasil diperbarui.';

        header(
            'Location: kelola_fasilitas_layanan.php?tab='
            . $tab
        );

        exit;

    } catch (PDOException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($ex->getMessage());

        $error = 'Perubahan gagal disimpan. '
            . 'Periksa data dan keterkaitannya '
            . 'dengan tabel lain.';

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex->getMessage();
    }
}

// ==========================================
// 5. MENGAMBIL DAFTAR DATA
// ==========================================

if ($tab === 'fasilitas') {

    $stmt = $pdo->prepare("
        SELECT
            id_fasilitas AS id,
            nama_fasilitas AS nama,
            biaya AS harga,

            CASE
                WHEN berbayar = TRUE
                THEN 'berbayar'
                ELSE 'gratis'
            END AS jenis

        FROM fasilitas

        WHERE id_villa = :villa

        ORDER BY id_fasilitas
    ");

    $stmt->execute(['villa' => $idVilla]);

} else {

    $stmt = $pdo->query("
        SELECT
            id_layanan AS id,
            nama_layanan AS nama,
            harga_satuan AS harga

        FROM layanan_tambahan

        ORDER BY id_layanan
    ");
}

$daftarData = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// ==========================================
// 6. MODE FORMULIR
// ==========================================

$mode = 'tambah';

$dataForm = [
    'id' => '',
    'nama' => '',
    'jenis' => 'gratis',
    'harga' => ''
];

$idEdit = $_GET['edit'] ?? '';

if (is_string($idEdit) && $idEdit !== '') {

    $ditemukan = false;

    foreach ($daftarData as $item) {

        if ($item['id'] === $idEdit) {

            $mode = 'edit';

            $dataForm = array_merge(
                $dataForm,
                $item
            );

            $ditemukan = true;

            break;
        }
    }

    if (!$ditemukan) {
        $error = 'Data tidak ditemukan.';
    }
}

// Mempertahankan input jika proses gagal.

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

$judul = $tab === 'fasilitas'
    ? 'Fasilitas'
    : 'Layanan Tambahan';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Kelola Fasilitas & Layanan - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=19">

    <style>

        .management-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 23px;
        }

        .management-tab {
            background: white;
            border: 1px solid #EEECF6;
            color: #77748D;
            padding: 13px 18px;
            border-radius: 9px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        .management-tab.active {
            background: #5B58EB;
            color: white;
            border-color: #5B58EB;
        }

        .management-form {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 25px;
        }

        .management-form h3 {
            color: #0A2353;
            margin-bottom: 10px;
        }

        .form-description {
            color: #85839A;
            font-size: 12px;
            line-height: 1.7;
            margin-bottom: 22px;
        }

        .management-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .management-field label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 9px;
            color: #252344;
        }

        .management-field input,
        .management-field select {
            width: 100%;
            padding: 12px;
            border: 1px solid #DCE2EE;
            border-radius: 8px;
            font-family: Arial, sans-serif;
            font-size: 13px;
            background: white;
        }

        .management-field input:read-only {
            background: #F6F5FC;
            color: #85839A;
        }

        .management-field input:focus,
        .management-field select:focus {
            outline: none;
            border-color: #5B58EB;
        }

        .management-actions {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 22px;
        }

        .management-button {
            display: inline-block;
            background: #5B58EB;
            color: white;
            padding: 12px 17px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-size: 12px;
            font-weight: bold;
        }

        .secondary-button {
            background: #EEE9FF;
            color: #5B58EB;
        }

        .management-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
        }

        .management-heading {
            padding: 22px;
            border-bottom: 1px solid #EEECF6;
        }

        .management-heading h3 {
            color: #0A2353;
            font-size: 17px;
            margin-bottom: 8px;
        }

        .management-heading p {
            color: #85839A;
            font-size: 12px;
        }

        .management-table {
            width: 100%;
            min-width: 620px;
            border-collapse: collapse;
        }

        .management-table th {
            background: #F6F5FC;
            color: #77748D;
            font-size: 12px;
            padding: 15px;
            text-align: left;
        }

        .management-table td {
            padding: 16px 15px;
            border-bottom: 1px solid #EEECF6;
            font-size: 12px;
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
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 11px;
            font-weight: bold;
        }

        .free-label {
            background: #DDF5E9;
            color: #16834B;
        }

        .paid-label {
            background: #EEE9FF;
            color: #6551C7;
        }

        .row-actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .row-edit,
        .row-delete {
            display: inline-block;
            padding: 7px 11px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            text-decoration: none;
            font-size: 11px;
            font-weight: bold;
        }

        .row-edit {
            background: #EEE9FF;
            color: #5B58EB;
        }

        .row-delete {
            background: #FFE5EB;
            color: #C44265;
        }

        .locked-text {
            color: #85839A;
            font-size: 11px;
        }

        .management-message {
            padding: 15px;
            border-radius: 9px;
            font-size: 13px;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .success-message {
            background: #DDF5E9;
            color: #16834B;
        }

        .error-message {
            background: #FFE5EB;
            color: #B02E4C;
        }

        .management-note {
            background: #EEE9FF;
            color: #6551C7;
            border-radius: 9px;
            padding: 17px;
            margin-top: 20px;
            font-size: 12px;
            line-height: 1.8;
        }

        @media (max-width: 650px) {

            .management-grid {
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

                <h2>Manajemen Fasilitas & Layanan</h2>

                <p>
                    Kelola fasilitas villa
                    dan layanan tambahan.
                </p>

            </div>

        </header>

        <div class="management-header">

            <a
                href="tarif_layanan.php?tab=<?= e($tab) ?>"
                class="management-button secondary-button"
            >

                ← Kembali ke Tarif & Layanan

            </a>

            <a
                href="?tab=<?= e($tab) ?>"
                class="management-button"
            >

                + Tambah <?= e($judul) ?>

            </a>

        </div>

        <!-- TAB -->

        <div class="management-tabs">

            <a
                href="?tab=fasilitas"
                class="management-tab <?= $tab === 'fasilitas' ? 'active' : '' ?>"
            >

                Fasilitas Villa

            </a>

            <a
                href="?tab=layanan"
                class="management-tab <?= $tab === 'layanan' ? 'active' : '' ?>"
            >

                Layanan Tambahan

            </a>

        </div>

        <!-- NOTIFIKASI -->

        <?php if ($pesan): ?>

            <div class="management-message success-message">

                <?= e($pesan) ?>

            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="management-message error-message">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <!-- FORMULIR -->

        <section class="management-form"
                 id="formData">

            <h3>

                <?= $mode === 'edit'
                    ? 'Edit'
                    : 'Tambah' ?>

                <?= e($judul) ?>

            </h3>

            <p class="form-description">

                Lengkapi informasi berikut
                untuk menyimpan data.

            </p>

            <form method="POST"
                  action="kelola_fasilitas_layanan.php?tab=<?= e($tab) ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_fasilitas_layanan']) ?>"
                >

                <input
                    type="hidden"
                    name="tab"
                    value="<?= e($tab) ?>"
                >

                <input
                    type="hidden"
                    name="aksi"
                    value="<?= e($mode) ?>"
                >

                <input
                    type="hidden"
                    name="id"
                    value="<?= e($dataForm['id']) ?>"
                >

                <div class="management-grid">

                    <!-- NAMA -->

                    <div class="management-field">

                        <label>

                            Nama <?= e($judul) ?>

                        </label>

                        <input
                            type="text"
                            name="nama"
                            value="<?= e($dataForm['nama']) ?>"
                            placeholder="Masukkan nama"
                            required
                        >

                    </div>

                    <!-- JENIS FASILITAS -->

                    <?php if ($tab === 'fasilitas'): ?>

                        <div class="management-field">

                            <label>Jenis Fasilitas</label>

                            <select
                                name="jenis"
                                id="jenisFasilitas"
                                required
                            >

                                <option
                                    value="gratis"
                                    <?= $dataForm['jenis'] === 'gratis'
                                        ? 'selected' : '' ?>
                                >

                                    Gratis

                                </option>

                                <option
                                    value="berbayar"
                                    <?= $dataForm['jenis'] === 'berbayar'
                                        ? 'selected' : '' ?>
                                >

                                    Berbayar

                                </option>

                            </select>

                        </div>

                    <?php endif; ?>

                    <!-- HARGA -->

                    <div class="management-field">

                        <label>

                            <?= $tab === 'fasilitas'
                                ? 'Biaya Fasilitas (Rp)'
                                : 'Harga Satuan (Rp)' ?>

                        </label>

                        <input
                            type="number"
                            name="harga"
                            id="harga"
                            min="<?= $tab === 'fasilitas' ? 0 : 1 ?>"
                            step="1"
                            value="<?= e($dataForm['harga']) ?>"
                            placeholder="Contoh: 150000"
                            required
                        >

                    </div>

                </div>

                <div class="management-actions">

                    <?php if ($mode === 'edit'): ?>

                        <a
                            href="?tab=<?= e($tab) ?>"
                            class="management-button secondary-button"
                        >

                            Batal Edit

                        </a>

                    <?php endif; ?>

                    <button
                        type="submit"
                        class="management-button"
                    >

                        <?= $mode === 'edit'
                            ? 'Simpan Perubahan'
                            : 'Simpan Data' ?>

                    </button>

                </div>

            </form>

        </section>

        <!-- DAFTAR DATA -->

        <section class="table-card">

            <div class="management-heading">

                <h3>

                    Daftar <?= e($judul) ?>

                </h3>

                <p>

                    Total <?= count($daftarData) ?>
                    data tersedia.

                </p>

            </div>

            <div class="table-responsive">

                <table class="management-table">

                    <thead>

                        <tr>

                            <th>ID</th>

                            <th>Nama</th>

                            <?php if ($tab === 'fasilitas'): ?>

                                <th>Jenis</th>

                            <?php endif; ?>

                            <th>

                                <?= $tab === 'fasilitas'
                                    ? 'Biaya'
                                    : 'Harga Satuan' ?>

                            </th>

                            <th>Aksi</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($daftarData)): ?>

                            <tr>

                                <td
                                    colspan="<?= $tab === 'fasilitas' ? 5 : 4 ?>"
                                    class="empty-data"
                                >

                                    Belum ada data.

                                </td>

                            </tr>

                        <?php endif; ?>

                        <?php foreach ($daftarData as $item): ?>

                            <?php

                            $digunakan = sudahDigunakan(
                                $pdo,
                                $tab,
                                $item['id']
                            );

                            ?>

                            <tr>

                                <td>

                                    <?= e($item['id']) ?>

                                </td>

                                <td>

                                    <?= e($item['nama']) ?>

                                </td>

                                <?php if ($tab === 'fasilitas'): ?>

                                    <td>

                                        <span class="type-label <?= $item['jenis'] === 'gratis' ? 'free-label' : 'paid-label' ?>">

                                            <?= e(ucfirst($item['jenis'])) ?>

                                        </span>

                                    </td>

                                <?php endif; ?>

                                <td class="price-text">

                                    <?= (float)$item['harga'] === 0.0
                                        ? 'Gratis'
                                        : rupiah($item['harga']) ?>

                                </td>

                                <td>

                                    <div class="row-actions">

                                        <a
                                            href="?tab=<?= e($tab) ?>&amp;edit=<?= urlencode($item['id']) ?>#formData"
                                            class="row-edit"
                                        >

                                            Edit

                                        </a>

                                        <?php if (!$digunakan): ?>

                                            <form
                                                method="POST"
                                                action="kelola_fasilitas_layanan.php?tab=<?= e($tab) ?>"
                                                onsubmit="return confirm('Yakin ingin menghapus data ini?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION['csrf_fasilitas_layanan']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="tab"
                                                    value="<?= e($tab) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="aksi"
                                                    value="hapus"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= e($item['id']) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="row-delete"
                                                >

                                                    Hapus

                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="locked-text">

                                                🔒 Digunakan

                                            </span>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- KETERANGAN -->

        <div class="management-note">

            <?php if ($tab === 'fasilitas'): ?>

                <strong>Ketentuan Fasilitas:</strong>

                <br>

                Fasilitas gratis sudah termasuk
                dalam harga sewa villa.

                <br>

                Hanya fasilitas berbayar yang
                muncul sebagai pilihan tambahan
                pada formulir reservasi.

                <br>

                Fasilitas yang sudah digunakan
                tidak dapat dihapus atau diubah jenisnya.

            <?php else: ?>

                <strong>Ketentuan Layanan Tambahan:</strong>

                <br>

                Biaya layanan dihitung berdasarkan
                harga satuan dikalikan jumlah layanan.

                <br>

                Layanan yang sudah digunakan
                dalam reservasi tidak dapat dihapus.

            <?php endif; ?>

        </div>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

<script>

// ==========================================
// PENGATURAN HARGA FASILITAS
// ==========================================

const jenisFasilitas =
    document.getElementById('jenisFasilitas');

const harga =
    document.getElementById('harga');

function aturHarga() {

    if (!jenisFasilitas) {
        return;
    }

    if (jenisFasilitas.value === 'gratis') {

        harga.value = 0;

        harga.readOnly = true;

        harga.min = 0;

    } else {

        harga.readOnly = false;

        harga.min = 1;

        if (Number(harga.value) <= 0) {

            harga.value = '';
        }
    }
}

if (jenisFasilitas) {

    jenisFasilitas.addEventListener(
        'change',
        aturHarga
    );

    aturHarga();
}

</script>

</body>

</html>
