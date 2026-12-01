<?php

function hitungTagihan($pdo, $idReservasi) {

    // 1. Mengambil informasi reservasi
    $stmt = $pdo->prepare("
        SELECT
            r.*,
            v.nama_villa,
            v.kapasitas_dasar,
            v.kapasitas_maks,
            t.nama_tamu
        FROM reservasi r
        JOIN villa v ON r.id_villa = v.id_villa
        JOIN tamu t ON r.id_tamu = t.id_tamu
        WHERE r.id_reservasi = :id
    ");

    $stmt->execute(['id' => $idReservasi]);

    $reservasi = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$reservasi) {
        throw new RuntimeException(
            'Reservasi tidak ditemukan.'
        );
    }

    $checkIn = new DateTimeImmutable(
        substr($reservasi['check_in'], 0, 10)
    );

    $checkOut = new DateTimeImmutable(
        substr($reservasi['check_out'], 0, 10)
    );

    // 2. Mengambil perpanjangan inap
    $stmt = $pdo->prepare("
        SELECT *
        FROM perpanjangan_inap
        WHERE id_reservasi = :id
        ORDER BY no_urut
    ");

    $stmt->execute(['id' => $idReservasi]);

    $rincianPerpanjangan = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $biayaPerpanjangan = 0;
    $malamTambahan = 0;

    foreach ($rincianPerpanjangan as $p) {

        $biayaPerpanjangan += (float)$p['biaya'];

        $malamTambahan += (int)$p['jumlah_malam'];
    }

    $checkOutAwal = $checkOut;
    $checkOutAkhir = $checkOut;

    if (count($rincianPerpanjangan) > 0) {

        $terakhir = end($rincianPerpanjangan);

        $checkOutBaru = new DateTimeImmutable(
            substr($terakhir['tgl_checkout_baru'], 0, 10)
        );

        $checkOutAwal = $checkOutBaru->modify(
            '-' . $malamTambahan . ' days'
        );

        $checkOutAkhir = $checkOutBaru;

        if (
            $checkOut != $checkOutAwal &&
            $checkOut != $checkOutAkhir
        ) {
            throw new RuntimeException(
                'Tanggal perpanjangan inap tidak konsisten.'
            );
        }

        // Memastikan seluruh perpanjangan berurutan
        $tanggalCek = $checkOutAwal;

        foreach ($rincianPerpanjangan as $p) {

            if ((int)$p['jumlah_malam'] <= 0) {
                throw new RuntimeException(
                    'Jumlah malam perpanjangan tidak valid.'
                );
            }

            $tanggalCek = $tanggalCek->modify(
                '+' . (int)$p['jumlah_malam'] . ' days'
            );

            if (
                $tanggalCek->format('Y-m-d') !==
                substr($p['tgl_checkout_baru'], 0, 10)
            ) {
                throw new RuntimeException(
                    'Riwayat perpanjangan tidak konsisten.'
                );
            }
        }
    }

    if ($checkOutAwal <= $checkIn) {
        throw new RuntimeException(
            'Tanggal reservasi tidak valid.'
        );
    }

    $malamAwal = $checkIn->diff($checkOutAwal)->days;

    $jumlahMalam = $malamAwal + $malamTambahan;

    // 3. Menghitung tarif menginap
    $biayaMenginap = 0;
    $rincianTarif = [];

    $stmtTarif = $pdo->prepare("
        SELECT
            id_tarif,
            jenis_tarif,
            harga_per_malam
        FROM tarif
        WHERE id_villa = :villa
          AND CAST(:tanggal AS date)
              BETWEEN tgl_mulai AND tgl_selesai
          AND LOWER(jenis_tarif) IN (
              'high season',
              :jenis
          )
        ORDER BY
            CASE
                WHEN LOWER(jenis_tarif) = 'high season'
                THEN 1
                ELSE 2
            END,
            tgl_mulai DESC,
            id_tarif
        LIMIT 1
    ");

    $tanggal = $checkIn;

    while ($tanggal < $checkOutAwal) {

        $hari = (int)$tanggal->format('N');

        $jenisHari = ($hari >= 6)
            ? 'weekend'
            : 'weekday';

        $stmtTarif->execute([
            'villa' => $reservasi['id_villa'],
            'tanggal' => $tanggal->format('Y-m-d'),
            'jenis' => $jenisHari
        ]);

        $tarif = $stmtTarif->fetch(PDO::FETCH_ASSOC);

        if (!$tarif) {

            throw new RuntimeException(
                'Tarif belum tersedia untuk tanggal '
                . $tanggal->format('d-m-Y')
            );
        }

        $harga = (float)$tarif['harga_per_malam'];

        $biayaMenginap += $harga;

        $rincianTarif[] = [
            'tanggal' => $tanggal->format('Y-m-d'),
            'jenis_tarif' => $tarif['jenis_tarif'],
            'harga' => $harga
        ];

        $tanggal = $tanggal->modify('+1 day');
    }

    // 4. Menghitung fasilitas berbayar
    $stmt = $pdo->prepare("
        SELECT
            f.nama_fasilitas,
            df.jumlah,
            df.biaya
        FROM detail_fasilitas df
        JOIN fasilitas f
            ON df.id_fasilitas = f.id_fasilitas
        WHERE df.id_reservasi = :id
          AND f.berbayar = TRUE
    ");

    $stmt->execute(['id' => $idReservasi]);

    $rincianFasilitas = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $biayaFasilitas = 0;

    foreach ($rincianFasilitas as $f) {

        $biayaFasilitas += (float)$f['biaya'];
    }

    // 5. Menghitung layanan tambahan
    $stmt = $pdo->prepare("
        SELECT
            l.nama_layanan,
            dl.jumlah,
            dl.subtotal
        FROM detail_layanan dl
        JOIN layanan_tambahan l
            ON dl.id_layanan = l.id_layanan
        WHERE dl.id_reservasi = :id
    ");

    $stmt->execute(['id' => $idReservasi]);

    $rincianLayanan = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $biayaLayanan = 0;

    foreach ($rincianLayanan as $l) {

        $biayaLayanan += (float)$l['subtotal'];
    }

    // 6. Menghitung denda kapasitas
    $kelebihanTamu = max(
        0,
        (int)$reservasi['jumlah_tamu']
        - (int)$reservasi['kapasitas_maks']
    );

    $tarifDenda = 0;

    if ($kelebihanTamu > 0) {

        $stmt = $pdo->prepare("
            SELECT tarif_denda
            FROM denda_kapasitas
            WHERE id_villa = :villa
        ");

        $stmt->execute([
            'villa' => $reservasi['id_villa']
        ]);

        $daftarDenda = $stmt->fetchAll(
            PDO::FETCH_COLUMN
        );

        if (count($daftarDenda) !== 1) {
            throw new RuntimeException(
                'Aturan denda kapasitas belum jelas.'
            );
        }

        $tarifDenda = (float)$daftarDenda[0];
    }

    $biayaDenda = $kelebihanTamu > 0 ? $tarifDenda : 0;

    // 7. Menghitung diskon reservasi
    $stmt = $pdo->prepare("
        SELECT
            a.jenis_diskon,
            dr.nilai_diskon
        FROM diskon_reservasi dr
        JOIN aturan_diskon a
            ON dr.id_diskon = a.id_diskon
        WHERE dr.id_reservasi = :id
    ");

    $stmt->execute(['id' => $idReservasi]);

    $rincianDiskon = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $totalDiskon = 0;

    foreach ($rincianDiskon as $d) {

        $totalDiskon += (float)$d['nilai_diskon'];
    }

    // 8. Menghitung total tagihan
    $subtotal =
        $biayaMenginap
        + $biayaPerpanjangan
        + $biayaFasilitas
        + $biayaLayanan
        + $biayaDenda;

    $totalTagihan = max(
        0,
        round($subtotal - $totalDiskon, 2)
    );

    // 9. Mengambil total pembayaran
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(jumlah), 0)
        FROM pembayaran
        WHERE id_reservasi = :id
    ");

    $stmt->execute(['id' => $idReservasi]);

    $totalDibayar = round(
        (float)$stmt->fetchColumn(),
        2
    );

    $sisaTagihan = max(
        0,
        round($totalTagihan - $totalDibayar, 2)
    );

    $kelebihanBayar = max(
        0,
        round($totalDibayar - $totalTagihan, 2)
    );

    // 10. Menentukan status pembayaran
    if ($reservasi['status_reservasi'] === 'dibatalkan') {

        $statusPembayaran = 'Dibatalkan';

    } elseif ($kelebihanBayar > 0) {

        $statusPembayaran = 'Lebih Bayar';

    } elseif ($sisaTagihan == 0) {

        $statusPembayaran = 'Lunas';

    } elseif ($totalDibayar <= 0) {

        $statusPembayaran = 'Belum Bayar';

    } else {

        $statusPembayaran = 'Belum Lunas';
    }

    // 11. Mengambil deposit secara terpisah
    $stmt = $pdo->prepare("
        SELECT *
        FROM deposit
        WHERE id_reservasi = :id
        ORDER BY no_deposit
    ");

    $stmt->execute(['id' => $idReservasi]);

    $rincianDeposit = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    // 12. Mengembalikan hasil perhitungan
    return [

        'reservasi' => $reservasi,

        'check_out_akhir' =>
            $checkOutAkhir->format('Y-m-d'),

        'malam_awal' => $malamAwal,

        'malam_tambahan' => $malamTambahan,

        'jumlah_malam' => $jumlahMalam,

        'rincian_tarif' => $rincianTarif,

        'biaya_menginap' => $biayaMenginap,

        'rincian_perpanjangan' => $rincianPerpanjangan,

        'biaya_perpanjangan' => $biayaPerpanjangan,

        'rincian_fasilitas' => $rincianFasilitas,

        'biaya_fasilitas' => $biayaFasilitas,

        'rincian_layanan' => $rincianLayanan,

        'biaya_layanan' => $biayaLayanan,

        'kelebihan_tamu' => $kelebihanTamu,

        'tarif_denda' => $tarifDenda,

        'biaya_denda' => $biayaDenda,

        'rincian_diskon' => $rincianDiskon,

        'total_diskon' => $totalDiskon,

        'subtotal' => $subtotal,

        'total_tagihan' => $totalTagihan,

        'total_dibayar' => $totalDibayar,

        'sisa_tagihan' => $sisaTagihan,

        'kelebihan_bayar' => $kelebihanBayar,

        'status_pembayaran' => $statusPembayaran,

        'rincian_deposit' => $rincianDeposit
    ];
}