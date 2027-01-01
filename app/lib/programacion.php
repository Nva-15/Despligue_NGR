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
            (nombre, accion, modo, forzar, cuenta, origen, origen_nombre, ext, destino, sql_texto, tiendas_ids, total, programado_en, es_inmediato, usuario_id, usuario_nombre)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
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
        (int) ($d['es_inmediato'] ?? 0),
        $d['usuario_id'] ?? null,
        $d['usuario_nombre'] ?? null,
    ]);

    return (int) $db->lastInsertId();
}

function programacion_lanzar_worker(int $id): void
{
    $php = PHP_BINARY ?: 'php';
    $worker = dirname(__DIR__) . '/cli/despliegue_worker.php';

    if (stripos(PHP_OS, 'WIN') === 0) {
        $cmd = 'start "" /B ' . escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' ' . (int) $id;
        $p = @popen('cmd /c ' . $cmd, 'r');
        if (is_resource($p)) {
            pclose($p);
        }

        return;
    }

    $cmd = escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' ' . (int) $id . ' > /dev/null 2>&1 &';
    @exec($cmd);
}

function programacion_panel_listar(PDO $db, int $limite = 40): array
{
    $stmt = $db->prepare(
        "SELECT id, nombre, accion, modo, total, procesadas, ok_count, err_count, estado, resumen,
                es_inmediato, programado_en, iniciado_en, terminado_en, creado_en,
                (err_ids IS NOT NULL AND err_ids <> '[]' AND err_ids <> '') AS tiene_errores,
                usuario_nombre
         FROM despliegue_programacion
         WHERE es_inmediato = 1 OR estado IN ('en_proceso', 'hecho', 'error')
         ORDER BY COALESCE(iniciado_en, creado_en) DESC, id DESC
         LIMIT " . (int) $limite
    );
    $stmt->execute();

    return $stmt->fetchAll();
}

function programacion_reintentar(PDO $db, int $id): ?int
{
    $prog = programacion_obtener($db, $id);
    if (!$prog) {
        return null;
    }
    $ids = json_decode((string) ($prog['err_ids'] ?? ''), true);
    $ids = is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
    if (!$ids) {
        return null;
    }

    $nuevo = programacion_crear($db, [
        'nombre' => 'Reintento · ' . $prog['nombre'],
        'accion' => $prog['accion'],
        'modo' => $prog['modo'],
        'forzar' => (int) $prog['forzar'],
        'cuenta' => $prog['cuenta'],
        'origen' => $prog['origen'],
        'origen_nombre' => $prog['origen_nombre'],
        'ext' => $prog['ext'],
        'destino' => $prog['destino'],
        'sql_texto' => $prog['sql_texto'],
        'ids' => $ids,
        'programado_en' => date('Y-m-d H:i:s'),
        'es_inmediato' => 1,
        'usuario_id' => $prog['usuario_id'],
        'usuario_nombre' => $prog['usuario_nombre'],
    ]);

    return $nuevo;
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
    $errIds = [];
    $detalle = [];
    $avance = $db->prepare('UPDATE despliegue_programacion SET procesadas = ?, ok_count = ?, err_count = ?, detalle = ? WHERE id = ?');

    foreach ($ids as $indice => $id) {
        $t = tienda_obtener($db, (int) $id);
        if (!$t) {
            $err++;
            $errIds[] = (int) $id;
            $detalle[] = ['id' => (int) $id, 'tienda' => 'Tienda #' . (int) $id, 'ip' => '', 'ok' => false, 'mensaje' => 'La tienda ya no existe.', 'salida' => ''];
            $avance->execute([$indice + 1, $ok, $err, json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $prog['id']]);
            continue;
        }
        $r = despliegue_ejecutar_una($db, $t, $job, $gdb, $usuario);
        $bien = !empty($r['ok']);
        if ($bien) {
            $ok++;
        } else {
            $err++;
            $errIds[] = (int) $id;
        }
        $detalle[] = [
            'id' => (int) $id,
            'tienda' => (string) ($t['codigo'] ? $t['codigo'] . ' - ' . $t['nombre'] : $t['nombre']),
            'ip' => (string) ($t['ip'] ?? ''),
            'ok' => $bien,
            'mensaje' => (string) ($r['mensaje'] ?? ($bien ? 'OK' : 'Error')),
            'salida' => (string) ($r['salida'] ?? ''),
        ];
        $avance->execute([$indice + 1, $ok, $err, json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $prog['id']]);
    }

    $estado = $err === 0 ? 'hecho' : ($ok === 0 ? 'error' : 'hecho');
    $resumen = "Completado · $ok correctas · $err con error";
    $db->prepare('UPDATE despliegue_programacion SET estado = ?, ok_count = ?, err_count = ?, err_ids = ?, resumen = ?, terminado_en = NOW() WHERE id = ?')
        ->execute([$estado, $ok, $err, json_encode(array_values($errIds)), $resumen, $prog['id']]);

    if ($err === 0 && !empty($prog['origen']) && is_file($prog['origen'])) {
        @unlink($prog['origen']);
    }
}
