-- Recuperación de contraseña (ver olvide-clave.php y restablecer-clave.php).
--
-- clave_recuperaciones: un link por pedido. Se guarda solo el hash SHA-256 del token, nunca el
-- token en sí: si alguien lee la base, no puede usar los links pendientes. Cada link vence en
-- 1 hora y sirve una sola vez.
CREATE TABLE IF NOT EXISTS clave_recuperaciones (
  idrecuperacion INT NOT NULL AUTO_INCREMENT,
  fk_idusuario INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira DATETIME NOT NULL,
  usado DATETIME DEFAULT NULL,
  PRIMARY KEY (idrecuperacion),
  UNIQUE KEY uk_clave_recuperaciones_token (token_hash),
  KEY ix_clave_recuperaciones_usuario (fk_idusuario, fecha),
  CONSTRAINT fk_recuperacion_usuario FOREIGN KEY (fk_idusuario) REFERENCES usuarios (idusuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Pedidos de recuperación por IP: frena que un script use el formulario para mandar mails en
-- masa. Los registros viejos se pueden purgar sin consecuencias.
CREATE TABLE IF NOT EXISTS recuperacion_intentos (
  idintento INT NOT NULL AUTO_INCREMENT,
  ip VARCHAR(45) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idintento),
  KEY ix_recuperacion_intentos_ip_fecha (ip, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
