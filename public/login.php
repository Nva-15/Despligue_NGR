<?php

require __DIR__ . '/../app/bootstrap.php';

if (auth_usuario()) {
    redirigir('index.php');
}

if (!hay_admin($db)) {
    redirigir('instalar.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } elseif (auth_login_combinado($config, $db, trim($_POST['usuario'] ?? ''), $_POST['clave'] ?? '')) {
        redirigir('index.php');
    } else {
        $error = 'Usuario o contraseña incorrectos.';
    }
}

require __DIR__ . '/../app/views/login.php';
