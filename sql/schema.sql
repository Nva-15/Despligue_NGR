-- Opcional: el sistema crea la base y las tablas solo al iniciar (migraciones).
-- Este archivo es un volcado completo por si prefiere crearlo a mano en phpMyAdmin.

CREATE DATABASE IF NOT EXISTS despligue_ngr CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE despligue_ngr;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(60) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol VARCHAR(40) NOT NULL DEFAULT 'admin',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS marcas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,
    color VARCHAR(7) NOT NULL DEFAULT '#9B1437',
    logo VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sistemas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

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

CREATE TABLE IF NOT EXISTS tiendas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    marca_id INT UNSIGNED NULL,
    sistema_id INT UNSIGNED NULL,
    ip VARCHAR(45) NULL,
    direccion VARCHAR(255) NULL,
    codigo_sap VARCHAR(40) NULL,
    serie_sunat VARCHAR(40) NULL,
    cod_sunat VARCHAR(40) NULL,
    ho VARCHAR(40) NULL,
    sucursal VARCHAR(80) NULL,
    serie_doc_manuales VARCHAR(80) NULL,
    correo VARCHAR(120) NULL,
    estado ENUM('activo', 'inactivo', 'mantenimiento') NOT NULL DEFAULT 'activo',
    mantenimiento_hasta DATE NULL,
    observacion_mantenimiento TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tienda_marca FOREIGN KEY (marca_id) REFERENCES marcas (id) ON DELETE SET NULL,
    CONSTRAINT fk_tienda_sistema FOREIGN KEY (sistema_id) REFERENCES sistemas (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS conexiones (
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

CREATE TABLE IF NOT EXISTS roles_glpi_map (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    perfil_glpi VARCHAR(80) NOT NULL UNIQUE,
    permisos VARCHAR(255) NOT NULL DEFAULT 'ver',
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

INSERT IGNORE INTO marcas (nombre, color) VALUES
    ('Bembos', '#E2231A'),
    ('China Wok', '#C8102E'),
    ('Don Belisario', '#1B7A3D'),
    ('Popeyes', '#F58220'),
    ('Dunkin', '#E11383'),
    ('Papa John''s', '#0C8A3F');

INSERT IGNORE INTO sistemas (nombre) VALUES ('Pixel'), ('Symphony');

INSERT IGNORE INTO proveedores (nombre) VALUES
    ('Claro'), ('Movistar'), ('Entel'), ('Bitel'), ('Fiberlux'), ('Starlink');

INSERT IGNORE INTO tipos_conexion (nombre, usa_chip) VALUES
    ('Fibra', 0), ('HFC', 0), ('Router 4G', 1), ('Satelital', 1);

INSERT IGNORE INTO roles_glpi_map (perfil_glpi, permisos) VALUES
    ('Super-Admin', 'admin'),
    ('Admin', 'admin'),
    ('N2_Sop', 'ver'),
    ('N1_Help', 'ver'),
    ('Basico', 'ninguno');
