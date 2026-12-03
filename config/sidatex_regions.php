<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Pemetaan Kawasan Ekonomi Resmi BPS Provinsi Riau (master_negara.kode_negara)
    |--------------------------------------------------------------------------
    | Referensi resmi kode negara 3-digit pada tabel master_negara SIDATEX.
    */
    'asean_codes' => [
        '121', // Thailand
        '122', // Singapura
        '123', // Filipina (Philipina)
        '124', // Malaysia
        '125', // Myanmar
        '126', // Kamboja
        '127', // Brunei Darussalam
        '128', // Laos
        '131', // Vietnam
        '391', // Timor-Leste (Timor Timur)
    ],

    // 27 Negara Anggota Uni Eropa (pasca-Brexit; Inggris 511 tidak termasuk)
    'eu_codes' => [
        '158', // Cyprus
        '512', // Belanda
        '513', // Prancis (Perancis)
        '514', // Jerman
        '515', // Austria
        '516', // Belgia
        '518', // Luksemburg
        '521', // Denmark
        '523', // Swedia
        '524', // Finlandia
        '525', // Irlandia
        '526', // Italia
        '527', // Spanyol
        '528', // Portugal
        '531', // Yunani
        '542', // Hungaria
        '543', // Polandia
        '544', // Rumania
        '545', // Bulgaria
        '559', // Lithuania
        '560', // Latvia
        '561', // Estonia
        '563', // Kroasia
        '565', // Malta
        '566', // Slovakia
        '567', // Slovenia
        '568', // Republik Ceko
    ],

    // Penyeragaman ejaan nama negara untuk bahan rilis BRS
    'country_display_aliases' => [
        '116' => 'Tiongkok',
        '123' => 'Filipina',
        '513' => 'Prancis',
        '568' => 'Republik Ceko',
    ],
];
