<?php

declare(strict_types=1);

function auth_usuario(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function auth_login(PDO $db, string $usuario, string $clave): bool
{
    $stmt = $db->prepare(
        'SELECT id, usuario, nombre, password_hash, rol, activo
         FROM usuarios WHERE usuario = ? LIMIT 1'
    );
    $stmt->execute([$usuario]);
    $u = $stmt->fetch();

    if (!$u || (int) $u['activo'] !== 1 || !password_verify($clave, $u['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    unset($u['password_hash']);
    $_SESSION['usuario'] = $u;

    return true;
}

function auth_logout(): void
{
    $_SESSION = [];
    session_destroy();
}

function requerir_login(): void
{
    if (!auth_usuario()) {
        redirigir('login.php');
    }
}

function hay_admin(PDO $db): bool
{
    return (bool) $db->query('SELECT 1 FROM usuarios LIMIT 1')->fetchColumn();
}
