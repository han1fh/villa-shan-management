<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/ketersediaan.php';

date_default_timezone_set('Asia/Jakarta');

function aman($data) {
    return htmlspecialchars((string)$data, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$idReservasi = $_GET['id'] ?? $_POST['id_reservasi'] ?? '';

if (!$idReservasi) {
    die('ID reservasi tidak ditemukan.');
}

$error = '';
$berhasil = false;

try {
    $stmt = $pdo->prepare("
        SELECT r.*, t.nama_tamu, v.nama_villa
        FROM reservasi r
        JOIN tamu t ON r.id_tamu = t.id_tamu
        JOIN villa v ON r.id_villa = v.id_villa
        WHERE r.id_reservasi = :id
    ");
    $stmt->execute(['id' => $idReservasi]);
    $reservasi = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$reservasi) {
        die('Data reservasi tidak ditemukan.');
    }

    $stmt = $pdo->query("
        SELECT id_tamu, nama_tamu
        FROM tamu
        ORDER BY nama_tamu
    ");
    $daftarTamu = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT id_pengguna, nama_pengguna
        FROM pengguna
        WHERE LOWER(peran) = 'staf'
        ORDER BY nama_pengguna
    ");
    $daftarStaf = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT id_fasilitas, nama_fasilitas, biaya
        FROM fasilitas
        WHERE id_villa = :villa
          AND berbayar = TRUE
          AND biaya > 0
        ORDER BY nama_fasilitas
    ");
    $stmt->execute(['villa' => $reservasi['id_villa']]);
    $daftarFasilitas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT id_layanan, nama_layanan, harga_satuan
        FROM layanan_tambahan
        ORDER BY nama_layanan
    ");
    $daftarLayanan = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Mengambil fasilitas yang sudah dipilih sebelumnya.
    $stmt = $pdo->prepare("
        SELECT id_fasilitas, jumlah
        FROM detail_fasilitas
        WHERE id_reservasi = :id
    ");
    $stmt->execute(['id' => $idReservasi]);
    $fasilitasLama = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $fasilitasLama[$item['id_fasilitas']] = (int)$item['jumlah'];
    }

    // Mengambil layanan yang sudah dipilih sebelumnya.
    $stmt = $pdo->prepare("
        SELECT id_layanan, jumlah
        FROM detail_layanan
        WHERE id_reservasi = :id
    ");
    $stmt->execute(['id' => $idReservasi]);
    $layananLama = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $layananLama[$item['id_layanan']] = (int)$item['jumlah'];
    }

} catch (PDOException $e) {
    die('Gagal mengambil data: ' . aman($e->getMessage()));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new Exception('Token keamanan tidak valid. Muat ulang halaman.');
        }

        $idTamu = $_POST['id_tamu'] ?? '';
        $idStaf = $_POST['id_pengguna'] ?? '';
        $checkIn = $_POST['check_in'] ?? '';
        $checkOut = $_POST['check_out'] ?? '';
        $jumlahTamu = filter_var(
            $_POST['jumlah_tamu'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$idTamu || !$idStaf || !$checkIn || !$checkOut ||
            !$jumlahTamu || $jumlahTamu < 1) {
            throw new Exception('Semua data wajib diisi dengan benar.');
        }

        if ($checkIn < date('Y-m-d')) {
            throw new Exception('Tanggal check-in tidak boleh sebelum hari ini.');
        }

        foreach ([$checkIn, $checkOut] as $tanggalValidasi) {
            $obj = is_string($tanggalValidasi) ? DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalValidasi) : false;
            if (!$obj || $obj->format('Y-m-d') !== $tanggalValidasi) {
                throw new Exception('Format tanggal tidak valid.');
            }
        }

        if ($checkOut <= $checkIn) {
            throw new Exception('Tanggal check-out harus setelah check-in.');
        }


        $fasilitasDipilih = $_POST['fasilitas'] ?? [];
        $layananDipilih = $_POST['layanan'] ?? [];

        if (!is_array($fasilitasDipilih) || !is_array($layananDipilih)) {
            throw new Exception('Pilihan fasilitas atau layanan tidak valid.');
        }

        $pdo->beginTransaction();

        // Mengunci reservasi dan villa.
        $stmt = $pdo->prepare("
            SELECT id_villa
            FROM reservasi
            WHERE id_reservasi = :id
            FOR UPDATE
        ");
        $stmt->execute(['id' => $idReservasi]);
        $idVilla = $stmt->fetchColumn();

        if (!$idVilla) {
            throw new Exception('Reservasi tidak ditemukan.');
        }

        $stmt = $pdo->prepare("
            SELECT kapasitas_dasar, kapasitas_maks
            FROM villa
            WHERE id_villa = :id
            FOR UPDATE
        ");
        $stmt->execute(['id' => $idVilla]);
        $villa = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$villa) {
            throw new Exception('Data villa tidak ditemukan.');
        }


        // Validasi tamu.
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM tamu WHERE id_tamu = :id
        ");
        $stmt->execute(['id' => $idTamu]);

        if (!$stmt->fetchColumn()) {
            throw new Exception('Tamu yang dipilih tidak ditemukan.');
        }

        // Validasi staf.
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM pengguna
            WHERE id_pengguna = :id
              AND LOWER(peran) = 'staf'
        ");
        $stmt->execute(['id' => $idStaf]);

        if (!$stmt->fetchColumn()) {
            throw new Exception('Staf yang dipilih tidak valid.');
        }

        // Jadwal awal tidak boleh diubah jika sudah ada perpanjangan.
        $stmt = $pdo->prepare("SELECT MAX(tgl_checkout_baru) FROM perpanjangan_inap WHERE id_reservasi = :id");
        $stmt->execute(['id' => $idReservasi]);
        $checkoutPerpanjangan = $stmt->fetchColumn();
        if ($checkoutPerpanjangan && (
            $checkIn !== substr($reservasi['check_in'], 0, 10) ||
            $checkOut !== substr($reservasi['check_out'], 0, 10)
        )) {
            throw new Exception('Tanggal reservasi dengan perpanjangan inap tidak dapat diubah melalui formulir ini.');
        }
        $checkoutAkhir = max($checkOut . ' 12:00:00', $checkoutPerpanjangan ?: '');
        if (cekBentrokReservasi($pdo, $idVilla, $checkIn . ' 14:00:00', $checkoutAkhir, $idReservasi)) {
            throw new Exception('Tanggal tersebut berbenturan dengan reservasi lain.');
        }

        // Pastikan tarif tersedia untuk setiap malam yang dipesan.
        $stmtTarif = $pdo->prepare("SELECT 1 FROM tarif WHERE id_villa = :villa AND CAST(:tanggal AS date) BETWEEN tgl_mulai AND tgl_selesai AND LOWER(jenis_tarif) IN ('high season', :jenis_hari) LIMIT 1");
        for ($d = new DateTimeImmutable($checkIn); $d < new DateTimeImmutable($checkOut); $d = $d->modify('+1 day')) {
            $stmtTarif->execute(['villa' => $idVilla, 'tanggal' => $d->format('Y-m-d'), 'jenis_hari' => (int)$d->format('N') >= 6 ? 'weekend' : 'weekday']);
            if (!$stmtTarif->fetchColumn()) throw new Exception('Tarif belum tersedia untuk tanggal ' . $d->format('Y-m-d'));
        }

        // Validasi dan hitung fasilitas berbayar.
        $totalFasilitas = 0;
        $rincianFasilitas = [];

        $stmtFasilitas = $pdo->prepare("
            SELECT id_fasilitas, biaya
            FROM fasilitas
            WHERE id_fasilitas = :id
              AND id_villa = :villa
              AND berbayar = TRUE
              AND biaya > 0
        ");

        foreach ($fasilitasDipilih as $idFasilitas => $jumlah) {
            $jumlah = filter_var($jumlah, FILTER_VALIDATE_INT);

            if (!$jumlah || $jumlah < 1) {
                throw new Exception('Jumlah fasilitas harus minimal 1.');
            }

            $stmtFasilitas->execute([
                'id' => $idFasilitas,
                'villa' => $idVilla
            ]);

            $fasilitas = $stmtFasilitas->fetch(PDO::FETCH_ASSOC);

            if (!$fasilitas) {
                throw new Exception('Fasilitas yang dipilih tidak valid atau gratis.');
            }

            $biaya = (float)$fasilitas['biaya'] * $jumlah;
            $totalFasilitas += $biaya;

            $rincianFasilitas[] = [
                'id' => $idFasilitas,
                'jumlah' => $jumlah,
                'biaya' => $biaya
            ];
        }

        // Validasi dan hitung layanan tambahan.
        $totalLayanan = 0;
        $rincianLayanan = [];

        $stmtLayanan = $pdo->prepare("
            SELECT id_layanan, harga_satuan
            FROM layanan_tambahan
            WHERE id_layanan = :id
        ");

        foreach ($layananDipilih as $idLayanan => $jumlah) {
            $jumlah = filter_var($jumlah, FILTER_VALIDATE_INT);

            if (!$jumlah || $jumlah < 1) {
                throw new Exception('Jumlah layanan harus minimal 1.');
            }

            $stmtLayanan->execute(['id' => $idLayanan]);
            $layanan = $stmtLayanan->fetch(PDO::FETCH_ASSOC);

            if (!$layanan) {
                throw new Exception('Layanan yang dipilih tidak valid.');
            }

            $subtotal = (float)$layanan['harga_satuan'] * $jumlah;
            $totalLayanan += $subtotal;

            $rincianLayanan[] = [
                'id' => $idLayanan,
                'jumlah' => $jumlah,
                'subtotal' => $subtotal
            ];
        }

        // Memperbarui data utama reservasi.
        $stmt = $pdo->prepare("
            UPDATE reservasi
            SET id_tamu = :tamu,
                id_pengguna = :pengguna,
                check_in = :checkin,
                check_out = :checkout,
                jumlah_tamu = :jumlah
            WHERE id_reservasi = :id
        ");

        $stmt->execute([
            'tamu' => $idTamu,
            'pengguna' => $idStaf,
            'checkin' => $checkIn . ' 14:00:00',
            'checkout' => $checkOut . ' 12:00:00',
            'jumlah' => $jumlahTamu,
            'id' => $idReservasi
        ]);

        // Menghapus rincian lama khusus reservasi ini.
        $stmt = $pdo->prepare("
            DELETE FROM detail_fasilitas
            WHERE id_reservasi = :id
        ");
        $stmt->execute(['id' => $idReservasi]);

        $stmt = $pdo->prepare("
            DELETE FROM detail_layanan
            WHERE id_reservasi = :id
        ");
        $stmt->execute(['id' => $idReservasi]);

        // Menyimpan kembali rincian fasilitas terbaru.
        $stmtInsertFasilitas = $pdo->prepare("
            INSERT INTO detail_fasilitas
                (id_reservasi, no_urut, id_fasilitas, jumlah, biaya)
            VALUES
                (:reservasi, :urut, :fasilitas, :jumlah, :biaya)
        ");

        foreach ($rincianFasilitas as $i => $item) {
            $stmtInsertFasilitas->execute([
                'reservasi' => $idReservasi,
                'urut' => $i + 1,
                'fasilitas' => $item['id'],
                'jumlah' => $item['jumlah'],
                'biaya' => $item['biaya']
            ]);
        }

        // Menyimpan kembali rincian layanan terbaru.
        $stmtInsertLayanan = $pdo->prepare("
            INSERT INTO detail_layanan
                (id_reservasi, no_urut, id_layanan, jumlah, subtotal)
            VALUES
                (:reservasi, :urut, :layanan, :jumlah, :subtotal)
        ");

        foreach ($rincianLayanan as $i => $item) {
            $stmtInsertLayanan->execute([
                'reservasi' => $idReservasi,
                'urut' => $i + 1,
                'layanan' => $item['id'],
                'jumlah' => $item['jumlah'],
                'subtotal' => $item['subtotal']
            ]);
        }

        $pdo->commit();

        header('Location: reservasi.php?pesan=edit_berhasil');
        exit;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }

    // Mengambil ulang data setelah POST gagal agar halaman tetap terisi.
    $stmt = $pdo->prepare("
        SELECT r.*, t.nama_tamu, v.nama_villa
        FROM reservasi r
        JOIN tamu t ON r.id_tamu = t.id_tamu
        JOIN villa v ON r.id_villa = v.id_villa
        WHERE r.id_reservasi = :id
    ");
    $stmt->execute(['id' => $idReservasi]);
    $reservasi = $stmt->fetch(PDO::FETCH_ASSOC);

    $fasilitasLama = [];
    foreach ($fasilitasDipilih ?? [] as $id => $jumlah) {
        $fasilitasLama[$id] = (int)$jumlah;
    }

    $layananLama = [];
    foreach ($layananDipilih ?? [] as $id => $jumlah) {
        $layananLama[$id] = (int)$jumlah;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Reservasi - Villa Shan</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .form-card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 22px;
            box-shadow: 0 4px 18px rgba(10,35,83,.06);
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 18px;
        }
        .field { margin-bottom: 17px; }
        .field label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #26365a;
        }
        .field input, .field select {
            width: 100%;
            padding: 12px;
            border: 1px solid #dce2ee;
            border-radius: 9px;
            box-sizing: border-box;
        }
        .pilihan {
            display: grid;
            grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 12px;
        }
        .pilihan-item {
            border: 1px solid #e1e5ef;
            border-radius: 10px;
            padding: 13px;
        }
        .pilihan-item label {
            display: flex;
            align-items: center;
            gap: 9px;
            cursor: pointer;
        }
        .pilihan-item input[type=number] {
            width: 90px;
            padding: 7px;
            margin: 9px 0 0 25px;
        }
        .harga { color: #666; font-size: 13px; margin-top: 5px; }
        .btn-simpan {
            background: #5b58eb;
            color: white;
            border: 0;
            padding: 13px 22px;
            border-radius: 9px;
            cursor: pointer;
            font-weight: 600;
        }
        .btn-batal {
            display: inline-block;
            margin-left: 10px;
            color: #555;
        }
        .alert-error {
            background: #ffe9e9;
            color: #a52b2b;
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 18px;
        }
        @media(max-width:700px) {
            .form-grid,.pilihan { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="container">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-icon">V</div>
            <div><h2>VILLA SHAN</h2><p>Property Management</p></div>
        </div>
        <p class="menu-title">MENU UTAMA</p>
        <nav>
            <a href="../index.php" class="menu"><span>▦</span> Dashboard</a>
            <a href="reservasi.php" class="menu active"><span>▣</span> Reservasi</a>
            <a href="kalender.php" class="menu">
    <span>▦</span> Kalender
</a>
            <a href="tamu.php" class="menu"><span>♙</span> Data Tamu</a>
            <a href="pembayaran.php" class="menu"><span>▤</span> Pembayaran</a>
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
            <p>Villa Shan Management</p><small>Version 1.0</small>
        </div>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <div>
                <h2>Edit Reservasi</h2>
                <p>Ubah informasi reservasi Villa Shan</p>
            </div>
            <div class="admin">
                <div class="admin-avatar">A</div>
                <div><strong>Admin</strong><small>Administrator</small></div>
            </div>
        </header>

        <?php if ($error): ?>
            <div class="alert-error"><?= aman($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= aman($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="id_reservasi"
                   value="<?= aman($idReservasi) ?>">

            <section class="form-card">
                <h3>Informasi Reservasi</h3>
                <p>Nomor reservasi: <strong><?= aman($idReservasi) ?></strong></p>

                <div class="form-grid">
                    <div class="field">
                        <label>Nama Tamu</label>
                        <select name="id_tamu" required>
                            <?php foreach ($daftarTamu as $t): ?>
                                <option value="<?= aman($t['id_tamu']) ?>"
                                    <?= $t['id_tamu'] === $reservasi['id_tamu'] ? 'selected' : '' ?>>
                                    <?= aman($t['nama_tamu']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Staf yang Menangani</label>
                        <select name="id_pengguna" required>
                            <?php foreach ($daftarStaf as $s): ?>
                                <option value="<?= aman($s['id_pengguna']) ?>"
                                    <?= $s['id_pengguna'] === $reservasi['id_pengguna'] ? 'selected' : '' ?>>
                                    <?= aman($s['nama_pengguna']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Check-in</label>
                        <input type="date" name="check_in"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= aman(date('Y-m-d', strtotime($reservasi['check_in']))) ?>"
                            required>
                    </div>

                    <div class="field">
                        <label>Check-out</label>
                        <input type="date" name="check_out"
                            value="<?= aman(date('Y-m-d', strtotime($reservasi['check_out']))) ?>"
                            required>
                    </div>

                    <div class="field">
                        <label>Jumlah Tamu</label>
                        <input type="number" name="jumlah_tamu"
                            min="1" step="1"
                            value="<?= aman($reservasi['jumlah_tamu']) ?>"
                            required>
                    </div>

                    <div class="field">
                        <label>Villa</label>
                        <input type="text"
                            value="<?= aman($reservasi['nama_villa']) ?>"
                            disabled>
                    </div>
                </div>
            </section>

            <section class="form-card">
                <h3>Fasilitas Berbayar</h3>
                <p>Fasilitas gratis seperti kolam renang, Wi-Fi, dan lapangan olahraga tidak ditampilkan karena sudah termasuk fasilitas dasar villa.</p>

                <div class="pilihan">
                    <?php foreach ($daftarFasilitas as $f):
                        $jumlah = $fasilitasLama[$f['id_fasilitas']] ?? 1;
                        $terpilih = isset($fasilitasLama[$f['id_fasilitas']]);
                    ?>
                        <div class="pilihan-item">
                            <label>
                                <input type="checkbox"
                                    class="pilihan-checkbox fasilitas-check"
                                    data-target="f-<?= aman($f['id_fasilitas']) ?>"
                                    name="fasilitas[<?= aman($f['id_fasilitas']) ?>]"
                                    value="<?= $jumlah ?>"
                                    <?= $terpilih ? 'checked' : '' ?>>
                                <strong><?= aman($f['nama_fasilitas']) ?></strong>
                            </label>
                            <div class="harga"><?= rupiah($f['biaya']) ?> per pilihan</div>
                            <input type="number"
                                id="f-<?= aman($f['id_fasilitas']) ?>"
                                class="jumlah-pilihan"
                                min="1" value="<?= $jumlah ?>"
                                <?= $terpilih ? '' : 'disabled' ?>>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="form-card">
                <h3>Layanan Tambahan</h3>
                <div class="pilihan">
                    <?php foreach ($daftarLayanan as $l):
                        $jumlah = $layananLama[$l['id_layanan']] ?? 1;
                        $terpilih = isset($layananLama[$l['id_layanan']]);
                    ?>
                        <div class="pilihan-item">
                            <label>
                                <input type="checkbox"
                                    class="pilihan-checkbox layanan-check"
                                    data-target="l-<?= aman($l['id_layanan']) ?>"
                                    name="layanan[<?= aman($l['id_layanan']) ?>]"
                                    value="<?= $jumlah ?>"
                                    <?= $terpilih ? 'checked' : '' ?>>
                                <strong><?= aman($l['nama_layanan']) ?></strong>
                            </label>
                            <div class="harga"><?= rupiah($l['harga_satuan']) ?> per unit</div>
                            <input type="number"
                                id="l-<?= aman($l['id_layanan']) ?>"
                                class="jumlah-pilihan"
                                min="1" value="<?= $jumlah ?>"
                                <?= $terpilih ? '' : 'disabled' ?>>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="form-card">
                <h3>Estimasi Biaya Tambahan</h3>
                <p>Total fasilitas: <strong id="totalFasilitas">Rp 0</strong></p>
                <p>Total layanan: <strong id="totalLayanan">Rp 0</strong></p>
                <p>Total tambahan: <strong id="totalTambahan">Rp 0</strong></p>
            </section>

            <button type="submit" class="btn-simpan">Simpan Perubahan</button>
            <a href="reservasi.php" class="btn-batal">Batal</a>
        </form>
    </main>
</div>

<script>
const rupiah = angka =>
    'Rp ' + Number(angka).toLocaleString('id-ID');

document.querySelectorAll('.pilihan-checkbox').forEach(checkbox => {
    checkbox.addEventListener('change', function () {
        const input = document.getElementById(this.dataset.target);
        input.disabled = !this.checked;
        hitungTotal();
    });
});

document.querySelectorAll('.jumlah-pilihan').forEach(input => {
    input.addEventListener('input', hitungTotal);
});

function hitungKelompok(kelas) {
    let total = 0;

    document.querySelectorAll('.' + kelas).forEach(checkbox => {
        if (checkbox.checked) {
            const input = document.getElementById(checkbox.dataset.target);
            const harga = Number(
                checkbox.closest('.pilihan-item')
                    .querySelector('.harga')
                    .textContent.replace(/[^\d]/g, '')
            );
            total += harga * Math.max(1, Number(input.value || 1));
        }
    });

    return total;
}

function hitungTotal() {
    const fasilitas = hitungKelompok('fasilitas-check');
    const layanan = hitungKelompok('layanan-check');

    document.getElementById('totalFasilitas').textContent = rupiah(fasilitas);
    document.getElementById('totalLayanan').textContent = rupiah(layanan);
    document.getElementById('totalTambahan').textContent =
        rupiah(fasilitas + layanan);
}

document.querySelector('form').addEventListener('submit', function () {
    document.querySelectorAll('.pilihan-checkbox:checked').forEach(checkbox => {
        const input = document.getElementById(checkbox.dataset.target);
        checkbox.value = input.value;
    });
});

const checkIn = document.querySelector('[name="check_in"]');
const checkOut = document.querySelector('[name="check_out"]');

function aturMinimalCheckout() {
    if (!checkIn.value) return;

    const tanggal = new Date(checkIn.value + 'T00:00:00');
    tanggal.setDate(tanggal.getDate() + 1);

    const min = tanggal.getFullYear() + '-' +
        String(tanggal.getMonth() + 1).padStart(2, '0') + '-' +
        String(tanggal.getDate()).padStart(2, '0');

    checkOut.min = min;

    if (checkOut.value && checkOut.value < min) {
        checkOut.value = '';
    }
}

checkIn.addEventListener('change', aturMinimalCheckout);
aturMinimalCheckout();
hitungTotal();
</script>
</body>
</html>
