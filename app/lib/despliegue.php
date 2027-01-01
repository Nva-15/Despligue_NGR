<?php

declare(strict_types=1);

function despliegue_powershell_bin(): ?string
{
    $esWin = stripos(PHP_OS, 'WIN') === 0;
    $buscar = $esWin ? 'where ' : 'command -v ';

    foreach (['powershell.exe', 'pwsh', 'powershell'] as $bin) {
        $salida = @shell_exec($buscar . $bin . ' 2>&1');
        if (is_string($salida) && trim($salida) !== '' && stripos($salida, 'not found') === false && stripos($salida, 'Could not find') === false) {
            return trim(strtok($salida, "\n"));
        }
    }

    return null;
}

function despliegue_cuenta(string $usuario): string
{
    $usuario = trim($usuario);
    if ($usuario === '') {
        return '';
    }

    return str_contains($usuario, '\\') ? $usuario : '.\\' . $usuario;
}

function despliegue_ps_remoto(string $ip, string $usuario, string $pass, array $accion, int $timeout = 90): array
{
    $bin = despliegue_powershell_bin();
    if ($bin === null) {
        return ['ok' => false, 'salida' => 'PowerShell no está disponible en este servidor. Ejecute el portal en el servidor Windows con WinRM configurado.'];
    }

    if (trim($ip) === '') {
        return ['ok' => false, 'salida' => 'La tienda no tiene IP configurada.'];
    }
    if (trim($usuario) === '' || $pass === '') {
        return ['ok' => false, 'salida' => 'Faltan el usuario o la clave de esta cuenta en la ficha de la tienda.'];
    }

    $base = "\$ErrorActionPreference='Stop'\n"
        . "try {\n"
        . "  \$sec = ConvertTo-SecureString \$env:DEPLOY_PWD -AsPlainText -Force\n"
        . "  \$cred = New-Object System.Management.Automation.PSCredential(\$env:DEPLOY_USER, \$sec)\n"
        . "  \$s = New-PSSession -ComputerName \$env:DEPLOY_HOST -Credential \$cred -ErrorAction Stop\n";
    $fin = "  Remove-PSSession \$s\n"
        . "} catch { Write-Output (\"ERROR: \" + \$_.Exception.Message); exit 1 }\n";

    $env = [
        'DEPLOY_PWD' => $pass,
        'DEPLOY_USER' => despliegue_cuenta($usuario),
        'DEPLOY_HOST' => $ip,
        'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
        'PATH' => getenv('PATH') ?: '',
    ];

    if (($accion['tipo'] ?? '') === 'copiar') {
        $env['DEPLOY_SRC'] = $accion['origen'];
        $env['DEPLOY_DEST'] = $accion['destino'];
        $cuerpo = "  Copy-Item -Path \$env:DEPLOY_SRC -Destination \$env:DEPLOY_DEST -ToSession \$s -Recurse -Force\n"
            . "  Write-Output (\"OK copiado a \" + \$env:DEPLOY_DEST)\n";
    } elseif (($accion['tipo'] ?? '') === 'script') {
        $env['DEPLOY_SCRIPT'] = $accion['archivo'];
        if (($accion['ext'] ?? 'ps1') === 'bat') {
            $cuerpo = "  \$remoto = 'C:\\Windows\\Temp\\ngr_deploy_' + [guid]::NewGuid().ToString('N') + '.bat'\n"
                . "  Copy-Item -Path \$env:DEPLOY_SCRIPT -Destination \$remoto -ToSession \$s -Force\n"
                . "  \$out = Invoke-Command -Session \$s -ScriptBlock { param(\$p) cmd /c \$p; Remove-Item \$p -Force } -ArgumentList \$remoto\n"
                . "  \$out | Out-String | Write-Output\n";
        } else {
            $cuerpo = "  \$out = Invoke-Command -Session \$s -FilePath \$env:DEPLOY_SCRIPT\n"
                . "  \$out | Out-String | Write-Output\n";
        }
    } else {
        return ['ok' => false, 'salida' => 'Acción no válida.'];
    }

    $script = $base . $cuerpo . $fin;
    $runner = tempnam(sys_get_temp_dir(), 'ngrps_');
    if ($runner === false) {
        return ['ok' => false, 'salida' => 'No se pudo crear el script temporal.'];
    }
    $runnerPs = $runner . '.ps1';
    rename($runner, $runnerPs);
    file_put_contents($runnerPs, $script);

    $desc = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $cmd = [$bin, '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', $runnerPs];
    $proc = proc_open($cmd, $desc, $pipes, null, $env);

    if (!is_resource($proc)) {
        @unlink($runnerPs);
        return ['ok' => false, 'salida' => 'No se pudo iniciar PowerShell.'];
    }

    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $salida = '';
    $limite = microtime(true) + $timeout;

    while (true) {
        $salida .= (string) stream_get_contents($pipes[1]);
        $salida .= (string) stream_get_contents($pipes[2]);
        $estado = proc_get_status($proc);
        if (!$estado['running']) {
            break;
        }
        if (microtime(true) > $limite) {
            proc_terminate($proc);
            $salida .= "\nERROR: tiempo de espera agotado ({$timeout}s).";
            break;
        }
        usleep(150000);
    }

    $salida .= (string) stream_get_contents($pipes[1]);
    $salida .= (string) stream_get_contents($pipes[2]);
    foreach ($pipes as $p) {
        if (is_resource($p)) {
            fclose($p);
        }
    }
    $codigo = proc_close($proc);
    @unlink($runnerPs);

    $ok = $codigo === 0 && stripos($salida, 'ERROR:') === false;

    return ['ok' => $ok, 'salida' => trim($salida) !== '' ? trim($salida) : ($ok ? 'OK' : 'Sin salida.')];
}

