<?php

declare(strict_types=1);

function db_opciones(): array
{
    return [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
}

function db_conectar(array $cfg): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['name'],
        $cfg['charset']
    );

    return new PDO($dsn, $cfg['user'], $cfg['pass'], db_opciones());
}

function db_conectar_servidor(array $cfg): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);

    return new PDO($dsn, $cfg['user'], $cfg['pass'], db_opciones());
}
