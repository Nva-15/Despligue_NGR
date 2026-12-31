CREATE TABLE IF NOT EXISTS tienda_credenciales (
    tienda_id INT UNSIGNED NOT NULL PRIMARY KEY,
    usuario_admin VARCHAR(120) NULL,
    clave_admin TEXT NULL,
    usuario_caja VARCHAR(120) NULL,
    clave_caja TEXT NULL,
    db_motor VARCHAR(20) NULL,
    db_host VARCHAR(120) NULL,
    db_puerto INT UNSIGNED NULL,
    db_nombre VARCHAR(120) NULL,
    db_usuario VARCHAR(120) NULL,
    db_clave TEXT NULL,
    actualizado TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cred_tienda FOREIGN KEY (tienda_id) REFERENCES tiendas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
