-- Opciones de facturación automática por negocio (ver FacturacionService::facturarAutomaticamente)
-- y registro de envíos de comprobantes por correo.
ALTER TABLE empresas
  ADD COLUMN factura_automatica TINYINT(1) NOT NULL DEFAULT 0 AFTER iibb,
  ADD COLUMN factura_envio_automatico TINYINT(1) NOT NULL DEFAULT 0 AFTER factura_automatica;

ALTER TABLE comprobantes
  ADD COLUMN enviado_a VARCHAR(150) DEFAULT NULL AFTER detalle_error,
  ADD COLUMN enviado_fecha DATETIME DEFAULT NULL AFTER enviado_a;
