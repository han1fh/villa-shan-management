<?php

session_start();

require_once __DIR__ . '/../config/database.php';

// Hanya menerima permintaan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Location: pembayaran.php');

    exit;
}

// Memeriksa token keamanan
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['csrf_aksi_pembayaran']) ||
    !hash_equals($_SESSION['csrf_aksi_pembayaran'], $token)
) {

    $_SESSION['error_pembayaran'] =
        'Permintaan penghapusan tidak valid.';

    header('Location: pembayaran.php');

    exit;
}

// Mengambil identitas pembayaran
$idReservasi = $_POST['id_reservasi'] ?? '';

$noPembayaran = filter_var(
    $_POST['no_pembayaran'] ?? '',
    FILTER_VALIDATE_INT
);

// Validasi identitas pembayaran
if (
    !is_string($idReservasi) ||
    trim($idReservasi) === '' ||
    $noPembayaran === false ||
    $noPembayaran < 1
) {

    $_SESSION['error_pembayaran'] =
        'Identitas pembayaran tidak valid.';

    header('Location: pembayaran.php');

    exit;
}

try {

    $pdo->beginTransaction();

    // Menghapus satu transaksi pembayaran
    $stmt = $pdo->prepare("
        DELETE FROM pembayaran
        WHERE id_reservasi = :id_reservasi
          AND no_pembayaran = :no_pembayaran
    ");

    $stmt->execute([

        ':id_reservasi' => $idReservasi,

        ':no_pembayaran' => $noPembayaran

    ]);

    if ($stmt->rowCount() > 0) {

        $pdo->commit();

        $_SESSION['pesan_pembayaran'] =
            'Pembayaran berhasil dihapus.';

    } else {

        $pdo->rollBack();

        $_SESSION['error_pembayaran'] =
            'Transaksi pembayaran tidak ditemukan.';
    }

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();
    }

    $_SESSION['error_pembayaran'] =
        'Pembayaran gagal dihapus.';
}

// Kembali ke halaman pembayaran
header('Location: pembayaran.php');

exit;