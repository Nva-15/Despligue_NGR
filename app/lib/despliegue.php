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
        . "  \$popt = New-PSSessionOption -OpenTimeout 30000 -OperationTimeout 120000 -CancelTimeout 5000\n"
        . "  \$s = New-PSSession -ComputerName \$env:DEPLOY_HOST -Credential \$cred -SessionOption \$popt -ErrorAction Stop\n";
    $fin = "  Remove-PSSession \$s\n"
        . "} catch {\n"
        . "  \$m = \$_.Exception.Message\n"
        . "  \$h = ''\n"
        . "  if (\$m -match 'WinRM|WSMan|cannot connect|no se puede|timeout|Tiempo de espera') { \$h = ' | Sugerencia: la tienda no responde por WinRM. Habilítelo con la acción \"Preparar WinRM\", confirme el puerto 5985 abierto y que la IP esté en TrustedHosts del servidor del portal.' }\n"
        . "  Write-Output ('ERROR: ' + \$m + \$h)\n"
        . "  exit 1\n"
        . "}\n";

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
    } elseif (($accion['tipo'] ?? '') === 'paquete') {
        $env['DEPLOY_SCRIPT'] = $accion['script'];
        $modo = ($accion['modo'] ?? 'winrm') === 'tarea' ? 'tarea' : 'winrm';
        $forzar = (int) ($accion['forzar'] ?? 0);
        $zip = $accion['zip'] ?? null;

        $copiaZip = '';
        if ($zip) {
            $env['DEPLOY_ZIP'] = $zip;
            $copiaZip = "  \$zdir = 'D:\\Despliegues'\n"
                . "  Invoke-Command -Session \$s -ScriptBlock { param(\$d) if (-not (Test-Path \$d)) { New-Item -ItemType Directory -Path \$d -Force | Out-Null } } -ArgumentList \$zdir\n"
                . "  Copy-Item -Path \$env:DEPLOY_ZIP -Destination \$zdir -ToSession \$s -Force\n";
        }

        if ($modo === 'tarea') {
            $env['DEPLOY_ARGS'] = $zip ? ('-Forzar ' . $forzar) : '';
            $cuerpo = $copiaZip
                . "  \$rem = 'C:\\Windows\\Temp\\ngr_run_' + [guid]::NewGuid().ToString('N') + '.ps1'\n"
                . "  Copy-Item -Path \$env:DEPLOY_SCRIPT -Destination \$rem -ToSession \$s -Force\n"
                . "  \$sb = {\n"
                . "    param(\$script, \$args, \$limite)\n"
                . "    \$tn = 'NGR_Despliegue'\n"
                . "    schtasks /Delete /TN \$tn /F 2>\$null | Out-Null\n"
                . "    \$tr = 'powershell -NoProfile -ExecutionPolicy Bypass -File \"' + \$script + '\" ' + \$args\n"
                . "    \$st = (Get-Date).AddMinutes(1).ToString('HH:mm')\n"
                . "    schtasks /Create /TN \$tn /TR \$tr /SC ONCE /ST \$st /RU SYSTEM /RL HIGHEST /F 2>&1 | Out-Null\n"
                . "    schtasks /Run /TN \$tn 2>&1 | Out-Null\n"
                . "    \$fin = (Get-Date).AddSeconds(\$limite)\n"
                . "    \$corriendo = \$true\n"
                . "    while (\$corriendo -and (Get-Date) -lt \$fin) {\n"
                . "      Start-Sleep -Seconds 5\n"
                . "      \$q = (schtasks /Query /TN \$tn /FO LIST /V 2>\$null | Out-String)\n"
                . "      if (\$q -notmatch 'Running' -and \$q -notmatch 'En ejecuci') { \$corriendo = \$false }\n"
                . "    }\n"
                . "    \$log = Get-ChildItem 'C:\\ProgramData\\DespliegueNGR' -Filter '*.log' -ErrorAction SilentlyContinue | Sort-Object LastWriteTime -Descending | Select-Object -First 1\n"
                . "    if (\$log) { \$txt = Get-Content -LiteralPath \$log.FullName -Raw } else { \$txt = '(tarea ejecutada; sin archivo de log)' }\n"
                . "    schtasks /Delete /TN \$tn /F 2>\$null | Out-Null\n"
                . "    Remove-Item -LiteralPath \$script -Force -ErrorAction SilentlyContinue\n"
                . "    if (\$corriendo) { Write-Output 'ERROR: la tarea local no termino dentro del tiempo de espera.' }\n"
                . "    \$txt\n"
                . "  }\n"
                . "  \$out = Invoke-Command -Session \$s -ScriptBlock \$sb -ArgumentList \$rem, \$env:DEPLOY_ARGS, $timeout\n"
                . "  \$out | Out-String | Write-Output\n";
        } else {
            $argsPs = $zip ? " -ArgumentList '', 0, $forzar" : '';
            $cuerpo = $copiaZip
                . "  \$out = Invoke-Command -Session \$s -FilePath \$env:DEPLOY_SCRIPT$argsPs\n"
                . "  \$log = \$null\n"
                . "  try {\n"
                . "    \$s2 = New-PSSession -ComputerName \$env:DEPLOY_HOST -Credential \$cred -SessionOption \$popt -ErrorAction Stop\n"
                . "    \$log = Invoke-Command -Session \$s2 -ScriptBlock { Get-ChildItem 'C:\\ProgramData\\DespliegueNGR' -Filter '*.log' -ErrorAction SilentlyContinue | Sort-Object LastWriteTime -Descending | Select-Object -First 1 | ForEach-Object { Get-Content -LiteralPath \$_.FullName -Raw } }\n"
                . "    Remove-PSSession \$s2\n"
                . "  } catch {}\n"
                . "  if (\$log) { \$log | Write-Output } else { \$out | Out-String | Write-Output }\n";
        }
    } else {
        return ['ok' => false, 'salida' => 'Acción no válida.'];
    }

    $timeoutCorrer = ($accion['tipo'] ?? '') === 'paquete' ? $timeout + 60 : $timeout;

    return despliegue_correr_ps($base . $cuerpo . $fin, $env, $timeoutCorrer);
}

