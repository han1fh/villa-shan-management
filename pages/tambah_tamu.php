
<?php
session_start();
require_once '../config/database.php';

// Token keamanan formulir
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesan = '';
$jenisPesan = '';

// Mengambil daftar broker
$sqlBroker = "
    SELECT b.id_pengguna AS id_broker, p.nama_pengguna
    FROM broker b
    JOIN pengguna p ON b.id_pengguna = p.id_pengguna
    ORDER BY p.nama_pengguna
";
$daftarBroker = $pdo->query($sqlBroker)->fetchAll(PDO::FETCH_ASSOC);

// Proses ketika formulir dikirim
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = trim($_POST['nama_tamu'] ?? '');
    $telepon = trim($_POST['no_telepon'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $jenis = $_POST['jenis_tamu'] ?? '';
    $idBroker = $_POST['id_broker'] ?? '';

    if (
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '') ||
        $nama === '' || $telepon === '' || $alamat === ''
    ) {
        $pesan = 'Lengkapi formulir dengan benar.';
        $jenisPesan = 'error';

    } elseif (!in_array($jenis, ['langsung', 'broker'], true)) {
        $pesan = 'Jenis tamu tidak valid.';
        $jenisPesan = 'error';

    } else {
        try {
            $pdo->beginTransaction();

            // Memastikan ID tamu tidak digunakan bersamaan
            $pdo->exec("LOCK TABLE tamu IN EXCLUSIVE MODE");

            // Membuat ID berikutnya: TM001, TM002, dan seterusnya
            $sqlID = "
                SELECT COALESCE(
                    MAX(CAST(SUBSTRING(id_tamu FROM 3) AS INTEGER)),
                    0
                ) + 1
                FROM tamu
                WHERE id_tamu ~ '^TM[0-9]+$'
            ";

            $nomorBaru = $pdo->query($sqlID)->fetchColumn();
            $idTamu = 'TM' . str_pad($nomorBaru, 3, '0', STR_PAD_LEFT);

            // Memasukkan identitas tamu
            $sql = "
                INSERT INTO tamu
                (id_tamu, nama_tamu, no_telepon, alamat)
                VALUES (:id, :nama, :telepon, :alamat)
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':id' => $idTamu,
                ':nama' => $nama,
                ':telepon' => $telepon,
                ':alamat' => $alamat
            ]);

            // Memasukkan jenis tamu
            if ($jenis === 'langsung') {

                $stmt = $pdo->prepare("
                    INSERT INTO tamu_langsung (id_tamu)
                    VALUES (:id)
                ");

                $stmt->execute([':id' => $idTamu]);

            } else {

                // Memastikan broker benar-benar terdaftar
                $stmt = $pdo->prepare("
                    SELECT id_pengguna
                    FROM broker
                    WHERE id_pengguna = :id
                ");

                $stmt->execute([':id' => $idBroker]);

                if (!$stmt->fetch()) {
                    throw new Exception('Broker tidak ditemukan.');
                }

                $stmt = $pdo->prepare("
                    INSERT INTO tamu_broker (id_tamu, id_broker)
                    VALUES (:tamu, :broker)
                ");

                $stmt->execute([
                    ':tamu' => $idTamu,
                    ':broker' => $idBroker
                ]);
            }

            $pdo->commit();

            header('Location: tamu.php?status=berhasil');
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = 'Data gagal disimpan. Periksa kembali data dan struktur database.';
            $jenisPesan = 'error';
        }
    }
}

function aman($teks) {
    return htmlspecialchars($teks ?? '', ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Tamu | Villa Shan</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<div class="container">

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
            <a href="#" class="menu">
                <span>▣</span> Reservasi
            </a>
            <a href="kalender.php" class="menu">
    <span>▦</span> Kalender
</a>
            <a href="tamu.php" class="menu active">
                <span>♙</span> Data Tamu
            </a>
            <a href="#" class="menu">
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


    <main class="main-content">

        <header class="topbar">
            <div>
                <h2>Tambah Data Tamu</h2>
                <p>Masukkan informasi tamu baru Villa Shan</p>
            </div>
        </header>

        <section class="form-card">

            <div class="form-heading">
                <h3>Informasi Tamu</h3>
                <p>Lengkapi informasi berikut untuk mendaftarkan tamu.</p>
            </div>

            <?php if ($pesan !== ''): ?>
                <div class="message error">
                    <?= aman($pesan) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <input type="hidden" name="csrf_token"
                    value="<?= aman($_SESSION['csrf_token']) ?>">

                <div class="form-group">
                    <label>Nama Lengkap Tamu</label>
                    <input type="text" name="nama_tamu"
                        placeholder="Masukkan nama lengkap"
                        value="<?= aman($_POST['nama_tamu'] ?? '') ?>"
                        required>
                </div>

                <div class="form-group">
                    <label>Nomor Telepon</label>
                    <input type="tel" name="no_telepon"
                        placeholder="Contoh: 081234567890"
                        value="<?= aman($_POST['no_telepon'] ?? '') ?>"
                        required>
                </div>

                <div class="form-group">
                    <label>Alamat</label>
                    <textarea name="alamat" rows="3"
                        placeholder="Masukkan alamat lengkap"
                        required><?= aman($_POST['alamat'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label>Jenis Tamu</label>
                    <select name="jenis_tamu" id="jenis_tamu" required>
                        <option value="">-- Pilih jenis tamu --</option>
                        <option value="langsung">Tamu Langsung</option>
                        <option value="broker">Tamu Broker</option>
                    </select>
                </div>

                <div class="form-group" id="pilihan_broker"
                    style="display:none;">

                    <label>Pilih Broker</label>

                    <select name="id_broker" id="id_broker">
                        <option value="">-- Pilih broker --</option>

                        <?php foreach ($daftarBroker as $broker): ?>
                            <option value="<?= aman($broker['id_broker']) ?>">
                                <?= aman($broker['nama_pengguna']) ?>
                                (<?= aman($broker['id_broker']) ?>)
                            </option>
                        <?php endforeach; ?>

                    </select><p><a href="kelola_broker.php">+ Tambah / edit master broker</a></p>
                </div>

                <div class="form-actions">
                    <a href="tamu.php" class="cancel-button">
                        Batal
                    </a>

                    <button type="submit" class="save-button">
                        Simpan Data Tamu
                    </button>
                </div>

            </form>

        </section>

        <footer>
            © 2026 Villa Shan Management System
        </footer>

    </main>

</div>

<script>
const jenisTamu = document.getElementById('jenis_tamu');
const pilihanBroker = document.getElementById('pilihan_broker');
const idBroker = document.getElementById('id_broker');

function aturPilihanBroker() {
    const pilihBroker = jenisTamu.value === 'broker';

    pilihanBroker.style.display = pilihBroker ? 'block' : 'none';
    idBroker.required = pilihBroker;
}

jenisTamu.addEventListener('change', aturPilihanBroker);
aturPilihanBroker();
</script>

</body>
</html>
