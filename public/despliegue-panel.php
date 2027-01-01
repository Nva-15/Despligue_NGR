<?php

require __DIR__ . '/../app/bootstrap.php';

requerir_edicion();

header('Content-Type: application/json; charset=utf-8');

function panel_responder(array $d): void
{
    $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    echo $json === false ? '{"ok":false}' : $json;
    exit;
}

$detalleId = (int) ($_GET['detalle'] ?? 0);
if ($detalleId > 0) {
    $prog = programacion_obtener($db, $detalleId);
    if (!$prog) {
        panel_responder(['ok' => false, 'error' => 'no existe']);
    }
    $detalle = array_map(static fn (array $it): array => [
        'tienda' => (string) $it['tienda'],
        'ip' => (string) $it['ip'],
        'ok' => (int) $it['ok'] === 1,
        'mensaje' => (string) $it['mensaje'],
    ], programacion_item_listar($db, $detalleId));
    panel_responder([
        'ok' => true,
        'id' => (int) $prog['id'],
        'accion' => $prog['accion'],
        'estado' => $prog['estado'],
        'detalle' => $detalle,
    ]);
}

$jobs = array_map(static function (array $j): array {
    return [
        'id' => (int) $j['id'],
        'nombre' => (string) $j['nombre'],
        'accion' => (string) $j['accion'],
        'modo' => (string) $j['modo'],
        'total' => (int) $j['total'],
        'procesadas' => (int) $j['procesadas'],
        'ok' => (int) $j['ok_count'],
        'err' => (int) $j['err_count'],
        'estado' => (string) $j['estado'],
        'resumen' => (string) ($j['resumen'] ?? ''),
        'tiene_errores' => (int) ($j['tiene_errores'] ?? 0) === 1,
        'iniciado_en' => $j['iniciado_en'],
        'terminado_en' => $j['terminado_en'],
        'usuario' => (string) ($j['usuario_nombre'] ?? ''),
    ];
}, programacion_panel_listar($db));

panel_responder(['ok' => true, 'jobs' => $jobs]);
