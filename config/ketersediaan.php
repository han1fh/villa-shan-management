<?php

function cekBentrokReservasi(
    PDO $pdo,
    $idVilla,
    $checkIn,
    $checkOut,
    $idReservasi = null
) {

    $sql = "
        SELECT
            r.id_reservasi,
            r.check_in,

            GREATEST(
                r.check_out,
                COALESCE(
                    p.checkout_terakhir,
                    r.check_out
                )
            ) AS check_out_akhir

        FROM reservasi r

        LEFT JOIN (
            SELECT
                id_reservasi,
                MAX(tgl_checkout_baru)
                    AS checkout_terakhir
            FROM perpanjangan_inap
            GROUP BY id_reservasi
        ) p

            ON r.id_reservasi = p.id_reservasi

        WHERE r.id_villa = :villa

          AND r.status_reservasi NOT IN (
              'selesai',
              'dibatalkan'
          )

          AND r.check_in <
              CAST(:check_out AS timestamp)

          AND GREATEST(
              r.check_out,
              COALESCE(
                  p.checkout_terakhir,
                  r.check_out
              )
          ) > CAST(:check_in AS timestamp)
    ";

    $parameter = [
        'villa' => $idVilla,
        'check_in' => $checkIn,
        'check_out' => $checkOut
    ];

    // Saat edit, reservasi itu sendiri tidak
    // dianggap sebagai reservasi yang bertabrakan
    if ($idReservasi !== null) {

        $sql .= "
            AND r.id_reservasi <> :id_reservasi
        ";

        $parameter['id_reservasi'] = $idReservasi;
    }

    $sql .= " ORDER BY r.check_in LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($parameter);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}