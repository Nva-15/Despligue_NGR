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

function programacion_a_job(array $prog): array
{
    $ids = json_decode((string) $prog['tiendas_ids'], true);
    $ids = is_array($ids) ? array_values(array_map('intval', $ids)) : [];

    return [
        'token' => 'prog' . $prog['id'],
        'prog_id' => (int) $prog['id'],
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
}

function programacion_item_guardar(PDO $db, int $progId, int $idx, array $d): void
{
    $stmt = $db->prepare(
        'REPLACE INTO despliegue_tarea_item (prog_id, idx, tienda_id, tienda, ip, ok, mensaje, salida)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $limpiar = static fn (string $s): string => function_exists('mb_scrub') ? mb_scrub($s, 'UTF-8') : (string) @iconv('UTF-8', 'UTF-8//IGNORE', $s);
    $stmt->execute([
        $progId,
        $idx,
        $d['tienda_id'] ?? null,
        mb_substr((string) ($d['tienda'] ?? ''), 0, 160),
        mb_substr((string) ($d['ip'] ?? ''), 0, 60),
        !empty($d['ok']) ? 1 : 0,
        mb_substr($limpiar((string) ($d['mensaje'] ?? '')), 0, 255),
        $limpiar((string) ($d['salida'] ?? '')),
    ]);
}

function programacion_item_listar(PDO $db, int $progId): array
{
    $stmt = $db->prepare('SELECT idx, tienda_id, tienda, ip, ok, mensaje, salida FROM despliegue_tarea_item WHERE prog_id = ? ORDER BY idx ASC');
    $stmt->execute([$progId]);

    return $stmt->fetchAll();
}

function programacion_recalcular(PDO $db, int $progId, int $total): array
{
    $stmt = $db->prepare('SELECT COUNT(*) proc, SUM(ok = 1) ok, SUM(ok = 0) err FROM despliegue_tarea_item WHERE prog_id = ?');
    $stmt->execute([$progId]);
    $c = $stmt->fetch() ?: ['proc' => 0, 'ok' => 0, 'err' => 0];
    $proc = (int) $c['proc'];
    $ok = (int) $c['ok'];
    $err = (int) $c['err'];

    $errIdsStmt = $db->prepare('SELECT tienda_id FROM despliegue_tarea_item WHERE prog_id = ? AND ok = 0 AND tienda_id IS NOT NULL');
    $errIdsStmt->execute([$progId]);
    $errIds = array_values(array_map('intval', $errIdsStmt->fetchAll(PDO::FETCH_COLUMN)));

    $completo = $total > 0 && $proc >= $total;
    $estado = $completo ? ($err === 0 ? 'hecho' : ($ok === 0 ? 'error' : 'hecho')) : 'en_proceso';
    $resumen = $completo ? "Completado · $ok correctas · $err con error" : "En curso · $proc/$total";

    if ($completo) {
        $db->prepare('UPDATE despliegue_programacion SET procesadas = ?, ok_count = ?, err_count = ?, err_ids = ?, estado = ?, resumen = ?, terminado_en = NOW() WHERE id = ? AND estado NOT IN (?, ?)')
            ->execute([$proc, $ok, $err, json_encode($errIds), $estado, $resumen, $progId, 'cancelado', 'hecho']);
    } else {
        $db->prepare("UPDATE despliegue_programacion SET procesadas = ?, ok_count = ?, err_count = ?, err_ids = ?, resumen = ? WHERE id = ? AND estado = 'en_proceso'")
            ->execute([$proc, $ok, $err, json_encode($errIds), $resumen, $progId]);
    }

    return ['procesadas' => $proc, 'ok' => $ok, 'err' => $err, 'estado' => $estado, 'completo' => $completo];
}

function programacion_cancelar_ejecucion(PDO $db, int $progId): bool
{
    $stmt = $db->prepare("UPDATE despliegue_programacion SET estado = 'cancelado', terminado_en = NOW() WHERE id = ? AND estado IN ('pendiente', 'en_proceso')");
    $stmt->execute([$progId]);

    return $stmt->rowCount() > 0;
}

function programacion_ejecutar(PDO $db, array $prog, array $gdb): void
{
    $tomar = $db->prepare("UPDATE despliegue_programacion SET estado = 'en_proceso', iniciado_en = NOW() WHERE id = ? AND estado = 'pendiente'");
    $tomar->execute([$prog['id']]);
    if ($tomar->rowCount() === 0) {
        return;
    }

    $job = programacion_a_job($prog);
    $ids = $job['ids'];
    $total = count($ids);
    $usuario = ['id' => $prog['usuario_id'], 'nombre' => $prog['usuario_nombre']];

    foreach ($ids as $indice => $id) {
        $t = tienda_obtener($db, (int) $id);
        if (!$t) {
            programacion_item_guardar($db, (int) $prog['id'], (int) $indice, ['tienda_id' => (int) $id, 'tienda' => 'Tienda #' . (int) $id, 'ip' => '', 'ok' => false, 'mensaje' => 'La tienda ya no existe.']);
        } else {
            $r = despliegue_ejecutar_una($db, $t, $job, $gdb, $usuario);
            programacion_item_guardar($db, (int) $prog['id'], (int) $indice, [
                'tienda_id' => (int) $id,
                'tienda' => (string) ($t['codigo'] ? $t['codigo'] . ' - ' . $t['nombre'] : $t['nombre']),
                'ip' => (string) ($t['ip'] ?? ''),
                'ok' => !empty($r['ok']),
                'mensaje' => (string) ($r['mensaje'] ?? (!empty($r['ok']) ? 'OK' : 'Error')),
                'salida' => (string) ($r['salida'] ?? ''),
            ]);
        }
        programacion_recalcular($db, (int) $prog['id'], $total);
    }

    $fin = programacion_recalcular($db, (int) $prog['id'], $total);
    if ($fin['err'] === 0 && !empty($prog['origen']) && is_file($prog['origen'])) {
        @unlink($prog['origen']);
    }
}
