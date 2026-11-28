-- tkt Mady — esquema de base de datos
-- Se importa sobre una base ya creada (tkt_mady). No crea la base ni hace USE.
-- Contrato: docs/contratos.md § 2.1 y § 12.2 (v2). Compatible con MariaDB 11 y MySQL 8.
-- Charset/collation: utf8mb4 / utf8mb4_unicode_ci. Motor: InnoDB.

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'viewer') NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE config_ia (
    id TINYINT PRIMARY KEY DEFAULT 1,
    api_key VARCHAR(255) NULL,
    modelo VARCHAR(100) DEFAULT 'openai/gpt-oss-20b',
    prompt_sistema TEXT,
    temperatura DECIMAL(3,2) DEFAULT 0.20
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Apariencia global (contrato § 14.2.1). Fila única id=1; la whitelist vive en PHP.
CREATE TABLE config_apariencia (
    id TINYINT NOT NULL PRIMARY KEY DEFAULT 1,
    paleta VARCHAR(20) NOT NULL DEFAULT 'verde',
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    ultima_vez_usado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subtipos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categoria_id INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    UNIQUE KEY uq_subtipo_categoria (categoria_id, nombre),
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE proveedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE canales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prioridades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) UNIQUE NOT NULL,
    color_hex VARCHAR(7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE estados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) UNIQUE NOT NULL,
    orden TINYINT NOT NULL DEFAULT 50,
    es_final TINYINT(1) DEFAULT 0,
    bloquea_edicion TINYINT(1) NOT NULL DEFAULT 0,
    color_hex VARCHAR(7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tickets (
    id VARCHAR(10) PRIMARY KEY,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    cliente_id INT NOT NULL,
    categoria_id INT NOT NULL,
    subtipo_id INT NULL,
    proveedor_id INT NULL,
    canal_id INT NOT NULL,
    prioridad_id INT NOT NULL,
    estado_id INT NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    detalle TEXT,
    fecha_resolucion DATE NULL,
    fecha_cierre_programado DATE NULL,
    fecha_cierre DATE NULL,
    cargado_por_ia TINYINT(1) DEFAULT 0,
    ia_confianza VARCHAR(20) NULL,
    ia_razon VARCHAR(255) NULL,
    creado_por INT NULL,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
    FOREIGN KEY (subtipo_id) REFERENCES subtipos(id) ON DELETE SET NULL,
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE SET NULL,
    FOREIGN KEY (canal_id) REFERENCES canales(id) ON DELETE RESTRICT,
    FOREIGN KEY (prioridad_id) REFERENCES prioridades(id) ON DELETE RESTRICT,
    FOREIGN KEY (estado_id) REFERENCES estados(id) ON DELETE RESTRICT,
    FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    KEY idx_tickets_fecha (fecha),
    KEY idx_tickets_cliente (cliente_id),
    KEY idx_tickets_categoria (categoria_id),
    KEY idx_tickets_prioridad (prioridad_id),
    KEY idx_tickets_estado (estado_id),
    KEY idx_tickets_cierre (estado_id, fecha_cierre_programado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE historial_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id VARCHAR(10),
    usuario_id INT,
    campo_modificado VARCHAR(50),
    valor_anterior TEXT,
    valor_nuevo TEXT,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_historial_ticket (ticket_id),
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_comentarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id VARCHAR(10) NOT NULL,
    usuario_id INT NULL,
    tipo ENUM('comentario','resolucion','cierre_automatico','reapertura')
      NOT NULL DEFAULT 'comentario',
    comentario TEXT NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_comentarios_ticket (ticket_id, creado_en),
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contador_tickets (
    id TINYINT PRIMARY KEY DEFAULT 1,
    ultimo INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
