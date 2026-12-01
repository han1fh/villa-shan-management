
<?php
session_start();
require_once '../config/database.php';

function kembali($pesan, $jenis = 'error') {
    $_SESSION['pesan_reservasi'] = $pesan;
    $_SESSION['jenis_pesan_reservasi'] = $jenis;

    header('Location: reservasi.php');
    exit;
}

// Hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    kembali('Metode permintaan tidak diizinkan.');
}

// Memeriksa token keamanan
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    kembali('Permintaan tidak valid. Silakan muat ulang halaman.');
}

// Mengambil ID reservasi
$idReservasi = trim($_POST['id_reservasi'] ?? '');

if ($idReservasi === '') {
    kembali('ID reservasi tidak ditemukan.');
}

try {

    $pdo->beginTransaction();

    // Memastikan reservasi tersedia dan menguncinya
    $stmt = $pdo->prepare("
        SELECT id_reservasi
        FROM reservasi
        WHERE id_reservasi = :id
        FOR UPDATE
    ");

    $stmt->execute([
        'id' => $idReservasi
    ]);

    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$data) {
        throw new Exception('Data reservasi tidak ditemukan.');
    }

    // Menghapus reservasi
    // Jika masih ada data yang terhubung melalui foreign key,
    // PostgreSQL akan menolak penghapusan.
    $stmt = $pdo->prepare("
        DELETE FROM reservasi
        WHERE id_reservasi = :id
    ");

    $stmt->execute([
        'id' => $idReservasi
    ]);

    $pdo->commit();

    kembali(
        'Reservasi ' . $idReservasi . ' berhasil dihapus.',
        'success'
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // SQLSTATE 23503 = foreign key violation
    if ($e->getCode() === '23503') {
        kembali(
            'Reservasi tidak dapat dihapus karena masih memiliki data transaksi terkait, seperti pembayaran atau deposit.'
        );
    }

    error_log($e->getMessage());

    kembali(
        'Terjadi kesalahan database saat menghapus reservasi.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    kembali($e->getMessage());
}
