<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_login();

header('Content-Type: application/json; charset=utf-8');

$id = (int) ($_GET['id'] ?? 0);
$tienda = $id ? tienda_con_nombres($db, $id) : null;

if (!$tienda) {
    echo json_encode(['ok' => false]);
    exit;
}

$conexiones = array_map(function ($c) {
    return [
        'proveedor' => $c['proveedor_nombre'],
        'tipo' => $c['tipo_nombre'],
        'dato' => (int) $c['usa_chip'] === 1 ? ($c['numero_chip'] ?: '') : ($c['cid'] ?: ''),
        'usa_chip' => (int) $c['usa_chip'],
    ];
}, conexiones_por_tienda($db, $id));

echo json_encode([
    'ok' => true,
    'tienda' => [
        'nombre' => $tienda['nombre'],
        'marca' => $tienda['marca_nombre'],
        'sistema' => $tienda['sistema_nombre'],
        'ip' => $tienda['ip'],
        'direccion' => $tienda['direccion'],
        'correo' => $tienda['correo'],
        'ho' => $tienda['ho'],
        'codigo_sap' => $tienda['codigo_sap'],
        'serie_sunat' => $tienda['serie_sunat'],
        'cod_sunat' => $tienda['cod_sunat'],
        'serie_doc_manuales' => $tienda['serie_doc_manuales'],
        'licencia_pixel' => $tienda['licencia_pixel'],
        'sucursal' => $tienda['sucursal'],
        'estado' => $tienda['estado'],
        'mantenimiento_hasta' => fecha_corta($tienda['mantenimiento_hasta']),
        'observacion' => $tienda['observacion_mantenimiento'],
    ],
    'conexiones' => $conexiones,
]);
