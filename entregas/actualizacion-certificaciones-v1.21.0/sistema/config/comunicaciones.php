<?php

/**
 * Primera fase: SIN herramientas MCP ni SMTP ni escritura.
 * El registro esta vacio para que falle de forma cerrada hasta autorizar
 * y construir los adaptadores concretos por modulo.
 */
return [
    // 'envios_habilitados' => false,
    'envios_habilitados' => (bool) env('BALINSA_COMUNICACIONES_ENVIOS', false),
    'minutos_confirmacion' => 10,
    'limite_interno_diario_por_usuario' => 30, // Sera validado con TI antes de activar.
    'max_bytes_adjunto' => 8 * 1024 * 1024, // Limite operacional provisional.
    'tipos' => [
        'certificado_calibracion' => [
            'adaptador' => \App\Services\Comunicaciones\Adaptadores\CertificadoCalibracionAdapter::class,
            'habilitado' => true,
            'permiso_global' => 'Enviar documentos por correo',
            'permiso' => 'Enviar certificados de calibracion por correo',
            'mime_permitidos' => ['application/pdf'],
            'max_bytes' => 8 * 1024 * 1024,
        ],
        // Ejemplo de contrato; NO habilitar sin adaptador y pruebas de titularidad.
        'hoja_salida' => [
            'adaptador' => \App\Services\Comunicaciones\Adaptadores\HojaSalidaAdapter::class,
            'habilitado' => true,
            'permiso_global' => 'Enviar documentos por correo',
            'permiso' => 'Enviar hojas de salida por correo',
            'mime_permitidos' => ['application/pdf'],
            'max_bytes' => 8 * 1024 * 1024,
        ],
        'cotizacion_venta' => [
            'adaptador' => \App\Services\Comunicaciones\Adaptadores\CotizacionVentaAdapter::class,
            'habilitado' => true,
            'permiso_global' => 'Enviar documentos por correo',
            'permiso' => 'Enviar cotizaciones por venta por correo',
            'mime_permitidos' => ['application/pdf'],
            'max_bytes' => 8 * 1024 * 1024,
        ],
        'cotizacion_servicio' => [
            'adaptador' => \App\Services\Comunicaciones\Adaptadores\CotizacionServicioAdapter::class,
            'habilitado' => true,
            'permiso_global' => 'Enviar documentos por correo',
            'permiso' => 'Enviar cotizaciones por servicio por correo',
            'mime_permitidos' => ['application/pdf'],
            'max_bytes' => 8 * 1024 * 1024,
        ],

    ],

    'correo' => [
        // Se habilita DESPUES de copiar archivos, actualizar Handler y definir dominio real.
        'conexiones_habilitadas' => (bool) env('BALINSA_CORREO_CONEXIONES_HABILITADAS', false),
        // Prohibido dejar este array vacio cuando se habilite. Reemplazar el valor en .env.
        'dominios_permitidos' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('BALINSA_CORREO_DOMINIOS', ''))
        ))),
        // Fijo, no controlado por formularios o MCP.
        'smtp_host' => 'smtp.hostinger.com',
        'smtp_puerto' => 465,
        'smtp_timeout' => 10,
    ],

    'flujo' => [
        'preparaciones_habilitadas' => (bool) env('BALINSA_COMUNICACIONES_PREPARACIONES', false),
        'confirmaciones_fase5_habilitadas' => (bool) env('BALINSA_COMUNICACIONES_CONFIRMACIONES_PRUEBA', false),
        'max_adjuntos' => 3,
        'max_preparaciones_activas' => 5,
    ],

    'smtp' => [
        'solicitudes_reales_habilitadas' => (bool) env('BALINSA_CORREO_PREPARAR_REALES', false),
        'aprobacion_web_habilitada' => (bool) env('BALINSA_CORREO_APROBACION_WEB', false),
        'solo_destinatarios_piloto' => (bool) env('BALINSA_CORREO_SOLO_PILOTO', true),
        'destinatarios_piloto' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('BALINSA_CORREO_DESTINATARIOS_PILOTO', ''))
        ))),
        'limite_interno_24h' => (int) env('BALINSA_CORREO_LIMITE_INTERNO_24H', 15),
        'max_bytes_totales' => (int) env('BALINSA_CORREO_MAX_BYTES_TOTALES', 8388608),

        'ampliacion' => [
            'habilitada' => (bool) env('BALINSA_CORREO_AMPLIACION_HABILITADA', false),
            'modo' => (string) env('BALINSA_CORREO_AMPLIACION_MODO', 'piloto'),
            'permitir_internos' => (bool) env('BALINSA_CORREO_AMPLIACION_INTERNOS', true),
            'permitir_contactos_crm' => (bool) env('BALINSA_CORREO_AMPLIACION_CRM', false),
            'permitir_excepciones_temporales' => (bool) env('BALINSA_CORREO_AMPLIACION_EXCEPCIONES', false),
            'excepciones_temporales' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('BALINSA_CORREO_AMPLIACION_EXCEPCIONES_LISTA', ''))
            ))),
        ],
    ],

    'aprobacion_flexible' => [
        'modo' => env('BALINSA_APROBACION_FLEXIBLE_MODO', 'desactivado'),
        'rapida_habilitada' => (bool) env('BALINSA_CONFIRMACION_RAPIDA_HABILITADA', false),
        'tarjeta_habilitada' => (bool) env('BALINSA_TARJETA_MCP_APPS_HABILITADA', false),
        'max_confirmaciones_por_minuto' => (int) env('BALINSA_CONFIRMACION_RAPIDA_MAX_MINUTO', 12),

    ],

    'contactos_crm' => [
        'habilitado' => (bool) env('BALINSA_CONTACTOS_CRM_HABILITADO', false),
        'roles_alta' => array_values(array_filter(array_map('trim', explode(',', (string) env('BALINSA_CONTACTOS_CRM_ROLES_ALTA', ''))))),
        'roles_acceso_total' => array_values(array_filter(array_map('trim', explode(',', (string) env('BALINSA_CONTACTOS_CRM_ROLES_TOTAL', 'Gerencia'))))),
        'permiso_requerido' => (string) env('BALINSA_CONTACTOS_CRM_PERMISO', ''),
        'vence_minutos' => (int) env('BALINSA_CONTACTOS_CRM_VENCE_MIN', 15),
        'max_preparados' => (int) env('BALINSA_CONTACTOS_CRM_MAX_PREPARADOS', 5),
    ],

    'impresion' => [
        'habilitada' => (bool) env('BALINSA_IMPRESION_HABILITADA', false),
        'roles' => array_values(array_filter(array_map('trim', explode(
            ',',
            (string) env('BALINSA_IMPRESION_ROLES', '')
        )))),
        'max_por_usuario_dia' => (int) env('BALINSA_IMPRESION_MAX_USUARIO_DIA', 12),
        'max_bytes' => (int) env('BALINSA_IMPRESION_MAX_BYTES', 8388608),
        'tipos_documento' => [
            'cotizacion_venta',
            'cotizacion_servicio',
            'hoja_salida',
        ],
        'impresoras' => [
            'principal' => [
                'nombre' => 'Impresora principal Balinsa',
                'habilitada' => (bool) env('BALINSA_IMPRESORA_PRINCIPAL_HABILITADA', false),
                'correo' => (string) env('BALINSA_IMPRESORA_PRINCIPAL_CORREO', ''),
            ],
        ],
    ],

    'multiples' => [
        'habilitado' => (bool) env('BALINSA_CORREOS_MULTIPLES_HABILITADO', false),
        'max_destinatarios' => (int) env('BALINSA_CORREOS_MAX_DESTINATARIOS', 10),
        'impresion_posterior' => (bool) env('BALINSA_IMPRIMIR_TRAS_CORREO_HABILITADO', false),
    ],




];