function despliegue_ps_winrm(string $ip, string $usuario, string $pass, int $timeout = 120): array
{
    if (despliegue_powershell_bin() === null) {
        return ['ok' => false, 'salida' => 'PowerShell no está disponible en este servidor. Ejecute el portal en el servidor Windows.'];
    }
    if (trim($ip) === '') {
        return ['ok' => false, 'salida' => 'La tienda no tiene IP configurada.'];
    }
    if (trim($usuario) === '' || $pass === '') {
        return ['ok' => false, 'salida' => 'Faltan el usuario o la clave de administrador en los accesos globales.'];
    }

    $remoto = 'powershell -NoProfile -ExecutionPolicy Bypass -Command "Enable-PSRemoting -Force; '
        . 'New-ItemProperty -Path HKLM:\\SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\Policies\\System -Name LocalAccountTokenFilterPolicy -PropertyType DWord -Value 1 -Force; '
        . 'Set-NetFirewallRule -Name WINRM-HTTP-In-TCP-PUBLIC -RemoteAddress Any -ErrorAction SilentlyContinue"';

    $script = "\$ErrorActionPreference='Stop'\n"
        . "try {\n"
        . "  \$sec = ConvertTo-SecureString \$env:DEPLOY_PWD -AsPlainText -Force\n"
        . "  \$cred = New-Object System.Management.Automation.PSCredential(\$env:DEPLOY_USER, \$sec)\n"
        . "  \$opt = New-CimSessionOption -Protocol Dcom\n"
        . "  \$cs = New-CimSession -ComputerName \$env:DEPLOY_HOST -Credential \$cred -SessionOption \$opt -ErrorAction Stop\n"
        . "  \$r = Invoke-CimMethod -CimSession \$cs -ClassName Win32_Process -MethodName Create -Arguments @{CommandLine=\$env:DEPLOY_CMD} -ErrorAction Stop\n"
        . "  Remove-CimSession \$cs\n"
        . "  if (\$r.ReturnValue -eq 0) { Write-Output ('WinRM habilitado en ' + \$env:DEPLOY_HOST + ' (proceso remoto iniciado).') } else { Write-Output ('ERROR: Win32_Process devolvio codigo ' + \$r.ReturnValue) }\n"
        . "} catch { Write-Output ('ERROR: ' + \$_.Exception.Message); exit 1 }\n";

    $env = [
        'DEPLOY_PWD' => $pass,
        'DEPLOY_USER' => despliegue_cuenta($usuario),
        'DEPLOY_HOST' => $ip,
        'DEPLOY_CMD' => $remoto,
        'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
        'PATH' => getenv('PATH') ?: '',
    ];

    return despliegue_correr_ps($script, $env, $timeout);
}

