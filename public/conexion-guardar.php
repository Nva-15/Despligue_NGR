<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$tiendaId = (int) ($_GET['tienda'] ?? 0);
$tienda = $tiendaId ? tienda_obtener($db, $tiendaId) : null;

if (!$tienda) {
    flash('La tienda no existe.', 'warning');
    redirigir('tiendas.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_validar($_POST['csrf'] ?? null)) {
    $tipoId = (int) ($_POST['tipo_id'] ?? 0) ?: null;
    $usaChip = false;

    if ($tipoId) {
        $tipo = tipo_conexion_obtener($db, $tipoId);
        $usaChip = $tipo && (int) $tipo['usa_chip'] === 1;
    }

    $cid = trim($_POST['cid'] ?? '');
    $numeroChip = trim($_POST['numero_chip'] ?? '');

    conexion_guardar($db, [
        'id' => (int) ($_POST['con_id'] ?? 0) ?: null,
        'tienda_id' => $tiendaId,
        'proveedor_id' => (int) ($_POST['proveedor_id'] ?? 0) ?: null,
        'tipo_id' => $tipoId,
        'cid' => $usaChip ? null : ($cid !== '' ? $cid : null),
        'numero_chip' => $usaChip ? ($numeroChip !== '' ? $numeroChip : null) : null,
        'activo' => 1,
    ]);

    flash('Conexión guardada.', 'success');
}

redirigir('tienda-form.php?id=' . $tiendaId);
