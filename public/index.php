<?php
// Punto de entrada único. Todas las URLs pasan por aquí: index.php?r=modulo/accion
define('RAIZ', dirname(__DIR__));

// CORS para el frontend de desarrollo (origen explícito, se permiten credenciales).
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
$permitidos = ['http://localhost:5173', 'http://127.0.0.1:5173'];

if (in_array($origen, $permitidos, true)) {
    header('Access-Control-Allow-Origin: ' . $origen);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, Accept, X-Requested-With');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Vary: Origin');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require RAIZ . '/core/Database.php';
require RAIZ . '/core/Controlador.php';
require RAIZ . '/core/Modelo.php';
require RAIZ . '/core/Router.php';

$config = RAIZ . '/config/config.php';
if (!file_exists($config)) {
    exit('Falta config/config.php. Copia config/config.ejemplo.php y pon tus datos.');
}
require $config;

// La sesión la usa el login (modulos/login) para saber quién entró.
session_start();

Router::despachar($_GET['r'] ?? 'inicio/index');
