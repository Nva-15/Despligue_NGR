<?php

declare(strict_types=1);

function programacion_almacen(): string
{
    return dirname(__DIR__) . '/storage/programaciones';
}

function programacion_crear(PDO $db, array $d): int
{
    $stmt = $db->prepare(
        'INSERT INTO despliegue_programacion
            (nombre, accion, modo, forzar, cuenta, origen, origen_nombre, ext, destino, sql_texto, tiendas_ids, total, programado_en, usuario_id, usuario_nombre)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        mb_substr($d['nombre'], 0, 160),
        $d['accion'],
        $d['modo'],
        (int) $d['forzar'],
        $d['cuenta'],
        $d['origen'],
        $d['origen_nombre'],
        $d['ext'],
        $d['destino'],
        $d['sql_texto'],
        json_encode(array_values($d['ids'])),
        count($d['ids']),
        $d['programado_en'],
        $d['usuario_id'] ?? null,
        $d['usuario_nombre'] ?? null,
    ]);

    return (int) $db->lastInsertId();
}

function programacion_listar(PDO $db, int $limite = 60): array
{
    $stmt = $db->prepare(
        "SELECT * FROM despliegue_programacion
         ORDER BY (estado = 'pendiente') DESC, programado_en DESC
         LIMIT " . $limite
    );
    $stmt->execute();

    return $stmt->fetchAll();
}

function programacion_obtener(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM despliegue_programacion WHERE id = ?');
    $stmt->execute([$id]);
    $fila = $stmt->fetch();

    return $fila ?: null;
}

function programacion_cancelar(PDO $db, int $id): bool
{
    $prog = programacion_obtener($db, $id);
    if (!$prog || $prog['estado'] !== 'pendiente') {
        return false;
    }
    $db->prepare("UPDATE despliegue_programacion SET estado = 'cancelado', terminado_en = NOW() WHERE id = ? AND estado = 'pendiente'")->execute([$id]);
    if (!empty($prog['origen']) && is_file($prog['origen'])) {
        @unlink($prog['origen']);
    }

    return true;
}

function programacion_pendientes_vencidas(PDO $db): array
{
    $stmt = $db->query("SELECT * FROM despliegue_programacion WHERE estado = 'pendiente' AND programado_en <= NOW() ORDER BY programado_en ASC");

    return $stmt->fetchAll();
}

function programacion_ejecutar(PDO $db, array $prog, array $gdb): void
{
    $tomar = $db->prepare("UPDATE despliegue_programacion SET estado = 'en_proceso', iniciado_en = NOW() WHERE id = ? AND estado = 'pendiente'");
    $tomar->execute([$prog['id']]);
    if ($tomar->rowCount() === 0) {
        return;
    }

    $ids = json_decode((string) $prog['tiendas_ids'], true);
    $ids = is_array($ids) ? $ids : [];

    $job = [
        'token' => 'prog' . $prog['id'],
        'tipo' => $prog['accion'],
        'cuenta' => $prog['cuenta'] ?: 'auto',
        'origen' => $prog['origen'],
        'ext' => $prog['ext'] ?: 'zip',
        'destino' => (string) $prog['destino'],
        'sql' => (string) $prog['sql_texto'],
        'modo' => $prog['modo'] ?: 'winrm',
        'forzar' => (int) $prog['forzar'],
        'ids' => $ids,
    ];
    $usuario = ['id' => $prog['usuario_id'], 'nombre' => $prog['usuario_nombre']];

    $ok = 0;
    $err = 0;
    foreach ($ids as $id) {
        $t = tienda_obtener($db, (int) $id);
        if (!$t) {
            $err++;
            continue;
        }
        $r = despliegue_ejecutar_una($db, $t, $job, $gdb, $usuario);
        if (!empty($r['ok'])) {
            $ok++;
        } else {
            $err++;
        }
    }

    $estado = $err === 0 ? 'hecho' : ($ok === 0 ? 'error' : 'hecho');
    $resumen = "Completado · $ok correctas · $err con error";
    $db->prepare('UPDATE despliegue_programacion SET estado = ?, ok_count = ?, err_count = ?, resumen = ?, terminado_en = NOW() WHERE id = ?')
        ->execute([$estado, $ok, $err, $resumen, $prog['id']]);

    if (!empty($prog['origen']) && is_file($prog['origen'])) {
        @unlink($prog['origen']);
    }
}
