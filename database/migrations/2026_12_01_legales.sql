-- Aceptación de Términos y Privacidad al registrarse, y pedidos del Botón de arrepentimiento
-- (Res. SCI 424/2020).
ALTER TABLE empresas
  ADD COLUMN terminos_version VARCHAR(20) DEFAULT NULL AFTER estado,
  ADD COLUMN terminos_aceptados DATETIME DEFAULT NULL AFTER terminos_version,
  ADD COLUMN terminos_ip VARCHAR(45) DEFAULT NULL AFTER terminos_aceptados;

CREATE TABLE IF NOT EXISTS arrepentimientos (
  idarrepentimiento INT NOT NULL AUTO_INCREMENT,
  codigo VARCHAR(20) NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  correo VARCHAR(150) NOT NULL,
  negocio VARCHAR(150) DEFAULT NULL,
  detalle TEXT DEFAULT NULL,
  ip VARCHAR(45) DEFAULT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado ENUM('recibido','resuelto') NOT NULL DEFAULT 'recibido',
  PRIMARY KEY (idarrepentimiento),
  UNIQUE KEY uk_arrepentimiento_codigo (codigo),
  KEY ix_arrepentimientos_ip (ip, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
