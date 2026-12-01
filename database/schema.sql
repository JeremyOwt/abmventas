-- Esquema completo de la base (estructura, sin datos de negocio). Para una instalación nueva:
--   1) crear la base:   CREATE DATABASE abmventas CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
--   2) importar esto:   mysql -u root abmventas < database/schema.sql
--   3) datos de referencia: database/seeds/provincias.sql y database/seeds/localidades.sql
--   4) (opcional) empresa de demo: php database/seeds/crear_demo.php
-- Las bases ya existentes se actualizan solas con database/migrations/ (ver app/Core/migraciones.php).
-- Generado desde la base local el 2026-09-25.

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `clave_recuperaciones` (
  `idrecuperacion` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idusuario` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `expira` datetime NOT NULL,
  `usado` datetime DEFAULT NULL,
  PRIMARY KEY (`idrecuperacion`),
  UNIQUE KEY `uk_clave_recuperaciones_token` (`token_hash`),
  KEY `ix_clave_recuperaciones_usuario` (`fk_idusuario`,`fecha`),
  CONSTRAINT `fk_recuperacion_usuario` FOREIGN KEY (`fk_idusuario`) REFERENCES `usuarios` (`idusuario`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `clientes` (
  `idcliente` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `cuit` varchar(50) DEFAULT NULL,
  `condicion_iva_id` int(11) DEFAULT NULL,
  `correo` varchar(150) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `fecha_nac` date DEFAULT NULL,
  `fk_idprovincia` int(11) DEFAULT NULL,
  `fk_idlocalidad` int(11) DEFAULT NULL,
  PRIMARY KEY (`idcliente`),
  KEY `fk_cliente_provincia` (`fk_idprovincia`),
  KEY `fk_cliente_localidad` (`fk_idlocalidad`),
  KEY `ix_clientes_empresa` (`fk_idempresa`),
  CONSTRAINT `fk_cliente_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_cliente_localidad` FOREIGN KEY (`fk_idlocalidad`) REFERENCES `localidades` (`idlocalidad`),
  CONSTRAINT `fk_cliente_provincia` FOREIGN KEY (`fk_idprovincia`) REFERENCES `provincias` (`idprovincia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `comprobantes` (
  `idcomprobante` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `fk_idventa` int(11) NOT NULL,
  `clase` enum('factura','nota_credito') NOT NULL DEFAULT 'factura',
  `tipo` enum('A','B','C') NOT NULL DEFAULT 'B',
  `cbte_tipo` int(11) DEFAULT NULL,
  `entorno` varchar(20) DEFAULT NULL,
  `punto_venta` int(11) NOT NULL DEFAULT 1,
  `numero` int(11) DEFAULT NULL,
  `fecha_cbte` date DEFAULT NULL,
  `doc_tipo` int(11) DEFAULT NULL,
  `doc_nro` varchar(20) DEFAULT NULL,
  `condicion_iva_receptor` int(11) DEFAULT NULL,
  `imp_neto` decimal(12,2) DEFAULT NULL,
  `imp_iva` decimal(12,2) DEFAULT NULL,
  `imp_total` decimal(12,2) DEFAULT NULL,
  `detalle_iva` text DEFAULT NULL,
  `fk_idcomprobante_asociado` int(11) DEFAULT NULL,
  `cae` varchar(20) DEFAULT NULL,
  `cae_vencimiento` date DEFAULT NULL,
  `estado` enum('pendiente','autorizado','rechazado','error') NOT NULL DEFAULT 'pendiente',
  `detalle_error` text DEFAULT NULL,
  `enviado_a` varchar(150) DEFAULT NULL,
  `enviado_fecha` datetime DEFAULT NULL,
  `fecha_emision` datetime NOT NULL DEFAULT current_timestamp(),
  `fk_idusuario` int(11) DEFAULT NULL,
  PRIMARY KEY (`idcomprobante`),
  UNIQUE KEY `uk_comprobante_venta_clase` (`fk_idventa`,`clase`),
  UNIQUE KEY `uk_comprobante_numero` (`fk_idempresa`,`entorno`,`punto_venta`,`cbte_tipo`,`numero`),
  KEY `fk_comprobante_usuario` (`fk_idusuario`),
  KEY `ix_comprobantes_empresa` (`fk_idempresa`),
  CONSTRAINT `fk_comprobante_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_comprobante_usuario` FOREIGN KEY (`fk_idusuario`) REFERENCES `usuarios` (`idusuario`),
  CONSTRAINT `fk_comprobante_venta` FOREIGN KEY (`fk_idventa`) REFERENCES `ventas` (`idventa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `detalle_venta` (
  `iddetalle` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idventa` int(11) NOT NULL,
  `fk_idproducto` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL,
  `costo_unitario` decimal(10,2) NOT NULL DEFAULT 0.00,
  `descuento_linea` decimal(10,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(10,2) NOT NULL,
  PRIMARY KEY (`iddetalle`),
  KEY `fk_detalle_venta` (`fk_idventa`),
  KEY `fk_detalle_producto` (`fk_idproducto`),
  CONSTRAINT `fk_detalle_producto` FOREIGN KEY (`fk_idproducto`) REFERENCES `productos` (`idproducto`),
  CONSTRAINT `fk_detalle_venta` FOREIGN KEY (`fk_idventa`) REFERENCES `ventas` (`idventa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `empresas` (
  `idempresa` int(11) NOT NULL AUTO_INCREMENT,
  `razon_social` varchar(150) NOT NULL,
  `cuit` varchar(50) DEFAULT NULL,
  `domicilio` varchar(255) DEFAULT NULL,
  `condicion_iva` varchar(30) DEFAULT NULL,
  `arca_punto_venta` int(11) DEFAULT NULL,
  `inicio_actividades` date DEFAULT NULL,
  `iibb` varchar(50) DEFAULT NULL,
  `factura_automatica` tinyint(1) NOT NULL DEFAULT 0,
  `factura_envio_automatico` tinyint(1) NOT NULL DEFAULT 0,
  `logo` varchar(255) DEFAULT NULL,
  `estado` enum('activa','suspendida') NOT NULL DEFAULT 'activa',
  `terminos_version` varchar(20) DEFAULT NULL,
  `terminos_aceptados` datetime DEFAULT NULL,
  `terminos_ip` varchar(45) DEFAULT NULL,
  `fecha_alta` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idempresa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `integraciones_empresa` (
  `idintegracion` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `tipo` varchar(30) NOT NULL,
  `credenciales` text NOT NULL,
  `estado` enum('activa','inactiva') NOT NULL DEFAULT 'activa',
  `fecha_conexion` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idintegracion`),
  UNIQUE KEY `uk_integracion_empresa_tipo` (`fk_idempresa`,`tipo`),
  CONSTRAINT `fk_integracion_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `localidades` (
  `idlocalidad` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `fk_idprovincia` int(11) NOT NULL,
  `cod_postal` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`idlocalidad`),
  KEY `fk_localidad_provincia` (`fk_idprovincia`),
  CONSTRAINT `fk_localidad_provincia` FOREIGN KEY (`fk_idprovincia`) REFERENCES `provincias` (`idprovincia`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `login_intentos` (
  `idintento` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `usuario` varchar(100) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idintento`),
  KEY `ix_login_intentos_ip_fecha` (`ip`,`fecha`),
  KEY `ix_login_intentos_usuario_fecha` (`usuario`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `movimientos_stock` (
  `idmovimiento` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `fk_idproducto` int(11) NOT NULL,
  `fk_idusuario` int(11) DEFAULT NULL,
  `tipo` enum('entrada','salida','ajuste') NOT NULL,
  `cantidad` int(11) NOT NULL,
  `cantidad_anterior` int(11) NOT NULL,
  `cantidad_nueva` int(11) NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idmovimiento`),
  KEY `fk_movimiento_producto` (`fk_idproducto`),
  KEY `fk_movimiento_usuario` (`fk_idusuario`),
  KEY `ix_movimientos_empresa` (`fk_idempresa`),
  CONSTRAINT `fk_movimiento_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_movimiento_producto` FOREIGN KEY (`fk_idproducto`) REFERENCES `productos` (`idproducto`),
  CONSTRAINT `fk_movimiento_usuario` FOREIGN KEY (`fk_idusuario`) REFERENCES `usuarios` (`idusuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `pagos_mercadopago` (
  `idpago` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `fk_idventa` int(11) NOT NULL,
  `preference_id` varchar(100) DEFAULT NULL,
  `mp_payment_id` varchar(100) DEFAULT NULL,
  `init_point` text DEFAULT NULL,
  `estado` enum('pendiente','aprobado','rechazado','cancelado','error') NOT NULL DEFAULT 'pendiente',
  `monto` decimal(10,2) NOT NULL,
  `detalle_error` text DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime DEFAULT NULL,
  PRIMARY KEY (`idpago`),
  KEY `fk_pago_venta` (`fk_idventa`),
  KEY `ix_pagos_empresa` (`fk_idempresa`),
  CONSTRAINT `fk_pago_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_pago_venta` FOREIGN KEY (`fk_idventa`) REFERENCES `ventas` (`idventa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `planes` (
  `idplan` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  `limite_usuarios` int(11) DEFAULT NULL,
  `limite_productos` int(11) DEFAULT NULL,
  `limite_ventas_mes` int(11) DEFAULT NULL,
  `precio_mensual` decimal(10,2) NOT NULL DEFAULT 0.00,
  `orden` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`idplan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `productos` (
  `idproducto` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `sku` varchar(100) DEFAULT NULL,
  `fk_idtipoproducto` int(11) DEFAULT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 0,
  `stock_minimo` int(11) NOT NULL DEFAULT 0,
  `precio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `costo` decimal(10,2) NOT NULL DEFAULT 0.00,
  `alicuota_iva` decimal(5,2) NOT NULL DEFAULT 21.00,
  `descripcion` text DEFAULT NULL,
  `imagen` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`idproducto`),
  KEY `fk_producto_tipoproducto` (`fk_idtipoproducto`),
  KEY `ix_productos_empresa` (`fk_idempresa`),
  KEY `ix_productos_sku` (`fk_idempresa`,`sku`),
  CONSTRAINT `fk_producto_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_producto_tipoproducto` FOREIGN KEY (`fk_idtipoproducto`) REFERENCES `tipo_productos` (`idtipoproducto`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `provincias` (
  `idprovincia` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  PRIMARY KEY (`idprovincia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `recuperacion_intentos` (
  `idintento` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idintento`),
  KEY `ix_recuperacion_intentos_ip_fecha` (`ip`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `registro_intentos` (
  `idintento` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idintento`),
  KEY `ix_registro_intentos_ip_fecha` (`ip`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `suscripciones` (
  `idsuscripcion` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `fk_idplan` int(11) NOT NULL,
  `estado` enum('activa','vencida','cancelada') NOT NULL DEFAULT 'activa',
  `fecha_inicio` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_proxima_facturacion` date DEFAULT NULL,
  `vigente_hasta` date DEFAULT NULL,
  PRIMARY KEY (`idsuscripcion`),
  UNIQUE KEY `uk_suscripcion_empresa` (`fk_idempresa`),
  KEY `fk_suscripcion_plan` (`fk_idplan`),
  CONSTRAINT `fk_suscripcion_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_suscripcion_plan` FOREIGN KEY (`fk_idplan`) REFERENCES `planes` (`idplan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `tipo_productos` (
  `idtipoproducto` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  PRIMARY KEY (`idtipoproducto`),
  KEY `ix_tipoproductos_empresa` (`fk_idempresa`),
  CONSTRAINT `fk_tipoproducto_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `usuarios` (
  `idusuario` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `usuario` varchar(100) NOT NULL,
  `clave` varchar(255) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `correo` varchar(150) NOT NULL,
  `rol` enum('administrador','vendedor') NOT NULL DEFAULT 'vendedor',
  PRIMARY KEY (`idusuario`),
  UNIQUE KEY `uk_usuario` (`usuario`),
  UNIQUE KEY `uk_correo` (`correo`),
  KEY `ix_usuarios_empresa` (`fk_idempresa`),
  CONSTRAINT `fk_usuario_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ventas` (
  `idventa` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `fk_idcliente` int(11) NOT NULL,
  `canal` varchar(30) NOT NULL DEFAULT 'manual',
  `id_externo` varchar(100) DEFAULT NULL,
  `fecha` datetime NOT NULL,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `comision_pago` decimal(10,2) NOT NULL DEFAULT 0.00,
  `costo_envio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `impuestos` decimal(10,2) NOT NULL DEFAULT 0.00,
  `comision_canal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `estado` enum('completada','anulada') NOT NULL DEFAULT 'completada',
  `fecha_anulacion` datetime DEFAULT NULL,
  `fk_idusuario_anulacion` int(11) DEFAULT NULL,
  `motivo_anulacion` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`idventa`),
  UNIQUE KEY `uk_venta_canal_externo` (`fk_idempresa`,`canal`,`id_externo`),
  KEY `fk_venta_cliente` (`fk_idcliente`),
  KEY `fk_venta_usuario_anulacion` (`fk_idusuario_anulacion`),
  KEY `ix_ventas_empresa` (`fk_idempresa`),
  CONSTRAINT `fk_venta_cliente` FOREIGN KEY (`fk_idcliente`) REFERENCES `clientes` (`idcliente`),
  CONSTRAINT `fk_venta_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_venta_usuario_anulacion` FOREIGN KEY (`fk_idusuario_anulacion`) REFERENCES `usuarios` (`idusuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

CREATE TABLE IF NOT EXISTS `suscripciones_mp` (
  `idsuscripcionmp` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `fk_idplan` int(11) NOT NULL,
  `preapproval_id` varchar(64) NOT NULL,
  `monto` decimal(10,2) NOT NULL,
  `payer_email` varchar(150) NOT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'pending',
  `init_point` text DEFAULT NULL,
  `proximo_cobro` datetime DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime DEFAULT NULL,
  PRIMARY KEY (`idsuscripcionmp`),
  UNIQUE KEY `uk_suscripciones_mp_preapproval` (`preapproval_id`),
  KEY `ix_suscripciones_mp_empresa` (`fk_idempresa`,`estado`),
  CONSTRAINT `fk_suscripcionmp_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`),
  CONSTRAINT `fk_suscripcionmp_plan` FOREIGN KEY (`fk_idplan`) REFERENCES `planes` (`idplan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `suscripcion_eventos` (
  `idevento` int(11) NOT NULL AUTO_INCREMENT,
  `fk_idempresa` int(11) NOT NULL,
  `tipo` varchar(40) NOT NULL,
  `detalle` varchar(255) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idevento`),
  KEY `ix_suscripcion_eventos_empresa` (`fk_idempresa`,`fecha`),
  CONSTRAINT `fk_suscripcionevento_empresa` FOREIGN KEY (`fk_idempresa`) REFERENCES `empresas` (`idempresa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `arca_tickets` (
  `servicio` varchar(30) NOT NULL,
  `entorno` varchar(20) NOT NULL,
  `cert_hash` char(64) NOT NULL,
  `token` text NOT NULL,
  `sign` text NOT NULL,
  `expira` datetime NOT NULL,
  PRIMARY KEY (`servicio`,`entorno`,`cert_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `arrepentimientos` (
  `idarrepentimiento` int(11) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(20) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `correo` varchar(150) NOT NULL,
  `negocio` varchar(150) DEFAULT NULL,
  `detalle` text DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `estado` enum('recibido','resuelto') NOT NULL DEFAULT 'recibido',
  PRIMARY KEY (`idarrepentimiento`),
  UNIQUE KEY `uk_arrepentimiento_codigo` (`codigo`),
  KEY `ix_arrepentimientos_ip` (`ip`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `migraciones` (
  `archivo` varchar(190) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`archivo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Migraciones que este esquema ya incluye (ver app/Core/migraciones.php): no se vuelven a aplicar.
INSERT IGNORE INTO `migraciones` (`archivo`) VALUES
  ('2026_09_25_login_intentos.sql'),
  ('2026_09_25_registro_intentos.sql'),
  ('2026_11_30_precios_planes.sql'),
  ('2026_11_30_recuperar_clave.sql'),
  ('2026_11_30_suscripciones_mercadopago.sql'),
  ('2026_11_30_zarca_facturacion.sql'),
  ('2026_12_01_legales.sql'),
  ('2026_12_01_zfactura_automatica.sql');

-- Planes de suscripción (datos de referencia: registrar.php asigna 'Basico' a cada empresa nueva).
INSERT IGNORE INTO `planes` VALUES (1,'Basico',2,50,100,0.00,1);
INSERT IGNORE INTO `planes` VALUES (2,'Profesional',8,500,3000,25000.00,2);
INSERT IGNORE INTO `planes` VALUES (3,'Premium',NULL,NULL,NULL,60000.00,3);

SET FOREIGN_KEY_CHECKS = 1;