function despliegue_peek_log(string $ip, string $usuario, string $pass, int $timeout = 25): array
{
    if (despliegue_powershell_bin() === null || trim($ip) === '' || trim($usuario) === '' || (string) $pass === '') {
        return ['ok' => false, 'salida' => ''];
    }

    $script = "\$ErrorActionPreference='Stop'\n"
        . "try {\n"
        . "  \$sec = ConvertTo-SecureString \$env:DEPLOY_PWD -AsPlainText -Force\n"
        . "  \$cred = New-Object System.Management.Automation.PSCredential(\$env:DEPLOY_USER, \$sec)\n"
        . "  \$popt = New-PSSessionOption -OpenTimeout 15000 -OperationTimeout 20000 -CancelTimeout 3000\n"
        . "  \$s = New-PSSession -ComputerName \$env:DEPLOY_HOST -Credential \$cred -SessionOption \$popt -ErrorAction Stop\n"
        . "  \$txt = Invoke-Command -Session \$s -ScriptBlock { Get-ChildItem 'C:\\ProgramData\\DespliegueNGR' -Filter '*.log' -ErrorAction SilentlyContinue | Sort-Object LastWriteTime -Descending | Select-Object -First 1 | ForEach-Object { Get-Content -LiteralPath \$_.FullName -Raw } }\n"
        . "  Remove-PSSession \$s\n"
        . "  if (\$txt) { Write-Output \$txt }\n"
        . "} catch {}\n";

    $env = [
        'DEPLOY_PWD' => $pass,
        'DEPLOY_USER' => despliegue_cuenta($usuario),
        'DEPLOY_HOST' => $ip,
        'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
        'PATH' => getenv('PATH') ?: '',
    ];

    $r = despliegue_correr_ps($script, $env, $timeout);

    return ['ok' => true, 'salida' => stripos($r['salida'], 'ERROR:') === 0 ? '' : $r['salida']];
}

