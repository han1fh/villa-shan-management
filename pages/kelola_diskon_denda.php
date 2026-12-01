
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
// 1. KONFIGURASI
// ==========================================

$idVilla = 'V001';

$tab = $_GET['tab'] ?? 'diskon';

if (!in_array($tab, ['diskon', 'denda'], true)) {
    $tab = 'diskon';
}

if (empty($_SESSION['csrf_diskon_denda'])) {
    $_SESSION['csrf_diskon_denda'] =
        bin2hex(random_bytes(32));
}

$error = '';

$pesan = $_SESSION['pesan_diskon_denda'] ?? '';

unset($_SESSION['pesan_diskon_denda']);

// ==========================================
// 2. CEK PENGGUNAAN DISKON
// ==========================================

function diskonDigunakan($pdo, $id) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM diskon_reservasi
        WHERE id_diskon = :id
    ");

    $stmt->execute(['id' => $id]);

    return (int)$stmt->fetchColumn() > 0;
}

// ==========================================
// 3. PROSES PENYIMPANAN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals(
                $_SESSION['csrf_diskon_denda'],
                $token
            )
        ) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        $aksi = $_POST['aksi'] ?? '';

        $pdo->beginTransaction();

        // Mengunci data villa.

        $stmt = $pdo->prepare("
            SELECT id_villa
            FROM villa
            WHERE id_villa = :villa
            FOR UPDATE
        ");

        $stmt->execute(['villa' => $idVilla]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException(
                'Data villa tidak ditemukan.'
            );
        }

        // ==================================
        // A. PENGELOLAAN DISKON
        // ==================================

        if ($tab === 'diskon') {

            if (!in_array(
                $aksi,
                ['tambah', 'edit', 'hapus'],
                true
            )) {
                throw new RuntimeException(
                    'Aksi tidak valid.'
                );
            }

            $pdo->exec("
                LOCK TABLE aturan_diskon
                IN SHARE ROW EXCLUSIVE MODE
            ");

            $id = $_POST['id_diskon'] ?? '';

            if ($aksi !== 'tambah') {

                if (!is_string($id) || $id === '') {
                    throw new RuntimeException(
                        'ID diskon tidak valid.'
                    );
                }

                $stmt = $pdo->prepare("
                    SELECT id_diskon
                    FROM aturan_diskon
                    WHERE id_diskon = :id
                    FOR UPDATE
                ");

                $stmt->execute(['id' => $id]);

                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException(
                        'Diskon tidak ditemukan.'
                    );
                }

                if (diskonDigunakan($pdo, $id)) {
                    throw new RuntimeException(
                        'Diskon tidak dapat diubah atau '
                        . 'dihapus karena sudah digunakan '
                        . 'dalam reservasi.'
                    );
                }
            }

            // HAPUS DISKON

            if ($aksi === 'hapus') {

                $stmt = $pdo->prepare("
                    DELETE FROM aturan_diskon
                    WHERE id_diskon = :id
                ");

                $stmt->execute(['id' => $id]);

                $pesanBaru = 'Diskon berhasil dihapus.';

            } else {

                // VALIDASI INPUT

                $nama = trim(
                    (string)($_POST['jenis_diskon'] ?? '')
                );

                $mulai = $_POST['periode_mulai'] ?? '';

                $selesai = $_POST['periode_selesai'] ?? '';

                $syarat = trim(
                    (string)($_POST['syarat'] ?? '')
                );

                $nilaiInput = $_POST['nilai_diskon'] ?? '';

                if ($nama === '' || $syarat === '') {
                    throw new RuntimeException(
                        'Nama dan syarat diskon wajib diisi.'
                    );
                }

                if (
                    !tanggalValid($mulai) ||
                    !tanggalValid($selesai)
                ) {
                    throw new RuntimeException(
                        'Tanggal periode tidak valid.'
                    );
                }

                if ($selesai < $mulai) {
                    throw new RuntimeException(
                        'Periode selesai tidak boleh '
                        . 'sebelum periode mulai.'
                    );
                }

                if ($mulai < date('Y-m-d')) {
                    throw new RuntimeException(
                        'Periode diskon harus dimulai '
                        . 'hari ini atau setelahnya.'
                    );
                }

                if (
                    !is_numeric($nilaiInput) ||
                    !is_finite((float)$nilaiInput) ||
                    (float)$nilaiInput <= 0
                ) {
                    throw new RuntimeException(
                        'Nilai diskon harus lebih dari Rp0.'
                    );
                }

                $nilai = round((float)$nilaiInput, 2);

                if ($nilai <= 0) {
                    throw new RuntimeException(
                        'Nominal diskon tidak valid.'
                    );
                }

                // TAMBAH DISKON

                if ($aksi === 'tambah') {

                    $nomor = (int)$pdo->query("
                        SELECT COALESCE(
                            MAX(
                                CAST(
                                    SUBSTRING(id_diskon FROM 2)
                                    AS INTEGER
                                )
                            ), 0
                        )
                        FROM aturan_diskon
                        WHERE id_diskon ~ '^D[0-9]+$'
                    ")->fetchColumn();

                    $id = 'D' . str_pad(
                        (string)($nomor + 1),
                        3,
                        '0',
                        STR_PAD_LEFT
                    );

                    $stmt = $pdo->prepare("
                        INSERT INTO aturan_diskon (
                            id_diskon,
                            jenis_diskon,
                            periode_mulai,
                            periode_selesai,
                            syarat,
                            nilai_diskon
                        )
                        VALUES (
                            :id,
                            :nama,
                            :mulai,
                            :selesai,
                            :syarat,
                            :nilai
                        )
                    ");

                    $pesanBaru =
                        'Diskon berhasil ditambahkan.';

                } else {

                    // EDIT DISKON

                    $stmt = $pdo->prepare("
                        UPDATE aturan_diskon

                        SET jenis_diskon = :nama,
                            periode_mulai = :mulai,
                            periode_selesai = :selesai,
                            syarat = :syarat,
                            nilai_diskon = :nilai

                        WHERE id_diskon = :id
                    ");

                    $pesanBaru =
                        'Diskon berhasil diperbarui.';
                }

                $stmt->execute([
                    'id' => $id,
                    'nama' => $nama,
                    'mulai' => $mulai,
                    'selesai' => $selesai,
                    'syarat' => $syarat,
                    'nilai' => $nilai
                ]);
            }

        } else {

            // ==================================
            // B. PENGELOLAAN DENDA KAPASITAS
            // ==================================

            if ($aksi !== 'edit_denda') {
                throw new RuntimeException(
                    'Aksi tidak valid.'
                );
            }

            $idDenda = $_POST['id_denda'] ?? '';

            $tarifInput = $_POST['tarif_denda'] ?? '';

            $keterangan = trim(
                (string)($_POST['keterangan'] ?? '')
            );

            if (
                !is_string($idDenda) ||
                $idDenda === ''
            ) {
                throw new RuntimeException(
                    'ID denda tidak valid.'
                );
            }

            if (
                !is_numeric($tarifInput) ||
                !is_finite((float)$tarifInput) ||
                (float)$tarifInput < 0
            ) {
                throw new RuntimeException(
                    'Tarif denda tidak valid.'
                );
            }

            if ($keterangan === '') {
                throw new RuntimeException(
                    'Keterangan wajib diisi.'
                );
            }

            $tarif = round((float)$tarifInput, 2);

            $stmt = $pdo->prepare("
                SELECT *
                FROM denda_kapasitas
                WHERE id_denda = :id
                  AND id_villa = :villa
                FOR UPDATE
            ");

            $stmt->execute([
                'id' => $idDenda,
                'villa' => $idVilla
            ]);

            $dendaLama = $stmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$dendaLama) {
                throw new RuntimeException(
                    'Data denda tidak ditemukan.'
                );
            }

            // Melindungi tagihan reservasi lama.
            // Tagihan masih membaca tarif denda
            // secara langsung dari tabel master.

            if (
                $tarif !==
                (float)$dendaLama['tarif_denda']
            ) {

                $stmt = $pdo->prepare("
                    SELECT COUNT(*)

                    FROM reservasi r

                    JOIN villa v
                        ON r.id_villa = v.id_villa

                    WHERE r.id_villa = :villa

                      AND r.jumlah_tamu >
                          v.kapasitas_maks
                ");

                $stmt->execute([
                    'villa' => $idVilla
                ]);

                if ((int)$stmt->fetchColumn() > 0) {

                    throw new RuntimeException(
                        'Tarif denda tidak dapat diubah '
                        . 'karena sudah terdapat reservasi '
                        . 'dengan kelebihan kapasitas. '
                        . 'Perubahan dapat memengaruhi '
                        . 'tagihan lama.'
                    );
                }
            }

            $stmt = $pdo->prepare("
                UPDATE denda_kapasitas

                SET tarif_denda = :tarif,
                    keterangan = :keterangan

                WHERE id_denda = :id
                  AND id_villa = :villa
            ");

            $stmt->execute([
                'tarif' => $tarif,
                'keterangan' => $keterangan,
                'id' => $idDenda,
                'villa' => $idVilla
            ]);

            $pesanBaru =
                'Pengaturan denda berhasil diperbarui.';
        }

        $pdo->commit();

        $_SESSION['pesan_diskon_denda'] =
            $pesanBaru;

        header(
            'Location: kelola_diskon_denda.php?tab='
            . $tab
        );

        exit;

    } catch (PDOException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($ex->getMessage());

        $error = 'Perubahan gagal disimpan. '
            . 'Periksa data dan ketentuan database.';

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex->getMessage();
    }
}

// ==========================================
// 4. MENGAMBIL DATA DISKON
// ==========================================

$daftarDiskon = $pdo->query("
    SELECT *
    FROM aturan_diskon
    ORDER BY id_diskon
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// 5. MENGAMBIL DATA DENDA
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM denda_kapasitas
    WHERE id_villa = :villa
    ORDER BY id_denda
");

$stmt->execute(['villa' => $idVilla]);

$daftarDenda = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);

// ==========================================
// 6. MENGAMBIL DATA VILLA
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM villa
    WHERE id_villa = :villa
");

$stmt->execute(['villa' => $idVilla]);

$villa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$villa) {
    exit('Data villa tidak ditemukan.');
}

// ==========================================
// 7. MODE FORMULIR DISKON
// ==========================================

$mode = 'tambah';

$dataForm = [
    'id_diskon' => '',
    'jenis_diskon' => '',
    'periode_mulai' => date('Y-m-d'),
    'periode_selesai' => date('Y-m-d'),
    'syarat' => '',
    'nilai_diskon' => ''
];

$idEdit = $_GET['edit'] ?? '';

if (
    $tab === 'diskon' &&
    is_string($idEdit) &&
    $idEdit !== ''
) {

    foreach ($daftarDiskon as $d) {

        if ($d['id_diskon'] === $idEdit) {

            if (diskonDigunakan($pdo, $idEdit)) {

                $error =
                    'Diskon sudah digunakan dan terkunci.';

            } else {

                $mode = 'edit';

                $dataForm = $d;
            }

            break;
        }
    }
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $tab === 'diskon' &&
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

    <title>Kelola Diskon & Denda - Villa Shan</title>

    <link rel="stylesheet"
          href="../assets/css/style.css?v=20">

    <style>

        .management-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 20px 0;
        }

        .management-tab {
            background: white;
            color: #5B58EB;
            padding: 13px 18px;
            border-radius: 9px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            border: 1px solid #EEECF6;
        }

        .management-tab.active {
            background: #5B58EB;
            color: white;
        }

        .management-form {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .management-form h3 {
            color: #0A2353;
            margin-bottom: 22px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .full-width {
            grid-column: 1 / -1;
        }

        .management-heading {
            padding: 22px;
            border-bottom: 1px solid #EEECF6;
        }

        .management-heading h3 {
            color: #0A2353;
            font-size: 17px;
        }

        .management-table {
            min-width: 850px;
            width: 100%;
            border-collapse: collapse;
        }

        .management-table th {
            background: #F6F5FC;
            padding: 15px;
            text-align: left;
            font-size: 12px;
        }

        .management-table td {
            padding: 15px;
            border-bottom: 1px solid #EEECF6;
            font-size: 12px;
            line-height: 1.7;
        }

        .price-text {
            color: #5B58EB;
            font-weight: bold;
            white-space: nowrap;
        }

        .locked-text {
            color: #85839A;
            font-size: 11px;
        }

        .management-note {
            background: #EEE9FF;
            color: #6551C7;
            padding: 18px;
            border-radius: 10px;
            margin-top: 20px;
            font-size: 12px;
            line-height: 1.8;
        }

        .capacity-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .capacity-card {
            background: white;
            border: 1px solid #EEECF6;
            border-radius: 12px;
            padding: 22px;
        }

        .capacity-card p {
            font-size: 12px;
            color: #85839A;
            margin-bottom: 10px;
        }

        .capacity-card h2 {
            color: #0A2353;
        }

        .simulation {
            background: #F6F5FC;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
        }

        .simulation h3 {
            margin-bottom: 15px;
        }

        .simulation input {
            width: 100%;
            margin: 15px 0;
            accent-color: #5B58EB;
        }

        .simulation-total {
            font-size: 25px;
            font-weight: bold;
            color: #5B58EB;
            margin-top: 12px;
        }

        @media (max-width: 650px) {

            .form-grid,
            .capacity-grid {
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

                <h2>Manajemen Diskon & Denda</h2>

                <p>
                    Kelola potongan harga dan
                    biaya kelebihan kapasitas villa.
                </p>

            </div>

        </header>

        <a
            href="tarif_layanan.php?tab=<?= e($tab) ?>"
            class="cancel-button"
        >

            ← Kembali ke Tarif & Layanan

        </a>

        <!-- TAB -->

        <div class="management-tabs">

            <a
                href="?tab=diskon"
                class="management-tab <?= $tab === 'diskon' ? 'active' : '' ?>"
            >

                Aturan Diskon

            </a>

            <a
                href="?tab=denda"
                class="management-tab <?= $tab === 'denda' ? 'active' : '' ?>"
            >

                Denda Kapasitas

            </a>

        </div>

        <!-- NOTIFIKASI -->

        <?php if ($pesan): ?>

            <div class="message">

                <?= e($pesan) ?>

            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="message error">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <!-- ============================= -->
        <!-- TAB DISKON                    -->
        <!-- ============================= -->

        <?php if ($tab === 'diskon'): ?>

            <section class="management-form"
                     id="formDiskon">

                <h3>

                    <?= $mode === 'edit'
                        ? 'Edit Aturan Diskon'
                        : 'Tambah Aturan Diskon' ?>

                </h3>

                <form method="POST"
                      action="?tab=diskon">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_diskon_denda']) ?>"
                    >

                    <input
                        type="hidden"
                        name="aksi"
                        value="<?= e($mode) ?>"
                    >

                    <input
                        type="hidden"
                        name="id_diskon"
                        value="<?= e($dataForm['id_diskon']) ?>"
                    >

                    <div class="form-grid">

                        <div class="form-group">

                            <label>Jenis Diskon</label>

                            <input
                                type="text"
                                name="jenis_diskon"
                                placeholder="Contoh: Diskon Tahun Baru"
                                value="<?= e($dataForm['jenis_diskon']) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Nilai Diskon (Rp)</label>

                            <input
                                type="number"
                                name="nilai_diskon"
                                min="1"
                                step="1"
                                value="<?= e($dataForm['nilai_diskon']) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Periode Mulai</label>

                            <input
                                type="date"
                                name="periode_mulai"
                                id="periodeMulai"
                                min="<?= date('Y-m-d') ?>"
                                value="<?= e($dataForm['periode_mulai']) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Periode Selesai</label>

                            <input
                                type="date"
                                name="periode_selesai"
                                id="periodeSelesai"
                                min="<?= date('Y-m-d') ?>"
                                value="<?= e($dataForm['periode_selesai']) ?>"
                                required
                            >

                        </div>

                        <div class="form-group full-width">

                            <label>Syarat Diskon</label>

                            <textarea
                                name="syarat"
                                rows="3"
                                placeholder="Contoh: Minimal menginap 3 malam"
                                required
                            ><?= e($dataForm['syarat']) ?></textarea>

                        </div>

                    </div>

                    <div class="form-actions">

                        <?php if ($mode === 'edit'): ?>

                            <a href="?tab=diskon"
                               class="cancel-button">

                                Batal Edit

                            </a>

                        <?php endif; ?>

                        <button
                            type="submit"
                            class="save-button"
                        >

                            <?= $mode === 'edit'
                                ? 'Simpan Perubahan'
                                : 'Simpan Diskon' ?>

                        </button>

                    </div>

                </form>

            </section>

            <!-- DAFTAR DISKON -->

            <section class="table-card">

                <div class="management-heading">

                    <h3>Daftar Aturan Diskon</h3>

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
                                <th>Aksi</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($daftarDiskon)): ?>

                                <tr>

                                    <td colspan="7"
                                        class="empty-data">

                                        Belum ada aturan diskon.

                                    </td>

                                </tr>

                            <?php endif; ?>

                            <?php foreach ($daftarDiskon as $d): ?>

                                <tr>

                                    <td>
                                        <?= e($d['id_diskon']) ?>
                                    </td>

                                    <td>
                                        <?= e($d['jenis_diskon']) ?>
                                    </td>

                                    <td>

                                        <?= date(
                                            'd/m/Y',
                                            strtotime($d['periode_mulai'])
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= date(
                                            'd/m/Y',
                                            strtotime($d['periode_selesai'])
                                        ) ?>

                                    </td>

                                    <td>
                                        <?= e($d['syarat']) ?>
                                    </td>

                                    <td class="price-text">

                                        <?= rupiah($d['nilai_diskon']) ?>

                                    </td>

                                    <td>

                                        <?php if (
                                            diskonDigunakan(
                                                $pdo,
                                                $d['id_diskon']
                                            )
                                        ): ?>

                                            <span class="locked-text">

                                                🔒 Digunakan

                                            </span>

                                        <?php else: ?>

                                            <div class="action-buttons">

                                                <a
                                                    href="?tab=diskon&amp;edit=<?= urlencode($d['id_diskon']) ?>#formDiskon"
                                                    class="edit-button"
                                                >

                                                    Edit

                                                </a>

                                                <form
                                                    method="POST"
                                                    action="?tab=diskon"
                                                    onsubmit="return confirm('Yakin ingin menghapus diskon ini?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= e($_SESSION['csrf_diskon_denda']) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="aksi"
                                                        value="hapus"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="id_diskon"
                                                        value="<?= e($d['id_diskon']) ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="delete-button"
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

            <div class="management-note">

                <strong>Ketentuan Diskon:</strong>

                Diskon yang sudah digunakan dalam
                reservasi tidak dapat diubah atau dihapus
                melalui halaman ini.

                Aturan diskon yang dibuat di sini belum
                otomatis diterapkan pada reservasi baru.

            </div>

        <!-- ============================= -->
        <!-- TAB DENDA KAPASITAS           -->
        <!-- ============================= -->

        <?php else: ?>

            <div class="capacity-grid">

                <div class="capacity-card">

                    <p>Jumlah Tamu Minimum</p>

                    <h2>

                        <?= e($villa['kapasitas_dasar']) ?>
                        orang

                    </h2>

                </div>

                <div class="capacity-card">

                    <p>Batas Kapasitas Normal</p>

                    <h2>

                        <?= e($villa['kapasitas_maks']) ?>
                        orang

                    </h2>

                </div>

            </div>

            <?php if (empty($daftarDenda)): ?>

                <div class="message error">

                    Aturan denda belum tersedia
                    dalam database.

                </div>

            <?php endif; ?>

            <?php foreach ($daftarDenda as $d): ?>

                <section class="management-form">

                    <h3>Pengaturan Denda Kapasitas</h3>

                    <form method="POST"
                          action="?tab=denda">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_diskon_denda']) ?>"
                        >

                        <input
                            type="hidden"
                            name="aksi"
                            value="edit_denda"
                        >

                        <input
                            type="hidden"
                            name="id_denda"
                            value="<?= e($d['id_denda']) ?>"
                        >

                        <div class="form-group">

                            <label>ID Denda</label>

                            <input
                                type="text"
                                value="<?= e($d['id_denda']) ?>"
                                readonly
                            >

                        </div>

                        <div class="form-group">

                            <label>
                                Denda Tetap per Reservasi (Rp)
                            </label>

                            <input
                                type="number"
                                name="tarif_denda"
                                class="tarif-denda"
                                min="0"
                                step="1"
                                value="<?= e($d['tarif_denda']) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Keterangan</label>

                            <textarea
                                name="keterangan"
                                rows="3"
                                required
                            ><?= e($d['keterangan']) ?></textarea>

                        </div>

                        <!-- SIMULASI DENDA -->

                        <div
                            class="simulation"
                            data-dasar="<?= e($villa['kapasitas_maks']) ?>"
                        >

                            <h3>Simulasi Denda Kapasitas</h3>

                            <p>

                                Jumlah tamu:

                                <strong class="jumlah-tamu">

                                    <?= e($villa['kapasitas_dasar']) ?>

                                </strong>

                                orang

                            </p>

                            <input
                                type="range"
                                class="slider-tamu"
                                min="1"
                                max="<?= e((int)$villa['kapasitas_maks'] + 15) ?>"
                                value="<?= e($villa['kapasitas_dasar']) ?>"
                            >

                            <p>

                                Kelebihan kapasitas:

                                <strong class="kelebihan-tamu">

                                    0

                                </strong>

                                orang

                            </p>

                            <div class="simulation-total">

                                Rp 0

                            </div>

                        </div>

                        <div class="form-actions">

                            <button
                                type="submit"
                                class="save-button"
                            >

                                Simpan Pengaturan

                            </button>

                        </div>

                    </form>

                </section>

            <?php endforeach; ?>

            <div class="management-note">

                <strong>Ketentuan Denda:</strong>

                Denda tetap dikenakan satu kali per reservasi apabila jumlah tamu melebihi batas kapasitas normal villa.

                Perubahan nominal denda akan ditolak
                apabila sudah terdapat reservasi dengan
                kelebihan kapasitas, untuk melindungi
                tagihan yang telah tercatat.

            </div>

        <?php endif; ?>

        <footer>

            © 2026 Villa Shan Management System

        </footer>

    </main>

</div>

<script>

// ==========================================
// VALIDASI PERIODE DISKON
// ==========================================

const periodeMulai =
    document.getElementById('periodeMulai');

const periodeSelesai =
    document.getElementById('periodeSelesai');

function aturPeriode() {

    if (!periodeMulai || !periodeSelesai) {
        return;
    }

    periodeSelesai.min = periodeMulai.value;

    if (
        periodeSelesai.value <
        periodeMulai.value
    ) {

        periodeSelesai.value =
            periodeMulai.value;
    }
}

if (periodeMulai) {

    periodeMulai.addEventListener(
        'change',
        aturPeriode
    );

    aturPeriode();
}

// ==========================================
// SIMULASI DENDA KAPASITAS
// ==========================================

document.querySelectorAll(
    '.simulation'
).forEach(function(simulasi) {

    const form = simulasi.closest('form');

    const tarif = form.querySelector(
        '.tarif-denda'
    );

    const slider = simulasi.querySelector(
        '.slider-tamu'
    );

    const kapasitasDasar = Number(
        simulasi.dataset.dasar
    );

    function hitungDenda() {

        const jumlah = Number(slider.value);

        const harga = Math.max(
            0,
            Number(tarif.value) || 0
        );

        const kelebihan = Math.max(
            0,
            jumlah - kapasitasDasar
        );

        const total = kelebihan > 0 ? harga : 0;

        simulasi.querySelector(
            '.jumlah-tamu'
        ).textContent = jumlah;

        simulasi.querySelector(
            '.kelebihan-tamu'
        ).textContent = kelebihan;

        simulasi.querySelector(
            '.simulation-total'
        ).textContent =
            'Rp ' + total.toLocaleString('id-ID');
    }

    slider.addEventListener(
        'input',
        hitungDenda
    );

    tarif.addEventListener(
        'input',
        hitungDenda
    );

    hitungDenda();
});

</script>

</body>

</html>
