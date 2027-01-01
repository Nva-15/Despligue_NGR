<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo por línea de comandos.\n");
}

$id = (int) ($argv[1] ?? 0);
if ($id <= 0) {
    fwrite(STDERR, "Uso: despliegue_worker.php <id>\n");
    exit(1);
}

require __DIR__ . '/../bootstrap.php';

ignore_user_abort(true);
@set_time_limit(0);

$prog = programacion_obtener($db, $id);
if (!$prog) {
    fwrite(STDERR, "Trabajo #$id inexistente\n");
    exit(1);
}
if ($prog['estado'] !== 'pendiente') {
    echo "Trabajo #$id ya no está pendiente (estado {$prog['estado']})\n";
    exit(0);
}

$gdb = config_db_obtener($db, $config['cripto_clave']);
programacion_ejecutar($db, $prog, $gdb);

$fin = programacion_obtener($db, $id);
echo date('c') . " trabajo #$id -> {$fin['estado']} · {$fin['resumen']}\n";