function despliegue_correr_ps(string $script, array $env, int $timeout = 90): array
{
    $bin = despliegue_powershell_bin();
    if ($bin === null) {
        return ['ok' => false, 'salida' => 'PowerShell no está disponible en este servidor.'];
    }

    $runner = tempnam(sys_get_temp_dir(), 'ngrps_');
    if ($runner === false) {
        return ['ok' => false, 'salida' => 'No se pudo crear el script temporal.'];
    }
    $runnerPs = $runner . '.ps1';
    rename($runner, $runnerPs);
    $bom = "\xEF\xBB\xBF";
    $cabecera = "try { [Console]::OutputEncoding = [System.Text.Encoding]::UTF8 } catch {}\n\$OutputEncoding = [System.Text.Encoding]::UTF8\n";
    file_put_contents($runnerPs, $bom . $cabecera . $script);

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

function despliegue_alcanzable(string $ip, int $puerto, float $timeout = 60.0): bool
{
    $ip = trim($ip);
    if ($ip === '' || $puerto <= 0) {
        return false;
    }
    $errno = 0;
    $errstr = '';
    $con = @fsockopen($ip, $puerto, $errno, $errstr, $timeout);
    if ($con) {
        fclose($con);
        return true;
    }
    return false;
}

function despliegue_ejecutar_una(PDO $db, array $t, array $job, array $gdb, ?array $usuarioSesion): array
{
    $accion = $job['tipo'];

    $puertoChk = in_array($accion, ['sql', 'backup'], true)
        ? ((int) ($gdb['db_puerto'] ?? 0) ?: 3306)
        : ($accion === 'winrm' ? 135 : 5985);
    if (!despliegue_alcanzable((string) $t['ip'], $puertoChk)) {
        $msg = 'Sin conexión: el equipo no responde en ' . ($t['ip'] ?: 's/IP') . ':' . $puertoChk . ' (¿apagado, sin red o puerto cerrado?).';
        despliegue_registrar($db, $usuarioSesion, $t, $accion, null, 'Chequeo de conexión', false, $msg);

        return ['tienda' => $t['nombre'], 'ip' => (string) $t['ip'], 'ok' => false, 'mensaje' => 'Sin conexión', 'salida' => $msg];
    }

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

    if ($accion === 'backup') {
        $efectiva = [
            'db_motor' => $gdb['db_motor'],
            'db_host' => $t['ip'],
            'db_puerto' => $gdb['db_puerto'],
            'db_nombre' => $gdb['db_nombre'],
            'db_usuario' => $gdb['db_usuario'],
            'db_clave' => $gdb['db_clave'],
        ];
        $tablas = backup_tablas_parse((string) $job['sql']);
        $r = backup_ejecutar($efectiva, (string) $t['ip'], $tablas, (string) $job['token'], (string) $t['nombre'], (string) ($job['destino'] ?? ''));
        despliegue_registrar($db, $usuarioSesion, $t, 'backup', null, 'Backup de tablas: ' . implode(', ', $tablas), $r['ok'], $r['salida']);

        return ['tienda' => $t['nombre'], 'ip' => (string) $t['ip'], 'ok' => $r['ok'], 'mensaje' => $r['mensaje'], 'salida' => $r['salida']];
    }

    $deployDir = dirname(__DIR__) . '/deploy/';
    $modo = ($job['modo'] ?? 'winrm') === 'tarea' ? 'tarea' : 'winrm';
    $etqModo = $modo === 'tarea' ? 'tarea local' : 'WinRM';
    $timeoutAcc = 90;

    if ($accion === 'copiar') {
        $acc = ['tipo' => 'copiar', 'origen' => $job['origen'], 'destino' => $job['destino']];
        $detalle = 'Copiar ' . basename((string) $job['origen']) . ' → ' . $job['destino'];
    } elseif ($accion === 'winrm') {
        $acc = ['tipo' => 'winrm'];
        $detalle = 'Habilitar WinRM (WMI/DCOM)';
    } elseif ($accion === 'pixelpos') {
        $acc = ['tipo' => 'paquete', 'script' => $deployDir . 'Desplegar_PixelPOS_NGR.ps1', 'modo' => $modo, 'zip' => $job['origen'], 'forzar' => (int) ($job['forzar'] ?? 0)];
        $detalle = 'Desplegar PixelPOS (' . $etqModo . ') · ' . basename((string) $job['origen']);
        $timeoutAcc = 900;
    } elseif ($accion === 'servicios') {
        $acc = ['tipo' => 'paquete', 'script' => $deployDir . 'Reiniciar_Servicios_NGR.ps1', 'modo' => $modo];
        $detalle = 'Reiniciar servicios (' . $etqModo . ')';
        $timeoutAcc = 240;
    } else {
        $acc = ['tipo' => 'script', 'archivo' => $job['origen'], 'ext' => $job['ext']];
        $detalle = 'Ejecutar script .' . $job['ext'];
    }

    $cuenta = in_array($accion, ['winrm', 'pixelpos', 'servicios'], true) ? 'admin' : $job['cuenta'];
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
        $r = $accion === 'winrm'
            ? despliegue_ps_winrm((string) $t['ip'], (string) $usuario, (string) $pass)
            : despliegue_ps_remoto((string) $t['ip'], (string) $usuario, (string) $pass, $acc, $timeoutAcc);
        if ($r['ok']) {
            break;
        }
    }

    $etq = $cuenta === 'auto' ? ('auto' . ($usada ? '→' . $usada : '')) : $cuenta;
    despliegue_registrar($db, $usuarioSesion, $t, $accion, $etq, $detalle, $r['ok'], $r['salida']);

    $mensaje = ($usada ? "cuenta $usada · " : '') . ($r['ok'] ? 'OK' : 'Error');
    if (in_array($accion, ['pixelpos', 'servicios'], true) && preg_match_all('/RESULTADO:\s*(.+)/', (string) $r['salida'], $mm) && !empty($mm[1])) {
        $mensaje = trim((string) end($mm[1]));
    }

    return ['tienda' => $t['nombre'], 'ip' => (string) $t['ip'], 'ok' => $r['ok'], 'mensaje' => $mensaje, 'salida' => ($usada ? "[cuenta: $usada]\n" : '') . $r['salida']];
}

function despliegue_registrar(PDO $db, ?array $usuario, array $tienda, string $accion, ?string $cuenta, string $detalle, bool $ok, string $salida): void
{
    $limpiar = static fn (string $s): string => function_exists('mb_scrub') ? mb_scrub($s, 'UTF-8') : (string) @iconv('UTF-8', 'UTF-8//IGNORE', $s);
    $detalle = $limpiar($detalle);
    $salida = $limpiar($salida);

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
