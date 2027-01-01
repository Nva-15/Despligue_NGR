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
require __DIR__ . '/lib/cripto.php';
require __DIR__ . '/lib/despliegue.php';
require __DIR__ . '/lib/programacion.php';
require __DIR__ . '/lib/xlsx.php';
require __DIR__ . '/lib/backup.php';
require __DIR__ . '/lib/glpi.php';
require __DIR__ . '/lib/migraciones.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    $db = db_conectar($config['db']);
} catch (PDOException $ex) {
    try {
        $servidor = db_conectar_servidor($config['db']);
        $servidor->exec(
            "CREATE DATABASE IF NOT EXISTS `{$config['db']['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        $db = db_conectar($config['db']);
    } catch (PDOException $ex2) {
        http_response_code(500);
        exit('No se pudo conectar a MySQL. Revise app/config/config.php (host, usuario y clave).');
    }
}

migraciones_ejecutar($db, __DIR__ . '/migraciones');

tiendas_reactivar_vencidas($db);

$config['glpi'] = array_merge($config['glpi'] ?? [], config_glpi($db));

$config['cripto_clave'] = cripto_clave($db, $config);
