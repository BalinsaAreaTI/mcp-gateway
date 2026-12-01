<?php

return [
    // Agregar un adaptador auditado después de conocer el portal real y su autenticación.
    // Credenciales solo en configuración privada/env o almacén cifrado por empleado.
    // No poner contraseñas, cookies, URLs de descarga ni tokens en herramientas MCP.
    'portales' => [],
    'max_bytes' => 8 * 1024 * 1024,
    'max_lote' => 10,
];
