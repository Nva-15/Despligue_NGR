<?php

declare(strict_types=1);

// Ejecuta los despliegues programados que ya vencieron.
// Registrar en el Programador de tareas de Windows del servidor del portal, cada 1 minuto:
//   schtasks /Create /TN "NGR Despliegues programados" ^
//     /TR "\"C:\xampp\php\php.exe\" \"C:\xampp\htdocs\Despligue_NGR\app\cli\despliegue_cron.php\"" ^
//     /SC MINUTE /MO 1 /RU SYSTEM /RL HIGHEST /F

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo por línea de comandos.\n");
}

require __DIR__ . '/../bootstrap.php';

$gdb = config_db_obtener($db, $config['cripto_clave']);
$pendientes = programacion_pendientes_vencidas($db);

if (!$pendientes) {
    echo date('c') . " sin programaciones vencidas\n";
    exit(0);
}

foreach ($pendientes as $prog) {
    echo date('c') . " ejecutando #{$prog['id']} · {$prog['nombre']} ({$prog['total']} tienda/s)\n";
    programacion_ejecutar($db, $prog, $gdb);
    $act = programacion_obtener($db, (int) $prog['id']);
    echo date('c') . " -> {$act['estado']} · {$act['resumen']}\n";
}
