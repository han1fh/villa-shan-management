<?php

session_start();

require_once __DIR__ . '/../config/database.php';

// Fungsi untuk mengamankan teks
function aman($teks) {
    return htmlspecialchars((string)($teks ?? ''), ENT_QUOTES, 'UTF-8');
}

// Token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Mengambil ID tamu
$id = $_GET['id'] ?? '';

if (!is_string($id) || $id === '') {
    header('Location: tamu.php');
    exit;
}

// Mengambil data tamu berdasarkan ID
$stmt = $pdo->prepare("
    SELECT
        t.*, CASE WHEN tb.id_tamu IS NOT NULL THEN 'Broker' WHEN tl.id_tamu IS NOT NULL THEN 'Langsung' ELSE 'Belum ditentukan' END AS jenis_tamu, pb.nama_pengguna AS nama_broker, tb.id_broker
    FROM tamu t
    LEFT JOIN tamu_broker tb ON tb.id_tamu = t.id_tamu
    LEFT JOIN tamu_langsung tl ON tl.id_tamu = t.id_tamu
    LEFT JOIN pengguna pb ON pb.id_pengguna = tb.id_broker
    WHERE t.id_tamu = :id
");

$stmt->execute(['id' => $id]);

$tamu = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$tamu) {

    $_SESSION['pesan_tamu'] = 'Data tamu tidak ditemukan.';

    header('Location: tamu.php');

    exit;
}

$error = '';
$daftarBroker = $pdo->query('SELECT b.id_pengguna, p.nama_pengguna FROM broker b JOIN pengguna p USING(id_pengguna) ORDER BY p.nama_pengguna')->fetchAll(PDO::FETCH_ASSOC);

