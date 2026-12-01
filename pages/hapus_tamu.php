
<?php
session_start();
require_once '../config/database.php';

// Penghapusan hanya boleh melalui metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tamu.php');
    exit;
}

// Memeriksa token keamanan
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    $_SESSION['pesan_tamu'] = 'Permintaan tidak valid.';
    header('Location: tamu.php');
    exit;
}

$id = $_POST['id_tamu'] ?? '';

if ($id === '') {
    $_SESSION['pesan_tamu'] = 'ID tamu tidak ditemukan.';
    header('Location: tamu.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // Memastikan data tamu tersedia
    $stmt = $pdo->prepare(
        "SELECT id_tamu
         FROM tamu
         WHERE id_tamu = :id
         FOR UPDATE"
    );

    $stmt->execute(['id' => $id]);

    if (!$stmt->fetch()) {
        throw new Exception('Data tamu tidak ditemukan.');
    }

    // Memeriksa apakah tamu sudah memiliki reservasi
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reservasi
         WHERE id_tamu = :id"
    );

    $stmt->execute(['id' => $id]);
    $jumlahReservasi = (int) $stmt->fetchColumn();

    if ($jumlahReservasi > 0) {
        throw new Exception(
            'Tamu tidak dapat dihapus karena sudah memiliki riwayat reservasi.'
        );
    }

    // Menghapus data pada tabel turunan terlebih dahulu
    $stmt = $pdo->prepare(
        "DELETE FROM tamu_langsung WHERE id_tamu = :id"
    );
    $stmt->execute(['id' => $id]);

    $stmt = $pdo->prepare(
        "DELETE FROM tamu_broker WHERE id_tamu = :id"
    );
    $stmt->execute(['id' => $id]);

    // Menghapus data utama tamu
    $stmt = $pdo->prepare(
        "DELETE FROM tamu WHERE id_tamu = :id"
    );
    $stmt->execute(['id' => $id]);

    $pdo->commit();

    $_SESSION['pesan_tamu'] = 'Data tamu berhasil dihapus.';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['pesan_tamu'] = 'Gagal menghapus data: ' . $e->getMessage();
}

header('Location: tamu.php');
exit;
