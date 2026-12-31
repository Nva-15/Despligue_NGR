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

function glpi_cabeceras(array $cfg, array $extra = []): array
{
    $cab = ['Content-Type: application/json'];

    if (!empty($cfg['app_token'])) {
        $cab[] = 'App-Token: ' . $cfg['app_token'];
    }

    return array_merge($cab, $extra);
}

function glpi_base(string $url): string
{
    $url = rtrim(trim($url), '/');
    $ruta = parse_url($url, PHP_URL_PATH);

    if ($ruta === null || $ruta === '' || $ruta === false) {
        $url .= '/apirest.php';
    }

    return $url;
}

function glpi_error_msg(array $r): string
{
    if (!empty($r['error'])) {
        return $r['error'];
    }

    $cuerpo = $r['cuerpo'];
    $json = is_string($cuerpo) ? json_decode($cuerpo, true) : null;

    if (is_array($json)) {
        $texto = implode(' · ', array_map(fn ($x) => is_scalar($x) ? (string) $x : json_encode($x, JSON_UNESCAPED_UNICODE), $json));

        return 'HTTP ' . $r['codigo'] . '. ' . mb_substr($texto, 0, 220);
    }

    return 'HTTP ' . $r['codigo'] . '. ' . (is_string($cuerpo) ? mb_substr(trim(strip_tags($cuerpo)), 0, 200) : 'Sin respuesta.');
}

function glpi_login(array $cfg, PDO $db, string $usuario, string $clave): ?array
{
    if (empty($cfg['activo']) || empty($cfg['url'])) {
        return null;
    }

    $base = glpi_base($cfg['url']);

    try {
        $inicio = glpi_peticion($base . '/initSession', glpi_cabeceras($cfg, [
            'Authorization: Basic ' . base64_encode($usuario . ':' . $clave),
        ]));

        if (!$inicio || empty($inicio['session_token'])) {
            return null;
        }

        $sesion = $inicio['session_token'];
        $cabeceras = glpi_cabeceras($cfg, ['Session-Token: ' . $sesion]);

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
    $agregar('Configuración', !empty($cfg['activo']) && $urlOk,
        'GLPI ' . (empty($cfg['activo']) ? 'inactivo' : 'activo') . ', URL ' . ($urlOk ? 'definida' : 'falta') . ', App-Token ' . ($tokenOk ? 'definido' : 'no definido (opcional según tu GLPI)') . '.');

    if (!empty($cfg['activo']) === false || !$urlOk) {
        $agregar('Conexión', false, 'Activa GLPI y completa la url en config.php antes de probar.');

        return ['pasos' => $pasos, 'exito' => false];
    }

    $base = glpi_base($cfg['url']);
    $r = glpi_http($base . '/initSession', glpi_cabeceras($cfg, [
        'Authorization: Basic ' . base64_encode($usuario . ':' . $clave),
    ]));

    $inicio = ($r['cuerpo'] !== null && $r['codigo'] < 400) ? json_decode($r['cuerpo'], true) : null;
    $sesion = $inicio['session_token'] ?? null;

    if (!$sesion) {
        $msg = glpi_error_msg($r);
        $agregar('Inicio de sesión (initSession)', false, 'No se obtuvo session_token. ' . $msg);

        return ['pasos' => $pasos, 'exito' => false];
    }

    $agregar('Inicio de sesión (initSession)', true, 'session_token recibido correctamente.');

    $cab = glpi_cabeceras($cfg, ['Session-Token: ' . $sesion]);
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

function glpi_sesion_servicio(array $cfg): array
{
    if (empty($cfg['activo']) || empty($cfg['url'])) {
        return ['sesion' => null, 'error' => 'GLPI inactivo o sin URL en config.php.'];
    }

    if (empty($cfg['user_token'])) {
        return ['sesion' => null, 'error' => 'Falta user_token en config.php.'];
    }

    $base = glpi_base($cfg['url']);
    $r = glpi_http($base . '/initSession', glpi_cabeceras($cfg, ['Authorization: user_token ' . $cfg['user_token']]));
    $ini = ($r['cuerpo'] !== null && $r['codigo'] < 400) ? json_decode($r['cuerpo'], true) : null;

    if (empty($ini['session_token'])) {
        $msg = glpi_error_msg($r);

        return ['sesion' => null, 'error' => $msg];
    }

    return ['sesion' => $ini['session_token'], 'error' => null];
}

function glpi_muestra(array $cfg, string $itemtype, int $limite = 10): array
{
    $s = glpi_sesion_servicio($cfg);

    if (!$s['sesion']) {
        return ['ok' => false, 'error' => $s['error'], 'columnas' => [], 'filas' => []];
    }

    $base = glpi_base($cfg['url']);
    $cab = glpi_cabeceras($cfg, ['Session-Token: ' . $s['sesion']]);
    $url = $base . '/' . rawurlencode($itemtype) . '?range=0-' . max(0, $limite - 1) . '&expand_dropdowns=true';
    $r = glpi_http($url, $cab);
    glpi_peticion($base . '/killSession', $cab);

    if ($r['cuerpo'] === null || $r['codigo'] >= 400) {
        $msg = glpi_error_msg($r);

        return ['ok' => false, 'error' => $msg, 'columnas' => [], 'filas' => []];
    }

    $datos = json_decode($r['cuerpo'], true);

    if (!is_array($datos)) {
        return ['ok' => false, 'error' => 'La respuesta de GLPI no es una lista válida.', 'columnas' => [], 'filas' => []];
    }

    $filas = array_values(array_filter($datos, 'is_array'));
    $columnas = [];

    foreach ($filas as $f) {
        foreach (array_keys($f) as $k) {
            $columnas[$k] = true;
        }
    }

    return ['ok' => true, 'error' => null, 'columnas' => array_keys($columnas), 'filas' => $filas];
}
