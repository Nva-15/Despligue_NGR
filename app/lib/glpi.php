<?php

declare(strict_types=1);

function glpi_http(string $url, array $cabeceras, string $metodo = 'GET', ?string $cuerpoEnvio = null): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $cabeceras,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST => $metodo,
        ]);
        if ($cuerpoEnvio !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpoEnvio);
        }
        $cuerpo = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $cuerpo === false ? curl_error($ch) : null;
        curl_close($ch);

        return ['codigo' => $codigo, 'cuerpo' => $cuerpo === false ? null : $cuerpo, 'error' => $error];
    }

    $opciones = ['method' => $metodo, 'header' => implode("\r\n", $cabeceras), 'timeout' => 8, 'ignore_errors' => true];
    if ($cuerpoEnvio !== null) {
        $opciones['content'] = $cuerpoEnvio;
    }
    $contexto = stream_context_create(['http' => $opciones]);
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

function glpi_pista(?string $msg): ?string
{
    $m = strtoupper((string) $msg);

    if (str_contains($m, 'USER_TOKEN')) {
        return 'El User-Token no es válido o quedó uno viejo guardado. Cópialo de GLPI (tu avatar → Preferencias → "Claves de acceso remoto" → token de API; usa Regenerar si hace falta) y pégalo en Acceso GLPI → User-Token.';
    }

    if (str_contains($m, 'APP_TOKEN')) {
        return 'El App-Token no corresponde a un cliente API válido. Revísalo en GLPI: Configuración → General → API → cliente API.';
    }

    if (str_contains($m, 'LOGIN_WITH_CREDENTIAL') || str_contains($m, 'LOGIN_PARAMETERS')) {
        return 'Revisa el usuario y la contraseña, o habilita el ingreso por credenciales en GLPI: Configuración → General → API.';
    }

    if (str_contains($m, 'IP')) {
        return 'El cliente API podría tener restricción por rango de IP. Agrega la IP de este equipo en GLPI: Configuración → General → API.';
    }

    return null;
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

function glpi_perfiles(array $datos): array
{
    $nombres = [];

    if (!empty($datos['glpiprofiles']) && is_array($datos['glpiprofiles'])) {
        foreach ($datos['glpiprofiles'] as $perfil) {
            if (!empty($perfil['name'])) {
                $nombres[] = $perfil['name'];
            }
        }
    }

    if (!$nombres && !empty($datos['glpiactiveprofile']['name'])) {
        $nombres[] = $datos['glpiactiveprofile']['name'];
    }

    return array_values(array_unique($nombres));
}

function glpi_mejor_perfil(PDO $db, array $nombres): array
{
    if (!$nombres) {
        return [null, null];
    }

    $marcas = implode(',', array_fill(0, count($nombres), '?'));
    $stmt = $db->prepare("SELECT perfil_glpi, permisos FROM roles_glpi_map WHERE activo = 1 AND perfil_glpi IN ($marcas)");
    $stmt->execute($nombres);

    $rango = ['ninguno' => 0, 'ver' => 1, 'admin' => 2];
    $mejor = null;
    $mejorPermiso = null;
    $mejorRango = -1;

    foreach ($stmt->fetchAll() as $fila) {
        $rg = $rango[$fila['permisos']] ?? 0;
        if ($rg > $mejorRango) {
            $mejorRango = $rg;
            $mejor = $fila['perfil_glpi'];
            $mejorPermiso = $fila['permisos'];
        }
    }

    return [$mejor, $mejorPermiso];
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
        $nombres = glpi_perfiles($datos);
    } catch (\Throwable $ex) {
        return null;
    }

    [$perfil, $permisos] = glpi_mejor_perfil($db, $nombres);

    if ($permisos === null || $permisos === 'ninguno') {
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
    $nombres = glpi_perfiles($datos);

    if (!$nombres) {
        $agregar('Perfiles (getFullSession)', false, 'No se pudieron leer los perfiles del usuario.');

        return ['pasos' => $pasos, 'exito' => false];
    }

    $agregar('Perfiles (getFullSession)', true, 'Usuario "' . $nombre . '". Perfiles: ' . implode(', ', $nombres) . '.');

    [$perfil, $permisos] = glpi_mejor_perfil($db, $nombres);

    if ($permisos === null) {
        $agregar('Permiso asignado', false, 'Ninguno de tus perfiles (' . implode(', ', $nombres) . ') está en roles_glpi_map. Agrégalos para permitir el acceso.');

        return ['pasos' => $pasos, 'exito' => false];
    }

    if ($permisos === 'ninguno') {
        $agregar('Permiso asignado', false, 'Tus perfiles solo mapean a "sin acceso".');

        return ['pasos' => $pasos, 'exito' => false];
    }

    $agregar('Permiso asignado', true, 'Se usa el perfil de mayor permiso: "' . $perfil . '" → ' . ($permisos === 'admin' ? 'edición total' : 'solo ver') . '.');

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

function glpi_explorar(array $cfg, array $itemtypes): array
{
    $s = glpi_sesion_servicio($cfg);

    if (!$s['sesion']) {
        return ['ok' => false, 'error' => $s['error'], 'items' => []];
    }

    $base = glpi_base($cfg['url']);
    $cab = glpi_cabeceras($cfg, ['Session-Token: ' . $s['sesion']]);
    glpi_http($base . '/changeActiveEntities', $cab, 'POST', json_encode(['entities_id' => 0, 'is_recursive' => true]));

    $items = [];

    foreach ($itemtypes as $it) {
        $r = glpi_http($base . '/' . rawurlencode($it) . '?range=0-0&is_recursive=true', $cab);

        if ($r['codigo'] >= 400) {
            $items[] = ['itemtype' => $it, 'estado' => 'error', 'detalle' => glpi_error_msg($r)];
            continue;
        }

        $datos = is_string($r['cuerpo']) ? json_decode($r['cuerpo'], true) : null;
        $tiene = is_array($datos) && count(array_filter($datos, 'is_array')) > 0;
        $items[] = ['itemtype' => $it, 'estado' => $tiene ? 'con datos' : 'vacío', 'detalle' => ''];
    }

    glpi_peticion($base . '/killSession', $cab);

    return ['ok' => true, 'error' => null, 'items' => $items];
}

function glpi_usuarios_de_grupos(array $cfg, array $gruposIds): array
{
    $s = glpi_sesion_servicio($cfg);

    if (!$s['sesion']) {
        return ['ok' => false, 'error' => $s['error'], 'filas' => []];
    }

    $base = glpi_base($cfg['url']);
    $cab = glpi_cabeceras($cfg, ['Session-Token: ' . $s['sesion']]);
    glpi_http($base . '/changeActiveEntities', $cab, 'POST', json_encode(['entities_id' => 0, 'is_recursive' => true]));

    $leer = function (string $itemtype) use ($base, $cab): ?array {
        $r = glpi_http($base . '/' . $itemtype . '?range=0-9999&is_recursive=true', $cab);

        if ($r['cuerpo'] === null || $r['codigo'] >= 400) {
            return null;
        }

        $d = json_decode($r['cuerpo'], true);

        return is_array($d) ? array_values(array_filter($d, 'is_array')) : [];
    };

    $grupos = $leer('Group');
    $usuarios = $leer('User');
    $correos = $leer('UserEmail');
    $relacion = $leer('Group_User');
    glpi_peticion($base . '/killSession', $cab);

    if ($relacion === null || $usuarios === null) {
        return ['ok' => false, 'error' => 'No se pudieron leer los usuarios o sus grupos en GLPI.', 'filas' => []];
    }

    $nombreGrupo = [];
    foreach ($grupos ?: [] as $g) {
        $nombreGrupo[(int) ($g['id'] ?? 0)] = trim((string) ($g['completename'] ?? $g['name'] ?? ''));
    }

    $datoUsuario = [];
    foreach ($usuarios as $u) {
        $id = (int) ($u['id'] ?? 0);
        $nombre = trim(trim((string) ($u['realname'] ?? '')) . ' ' . trim((string) ($u['firstname'] ?? '')));
        if ($nombre === '') {
            $nombre = trim((string) ($u['name'] ?? ''));
        }
        $datoUsuario[$id] = ['nombre' => $nombre, 'login' => trim((string) ($u['name'] ?? '')), 'telefono' => trim((string) ($u['phone'] ?? ''))];
    }

    $correoUsuario = [];
    foreach ($correos ?: [] as $c) {
        $uid = (int) ($c['users_id'] ?? 0);
        $mail = trim((string) ($c['email'] ?? ''));
        if ($mail === '') {
            continue;
        }
        if (!isset($correoUsuario[$uid]) || !empty($c['is_default'])) {
            $correoUsuario[$uid] = $mail;
        }
    }

    $filtro = array_flip(array_map('intval', $gruposIds));
    $filas = [];
    foreach ($relacion as $rel) {
        $gid = (int) ($rel['groups_id'] ?? 0);
        $uid = (int) ($rel['users_id'] ?? 0);

        if ($gruposIds && !isset($filtro[$gid])) {
            continue;
        }
        if (!isset($datoUsuario[$uid])) {
            continue;
        }

        $filas[] = [
            'usuario_id' => $uid,
            'grupo_id' => $gid,
            'usuario' => $datoUsuario[$uid]['nombre'],
            'login' => $datoUsuario[$uid]['login'],
            'grupo' => $nombreGrupo[$gid] ?? ('#' . $gid),
            'correo' => $correoUsuario[$uid] ?? '',
            'telefono' => $datoUsuario[$uid]['telefono'],
        ];
    }

    usort($filas, fn ($a, $b) => strcasecmp($a['grupo'] . $a['usuario'], $b['grupo'] . $b['usuario']));

    return ['ok' => true, 'error' => null, 'filas' => $filas];
}

function glpi_grupos(array $cfg): array
{
    $s = glpi_sesion_servicio($cfg);

    if (!$s['sesion']) {
        return ['ok' => false, 'error' => $s['error'], 'grupos' => []];
    }

    $base = glpi_base($cfg['url']);
    $cab = glpi_cabeceras($cfg, ['Session-Token: ' . $s['sesion']]);
    glpi_http($base . '/changeActiveEntities', $cab, 'POST', json_encode(['entities_id' => 0, 'is_recursive' => true]));
    $r = glpi_http($base . '/Group?range=0-499&is_recursive=true&expand_dropdowns=true', $cab);
    glpi_peticion($base . '/killSession', $cab);

    if ($r['cuerpo'] === null || $r['codigo'] >= 400) {
        return ['ok' => false, 'error' => glpi_error_msg($r), 'grupos' => []];
    }

    $datos = json_decode($r['cuerpo'], true);

    if (!is_array($datos)) {
        return ['ok' => false, 'error' => 'La respuesta de GLPI no es una lista válida.', 'grupos' => []];
    }

    $grupos = [];

    foreach ($datos as $g) {
        if (!is_array($g)) {
            continue;
        }

        $nombre = trim((string) ($g['completename'] ?? $g['name'] ?? ''));

        if ($nombre === '') {
            continue;
        }

        $grupos[] = ['id' => (int) ($g['id'] ?? 0), 'nombre' => $nombre];
    }

    usort($grupos, fn ($a, $b) => strcasecmp($a['nombre'], $b['nombre']));

    return ['ok' => true, 'error' => null, 'grupos' => $grupos];
}

function glpi_muestra(array $cfg, string $itemtype, int $limite = 10): array
{
    $s = glpi_sesion_servicio($cfg);

    if (!$s['sesion']) {
        return ['ok' => false, 'error' => $s['error'], 'columnas' => [], 'filas' => []];
    }

    $base = glpi_base($cfg['url']);
    $cab = glpi_cabeceras($cfg, ['Session-Token: ' . $s['sesion']]);
    glpi_http($base . '/changeActiveEntities', $cab, 'POST', json_encode(['entities_id' => 0, 'is_recursive' => true]));
    $url = $base . '/' . rawurlencode($itemtype) . '?range=0-' . max(0, $limite - 1) . '&expand_dropdowns=true&is_recursive=true';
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
