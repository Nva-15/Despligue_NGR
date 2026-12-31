<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$destino = 'tiendas.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_validar($_POST['csrf'] ?? null)) {
    $id = (int) ($_POST['id'] ?? 0);
    $conexion = $id ? conexion_obtener($db, $id) : null;

    if ($conexion) {
        $destino = 'tienda-form.php?id=' . (int) $conexion['tienda_id'];
        conexion_eliminar($db, $id);
        flash('Conexión eliminada.', 'success');
    }
}

redirigir($destino);
