CREATE DATABASE IF NOT EXISTS prestatech
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE prestatech;

CREATE TABLE IF NOT EXISTS usuarios (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre_completo VARCHAR(120) NOT NULL,
  correo VARCHAR(254) NOT NULL,
  hash_contrasena VARCHAR(255) NOT NULL,
  rol ENUM('administrador', 'estudiante') NOT NULL DEFAULT 'estudiante',
  estado ENUM('activo', 'bloqueado') NOT NULL DEFAULT 'activo',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_correo (correo)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS perfiles_usuario (
  usuario_id BIGINT UNSIGNED NOT NULL,
  telefono VARCHAR(30) NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_perfiles_usuario_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo_activo VARCHAR(64) NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  categoria VARCHAR(100) NOT NULL,
  descripcion TEXT NULL,
  estado ENUM('disponible', 'mantenimiento', 'inactivo') NOT NULL DEFAULT 'disponible',
  creado_por BIGINT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_equipos_codigo_activo (codigo_activo),
  KEY idx_equipos_estado_categoria (estado, categoria),
  CONSTRAINT fk_equipos_creador FOREIGN KEY (creado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solicitudes_prestamo (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  estudiante_id BIGINT UNSIGNED NOT NULL,
  equipo_id BIGINT UNSIGNED NOT NULL,
  fecha_inicio DATE NOT NULL,
  fecha_devolucion DATE NOT NULL,
  estado ENUM('pendiente', 'aprobada', 'rechazada', 'cancelada', 'entregada', 'devuelta') NOT NULL DEFAULT 'pendiente',
  nota_solicitud VARCHAR(500) NULL,
  motivo_rechazo VARCHAR(255) NULL,
  revisado_por BIGINT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  entregado_en DATETIME NULL,
  devuelto_en DATETIME NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prestamo_estudiante_estado (estudiante_id, estado, creado_en),
  KEY idx_prestamo_equipo_fechas (equipo_id, estado, fecha_inicio, fecha_devolucion),
  KEY idx_prestamo_fecha_estado (estado, fecha_devolucion),
  CONSTRAINT fk_prestamo_estudiante FOREIGN KEY (estudiante_id) REFERENCES usuarios (id) ON DELETE RESTRICT,
  CONSTRAINT fk_prestamo_equipo FOREIGN KEY (equipo_id) REFERENCES equipos (id) ON DELETE RESTRICT,
  CONSTRAINT fk_prestamo_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eventos_prestamo (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_prestamo_id BIGINT UNSIGNED NOT NULL,
  actor_id BIGINT UNSIGNED NULL,
  tipo_evento VARCHAR(40) NOT NULL,
  detalles VARCHAR(500) NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_eventos_prestamo_solicitud (solicitud_prestamo_id, creado_en),
  CONSTRAINT fk_evento_prestamo_solicitud FOREIGN KEY (solicitud_prestamo_id) REFERENCES solicitudes_prestamo (id) ON DELETE RESTRICT,
  CONSTRAINT fk_evento_prestamo_actor FOREIGN KEY (actor_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solicitudes_extension (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_prestamo_id BIGINT UNSIGNED NOT NULL,
  fecha_devolucion_solicitada DATE NOT NULL,
  motivo VARCHAR(500) NOT NULL,
  estado ENUM('pendiente', 'aprobada', 'rechazada') NOT NULL DEFAULT 'pendiente',
  revisado_por BIGINT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_extension_estado_creado (estado, creado_en),
  KEY idx_extension_solicitud_estado (solicitud_prestamo_id, estado),
  CONSTRAINT fk_extension_solicitud FOREIGN KEY (solicitud_prestamo_id) REFERENCES solicitudes_prestamo (id) ON DELETE RESTRICT,
  CONSTRAINT fk_extension_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS incidentes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  estudiante_id BIGINT UNSIGNED NOT NULL,
  equipo_id BIGINT UNSIGNED NOT NULL,
  solicitud_prestamo_id BIGINT UNSIGNED NULL,
  descripcion VARCHAR(2000) NOT NULL,
  estado ENUM('reportado', 'en_revision', 'resuelto') NOT NULL DEFAULT 'reportado',
  revisado_por BIGINT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_incidente_estudiante_creado (estudiante_id, creado_en),
  KEY idx_incidente_estado_creado (estado, creado_en),
  CONSTRAINT fk_incidente_estudiante FOREIGN KEY (estudiante_id) REFERENCES usuarios (id) ON DELETE RESTRICT,
  CONSTRAINT fk_incidente_equipo FOREIGN KEY (equipo_id) REFERENCES equipos (id) ON DELETE RESTRICT,
  CONSTRAINT fk_incidente_solicitud FOREIGN KEY (solicitud_prestamo_id) REFERENCES solicitudes_prestamo (id) ON DELETE SET NULL,
  CONSTRAINT fk_incidente_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;



