<?php

declare(strict_types=1);

function backup_base(): string
{
    return dirname(__DIR__) . '/storage/backups';
}

function backup_token_seguro(string $s): string
{
    $s = preg_replace('/[^A-Za-z0-9_-]+/', '', $s) ?? '';

    return $s !== '' ? $s : 'run';
}

function backup_nombre_seguro(string $s): string
{
    $s = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $s) ?? '';

    return trim($s, '_') ?: 'x';
}

function backup_dir_run(string $token): string
{
    return backup_base() . '/' . backup_token_seguro($token);
}

function backup_tablas_parse(string $texto): array
{
    $partes = preg_split('/[\r\n,;]+/', $texto) ?: [];
    $salida = [];
    foreach ($partes as $p) {
        $p = trim($p);
        if ($p !== '') {
            $salida[] = $p;
        }
    }

    return array_values(array_unique($salida));
}

function backup_conectar(array $cred, string $ipFallback): array
{
    $motor = $cred['db_motor'] ?: 'mysql';
    $host = $cred['db_host'] ?: $ipFallback;
    $puertoDef = ['mysql' => 3306, 'pgsql' => 5432, 'sqlsrv' => 1433, 'firebird' => 3050];
    $puerto = (int) ($cred['db_puerto'] ?: ($puertoDef[$motor] ?? 3306));
    $nombre = (string) ($cred['db_nombre'] ?? '');
    $usuario = (string) ($cred['db_usuario'] ?? '');
    $clave = (string) ($cred['db_clave'] ?? '');

    if ($host === '' || $usuario === '') {
        return ['pdo' => null, 'motor' => $motor, 'error' => 'Faltan datos de conexión a la base de datos (host o usuario) en los accesos globales.'];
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
        return ['pdo' => null, 'motor' => $motor, 'error' => "El servidor no tiene instalado el driver PDO para \"$motor\"."];
    }

    try {
        $pdo = new PDO($dsn, $usuario, $clave, [PDO::ATTR_TIMEOUT => 10, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        return ['pdo' => $pdo, 'motor' => $motor, 'error' => null];
    } catch (Throwable $e) {
        return ['pdo' => null, 'motor' => $motor, 'error' => $e->getMessage()];
    }
}

function backup_volcar_tabla(PDO $pdo, string $motor, string $tabla, string $ruta): array
{
    if (!preg_match('/^[A-Za-z0-9_$]+$/', $tabla)) {
        return ['ok' => false, 'filas' => 0, 'error' => 'nombre de tabla no válido'];
    }

    $fh = @fopen($ruta, 'w');
    if (!$fh) {
        return ['ok' => false, 'filas' => 0, 'error' => 'no se pudo crear el archivo'];
    }

    try {
        $destinoTabla = $motor === 'mysql' ? "`$tabla`" : $tabla;

        fwrite($fh, "-- Backup de datos de la tabla $destinoTabla\n");
        fwrite($fh, "-- Generado: " . date('Y-m-d H:i:s') . "\n");
        fwrite($fh, "-- Restaura SOLO los datos (vacia la tabla y reinserta). No crea ni elimina la tabla.\n\n");

        if ($motor === 'mysql') {
            fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n");
        }
        fwrite($fh, "START TRANSACTION;\n");
        fwrite($fh, "DELETE FROM $destinoTabla;\n");

        $stmt = $pdo->query("SELECT * FROM $destinoTabla");
        $filas = 0;
        $colList = '';
        while (($fila = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            if ($filas === 0) {
                $cols = array_keys($fila);
                $colList = $motor === 'mysql'
                    ? implode(', ', array_map(static fn ($c) => '`' . str_replace('`', '', $c) . '`', $cols))
                    : implode(', ', $cols);
            }
            $vals = [];
            foreach ($fila as $v) {
                if ($v === null) {
                    $vals[] = 'NULL';
                } elseif (is_int($v) || is_float($v)) {
                    $vals[] = (string) $v;
                } else {
                    $vals[] = $pdo->quote((string) $v);
                }
            }
            fwrite($fh, "INSERT INTO $destinoTabla ($colList) VALUES (" . implode(', ', $vals) . ");\n");
            $filas++;
        }

        fwrite($fh, "COMMIT;\n");
        if ($motor === 'mysql') {
            fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        }
        fwrite($fh, "\n-- $filas fila(s)\n");
        fclose($fh);

        return ['ok' => true, 'filas' => $filas, 'error' => null];
    } catch (Throwable $e) {
        if (is_resource($fh)) {
            fclose($fh);
        }
        @unlink($ruta);

        return ['ok' => false, 'filas' => 0, 'error' => $e->getMessage()];
    }
}

function backup_ejecutar(array $cred, string $ip, array $tablas, string $token, string $prefijoTienda, string $carpetaDestino = ''): array
{
    if (!$tablas) {
        return ['ok' => false, 'mensaje' => 'No se indicaron tablas.', 'salida' => 'No se indicaron tablas a respaldar.'];
    }

    $con = backup_conectar($cred, $ip);
    if (!$con['pdo']) {
        return ['ok' => false, 'mensaje' => 'Sin conexión a la BD', 'salida' => $con['error']];
    }

    $dir = backup_dir_run($token);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'mensaje' => 'Error de almacenamiento', 'salida' => 'No se pudo crear la carpeta de backups en el portal.'];
    }

    $carpetaDestino = trim($carpetaDestino);
    $destinoListo = false;
    if ($carpetaDestino !== '') {
        if (!is_dir($carpetaDestino)) {
            @mkdir($carpetaDestino, 0775, true);
        }
        $destinoListo = is_dir($carpetaDestino) && is_writable($carpetaDestino);
    }

    $sello = date('Ymd_Hi');
    $prefijo = backup_nombre_seguro($prefijoTienda);
    $hechas = 0;
    $errores = 0;
    $lineas = [];
    $avisoDestino = '';

    foreach ($tablas as $tabla) {
        $archivo = $dir . '/' . $prefijo . '_' . backup_nombre_seguro($tabla) . '_' . $sello . '.sql';
        $r = backup_volcar_tabla($con['pdo'], $con['motor'], $tabla, $archivo);
        if ($r['ok']) {
            $hechas++;
            $nombre = basename($archivo);
            if ($carpetaDestino !== '' && $destinoListo) {
                $destino = rtrim($carpetaDestino, "/\\") . DIRECTORY_SEPARATOR . $nombre;
                if (@copy($archivo, $destino)) {
                    $lineas[] = "OK   $tabla · {$r['filas']} fila(s) → " . $destino;
                } else {
                    $avisoDestino = $carpetaDestino;
                    $lineas[] = "OK   $tabla · {$r['filas']} fila(s) → " . $nombre . " (no se pudo copiar a la carpeta indicada)";
                }
            } else {
                $lineas[] = "OK   $tabla · {$r['filas']} fila(s) → " . $nombre;
            }
        } else {
            $errores++;
            $lineas[] = "ERROR $tabla · {$r['error']}";
        }
    }

    $ubicacionPortal = realpath($dir) ?: $dir;
    $lineas[] = '';
    if ($carpetaDestino !== '' && $destinoListo && !$avisoDestino) {
        $lineas[] = 'Guardado en: ' . $carpetaDestino;
        $lineas[] = 'Copia de seguridad también en el portal: ' . $ubicacionPortal;
    } elseif ($carpetaDestino !== '' && !$destinoListo) {
        $lineas[] = 'AVISO: la carpeta "' . $carpetaDestino . '" no existe o el portal no puede escribir ahí; los respaldos quedaron solo en el portal.';
        $lineas[] = 'Guardado en: ' . $ubicacionPortal;
    } else {
        $lineas[] = 'Guardado en: ' . $ubicacionPortal;
    }
    $lineas[] = 'También puedes descargarlos desde la tarjeta "Backups de tablas".';

    $ok = $errores === 0 && $hechas > 0;
    $ubicacionBreve = ($carpetaDestino !== '' && $destinoListo && !$avisoDestino) ? $carpetaDestino : $ubicacionPortal;
    $mensaje = "$hechas tabla(s) OK" . ($errores ? " · $errores con error" : '') . ' · guardado en ' . $ubicacionBreve;

    return ['ok' => $ok, 'mensaje' => $mensaje, 'salida' => implode("\n", $lineas)];
}

function backup_runs_listar(): array
{
    $base = backup_base();
    if (!is_dir($base)) {
        return [];
    }
    $runs = [];
    foreach (scandir($base) ?: [] as $d) {
        if ($d === '.' || $d === '..') {
            continue;
        }
        $ruta = $base . '/' . $d;
        if (!is_dir($ruta)) {
            continue;
        }
        $archivos = glob($ruta . '/*.sql') ?: [];
        if (!$archivos) {
            continue;
        }
        $tam = 0;
        foreach ($archivos as $a) {
            $tam += (int) @filesize($a);
        }
        $runs[] = ['token' => $d, 'archivos' => count($archivos), 'tam' => $tam, 'fecha' => @filemtime($ruta) ?: 0];
    }
    usort($runs, static fn ($a, $b) => $b['fecha'] <=> $a['fecha']);

    return $runs;
}

function backup_run_zip(string $token): ?string
{
    $dir = backup_dir_run($token);
    if (!is_dir($dir)) {
        return null;
    }
    $archivos = glob($dir . '/*.sql') ?: [];
    if (!$archivos) {
        return null;
    }
    $bolsa = [];
    foreach ($archivos as $a) {
        $bolsa[basename($a)] = (string) @file_get_contents($a);
    }

    return xlsx_zip_crear($bolsa);
}
