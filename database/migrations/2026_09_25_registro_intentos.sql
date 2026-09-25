-- Intentos de alta de empresa por IP (ver registrar.php): frena scripts que creen empresas en
-- masa. Los registros viejos se pueden purgar sin consecuencias.
CREATE TABLE IF NOT EXISTS registro_intentos (
  idintento INT NOT NULL AUTO_INCREMENT,
  ip VARCHAR(45) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idintento),
  KEY ix_registro_intentos_ip_fecha (ip, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