// Memproses perubahan data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {

        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } else {

        $nama = trim($_POST['nama_tamu'] ?? '');

        $telepon = trim($_POST['no_telepon'] ?? '');

        $alamat = trim($_POST['alamat'] ?? '');

        // Validasi data
        if ($nama === '') {

            $error = 'Nama tamu wajib diisi.';

        } else {

            try {

                $jenis = $_POST['jenis_tamu'] ?? '';
                $broker = $_POST['id_broker'] ?? '';
                if (!in_array($jenis, ['Langsung','Broker'], true)) throw new Exception('Pilih jenis tamu.');
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT id_tamu FROM tamu WHERE id_tamu=:id FOR UPDATE');
                $lock->execute(['id'=>$id]);
                if (!$lock->fetchColumn()) throw new Exception('Tamu tidak ditemukan.');
                if ($jenis === 'Broker') {
                    $q=$pdo->prepare('SELECT id_pengguna FROM broker WHERE id_pengguna=:id'); $q->execute(['id'=>$broker]);
                    if (!$q->fetchColumn()) throw new Exception('Pilih broker yang terdaftar.');
                    $pdo->prepare('DELETE FROM tamu_langsung WHERE id_tamu=:id')->execute(['id'=>$id]);
                    $pdo->prepare('INSERT INTO tamu_broker(id_tamu,id_broker) VALUES (:id,:b) ON CONFLICT(id_tamu) DO UPDATE SET id_broker=EXCLUDED.id_broker')->execute(['id'=>$id,'b'=>$broker]);
                } else {
                    $pdo->prepare('DELETE FROM tamu_broker WHERE id_tamu=:id')->execute(['id'=>$id]);
                    $pdo->prepare('INSERT INTO tamu_langsung(id_tamu) VALUES (:id) ON CONFLICT DO NOTHING')->execute(['id'=>$id]);
                }
                $sql = "
                    UPDATE tamu
                    SET
                        nama_tamu = :nama,
                        no_telepon = :telepon,
                        alamat = :alamat
                    WHERE id_tamu = :id
                ";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([

                    'nama' => $nama,

                    'telepon' => $telepon,

                    'alamat' => $alamat,

                    'id' => $id

                ]);

                $pdo->commit();
                $_SESSION['pesan_tamu'] =
                    'Data tamu berhasil diperbarui.';

                header('Location: tamu.php');

                exit;

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();

                $error = 'Gagal memperbarui data tamu.';

            }
        }

        // Mempertahankan isian apabila validasi gagal
        $tamu['nama_tamu'] = $nama;

        $tamu['no_telepon'] = $telepon;

        $tamu['alamat'] = $alamat;
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Data Tamu - Villa Shan</title>

    <!-- CSS utama Villa Shan -->
    <link rel="stylesheet"
          href="../assets/css/style.css?v=12">

    <!-- CSS khusus Edit Tamu -->
    <style>

        .form-card {
            width: 100%;
            max-width: 750px;
        }

        .form-group textarea {
            min-height: 110px;
            resize: vertical;
        }

        .form-group input[readonly] {
            background: #F4F3F9;
            color: #85839A;
            cursor: not-allowed;
        }

        .form-heading {
            margin-bottom: 25px;
        }

        .form-heading h3 {
            font-size: 18px;
            color: #252344;
            margin-bottom: 7px;
        }

        .form-heading p {
            font-size: 12px;
            color: #85839A;
            line-height: 1.6;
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

            <a href="tamu.php" class="menu active">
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

        <!-- HEADER -->

        <header class="topbar">

            <div>

                <h2>Edit Data Tamu</h2>

                <p>Perbarui informasi tamu Villa Shan.</p>

            </div>

        </header>

        <!-- FORM EDIT TAMU -->

        <div class="form-card">

            <div class="form-heading">

                <h3>Informasi Tamu</h3>

                <p>
                    Silakan perbarui informasi tamu pada
                    formulir di bawah ini.
                </p>

            </div>

            <!-- NOTIFIKASI ERROR -->

            <?php if ($error !== ''): ?>

                <div class="message error">

                    <?= aman($error) ?>

                </div>

            <?php endif; ?>

            <form method="POST">

                <!-- TOKEN KEAMANAN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= aman($_SESSION['csrf_token']) ?>"
                >

                <!-- ID TAMU -->

                <div class="form-group">

                    <label for="id_tamu">
                        ID Tamu
                    </label>

                    <input
                        type="text"
                        id="id_tamu"
                        value="<?= aman($tamu['id_tamu']) ?>"
                        readonly
                    >

                </div>

                <!-- NAMA TAMU -->

                <div class="form-group">

                    <label for="nama_tamu">
                        Nama Tamu
                    </label>

                    <input
                        type="text"
                        id="nama_tamu"
                        name="nama_tamu"
                        value="<?= aman($tamu['nama_tamu']) ?>"
                        placeholder="Masukkan nama lengkap tamu"
                        required
                    >

                </div>

                <!-- NOMOR TELEPON -->

                <div class="form-group">

                    <label for="no_telepon">
                        No. Telepon
                    </label>

                    <input
                        type="tel"
                        id="no_telepon"
                        name="no_telepon"
                        value="<?= aman($tamu['no_telepon']) ?>"
                        placeholder="Masukkan nomor telepon"
                    >

                </div>

                <!-- ALAMAT -->

                <div class="form-group">

                    <label for="alamat">
                        Alamat
                    </label>

                    <textarea
                        id="alamat"
                        name="alamat"
                        placeholder="Masukkan alamat tamu"
                    ><?= aman($tamu['alamat']) ?></textarea>

                </div>

                <div class="form-group"><label>Jenis Tamu</label><select name="jenis_tamu" id="jenis_tamu" required><?php foreach (['Langsung','Broker'] as $j): ?><option value="<?= aman($j) ?>" <?= $tamu['jenis_tamu']===$j?'selected':'' ?>>Tamu <?= aman($j) ?></option><?php endforeach; ?></select></div>
<div class="form-group" id="broker_group"><label>Nama Broker</label><select name="id_broker" id="id_broker"><option value="">-- Pilih broker --</option><?php foreach ($daftarBroker as $b): ?><option value="<?= aman($b['id_pengguna']) ?>" <?= $tamu['id_broker']===$b['id_pengguna']?'selected':'' ?>><?= aman($b['nama_pengguna']) ?></option><?php endforeach; ?></select><p><a href="kelola_broker.php">+ Tambah / edit master broker</a></p></div>
<script>function toggleBroker(){const b=document.getElementById('jenis_tamu').value==='Broker';document.getElementById('broker_group').style.display=b?'block':'none';document.getElementById('id_broker').required=b;}document.getElementById('jenis_tamu').addEventListener('change',toggleBroker);toggleBroker();</script>
<!-- TOMBOL AKSI -->

                <div class="form-actions">

                    <a href="tamu.php" class="cancel-button">
                        Batal
                    </a>

                    <button
                        type="submit"
                        class="save-button"
                    >
                        Simpan Perubahan
                    </button>

                </div>

            </form>

        </div>

        <footer>
            © 2026 Villa Shan Management System
        </footer>

    </main>

</div>

</body>

</html>