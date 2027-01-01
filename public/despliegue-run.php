<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

@ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

function responder(array $d): void
{
    $j = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($j === false) {
        $j = json_encode([
            'i' => $d['i'] ?? -1,
            'tienda' => (string) ($d['tienda'] ?? '—'),
            'ip' => (string) ($d['ip'] ?? ''),
            'ok' => false,
            'mensaje' => 'Salida ilegible',
            'salida' => 'La salida del equipo no se pudo convertir a texto (codificación no válida).',
        ], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    echo $j !== false ? $j : '{"ok":false,"mensaje":"Error","salida":"Respuesta no codificable."}';
}

$idxActual = (int) ($_GET['i'] ?? -1);
register_shutdown_function(static function () use ($idxActual): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        responder(['i' => $idxActual, 'tienda' => '—', 'ip' => '', 'ok' => false, 'mensaje' => 'Error del servidor', 'salida' => 'PHP: ' . $e['message']]);
    }
});

if (!csrf_validar($_GET['csrf'] ?? null)) {
    responder(['error' => 'Sesión expirada.']);
    exit;
}

$jobId = (int) ($_GET['job'] ?? 0);
$prog = null;

if ($jobId > 0) {
    $prog = programacion_obtener($db, $jobId);
    if (!$prog) {
        responder(['error' => 'La ejecución ya no existe.']);
        exit;
    }
    $job = programacion_a_job($prog);
} else {
    $job = $_SESSION['deploy_job'] ?? null;
    if (!$job) {
        responder(['error' => 'No hay un despliegue en curso.']);
        exit;
    }
}

@set_time_limit(($job['tipo'] ?? '') === 'pixelpos' ? 1000 : (in_array($job['tipo'] ?? '', ['servicios', 'backup'], true) ? 700 : 220));

if ($jobId > 0 && isset($_GET['cancelar'])) {
    programacion_cancelar_ejecucion($db, $jobId);
    responder(['cancelado' => true]);
    exit;
}

if (isset($_GET['fin'])) {
    if ($jobId === 0) {
        if (!empty($job['origen']) && is_file($job['origen'])) {
            @unlink($job['origen']);
        }
        unset($_SESSION['deploy_job']);
    }
    responder(['done' => true]);
    exit;
}

$i = (int) ($_GET['i'] ?? -1);
$ids = $job['ids'];
$total = count($ids);

if ($i < 0 || $i >= $total) {
    responder(['done' => true]);
    exit;
}

if ($jobId > 0 && $prog['estado'] === 'cancelado') {
    responder(['i' => $i, 'cancelado' => true]);
    exit;
}

$usuarioSesion = auth_usuario();

if (function_exists('session_write_close')) {
    session_write_close();
}

$t = tienda_obtener($db, (int) $ids[$i]);
if (!$t) {
    if ($jobId > 0) {
        programacion_item_guardar($db, $jobId, $i, ['tienda_id' => (int) $ids[$i], 'tienda' => '—', 'ip' => '', 'ok' => false, 'mensaje' => 'Tienda no encontrada']);
        programacion_recalcular($db, $jobId, $total);
    }
    responder(['i' => $i, 'tienda' => '—', 'ip' => '', 'ok' => false, 'mensaje' => 'Tienda no encontrada', 'salida' => 'Tienda no encontrada.']);
    exit;
}

try {
    $gdb = config_db_obtener($db, $config['cripto_clave']);
    $resultado = despliegue_ejecutar_una($db, $t, $job, $gdb, $usuarioSesion);
    $resultado['i'] = $i;

    if ($jobId > 0) {
        programacion_item_guardar($db, $jobId, $i, [
            'tienda_id' => (int) $ids[$i],
            'tienda' => (string) ($resultado['tienda'] ?? $t['nombre']),
            'ip' => (string) ($resultado['ip'] ?? ($t['ip'] ?? '')),
            'ok' => !empty($resultado['ok']),
            'mensaje' => (string) ($resultado['mensaje'] ?? ''),
            'salida' => (string) ($resultado['salida'] ?? ''),
        ]);
        $fin = programacion_recalcular($db, $jobId, $total);
        if ($fin['completo'] && $fin['err'] === 0 && !empty($job['origen']) && is_file($job['origen'])) {
            @unlink($job['origen']);
        }
    }

    responder($resultado);
} catch (Throwable $e) {
    responder(['i' => $i, 'tienda' => $t['nombre'] ?? '—', 'ip' => (string) ($t['ip'] ?? ''), 'ok' => false, 'mensaje' => 'Error', 'salida' => 'Excepción: ' . $e->getMessage()]);
}
