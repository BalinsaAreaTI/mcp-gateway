<?php

use App\Services\Certificaciones\TwPortalCertificados;

return [
    'portales' => [
        'tw' => [
            'nombre' => 'TW - Total Weight',
            'adaptador' => TwPortalCertificados::class,
            'habilitado' => (bool) env('CERTIFICADOS_PORTAL_HABILITADO', true)
                && (string) env('CERTIFICADOS_PORTAL_URL', '') !== ''
                && (string) env('CERTIFICADOS_PORTAL_USUARIO', '') !== ''
                && (string) env('CERTIFICADOS_PORTAL_PASSWORD', '') !== '',
            'url' => env('CERTIFICADOS_PORTAL_URL'),
            'usuario' => env('CERTIFICADOS_PORTAL_USUARIO'),
            'password' => env('CERTIFICADOS_PORTAL_PASSWORD'),
        ],
    ],
    'max_bytes' => 8 * 1024 * 1024,
    'max_lote' => 10,
];
