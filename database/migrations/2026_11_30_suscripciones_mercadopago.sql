-- Cobro de suscripciones con Mercado Pago (ver app/Servicios/SuscripcionService.php).
--
-- suscripciones.vigente_hasta: hasta qué día vale el plan de fk_idplan. NULL = sin vencimiento
-- (plan gratis, o suscripción paga al día). Cuando se cancela una suscripción paga se completa con
-- la fecha hasta la que ya está pagada; pasada esa fecha la empresa queda en el plan Básico (ver
-- Plan::obtenerActual). No se borra ni se bloquea ningún dato.
ALTER TABLE suscripciones
  ADD COLUMN vigente_hasta DATE DEFAULT NULL AFTER fecha_proxima_facturacion;

-- Una fila por suscripción creada en Mercado Pago ("preapproval"). La empresa y el plan salen de
-- acá, nunca de lo que diga Mercado Pago en external_reference: así nadie puede armar una
-- suscripción propia que active un plan en una empresa ajena.
CREATE TABLE IF NOT EXISTS suscripciones_mp (
  idsuscripcionmp INT NOT NULL AUTO_INCREMENT,
  fk_idempresa INT NOT NULL,
  fk_idplan INT NOT NULL,
  preapproval_id VARCHAR(64) NOT NULL,
  monto DECIMAL(10,2) NOT NULL,
  payer_email VARCHAR(150) NOT NULL,
  estado VARCHAR(20) NOT NULL DEFAULT 'pending',
  init_point TEXT DEFAULT NULL,
  proximo_cobro DATETIME DEFAULT NULL,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME DEFAULT NULL,
  PRIMARY KEY (idsuscripcionmp),
  UNIQUE KEY uk_suscripciones_mp_preapproval (preapproval_id),
  KEY ix_suscripciones_mp_empresa (fk_idempresa, estado),
  CONSTRAINT fk_suscripcionmp_empresa FOREIGN KEY (fk_idempresa) REFERENCES empresas (idempresa),
  CONSTRAINT fk_suscripcionmp_plan FOREIGN KEY (fk_idplan) REFERENCES planes (idplan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Historial de lo que pasó con las suscripciones (altas, cobros, cancelaciones). Para soporte.
CREATE TABLE IF NOT EXISTS suscripcion_eventos (
  idevento INT NOT NULL AUTO_INCREMENT,
  fk_idempresa INT NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  detalle VARCHAR(255) DEFAULT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idevento),
  KEY ix_suscripcion_eventos_empresa (fk_idempresa, fecha),
  CONSTRAINT fk_suscripcionevento_empresa FOREIGN KEY (fk_idempresa) REFERENCES empresas (idempresa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
