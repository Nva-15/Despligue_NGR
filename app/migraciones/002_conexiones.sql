ALTER TABLE tiendas DROP COLUMN IF EXISTS cid;

CREATE TABLE IF NOT EXISTS proveedores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tipos_conexion (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,
    usa_chip TINYINT(1) NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

DROP TABLE IF EXISTS conexiones;

CREATE TABLE conexiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tienda_id INT UNSIGNED NOT NULL,
    proveedor_id INT UNSIGNED NULL,
    tipo_id INT UNSIGNED NULL,
    cid VARCHAR(80) NULL,
    numero_chip VARCHAR(40) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_conexion_tienda FOREIGN KEY (tienda_id) REFERENCES tiendas (id) ON DELETE CASCADE,
    CONSTRAINT fk_conexion_proveedor FOREIGN KEY (proveedor_id) REFERENCES proveedores (id) ON DELETE SET NULL,
    CONSTRAINT fk_conexion_tipo FOREIGN KEY (tipo_id) REFERENCES tipos_conexion (id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO proveedores (nombre) VALUES
    ('Claro'), ('Movistar'), ('Entel'), ('Bitel'), ('Fiberlux'), ('Starlink');

INSERT IGNORE INTO tipos_conexion (nombre, usa_chip) VALUES
    ('Fibra', 0), ('HFC', 0), ('Router 4G', 1), ('Satelital', 1);
