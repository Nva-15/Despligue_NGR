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

function tienda_guardar(PDO $db, array $d): int
{
    $campos = [
        'nombre', 'marca_id', 'sistema_id', 'ip', 'direccion', 'codigo_sap',
        'serie_sunat', 'cod_sunat', 'ho', 'sucursal', 'serie_doc_manuales',
        'cid', 'correo', 'estado', 'mantenimiento_hasta', 'observacion_mantenimiento',
    ];

    if (!empty($d['id'])) {
        $set = implode(', ', array_map(fn ($c) => "$c = ?", $campos));
        $valores = array_map(fn ($c) => $d[$c], $campos);
        $valores[] = $d['id'];
        $db->prepare("UPDATE tiendas SET $set WHERE id = ?")->execute($valores);

        return (int) $d['id'];
    }

    $marcas = implode(', ', $campos);
    $signos = implode(', ', array_fill(0, count($campos), '?'));
    $valores = array_map(fn ($c) => $d[$c], $campos);
    $db->prepare("INSERT INTO tiendas ($marcas) VALUES ($signos)")->execute($valores);

    return (int) $db->lastInsertId();
}

function tienda_eliminar(PDO $db, int $id): void
{
    $db->prepare('DELETE FROM tiendas WHERE id = ?')->execute([$id]);
}
