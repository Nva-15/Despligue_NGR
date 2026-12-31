<?php

declare(strict_types=1);

function marcas_todas(PDO $db, bool $soloActivas = false): array
{
    $sql = 'SELECT id, nombre, color, logo, activo FROM marcas';
    if ($soloActivas) {
        $sql .= ' WHERE activo = 1';
    }
    $sql .= ' ORDER BY nombre';

    return $db->query($sql)->fetchAll();
}

function marca_obtener(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, nombre, color, logo, activo FROM marcas WHERE id = ?');
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function marca_guardar(PDO $db, array $d): int
{
    if (!empty($d['id'])) {
        $stmt = $db->prepare('UPDATE marcas SET nombre = ?, color = ?, logo = ?, activo = ? WHERE id = ?');
        $stmt->execute([$d['nombre'], $d['color'], $d['logo'], $d['activo'], $d['id']]);

        return (int) $d['id'];
    }

    $stmt = $db->prepare('INSERT INTO marcas (nombre, color, logo, activo) VALUES (?, ?, ?, ?)');
    $stmt->execute([$d['nombre'], $d['color'], $d['logo'], $d['activo']]);

    return (int) $db->lastInsertId();
}

function marca_eliminar(PDO $db, int $id): void
{
    $db->prepare('DELETE FROM marcas WHERE id = ?')->execute([$id]);
}

function sistemas_todos(PDO $db, bool $soloActivos = false): array
{
    $sql = 'SELECT id, nombre, activo FROM sistemas';
    if ($soloActivos) {
        $sql .= ' WHERE activo = 1';
    }
    $sql .= ' ORDER BY nombre';

    return $db->query($sql)->fetchAll();
}

function sistema_obtener(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, nombre, activo FROM sistemas WHERE id = ?');
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function sistema_guardar(PDO $db, array $d): int
{
    if (!empty($d['id'])) {
        $stmt = $db->prepare('UPDATE sistemas SET nombre = ?, activo = ? WHERE id = ?');
        $stmt->execute([$d['nombre'], $d['activo'], $d['id']]);

        return (int) $d['id'];
    }

    $stmt = $db->prepare('INSERT INTO sistemas (nombre, activo) VALUES (?, ?)');
    $stmt->execute([$d['nombre'], $d['activo']]);

    return (int) $db->lastInsertId();
}

function sistema_eliminar(PDO $db, int $id): void
{
    $db->prepare('DELETE FROM sistemas WHERE id = ?')->execute([$id]);
}

function tiendas_filtro(array $f): array
{
    $where = [];
    $params = [];

    if (!empty($f['q'])) {
        $where[] = '(t.nombre LIKE ? OR t.ip LIKE ? OR t.sucursal LIKE ? OR t.codigo_sap LIKE ?)';
        $like = '%' . $f['q'] . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if (!empty($f['marca'])) {
        $where[] = 't.marca_id = ?';
        $params[] = (int) $f['marca'];
    }
    if (!empty($f['sistema'])) {
        $where[] = 't.sistema_id = ?';
        $params[] = (int) $f['sistema'];
    }
    if (!empty($f['estado'])) {
        $where[] = 't.estado = ?';
        $params[] = $f['estado'];
    }

    $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    return [$sql, $params];
}

function tiendas_contar(PDO $db, array $f): int
{
    [$where, $params] = tiendas_filtro($f);
    $stmt = $db->prepare('SELECT COUNT(*) FROM tiendas t' . $where);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

function tiendas_listar(PDO $db, array $f, int $limit, int $offset): array
{
    [$where, $params] = tiendas_filtro($f);

    $sql = 'SELECT t.*, m.nombre AS marca_nombre, m.color AS marca_color, m.logo AS marca_logo,
                   s.nombre AS sistema_nombre
            FROM tiendas t
            LEFT JOIN marcas m ON m.id = t.marca_id
            LEFT JOIN sistemas s ON s.id = t.sistema_id'
        . $where
        . ' ORDER BY t.nombre LIMIT ' . $limit . ' OFFSET ' . $offset;

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function tienda_obtener(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM tiendas WHERE id = ?');
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function config_todo(PDO $db): array
{
    $datos = [];

    foreach ($db->query('SELECT clave, valor FROM configuracion')->fetchAll() as $fila) {
        $datos[$fila['clave']] = $fila['valor'];
    }

    return $datos;
}

function config_guardar(PDO $db, string $clave, ?string $valor): void
{
    $db->prepare('INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)')
        ->execute([$clave, $valor]);
}

function config_db_obtener(PDO $db, string $claveCripto): array
{
    $c = config_todo($db);

    return [
        'admin_usuario' => $c['deploy_admin_usuario'] ?? '',
        'admin_clave' => !empty($c['deploy_admin_clave']) ? cripto_descifrar($c['deploy_admin_clave'], $claveCripto) : null,
        'tiene_admin' => !empty($c['deploy_admin_clave']),
        'caja_usuario' => $c['deploy_caja_usuario'] ?? '',
        'caja_clave' => !empty($c['deploy_caja_clave']) ? cripto_descifrar($c['deploy_caja_clave'], $claveCripto) : null,
        'tiene_caja' => !empty($c['deploy_caja_clave']),
        'db_motor' => $c['deploy_db_motor'] ?? 'mysql',
        'db_puerto' => $c['deploy_db_puerto'] ?? '',
        'db_nombre' => $c['deploy_db_nombre'] ?? '',
        'db_usuario' => $c['deploy_db_usuario'] ?? '',
        'db_clave' => !empty($c['deploy_db_clave']) ? cripto_descifrar($c['deploy_db_clave'], $claveCripto) : null,
        'tiene_clave' => !empty($c['deploy_db_clave']),
    ];
}

function config_db_guardar(PDO $db, array $d, string $claveCripto): void
{
    config_guardar($db, 'deploy_admin_usuario', $d['admin_usuario'] ?? null);
    config_guardar($db, 'deploy_caja_usuario', $d['caja_usuario'] ?? null);
    config_guardar($db, 'deploy_db_motor', $d['db_motor'] ?? null);
    config_guardar($db, 'deploy_db_puerto', $d['db_puerto'] ?? null);
    config_guardar($db, 'deploy_db_nombre', $d['db_nombre'] ?? null);
    config_guardar($db, 'deploy_db_usuario', $d['db_usuario'] ?? null);

    foreach (['admin_clave' => 'deploy_admin_clave', 'caja_clave' => 'deploy_caja_clave', 'db_clave' => 'deploy_db_clave'] as $campo => $clave) {
        if (array_key_exists($campo, $d) && $d[$campo] !== null) {
            config_guardar($db, $clave, cripto_cifrar((string) $d[$campo], $claveCripto));
        }
    }
}

function config_glpi(PDO $db): array
{
    $c = config_todo($db);
    $glpi = [];

    if (array_key_exists('glpi_activo', $c)) {
        $glpi['activo'] = $c['glpi_activo'] === '1';
    }
    foreach (['glpi_url' => 'url', 'glpi_app_token' => 'app_token', 'glpi_user_token' => 'user_token'] as $clave => $campo) {
        if (isset($c[$clave]) && $c[$clave] !== '') {
            $glpi[$campo] = $c[$clave];
        }
    }

    return $glpi;
}

function tienda_con_nombres(PDO $db, int $id): ?array
{
    $stmt = $db->prepare(
        'SELECT t.*, m.nombre AS marca_nombre, m.color AS marca_color, m.logo AS marca_logo,
                s.nombre AS sistema_nombre
         FROM tiendas t
         LEFT JOIN marcas m ON m.id = t.marca_id
         LEFT JOIN sistemas s ON s.id = t.sistema_id
         WHERE t.id = ?'
    );
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function tienda_guardar(PDO $db, array $d): int
{
    $campos = [
        'nombre', 'marca_id', 'sistema_id', 'ip', 'direccion', 'codigo_sap',
        'serie_sunat', 'cod_sunat', 'ho', 'sucursal', 'serie_doc_manuales',
        'licencia_pixel', 'correo', 'estado', 'mantenimiento_hasta', 'observacion_mantenimiento',
    ];

    if (!empty($d['id'])) {
        $set = implode(', ', array_map(fn ($c) => "$c = ?", $campos));
        $valores = array_map(fn ($c) => $d[$c] ?? null, $campos);
        $valores[] = $d['id'];
        $db->prepare("UPDATE tiendas SET $set WHERE id = ?")->execute($valores);

        return (int) $d['id'];
    }

    $marcas = implode(', ', $campos);
    $signos = implode(', ', array_fill(0, count($campos), '?'));
    $valores = array_map(fn ($c) => $d[$c] ?? null, $campos);
    $db->prepare("INSERT INTO tiendas ($marcas) VALUES ($signos)")->execute($valores);

    return (int) $db->lastInsertId();
}

function tienda_eliminar(PDO $db, int $id): void
{
    $db->prepare('DELETE FROM tiendas WHERE id = ?')->execute([$id]);
}

function credenciales_obtener(PDO $db, int $tiendaId): array
{
    $stmt = $db->prepare('SELECT * FROM tienda_credenciales WHERE tienda_id = ?');
    $stmt->execute([$tiendaId]);

    return $stmt->fetch() ?: [];
}

function credenciales_guardar(PDO $db, int $tiendaId, array $d, string $clave): void
{
    $actual = credenciales_obtener($db, $tiendaId);

    $resolver = function (string $campo) use ($d, $actual, $clave): ?string {
        if (!array_key_exists($campo, $d) || $d[$campo] === null) {
            return $actual[$campo] ?? null;
        }

        return cripto_cifrar((string) $d[$campo], $clave);
    };

    $fila = [
        'tienda_id' => $tiendaId,
        'usuario_admin' => $d['usuario_admin'] ?? null,
        'clave_admin' => $resolver('clave_admin'),
        'usuario_caja' => $d['usuario_caja'] ?? null,
        'clave_caja' => $resolver('clave_caja'),
        'db_motor' => $d['db_motor'] ?? null,
        'db_host' => $d['db_host'] ?? null,
        'db_puerto' => $d['db_puerto'] ?? null,
        'db_nombre' => $d['db_nombre'] ?? null,
        'db_usuario' => $d['db_usuario'] ?? null,
        'db_clave' => $resolver('db_clave'),
    ];

    $columnas = array_keys($fila);
    $signos = implode(', ', array_fill(0, count($columnas), '?'));
    $set = implode(', ', array_map(fn ($c) => "$c = VALUES($c)", array_slice($columnas, 1)));

    $sql = 'INSERT INTO tienda_credenciales (' . implode(', ', $columnas) . ") VALUES ($signos) ON DUPLICATE KEY UPDATE $set";
    $db->prepare($sql)->execute(array_values($fila));
}

function credenciales_descifradas(array $cred, string $clave): array
{
    return [
        'usuario_admin' => $cred['usuario_admin'] ?? null,
        'clave_admin' => cripto_descifrar($cred['clave_admin'] ?? null, $clave),
        'usuario_caja' => $cred['usuario_caja'] ?? null,
        'clave_caja' => cripto_descifrar($cred['clave_caja'] ?? null, $clave),
        'db_motor' => $cred['db_motor'] ?? null,
        'db_host' => $cred['db_host'] ?? null,
        'db_puerto' => $cred['db_puerto'] ?? null,
        'db_nombre' => $cred['db_nombre'] ?? null,
        'db_usuario' => $cred['db_usuario'] ?? null,
        'db_clave' => cripto_descifrar($cred['db_clave'] ?? null, $clave),
    ];
}

function tiendas_reactivar_vencidas(PDO $db): int
{
    $stmt = $db->query(
        "UPDATE tiendas
         SET estado = 'activo', mantenimiento_hasta = NULL, observacion_mantenimiento = NULL
         WHERE estado = 'mantenimiento'
           AND mantenimiento_hasta IS NOT NULL
           AND mantenimiento_hasta < CURDATE()"
    );

    return $stmt->rowCount();
}

function tienda_cambiar_estado(PDO $db, int $id, string $estado, ?string $hasta, ?string $obs): void
{
    $db->prepare(
        'UPDATE tiendas SET estado = ?, mantenimiento_hasta = ?, observacion_mantenimiento = ? WHERE id = ?'
    )->execute([$estado, $hasta, $obs, $id]);
}

function tiendas_en_mantenimiento(PDO $db): array
{
    return $db->query(
        "SELECT t.id, t.nombre, t.mantenimiento_hasta, t.observacion_mantenimiento,
                m.nombre AS marca_nombre, m.color AS marca_color
         FROM tiendas t
         LEFT JOIN marcas m ON m.id = t.marca_id
         WHERE t.estado = 'mantenimiento'
         ORDER BY t.mantenimiento_hasta IS NULL, t.mantenimiento_hasta"
    )->fetchAll();
}

function proveedores_todos(PDO $db, bool $soloActivos = false): array
{
    $sql = 'SELECT id, nombre, activo FROM proveedores';
    if ($soloActivos) {
        $sql .= ' WHERE activo = 1';
    }

    return $db->query($sql . ' ORDER BY nombre')->fetchAll();
}

function proveedor_obtener(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, nombre, activo FROM proveedores WHERE id = ?');
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function proveedor_guardar(PDO $db, array $d): int
{
    if (!empty($d['id'])) {
        $db->prepare('UPDATE proveedores SET nombre = ?, activo = ? WHERE id = ?')
            ->execute([$d['nombre'], $d['activo'], $d['id']]);

        return (int) $d['id'];
    }

    $db->prepare('INSERT INTO proveedores (nombre, activo) VALUES (?, ?)')
        ->execute([$d['nombre'], $d['activo']]);

    return (int) $db->lastInsertId();
}

function proveedor_eliminar(PDO $db, int $id): void
{
    $db->prepare('DELETE FROM proveedores WHERE id = ?')->execute([$id]);
}

function tipos_conexion_todos(PDO $db, bool $soloActivos = false): array
{
    $sql = 'SELECT id, nombre, usa_chip, activo FROM tipos_conexion';
    if ($soloActivos) {
        $sql .= ' WHERE activo = 1';
    }

    return $db->query($sql . ' ORDER BY nombre')->fetchAll();
}

function tipo_conexion_obtener(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, nombre, usa_chip, activo FROM tipos_conexion WHERE id = ?');
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function tipo_conexion_guardar(PDO $db, array $d): int
{
    if (!empty($d['id'])) {
        $db->prepare('UPDATE tipos_conexion SET nombre = ?, usa_chip = ?, activo = ? WHERE id = ?')
            ->execute([$d['nombre'], $d['usa_chip'], $d['activo'], $d['id']]);

        return (int) $d['id'];
    }

    $db->prepare('INSERT INTO tipos_conexion (nombre, usa_chip, activo) VALUES (?, ?, ?)')
        ->execute([$d['nombre'], $d['usa_chip'], $d['activo']]);

    return (int) $db->lastInsertId();
}

function tipo_conexion_eliminar(PDO $db, int $id): void
{
    $db->prepare('DELETE FROM tipos_conexion WHERE id = ?')->execute([$id]);
}

function conexiones_por_tienda(PDO $db, int $tiendaId): array
{
    $stmt = $db->prepare(
        'SELECT c.*, p.nombre AS proveedor_nombre, tc.nombre AS tipo_nombre, tc.usa_chip
         FROM conexiones c
         LEFT JOIN proveedores p ON p.id = c.proveedor_id
         LEFT JOIN tipos_conexion tc ON tc.id = c.tipo_id
         WHERE c.tienda_id = ?
         ORDER BY c.id'
    );
    $stmt->execute([$tiendaId]);

    return $stmt->fetchAll();
}

function conexion_obtener(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM conexiones WHERE id = ?');
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function conexion_guardar(PDO $db, array $d): int
{
    if (!empty($d['id'])) {
        $db->prepare(
            'UPDATE conexiones SET proveedor_id = ?, tipo_id = ?, cid = ?, numero_chip = ?, activo = ?
             WHERE id = ?'
        )->execute([$d['proveedor_id'], $d['tipo_id'], $d['cid'], $d['numero_chip'], $d['activo'], $d['id']]);

        return (int) $d['id'];
    }

    $db->prepare(
        'INSERT INTO conexiones (tienda_id, proveedor_id, tipo_id, cid, numero_chip, activo)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$d['tienda_id'], $d['proveedor_id'], $d['tipo_id'], $d['cid'], $d['numero_chip'], $d['activo']]);

    return (int) $db->lastInsertId();
}

function conexion_eliminar(PDO $db, int $id): void
{
    $db->prepare('DELETE FROM conexiones WHERE id = ?')->execute([$id]);
}
