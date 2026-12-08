<?php

return [
    // Disco para XMLs de DPS/NFS-e (em produção use um disco privado, ex. s3)
    'disk' => env('NFSE_STORAGE_DISK', 'local'),

    'default_driver' => env('NFSE_DEFAULT_DRIVER', 'fake'),

    'http_timeout' => (int) env('NFSE_HTTP_TIMEOUT', 30),

    'cert_expiry_warning_days' => (int) env('NFSE_CERT_EXPIRY_WARNING_DAYS', 30),

    // Identificação do aplicativo emissor (verAplic)
    'app_version' => env('NFSE_APP_VERSION', 'EmissorNFSe-1.0'),

    // Versão do leiaute da DPS / eventos.
    // Atenção: a reforma tributária (IBS/CBS) introduz o leiaute RTC (NT 004).
    // Quando o grupo IBSCBS se tornar obrigatório para o seu caso, atualize aqui
    // e no App\Nfse\Xml\DpsBuilder.
    'dps_version' => env('NFSE_DPS_VERSION', '1.00'),
    'event_version' => env('NFSE_EVENT_VERSION', '1.00'),

    // sha256 (padrão) ou sha1
    'signature_algorithm' => env('NFSE_SIGNATURE_ALGORITHM', 'sha256'),

    // Informar pAliq (alíquota de ISS) na DPS. Muitos municípios usam a
    // alíquota parametrizada no Sistema Nacional e rejeitam a informada.
    'send_iss_rate' => (bool) env('NFSE_SEND_ISS_RATE', false),

    'endpoints' => [
        'producao' => [
            'sefin' => env('NFSE_SEFIN_URL', 'https://sefin.nfse.gov.br/SefinNacional'),
            'adn' => env('NFSE_ADN_URL', 'https://adn.nfse.gov.br'),
        ],
        'homologacao' => [
            'sefin' => env('NFSE_SEFIN_HOMOLOG_URL', 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional'),
            'adn' => env('NFSE_ADN_HOMOLOG_URL', 'https://adn.producaorestrita.nfse.gov.br'),
        ],
    ],
];
