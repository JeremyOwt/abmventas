-- Intentos fallidos de login, para frenar fuerza bruta (ver login.php). Se consultan por IP y por
-- usuario en una ventana de tiempo; los registros viejos se pueden purgar sin consecuencias.
CREATE TABLE IF NOT EXISTS login_intentos (
  idintento INT NOT NULL AUTO_INCREMENT,
  ip VARCHAR(45) NOT NULL,
  usuario VARCHAR(100) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idintento),
  KEY ix_login_intentos_ip_fecha (ip, fecha),
  KEY ix_login_intentos_usuario_fecha (usuario, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
