<?php
require_once __DIR__ . '/../Core/conexion.php';

// Cada línea congela precio_unitario y costo_unitario al momento de la venta — nunca se leen
// del producto en vivo después de creada la línea. Es lo que hace que la rentabilidad histórica
// sea confiable aunque el costo o precio del producto cambien más adelante.
class DetalleVenta {

    // $conexionExterna: ver el comentario equivalente en Venta::insertar() — participa de la
    // misma transacción que la venta y el descuento de stock.
    public static function insertar($idVenta, $idProducto, $cantidad, $precioUnitario, $costoUnitario, $descuentoLinea, $conexionExterna = null) {
        $mysqli = $conexionExterna ?? obtenerConexion();
        $idVenta = intval($idVenta);
        $idProducto = intval($idProducto);
        $cantidad = intval($cantidad);
        $precioUnitario = floatval($precioUnitario);
        $costoUnitario = floatval($costoUnitario);
        $descuentoLinea = floatval($descuentoLinea);
        $subtotal = ($precioUnitario * $cantidad) - $descuentoLinea;

        $stmt = $mysqli->prepare(
            "INSERT INTO detalle_venta (fk_idventa, fk_idproducto, cantidad, precio_unitario, costo_unitario, descuento_linea, subtotal)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iiidddd", $idVenta, $idProducto, $cantidad, $precioUnitario, $costoUnitario, $descuentoLinea, $subtotal);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al insertar detalle de venta: " . $stmt->error);
        }
        $stmt->close();
        if (!$conexionExterna) {
            $mysqli->close();
        }
        return $exito ? $subtotal : false;
    }

    // Líneas de una venta, con el nombre del producto ya resuelto (para el listado/PDF/MP).
    // No hace falta filtrar por empresa acá: el llamador ya obtuvo $idVenta de una consulta
    // que sí estaba scopeada (Venta::obtenerPorId/obtenerParaComprobante), así que solo se
    // piden detalles de una venta a la que ya se verificó acceso.
    public static function obtenerPorVenta($idVenta) {
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $stmt = $mysqli->prepare(
            "SELECT D.iddetalle, D.fk_idproducto, P.nombre AS producto, P.alicuota_iva, D.cantidad, D.precio_unitario, D.costo_unitario, D.descuento_linea, D.subtotal
             FROM detalle_venta D
             INNER JOIN ventas V ON V.idventa = D.fk_idventa
             INNER JOIN productos P ON P.idproducto = D.fk_idproducto
             WHERE D.fk_idventa = ? AND V.fk_idempresa = ?
             ORDER BY D.iddetalle ASC"
        );
        // Siempre filtrado por la empresa de la sesión: sin esto, cualquiera podía ver las líneas
        // de una venta ajena cambiando el id en la URL.
        $idEmpresa = intval(empresaActual());
        $stmt->bind_param("ii", $idVenta, $idEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $aResultado = array();
        while ($fila = $resultado->fetch_assoc()) {
            $aResultado[] = $fila;
        }
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }
}
?>