function despliegue_sql(array $cred, string $ipFallback, string $sql, int $limite = 500): array
{
    $motor = $cred['db_motor'] ?: 'mysql';
    $host = $cred['db_host'] ?: $ipFallback;
    $puertoDef = ['mysql' => 3306, 'pgsql' => 5432, 'sqlsrv' => 1433, 'firebird' => 3050];
    $puerto = (int) ($cred['db_puerto'] ?: ($puertoDef[$motor] ?? 3306));
    $nombre = (string) ($cred['db_nombre'] ?? '');
    $usuario = (string) ($cred['db_usuario'] ?? '');
    $clave = (string) ($cred['db_clave'] ?? '');

    if ($host === '' || $usuario === '') {
        return ['ok' => false, 'mensaje' => 'Faltan datos de conexión a la base de datos (host o usuario) en la ficha.'];
    }

    switch ($motor) {
        case 'sqlsrv':
            $dsn = "sqlsrv:Server=$host,$puerto;Database=$nombre";
            break;
        case 'pgsql':
            $dsn = "pgsql:host=$host;port=$puerto;dbname=$nombre";
            break;
        case 'firebird':
            $dsn = "firebird:dbname=$host/$puerto:$nombre";
            break;
        default:
            $dsn = "mysql:host=$host;port=$puerto;dbname=$nombre;charset=utf8mb4";
    }

    if (!in_array(explode(':', $dsn)[0], PDO::getAvailableDrivers(), true)) {
        return ['ok' => false, 'mensaje' => "El servidor no tiene instalado el driver PDO para \"$motor\"."];
    }

    try {
        $pdo = new PDO($dsn, $usuario, $clave, [PDO::ATTR_TIMEOUT => 8, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $stmt = $pdo->query($sql);

        if ($stmt->columnCount() > 0) {
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $total = count($filas);
            if ($total > $limite) {
                $filas = array_slice($filas, 0, $limite);
            }

            return ['ok' => true, 'columnas' => $filas ? array_keys($filas[0]) : [], 'filas' => $filas, 'mensaje' => $total . ' fila(s)' . ($total > $limite ? " (se muestran $limite)" : '')];
        }

        return ['ok' => true, 'columnas' => [], 'filas' => [], 'mensaje' => $stmt->rowCount() . ' fila(s) afectada(s)'];
    } catch (Throwable $e) {
        return ['ok' => false, 'mensaje' => $e->getMessage()];
    }
}

function despliegue_ejecutar_una(PDO $db, array $t, array $job, array $gdb, ?array $usuarioSesion): array
{
    $accion = $job['tipo'];

    if ($accion === 'sql') {
        $sql = (string) $job['sql'];
        $efectiva = [
            'db_motor' => $gdb['db_motor'],
            'db_host' => $t['ip'],
            'db_puerto' => $gdb['db_puerto'],
            'db_nombre' => $gdb['db_nombre'],
            'db_usuario' => $gdb['db_usuario'],
            'db_clave' => $gdb['db_clave'],
        ];
        $r = despliegue_sql($efectiva, (string) $t['ip'], $sql);
        despliegue_registrar($db, $usuarioSesion, $t, 'sql', null, $sql, $r['ok'], $r['mensaje']);

        return ['tienda' => $t['nombre'], 'ip' => (string) $t['ip'], 'ok' => $r['ok'], 'mensaje' => $r['mensaje'], 'columnas' => $r['columnas'] ?? [], 'filas' => $r['filas'] ?? [], 'salida' => $r['mensaje']];
    }

    if ($accion === 'copiar') {
        $acc = ['tipo' => 'copiar', 'origen' => $job['origen'], 'destino' => $job['destino']];
        $detalle = 'Copiar ' . basename((string) $job['origen']) . ' → ' . $job['destino'];
    } else {
        $acc = ['tipo' => 'script', 'archivo' => $job['origen'], 'ext' => $job['ext']];
        $detalle = 'Ejecutar script .' . $job['ext'];
    }

    $cuenta = $job['cuenta'];
    $intentos = $cuenta === 'auto' ? ['admin', 'caja'] : [$cuenta];
    $r = ['ok' => false, 'salida' => 'No hay usuario/clave en los accesos globales.'];
    $usada = null;

    foreach ($intentos as $cta) {
        $usuario = $cta === 'caja' ? $gdb['caja_usuario'] : $gdb['admin_usuario'];
        $pass = $cta === 'caja' ? $gdb['caja_clave'] : $gdb['admin_clave'];
        if (trim((string) $usuario) === '' || (string) $pass === '') {
            continue;
        }
        $usada = $cta;
        $r = despliegue_ps_remoto((string) $t['ip'], (string) $usuario, (string) $pass, $acc);
        if ($r['ok']) {
            break;
        }
    }

    $etq = $cuenta === 'auto' ? ('auto' . ($usada ? '→' . $usada : '')) : $cuenta;
    despliegue_registrar($db, $usuarioSesion, $t, $accion, $etq, $detalle, $r['ok'], $r['salida']);

    return ['tienda' => $t['nombre'], 'ip' => (string) $t['ip'], 'ok' => $r['ok'], 'mensaje' => ($usada ? "cuenta $usada · " : '') . ($r['ok'] ? 'OK' : 'Error'), 'salida' => ($usada ? "[cuenta: $usada]\n" : '') . $r['salida']];
}

function despliegue_registrar(PDO $db, ?array $usuario, array $tienda, string $accion, ?string $cuenta, string $detalle, bool $ok, string $salida): void
{
    $db->prepare(
        'INSERT INTO despliegue_log (usuario_id, usuario_nombre, tienda_id, tienda_nombre, accion, cuenta, detalle, resultado, salida)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $usuario['id'] ?? null,
        $usuario['nombre'] ?? ($usuario['usuario'] ?? null),
        $tienda['id'] ?? null,
        $tienda['nombre'] ?? null,
        $accion,
        $cuenta,
        mb_substr($detalle, 0, 2000),
        $ok ? 'ok' : 'error',
        mb_substr($salida, 0, 60000),
    ]);
}

function despliegue_log_listar(PDO $db, int $limite = 50): array
{
    $stmt = $db->prepare('SELECT * FROM despliegue_log ORDER BY id DESC LIMIT ' . $limite);
    $stmt->execute();

    return $stmt->fetchAll();
}
