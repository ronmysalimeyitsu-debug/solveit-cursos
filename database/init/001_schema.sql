-- Esquema completo del módulo de cursos SolveIT (MariaDB 11.4 / utf8mb4 / InnoDB).
-- Se ejecuta automáticamente al crear la base local desde cero.
-- En Hostinger se ejecuta desde phpMyAdmin antes de publicar el código.
-- NOTA: El primer administrador NO se crea desde la web ni aquí con clave fija.
--       Usa el script CLI: php scripts/crear-admin.php correo@ejemplo.com "Nombre"

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  telefono VARCHAR(30) NULL DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('estudiante', 'admin') NOT NULL DEFAULT 'estudiante',
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  email_verificado_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_verificaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email_verificaciones_token_hash (token_hash),
  KEY idx_email_verificaciones_usuario (usuario_id),
  CONSTRAINT fk_email_verificaciones_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_resets_token_hash (token_hash),
  KEY idx_password_resets_usuario (usuario_id),
  CONSTRAINT fk_password_resets_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  accion VARCHAR(40) NOT NULL,
  identificador VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rate_limits_accion_id_time (accion, identificador, attempted_at),
  KEY idx_rate_limits_accion_ip_time (accion, ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_2fa_codigos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  codigo_hash CHAR(64) NOT NULL,
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ip_address VARCHAR(45) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_admin_2fa_usuario (usuario_id, expires_at),
  CONSTRAINT fk_admin_2fa_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cursos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(140) NOT NULL,
  titulo VARCHAR(180) NOT NULL,
  subtitulo VARCHAR(255) NOT NULL,
  descripcion TEXT NOT NULL,
  categoria VARCHAR(80) NOT NULL,
  nivel ENUM('Básico', 'Intermedio', 'Avanzado') NOT NULL DEFAULT 'Básico',
  duracion VARCHAR(60) NOT NULL,
  precio_centavos INT UNSIGNED NOT NULL,
  moneda CHAR(3) NOT NULL DEFAULT 'USD',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  beneficios TEXT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cursos_slug (slug),
  KEY idx_cursos_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curso_modulos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  curso_id INT UNSIGNED NOT NULL,
  orden SMALLINT UNSIGNED NOT NULL,
  titulo VARCHAR(180) NOT NULL,
  resumen TEXT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curso_modulos_curso_orden (curso_id, orden),
  CONSTRAINT fk_curso_modulos_curso
    FOREIGN KEY (curso_id) REFERENCES cursos (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curso_lecciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  modulo_id INT UNSIGNED NOT NULL,
  orden SMALLINT UNSIGNED NOT NULL,
  titulo VARCHAR(180) NOT NULL,
  duracion VARCHAR(40) NOT NULL DEFAULT '12 min',
  video_archivo VARCHAR(255) NULL DEFAULT NULL,
  pdf_titulo VARCHAR(180) NULL DEFAULT NULL,
  pdf_archivo VARCHAR(255) NULL DEFAULT NULL,
  contenido TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curso_lecciones_modulo_orden (modulo_id, orden),
  CONSTRAINT fk_curso_lecciones_modulo
    FOREIGN KEY (modulo_id) REFERENCES curso_modulos (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla única de órdenes para PayPal, Stripe y Binance Pay (USDT).
-- Sin reembolsos. Estados permitidos: pendiente, pagada, vencida, fallida, en_disputa.
CREATE TABLE IF NOT EXISTS ordenes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  referencia VARCHAR(32) NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  curso_id INT UNSIGNED NOT NULL,
  proveedor ENUM('paypal', 'stripe', 'binance') NOT NULL,
  id_externo VARCHAR(128) NOT NULL,
  transaccion_externa_id VARCHAR(128) NULL DEFAULT NULL,
  monto_centavos INT UNSIGNED NOT NULL,
  moneda VARCHAR(10) NOT NULL,
  estado ENUM('pendiente', 'pagada', 'vencida', 'fallida', 'en_disputa') NOT NULL DEFAULT 'pendiente',
  checkout_url VARCHAR(1000) NULL DEFAULT NULL,
  proveedor_estado_raw VARCHAR(64) NULL DEFAULT NULL,
  expires_at DATETIME NULL DEFAULT NULL,
  pagada_at DATETIME NULL DEFAULT NULL,
  disputa_at DATETIME NULL DEFAULT NULL,
  correo_compra_enviado_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ordenes_referencia (referencia),
  UNIQUE KEY uq_ordenes_id_externo (id_externo),
  UNIQUE KEY uq_ordenes_transaccion_externa (proveedor, transaccion_externa_id),
  KEY idx_ordenes_usuario_curso (usuario_id, curso_id),
  KEY idx_ordenes_filtros (estado, proveedor, curso_id, created_at),
  CONSTRAINT fk_ordenes_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_ordenes_curso
    FOREIGN KEY (curso_id) REFERENCES cursos (id)
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inscripciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  curso_id INT UNSIGNED NOT NULL,
  orden_id INT UNSIGNED NULL DEFAULT NULL,
  origen ENUM('compra', 'manual') NOT NULL DEFAULT 'compra',
  estado ENUM('ACTIVA', 'SUSPENDIDA') NOT NULL DEFAULT 'ACTIVA',
  motivo VARCHAR(255) NULL DEFAULT NULL,
  admin_id INT UNSIGNED NULL DEFAULT NULL,
  activada_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  suspendida_at DATETIME NULL DEFAULT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inscripciones_usuario_curso (usuario_id, curso_id),
  KEY idx_inscripciones_orden (orden_id),
  KEY idx_inscripciones_admin (admin_id),
  CONSTRAINT fk_inscripciones_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_inscripciones_curso
    FOREIGN KEY (curso_id) REFERENCES cursos (id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_inscripciones_orden
    FOREIGN KEY (orden_id) REFERENCES ordenes (id)
    ON DELETE SET NULL,
  CONSTRAINT fk_inscripciones_admin
    FOREIGN KEY (admin_id) REFERENCES usuarios (id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_eventos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proveedor ENUM('paypal', 'stripe', 'binance') NOT NULL,
  evento_id VARCHAR(128) NOT NULL,
  tipo_evento VARCHAR(100) NOT NULL,
  recurso_id VARCHAR(128) NULL DEFAULT NULL,
  resultado VARCHAR(140) NOT NULL,
  procesado_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_webhook_proveedor_evento (proveedor, evento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leccion_progreso (
  usuario_id INT UNSIGNED NOT NULL,
  leccion_id INT UNSIGNED NOT NULL,
  completada_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, leccion_id),
  CONSTRAINT fk_leccion_progreso_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
    ON DELETE CASCADE,
  CONSTRAINT fk_leccion_progreso_leccion
    FOREIGN KEY (leccion_id) REFERENCES curso_lecciones (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_auditoria (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id INT UNSIGNED NOT NULL,
  accion VARCHAR(80) NOT NULL,
  entidad VARCHAR(60) NOT NULL,
  entidad_id INT UNSIGNED NULL DEFAULT NULL,
  motivo VARCHAR(255) NULL DEFAULT NULL,
  detalle VARCHAR(500) NULL DEFAULT NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_admin_auditoria_admin (admin_id, created_at),
  KEY idx_admin_auditoria_entidad (entidad, entidad_id),
  CONSTRAINT fk_admin_auditoria_admin
    FOREIGN KEY (admin_id) REFERENCES usuarios (id)
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
