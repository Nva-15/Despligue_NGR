<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

@ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

$responder = static function (string $salida): void {
    $j = json_encode(['salida' => $salida], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    echo $j !== false ? $j : '{"salida":""}';
    exit;
};

if (!csrf_validar($_GET['csrf'] ?? null)) {
    $responder('');
}

$jobId = (int) ($_GET['job'] ?? 0);
if ($jobId > 0) {
    $prog = programacion_obtener($db, $jobId);
    $job = $prog ? programacion_a_job($prog) : null;
} else {
    $job = $_SESSION['deploy_job'] ?? null;
}
if (!$job || !in_array($job['tipo'] ?? '', ['pixelpos', 'servicios'], true) || ($job['modo'] ?? 'winrm') !== 'winrm') {
    $responder('');
}

$i = (int) ($_GET['i'] ?? -1);
$ids = $job['ids'] ?? [];
if ($i < 0 || $i >= count($ids)) {
    $responder('');
}

$usuarioSesion = auth_usuario();
if (function_exists('session_write_close')) {
    session_write_close();
}

$t = tienda_obtener($db, (int) $ids[$i]);
if (!$t || trim((string) $t['ip']) === '') {
    $responder('');
}

$gdb = config_db_obtener($db, $config['cripto_clave']);
$usuario = (string) ($gdb['admin_usuario'] ?? '');
$pass = (string) ($gdb['admin_clave'] ?? '');

$r = despliegue_peek_log((string) $t['ip'], $usuario, $pass);
$responder((string) ($r['salida'] ?? ''));
