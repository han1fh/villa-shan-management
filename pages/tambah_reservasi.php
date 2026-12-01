
<?php
session_start();
require_once '../config/database.php';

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

$error = '';
$berhasil = false;
$ringkasan = [];

try {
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

    $stmt = $pdo->query("
        SELECT id_villa, nama_villa, kapasitas_dasar,
               kapasitas_maks
        FROM villa
        WHERE status_villa = 'tersedia'
        ORDER BY nama_villa
    ");
    $daftarVilla = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
    SELECT id_fasilitas, nama_fasilitas, berbayar, biaya
    FROM fasilitas
    WHERE id_villa = 'V001'
      AND berbayar = TRUE
      AND biaya > 0
    ORDER BY nama_fasilitas
");
$daftarFasilitas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT id_layanan, nama_layanan, harga_satuan
        FROM layanan_tambahan
        ORDER BY nama_layanan
    ");
    $daftarLayanan = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
        $idVilla = $_POST['id_villa'] ?? '';
        $checkIn = $_POST['check_in'] ?? '';
        $checkOut = $_POST['check_out'] ?? '';
        $jumlahTamu = filter_var(
            $_POST['jumlah_tamu'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$idTamu || !$idStaf || !$idVilla ||
            !$checkIn || !$checkOut || !$jumlahTamu ||
            $jumlahTamu < 1) {
            throw new Exception('Semua data reservasi wajib diisi dengan benar.');
        }

        $hariIni = date('Y-m-d');

        if ($checkIn < $hariIni) {
            throw new Exception('Tanggal check-in tidak boleh sebelum hari ini.');
        }

        if ($checkOut <= $checkIn) {
            throw new Exception('Tanggal check-out harus setelah check-in.');
        }

        $stmt = $pdo->prepare("
            SELECT kapasitas_dasar, kapasitas_maks
            FROM villa
            WHERE id_villa = :id
        ");
        $stmt->execute(['id' => $idVilla]);
        $villa = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$villa) {
            throw new Exception('Data villa tidak ditemukan.');
        }


        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM tamu
            WHERE id_tamu = :id
        ");
        $stmt->execute(['id' => $idTamu]);

        if (!$stmt->fetchColumn()) {
            throw new Exception('Data tamu tidak ditemukan.');
        }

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

        $fasilitasDipilih = $_POST['fasilitas'] ?? [];
        $layananDipilih = $_POST['layanan'] ?? [];

        if (!is_array($fasilitasDipilih) || !is_array($layananDipilih)) {
            throw new Exception('Pilihan fasilitas atau layanan tidak valid.');
        }

        $pdo->beginTransaction();

        // Mengunci data villa agar pengecekan jadwal lebih aman.
        $stmt = $pdo->prepare("
            SELECT id_villa
            FROM villa
            WHERE id_villa = :id
            FOR UPDATE
        ");
        $stmt->execute(['id' => $idVilla]);

        // Mengecek bentrok jadwal.
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM reservasi
            WHERE id_villa = :villa
              AND status_reservasi NOT IN ('selesai', 'dibatalkan')
              AND check_in < :checkout
              AND check_out > :checkin
        ");
        $stmt->execute([
            'villa' => $idVilla,
            'checkout' => $checkOut . ' 12:00:00',
            'checkin' => $checkIn . ' 14:00:00'
        ]);

        if ($stmt->fetchColumn() > 0) {
            throw new Exception(
                'Villa sudah memiliki reservasi pada tanggal tersebut.'
            );
        }

        // Menghitung tarif kamar per malam.
        $tanggalMulai = new DateTime($checkIn);
        $tanggalAkhir = new DateTime($checkOut);
        $jumlahMalam = $tanggalMulai->diff($tanggalAkhir)->days;

        $totalKamar = 0;
        $rincianMalam = [];

        $stmtTarif = $pdo->prepare("
            SELECT jenis_tarif, harga_per_malam
            FROM tarif
            WHERE id_villa = :villa
              AND :tanggal BETWEEN tgl_mulai AND tgl_selesai
            ORDER BY
                CASE
                    WHEN LOWER(jenis_tarif) LIKE '%high%' THEN 1
                    WHEN LOWER(jenis_tarif) LIKE '%weekend%' THEN 2
                    ELSE 3
                END
            LIMIT 1
        ");

        for ($i = 0; $i < $jumlahMalam; $i++) {
            $tanggal = clone $tanggalMulai;
            $tanggal->modify("+$i days");
            $tanggalString = $tanggal->format('Y-m-d');

            $stmtTarif->execute([
                'villa' => $idVilla,
                'tanggal' => $tanggalString
            ]);

            $tarif = $stmtTarif->fetch(PDO::FETCH_ASSOC);

            if (!$tarif) {
                throw new Exception(
                    'Tarif belum tersedia untuk tanggal ' . $tanggalString
                );
            }

            $hargaMalam = (float)$tarif['harga_per_malam'];
            $totalKamar += $hargaMalam;

            $rincianMalam[] = [
                'tanggal' => $tanggalString,
                'jenis' => $tarif['jenis_tarif'],
                'harga' => $hargaMalam
            ];
        }

        // Menghitung denda kapasitas.
        $kelebihan = max(
            0,
            $jumlahTamu - (int)$villa['kapasitas_maks']
        );

        $totalDenda = 0;
        if ($kelebihan > 0) {
            $stmt = $pdo->prepare("SELECT tarif_denda FROM denda_kapasitas WHERE id_villa = :villa");
            $stmt->execute(['villa' => $idVilla]);
            $daftarDenda = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (count($daftarDenda) !== 1) {
                throw new RuntimeException('Aturan denda kapasitas belum jelas.');
            }
            $totalDenda = (float)$daftarDenda[0];
        }

        // Menghitung fasilitas.
        $totalFasilitas = 0;
        $rincianFasilitas = [];
        $nomorFasilitas = 1;

        $stmtFasilitas = $pdo->prepare("
            SELECT id_fasilitas, nama_fasilitas, biaya
            FROM fasilitas
            WHERE id_fasilitas = :id
              AND id_villa = :villa
        ");

        $stmtInsertFasilitas = $pdo->prepare("
            INSERT INTO detail_fasilitas
                (id_reservasi, no_urut, id_fasilitas, jumlah, biaya)
            VALUES
                (:reservasi, :urut, :fasilitas, :jumlah, :biaya)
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
                throw new Exception('Fasilitas yang dipilih tidak valid.');
            }

            $biaya = (float)$fasilitas['biaya'];
            $subtotal = $biaya * $jumlah;
            $totalFasilitas += $subtotal;

            $rincianFasilitas[] = [
                'nama' => $fasilitas['nama_fasilitas'],
                'jumlah' => $jumlah,
                'subtotal' => $subtotal
            ];

            $ringkasan['fasilitas'][] = [
                'id' => $idFasilitas,
                'jumlah' => $jumlah
            ];
        }

        // Menghitung layanan tambahan.
        $totalLayanan = 0;
        $rincianLayanan = [];
        $nomorLayanan = 1;

        $stmtLayanan = $pdo->prepare("
            SELECT id_layanan, nama_layanan, harga_satuan
            FROM layanan_tambahan
            WHERE id_layanan = :id
        ");

        $stmtInsertLayanan = $pdo->prepare("
            INSERT INTO detail_layanan
                (id_reservasi, no_urut, id_layanan, jumlah, subtotal)
            VALUES
                (:reservasi, :urut, :layanan, :jumlah, :subtotal)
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

            $harga = (float)$layanan['harga_satuan'];
            $subtotal = $harga * $jumlah;
            $totalLayanan += $subtotal;

            $rincianLayanan[] = [
                'nama' => $layanan['nama_layanan'],
                'jumlah' => $jumlah,
                'subtotal' => $subtotal
            ];

            $ringkasan['layanan'][] = [
                'id' => $idLayanan,
                'jumlah' => $jumlah
            ];
        }

        // Membuat ID reservasi baru.
        $stmt = $pdo->query("
            SELECT COALESCE(
                MAX(CAST(SUBSTRING(id_reservasi FROM 2) AS INTEGER)),
                0
            )
            FROM reservasi
            WHERE id_reservasi ~ '^R[0-9]+$'
        ");

        $nomorBaru = (int)$stmt->fetchColumn() + 1;
        $idReservasi = 'R' . str_pad($nomorBaru, 3, '0', STR_PAD_LEFT);

        $totalEstimasi =
            $totalKamar +
            $totalDenda +
            $totalFasilitas +
            $totalLayanan;

        // Menyimpan reservasi.
        $stmt = $pdo->prepare("
            INSERT INTO reservasi (
                id_reservasi,
                id_villa,
                id_tamu,
                id_pengguna,
                check_in,
                check_out,
                jumlah_tamu,
                status_reservasi
            ) VALUES (
                :reservasi,
                :villa,
                :tamu,
                :pengguna,
                :checkin,
                :checkout,
                :jumlah,
                'dikonfirmasi'
            )
        ");

        $stmt->execute([
            'reservasi' => $idReservasi,
            'villa' => $idVilla,
            'tamu' => $idTamu,
            'pengguna' => $idStaf,
            'checkin' => $checkIn . ' 14:00:00',
            'checkout' => $checkOut . ' 12:00:00',
            'jumlah' => $jumlahTamu
        ]);

        // Menyimpan rincian fasilitas.
        foreach ($rincianFasilitas as $i => $item) {
            $stmtInsertFasilitas->execute([
                'reservasi' => $idReservasi,
                'urut' => $i + 1,
                'fasilitas' => $item['id'] ?? $ringkasan['fasilitas'][$i]['id'],
                'jumlah' => $item['jumlah'],
                'biaya' => $item['subtotal']
            ]);
        }

        // Menyimpan rincian layanan.
        foreach ($rincianLayanan as $i => $item) {
            $stmtInsertLayanan->execute([
                'reservasi' => $idReservasi,
                'urut' => $i + 1,
                'layanan' => $ringkasan['layanan'][$i]['id'],
                'jumlah' => $item['jumlah'],
                'subtotal' => $item['subtotal']
            ]);
        }

        $pdo->commit();

        $berhasil = true;
        $ringkasan = [
            'id' => $idReservasi,
            'kamar' => $totalKamar,
            'denda' => $totalDenda,
            'fasilitas' => $totalFasilitas,
            'layanan' => $totalLayanan,
            'total' => $totalEstimasi
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Reservasi - Villa Shan</title>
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
            grid-template-columns: repeat(2, minmax(0,1fr));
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
            gap: 9px;
            align-items: center;
            cursor: pointer;
        }
        .pilihan-item input[type=number] {
            width: 75px;
            padding: 6px;
            margin-left: 25px;
        }
        .harga { color: #666; font-size: 13px; margin-top: 5px; }
        .total-box {
            background: #f3f2ff;
            border-radius: 12px;
            padding: 18px;
            margin-top: 18px;
        }
        .total-box p {
            display: flex;
            justify-content: space-between;
            margin: 8px 0;
        }
        .total-box .grand {
            border-top: 1px solid #d8d5ff;
            padding-top: 12px;
            font-size: 19px;
            font-weight: bold;
            color: #5b58eb;
        }
        .btn-simpan {
            background: #5b58eb;
            color: white;
            border: 0;
            padding: 13px 22px;
            border-radius: 9px;
            cursor: pointer;
            font-weight: 600;
        }
        .alert {
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 18px;
        }
        .alert-error { background: #ffe9e9; color: #a52b2b; }
        .alert-success { background: #e8f8ed; color: #176b35; }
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
            <a href="#" class="menu"><span>▤</span> Pembayaran</a>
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
                <h2>Tambah Reservasi</h2>
                <p>Catat reservasi dan pilihan layanan Villa Shan</p>
            </div>
            <div class="admin">
                <div class="admin-avatar">A</div>
                <div><strong>Admin</strong><small>Administrator</small></div>
            </div>
        </header>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= aman($error) ?></div>
        <?php endif; ?>

        <?php if ($berhasil): ?>
            <div class="alert alert-success">
                <strong>Reservasi berhasil disimpan!</strong><br>
                Nomor reservasi: <?= aman($ringkasan['id']) ?>
                <div class="total-box">
                    <p><span>Biaya kamar</span><strong><?= rupiah($ringkasan['kamar']) ?></strong></p>
                    <p><span>Denda kapasitas</span><strong><?= rupiah($ringkasan['denda']) ?></strong></p>
                    <p><span>Fasilitas</span><strong><?= rupiah($ringkasan['fasilitas']) ?></strong></p>
                    <p><span>Layanan tambahan</span><strong><?= rupiah($ringkasan['layanan']) ?></strong></p>
                    <p class="grand"><span>Total estimasi</span><strong><?= rupiah($ringkasan['total']) ?></strong></p>
                </div>
            </div>
            <a href="reservasi.php" class="btn-simpan">Kembali ke Reservasi</a>
            <a href="tambah_reservasi.php" class="btn-simpan">Tambah Reservasi Lagi</a>
        <?php else: ?>

        <form method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= aman($_SESSION['csrf_token']) ?>">

            <section class="form-card">
                <h3>Informasi Reservasi</h3>
                <div class="form-grid">
                    <div class="field">
                        <label>Tamu</label>
                        <select name="id_tamu" required>
                            <option value="">Pilih tamu</option>
                            <?php foreach ($daftarTamu as $t): ?>
                                <option value="<?= aman($t['id_tamu']) ?>">
                                    <?= aman($t['nama_tamu']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Staf yang menangani</label>
                        <select name="id_pengguna" required>
                            <option value="">Pilih staf</option>
                            <?php foreach ($daftarStaf as $s): ?>
                                <option value="<?= aman($s['id_pengguna']) ?>">
                                    <?= aman($s['nama_pengguna']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Villa</label>
                        <select name="id_villa" required>
                            <?php foreach ($daftarVilla as $v): ?>
                                <option value="<?= aman($v['id_villa']) ?>">
                                    <?= aman($v['nama_villa']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Jumlah Tamu</label>
                        <input type="number" name="jumlah_tamu"
                               min="1" step="1" required>
                        <small>Lebih dari 35 orang: denda tetap Rp600.000 per reservasi.</small>
                    </div>
                    <div class="field">
                        <label>Check-in</label>
                        <input type="date" name="check_in"
                               min="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="field">
                        <label>Check-out</label>
                        <input type="date" name="check_out"
                               min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                               required>
                    </div>
                </div>
            </section>

            <section class="form-card">
                <h3>Fasilitas Villa</h3>
                <p>Pilih fasilitas yang akan digunakan oleh tamu.</p>
                <div class="pilihan">
                    <?php foreach ($daftarFasilitas as $f): ?>
                        <div class="pilihan-item">
                            <label>
                                <input type="checkbox"
                                    class="pilihan-checkbox fasilitas-check"
                                    data-harga="<?= aman($f['biaya']) ?>"
                                    data-target="fasilitas-<?= aman($f['id_fasilitas']) ?>"
                                    name="fasilitas[<?= aman($f['id_fasilitas']) ?>]"
                                    value="1">
                                <strong><?= aman($f['nama_fasilitas']) ?></strong>
                            </label>
                            <div class="harga">
                                <?= $f['berbayar'] ? rupiah($f['biaya']) : 'Gratis' ?>
                            </div>
                            <input type="number"
                                id="fasilitas-<?= aman($f['id_fasilitas']) ?>"
                                class="jumlah-pilihan"
                                data-harga="<?= aman($f['biaya']) ?>"
                                min="1" value="1"
                                disabled>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="form-card">
                <h3>Layanan Tambahan</h3>
                <p>Pilih layanan tambahan sesuai kebutuhan tamu.</p>
                <div class="pilihan">
                    <?php foreach ($daftarLayanan as $l): ?>
                        <div class="pilihan-item">
                            <label>
                                <input type="checkbox"
                                    class="pilihan-checkbox layanan-check"
                                    data-harga="<?= aman($l['harga_satuan']) ?>"
                                    data-target="layanan-<?= aman($l['id_layanan']) ?>"
                                    name="layanan[<?= aman($l['id_layanan']) ?>]"
                                    value="1">
                                <strong><?= aman($l['nama_layanan']) ?></strong>
                            </label>
                            <div class="harga"><?= rupiah($l['harga_satuan']) ?></div>
                            <input type="number"
                                id="layanan-<?= aman($l['id_layanan']) ?>"
                                class="jumlah-pilihan"
                                data-harga="<?= aman($l['harga_satuan']) ?>"
                                min="1" value="1"
                                disabled>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="form-card">
                <h3>Estimasi Biaya Tambahan</h3>
                <div class="total-box">
                    <p><span>Total fasilitas</span><strong id="totalFasilitas">Rp 0</strong></p>
                    <p><span>Total layanan</span><strong id="totalLayanan">Rp 0</strong></p>
                    <p class="grand"><span>Total biaya tambahan</span><strong id="totalTambahan">Rp 0</strong></p>
                </div>
                <p class="harga">
                    Estimasi ini belum memasukkan biaya kamar dan denda kapasitas.
                    Total akhir dihitung dan divalidasi kembali oleh server.
                </p>
            </section>

            <button type="submit" class="btn-simpan">
                Simpan Reservasi
            </button>
            <a href="reservasi.php">Batal</a>
        </form>
        <?php endif; ?>
    </main>
</div>

<script>
const formatRupiah = angka =>
    'Rp ' + Number(angka).toLocaleString('id-ID');

document.querySelectorAll('.pilihan-checkbox').forEach(checkbox => {
    checkbox.addEventListener('change', function () {
        const input = document.getElementById(this.dataset.target);
        input.disabled = !this.checked;
        hitungTambahan();
    });
});

document.querySelectorAll('.jumlah-pilihan').forEach(input => {
    input.addEventListener('input', hitungTambahan);
});

function hitungKelompok(kelas) {
    let total = 0;

    document.querySelectorAll('.' + kelas).forEach(checkbox => {
        if (checkbox.checked) {
            const input = document.getElementById(checkbox.dataset.target);
            const jumlah = Math.max(1, Number(input.value || 1));
            total += Number(checkbox.dataset.harga) * jumlah;
        }
    });

    return total;
}

function hitungTambahan() {
    const fasilitas = hitungKelompok('fasilitas-check');
    const layanan = hitungKelompok('layanan-check');

    document.getElementById('totalFasilitas').textContent =
        formatRupiah(fasilitas);
    document.getElementById('totalLayanan').textContent =
        formatRupiah(layanan);
    document.getElementById('totalTambahan').textContent =
        formatRupiah(fasilitas + layanan);
}

// Menyalin jumlah ke input tersembunyi yang dikirim melalui form.
document.querySelector('form')?.addEventListener('submit', function () {
    document.querySelectorAll('.pilihan-checkbox:checked').forEach(checkbox => {
        const input = document.getElementById(checkbox.dataset.target);
        checkbox.value = input.value;
    });
});

const checkIn = document.querySelector('[name="check_in"]');
const checkOut = document.querySelector('[name="check_out"]');

checkIn?.addEventListener('change', function () {
    if (!this.value) return;

    const tanggal = new Date(this.value + 'T00:00:00');
    tanggal.setDate(tanggal.getDate() + 1);

    const minimum = tanggal.getFullYear() + '-' +
        String(tanggal.getMonth() + 1).padStart(2, '0') + '-' +
        String(tanggal.getDate()).padStart(2, '0');

    checkOut.min = minimum;

    if (checkOut.value && checkOut.value < minimum) {
        checkOut.value = '';
    }
});
</script>
</body>
</html>
