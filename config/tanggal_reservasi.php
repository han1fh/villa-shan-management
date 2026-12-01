<?php

date_default_timezone_set('Asia/Jakarta');

function tanggalAwalReservasi() {

    $hariIni = date('Y-m-d');

    $tanggal = $_GET['tanggal'] ?? $hariIni;

    if (!is_string($tanggal)) {
        $tanggal = $hariIni;
    }

    $objTanggal = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $tanggal
    );

    // Memastikan tanggal valid dan bukan tanggal lampau
    if (
        !$objTanggal ||
        $objTanggal->format('Y-m-d') !== $tanggal ||
        $tanggal < $hariIni
    ) {
        $tanggal = $hariIni;
        $objTanggal = new DateTimeImmutable($hariIni);
    }

    return [
        'check_in' => $tanggal,
        'check_out' => $objTanggal
            ->modify('+1 day')
            ->format('Y-m-d')
    ];
}