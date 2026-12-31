<?php

declare(strict_types=1);

$rutaConfig = __DIR__ . '/config/config.php';
if (!is_file($rutaConfig)) {
    $rutaConfig = __DIR__ . '/config/config.example.php';
}

$config = require $rutaConfig;

date_default_timezone_set($config['app']['zona_horaria'] ?? 'America/Lima');

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/consultas.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    $db = db_conectar($config['db']);
} catch (PDOException $ex) {
    http_response_code(500);
    exit('No se pudo conectar a la base de datos. Revise app/config/config.php y que exista la base "despligue_ngr".');
}
