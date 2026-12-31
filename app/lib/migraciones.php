<?php

declare(strict_types=1);

function migraciones_sentencias(string $sql): array
{
    $limpio = preg_replace('/^\s*--.*$/m', '', $sql);

    return array_filter(array_map('trim', explode(';', $limpio)), fn ($s) => $s !== '');
}

function migraciones_ejecutar(PDO $db, string $dir): void
{
    $db->exec(
        'CREATE TABLE IF NOT EXISTS migraciones (
            nombre VARCHAR(190) PRIMARY KEY,
            aplicada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB'
    );

    $aplicadas = $db->query('SELECT nombre FROM migraciones')->fetchAll(PDO::FETCH_COLUMN);

    $archivos = glob($dir . '/*.sql') ?: [];
    sort($archivos);

    foreach ($archivos as $archivo) {
        $nombre = basename($archivo);
        if (in_array($nombre, $aplicadas, true)) {
            continue;
        }

        foreach (migraciones_sentencias((string) file_get_contents($archivo)) as $sentencia) {
            $db->exec($sentencia);
        }

        $db->prepare('INSERT INTO migraciones (nombre) VALUES (?)')->execute([$nombre]);
    }
}
