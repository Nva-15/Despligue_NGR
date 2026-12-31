<?php

declare(strict_types=1);

function e(?string $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function redirigir(string $destino): never
{
    header('Location: ' . $destino);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_validar(?string $token): bool
{
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function flash(?string $mensaje = null, string $tipo = 'info'): ?array
{
    if ($mensaje !== null) {
        $_SESSION['flash'] = ['mensaje' => $mensaje, 'tipo' => $tipo];
        return null;
    }

    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $f;
}

function fecha_corta(?string $fecha): string
{
    if (empty($fecha) || $fecha === '0000-00-00') {
        return '';
    }

    $ts = strtotime($fecha);

    return $ts ? date('d/m/Y', $ts) : '';
}

function estado_info(string $estado): array
{
    return match ($estado) {
        'inactivo' => ['clase' => 'badge-gray', 'etiqueta' => 'Inactivo', 'icono' => 'bi-slash-circle'],
        'mantenimiento' => ['clase' => 'badge-amber', 'etiqueta' => 'Mantenimiento', 'icono' => 'bi-wrench-adjustable'],
        default => ['clase' => 'badge-green', 'etiqueta' => 'Activo', 'icono' => 'bi-check-circle'],
    };
}

function iniciales(string $nombre): string
{
    $ini = '';

    foreach (preg_split('/\s+/', trim($nombre)) as $parte) {
        if ($parte !== '') {
            $ini .= mb_strtoupper(mb_substr($parte, 0, 1));
        }
        if (mb_strlen($ini) >= 2) {
            break;
        }
    }

    return $ini !== '' ? $ini : 'U';
}
