<?php

declare(strict_types=1);

function glpi_peticion(string $url, array $cabeceras): ?array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $cabeceras,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $cuerpo = curl_exec($ch);
        $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($cuerpo === false || $codigo >= 400) {
            return null;
        }

        $datos = json_decode((string) $cuerpo, true);

        return is_array($datos) ? $datos : null;
    }

    $contexto = stream_context_create([
        'http' => ['method' => 'GET', 'header' => implode("\r\n", $cabeceras), 'timeout' => 8, 'ignore_errors' => true],
    ]);
    $cuerpo = @file_get_contents($url, false, $contexto);

    if ($cuerpo === false) {
        return null;
    }

    $datos = json_decode($cuerpo, true);

    return is_array($datos) ? $datos : null;
}

function glpi_login(array $cfg, PDO $db, string $usuario, string $clave): ?array
{
    if (empty($cfg['activo']) || empty($cfg['url']) || empty($cfg['app_token'])) {
        return null;
    }

    $base = rtrim($cfg['url'], '/');
    $appToken = $cfg['app_token'];

    try {
        $inicio = glpi_peticion($base . '/initSession', [
            'Content-Type: application/json',
            'App-Token: ' . $appToken,
            'Authorization: Basic ' . base64_encode($usuario . ':' . $clave),
        ]);

        if (!$inicio || empty($inicio['session_token'])) {
            return null;
        }

        $sesion = $inicio['session_token'];
        $cabeceras = ['Content-Type: application/json', 'App-Token: ' . $appToken, 'Session-Token: ' . $sesion];

        $full = glpi_peticion($base . '/getFullSession', $cabeceras);
        glpi_peticion($base . '/killSession', $cabeceras);

        $datos = $full['session'] ?? [];
        $nombre = $datos['glpifriendlyname'] ?? $datos['glpiname'] ?? $usuario;
        $perfil = $datos['glpiactiveprofile']['name'] ?? null;
    } catch (\Throwable $ex) {
        return null;
    }

    if (!$perfil) {
        return null;
    }

    $stmt = $db->prepare('SELECT permisos FROM roles_glpi_map WHERE perfil_glpi = ? AND activo = 1');
    $stmt->execute([$perfil]);
    $permisos = $stmt->fetchColumn();

    if ($permisos === false || $permisos === 'ninguno') {
        return null;
    }

    return [
        'usuario' => $usuario,
        'nombre' => $nombre,
        'rol' => $perfil,
        'permisos' => $permisos,
        'origen' => 'glpi',
    ];
}
