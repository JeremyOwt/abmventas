-- Facturación electrónica ARCA (ver app/Servicios/AfipService.php y FacturacionService.php).
-- El nombre empieza con "zarca" para que se aplique después de las demás migraciones del día.

-- Datos fiscales de cada negocio (cada uno factura con su propio CUIT).
ALTER TABLE empresas
  ADD COLUMN condicion_iva VARCHAR(30) DEFAULT NULL AFTER domicilio,
  ADD COLUMN arca_punto_venta INT DEFAULT NULL AFTER condicion_iva,
  ADD COLUMN inicio_actividades DATE DEFAULT NULL AFTER arca_punto_venta,
  ADD COLUMN iibb VARCHAR(50) DEFAULT NULL AFTER inicio_actividades;

-- Condición frente al IVA del cliente, con el código de ARCA (RG 5616: obligatorio en cada
-- comprobante). NULL = consumidor final.
ALTER TABLE clientes
  ADD COLUMN condicion_iva_id INT DEFAULT NULL AFTER cuit;

-- Alícuota de IVA de cada producto. Los precios se cargan finales (con IVA incluido).
ALTER TABLE productos
  ADD COLUMN alicuota_iva DECIMAL(5,2) NOT NULL DEFAULT 21.00 AFTER costo;

-- Comprobantes: ahora una venta puede tener su factura y su nota de crédito.
ALTER TABLE comprobantes
  ADD COLUMN clase ENUM('factura','nota_credito') NOT NULL DEFAULT 'factura' AFTER fk_idventa,
  ADD COLUMN cbte_tipo INT DEFAULT NULL AFTER tipo,
  ADD COLUMN entorno VARCHAR(20) DEFAULT NULL AFTER cbte_tipo,
  ADD COLUMN fecha_cbte DATE DEFAULT NULL AFTER numero,
  ADD COLUMN doc_tipo INT DEFAULT NULL AFTER fecha_cbte,
  ADD COLUMN doc_nro VARCHAR(20) DEFAULT NULL AFTER doc_tipo,
  ADD COLUMN condicion_iva_receptor INT DEFAULT NULL AFTER doc_nro,
  ADD COLUMN imp_neto DECIMAL(12,2) DEFAULT NULL AFTER condicion_iva_receptor,
  ADD COLUMN imp_iva DECIMAL(12,2) DEFAULT NULL AFTER imp_neto,
  ADD COLUMN imp_total DECIMAL(12,2) DEFAULT NULL AFTER imp_iva,
  ADD COLUMN detalle_iva TEXT DEFAULT NULL AFTER imp_total,
  ADD COLUMN fk_idcomprobante_asociado INT DEFAULT NULL AFTER detalle_iva,
  ADD UNIQUE KEY uk_comprobante_venta_clase (fk_idventa, clase),
  ADD UNIQUE KEY uk_comprobante_numero (fk_idempresa, entorno, punto_venta, cbte_tipo, numero);

ALTER TABLE comprobantes DROP INDEX uk_comprobante_venta;

-- Ticket de acceso de ARCA (WSAA). Vale 12 horas y ARCA no entrega otro mientras haya uno
-- vigente: se guarda en la base para que sobreviva a reinicios y deploys del servidor.
CREATE TABLE IF NOT EXISTS arca_tickets (
  servicio VARCHAR(30) NOT NULL,
  entorno VARCHAR(20) NOT NULL,
  cert_hash CHAR(64) NOT NULL,
  token TEXT NOT NULL,
  sign TEXT NOT NULL,
  expira DATETIME NOT NULL,
  PRIMARY KEY (servicio, entorno, cert_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
