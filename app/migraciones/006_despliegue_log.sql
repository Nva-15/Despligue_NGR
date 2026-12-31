CREATE TABLE IF NOT EXISTS despliegue_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NULL,
    usuario_nombre VARCHAR(120) NULL,
    tienda_id INT UNSIGNED NULL,
    tienda_nombre VARCHAR(120) NULL,
    accion VARCHAR(20) NOT NULL,
    cuenta VARCHAR(20) NULL,
    detalle TEXT NULL,
    resultado ENUM('ok', 'error') NOT NULL DEFAULT 'ok',
    salida MEDIUMTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_fecha (created_at),
    INDEX idx_log_tienda (tienda_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
