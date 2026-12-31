<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_validar($_POST['csrf'] ?? null)) {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id) {
        tienda_eliminar($db, $id);
        flash('Tienda eliminada.', 'success');
    }
}

redirigir('tiendas.php');
