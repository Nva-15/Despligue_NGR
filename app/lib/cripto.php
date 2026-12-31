<?php

declare(strict_types=1);

function cripto_clave(PDO $db, array $config): string
{
    $fija = $config['app']['clave'] ?? '';
    if (is_string($fija) && strlen($fija) >= 16) {
        return hash('sha256', $fija, true);
    }

    $fila = $db->query("SELECT valor FROM configuracion WHERE clave = 'cripto_clave'")->fetch();
    if ($fila && !empty($fila['valor'])) {
        $clave = base64_decode((string) $fila['valor'], true);
        if ($clave !== false && strlen($clave) === 32) {
            return $clave;
        }
    }

    $clave = random_bytes(32);
    $db->prepare('INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)')
        ->execute(['cripto_clave', base64_encode($clave)]);

    return $clave;
}

function cripto_cifrar(?string $texto, string $clave): ?string
{
    if ($texto === null || $texto === '') {
        return null;
    }

    $iv = random_bytes(12);
    $tag = '';
    $cifrado = openssl_encrypt($texto, 'aes-256-gcm', $clave, OPENSSL_RAW_DATA, $iv, $tag);

    return $cifrado === false ? null : base64_encode($iv . $tag . $cifrado);
}

function cripto_descifrar(?string $blob, string $clave): ?string
{
    if ($blob === null || $blob === '') {
        return null;
    }

    $datos = base64_decode($blob, true);
    if ($datos === false || strlen($datos) < 29) {
        return null;
    }

    $iv = substr($datos, 0, 12);
    $tag = substr($datos, 12, 16);
    $cifrado = substr($datos, 28);
    $texto = openssl_decrypt($cifrado, 'aes-256-gcm', $clave, OPENSSL_RAW_DATA, $iv, $tag);

    return $texto === false ? null : $texto;
}
