<?php

require __DIR__ . '/../app/bootstrap.php';

if (hay_admin($db)) {
    redirigir('login.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $clave = $_POST['clave'] ?? '';

    if ($nombre === '' || $usuario === '' || strlen($clave) < 6) {
        $error = 'Complete los datos. La contraseña debe tener al menos 6 caracteres.';
    } else {
        $stmt = $db->prepare(
            'INSERT INTO usuarios (usuario, nombre, password_hash, rol, activo)
             VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->execute([$usuario, $nombre, password_hash($clave, PASSWORD_DEFAULT), 'admin']);
        flash('Administrador creado. Ya puede iniciar sesión.', 'success');
        redirigir('login.php');
    }
}

require __DIR__ . '/../app/views/instalar.php';
