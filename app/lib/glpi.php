<?php

declare(strict_types=1);

function glpi_http(string $url, array $cabeceras): array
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
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $cuerpo === false ? curl_error($ch) : null;
        curl_close($ch);

        return ['codigo' => $codigo, 'cuerpo' => $cuerpo === false ? null : $cuerpo, 'error' => $error];
    }

    $contexto = stream_context_create([
        'http' => ['method' => 'GET', 'header' => implode("\r\n", $cabeceras), 'timeout' => 8, 'ignore_errors' => true],
    ]);
    $cuerpo = @file_get_contents($url, false, $contexto);
    $codigo = 0;

    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $codigo = (int) $m[1];
    }

    return ['codigo' => $codigo, 'cuerpo' => $cuerpo === false ? null : $cuerpo, 'error' => $cuerpo === false ? 'No se pudo conectar' : null];
}

function glpi_peticion(string $url, array $cabeceras): ?array
{
    $r = glpi_http($url, $cabeceras);

    if ($r['cuerpo'] === null || $r['codigo'] >= 400) {
        return null;
    }

    $datos = json_decode($r['cuerpo'], true);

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

function glpi_probar(array $cfg, PDO $db, string $usuario, string $clave): array
{
    $pasos = [];
    $agregar = function (string $nombre, bool $ok, string $detalle) use (&$pasos) {
        $pasos[] = ['nombre' => $nombre, 'ok' => $ok, 'detalle' => $detalle];
    };

    $urlOk = !empty($cfg['url']);
    $tokenOk = !empty($cfg['app_token']);
    $agregar('Configuración', !empty($cfg['activo']) && $urlOk && $tokenOk,
        'GLPI ' . (empty($cfg['activo']) ? 'inactivo' : 'activo') . ', URL ' . ($urlOk ? 'definida' : 'falta') . ', App-Token ' . ($tokenOk ? 'definido' : 'falta') . '.');

    if (!$urlOk || !$tokenOk) {
        $agregar('Conexión', false, 'Completa url y app_token en config.php antes de probar.');

        return ['pasos' => $pasos, 'exito' => false];
    }

    $base = rtrim($cfg['url'], '/');
    $r = glpi_http($base . '/initSession', [
        'Content-Type: application/json',
        'App-Token: ' . $cfg['app_token'],
        'Authorization: Basic ' . base64_encode($usuario . ':' . $clave),
    ]);

    $inicio = ($r['cuerpo'] !== null && $r['codigo'] < 400) ? json_decode($r['cuerpo'], true) : null;
    $sesion = $inicio['session_token'] ?? null;

    if (!$sesion) {
        $msg = $r['error'] ?: ('HTTP ' . $r['codigo'] . '. ' . (is_string($r['cuerpo']) ? mb_substr(strip_tags($r['cuerpo']), 0, 160) : 'Sin respuesta.'));
        $agregar('Inicio de sesión (initSession)', false, 'No se obtuvo session_token. ' . $msg);

        return ['pasos' => $pasos, 'exito' => false];
    }

    $agregar('Inicio de sesión (initSession)', true, 'session_token recibido correctamente.');

    $cab = ['Content-Type: application/json', 'App-Token: ' . $cfg['app_token'], 'Session-Token: ' . $sesion];
    $full = glpi_peticion($base . '/getFullSession', $cab);
    glpi_peticion($base . '/killSession', $cab);

    $datos = $full['session'] ?? [];
    $nombre = $datos['glpifriendlyname'] ?? $datos['glpiname'] ?? $usuario;
    $perfil = $datos['glpiactiveprofile']['name'] ?? null;

    if (!$perfil) {
        $agregar('Perfil (getFullSession)', false, 'No se pudo leer el perfil activo del usuario.');

        return ['pasos' => $pasos, 'exito' => false];
    }

    $agregar('Perfil (getFullSession)', true, 'Usuario "' . $nombre . '", perfil activo "' . $perfil . '".');

    $stmt = $db->prepare('SELECT permisos FROM roles_glpi_map WHERE perfil_glpi = ? AND activo = 1');
    $stmt->execute([$perfil]);
    $permisos = $stmt->fetchColumn();

    if ($permisos === false) {
        $agregar('Permiso asignado', false, 'El perfil "' . $perfil . '" no está en la tabla roles_glpi_map. Agrégalo para permitir el acceso.');

        return ['pasos' => $pasos, 'exito' => false];
    }

    if ($permisos === 'ninguno') {
        $agregar('Permiso asignado', false, 'El perfil "' . $perfil . '" está mapeado a "sin acceso".');

        return ['pasos' => $pasos, 'exito' => false];
    }

    $agregar('Permiso asignado', true, 'El perfil "' . $perfil . '" entra como "' . ($permisos === 'admin' ? 'edición total' : 'solo ver') . '".');

    return ['pasos' => $pasos, 'exito' => true];
}
