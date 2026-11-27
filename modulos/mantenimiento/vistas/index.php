<?php
// El módulo mantenimiento ahora funciona como API REST y no renderiza vistas HTML.
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => false,
    'error' => 'Este módulo funciona como API REST. Usa los endpoints JSON.',
    'endpoints' => [
        'GET index.php?r=mantenimiento/index&q=ABC12D',
        'GET index.php?r=mantenimiento/mostrar&id=1',
        'POST index.php?r=mantenimiento/registrar',
    ],
], JSON_UNESCAPED_UNICODE);
