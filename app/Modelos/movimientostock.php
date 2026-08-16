<?php
require_once __DIR__ . '/../Core/conexion.php';

class MovimientoStock {

    // Registra un movimiento y devuelve el id generado. $tipo: entrada | salida | ajuste
    public static function registrar($idProducto, $tipo, $cantidadAnterior, $cantidadNueva, $motivo, $idUsuario = null) {
        $mysqli = obtenerConexion();
        $idProducto = intval($idProducto);
        $cantidadAnterior = intval($cantidadAnterior);
        $cantidadNueva = intval($cantidadNueva);
        $cantidad = abs($cantidadNueva - $cantidadAnterior);
        $idUsuario = $idUsuario !== null ? intval($idUsuario) : null;

        $stmt = $mysqli->prepare(
            "INSERT INTO movimientos_stock (fk_idproducto, fk_idusuario, tipo, cantidad, cantidad_anterior, cantidad_nueva, motivo)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iisiiis", $idProducto, $idUsuario, $tipo, $cantidad, $cantidadAnterior, $cantidadNueva, $motivo);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $idmovimiento = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
        return $idmovimiento;
    }

    public static function obtenerTodos($idProducto = null) {
        $mysqli = obtenerConexion();
        $sql = "SELECT
                    M.idmovimiento, M.fecha, M.tipo, M.cantidad, M.cantidad_anterior, M.cantidad_nueva, M.motivo,
                    P.nombre AS producto,
                    U.usuario AS usuario
                FROM movimientos_stock M
                INNER JOIN productos P ON P.idproducto = M.fk_idproducto
                LEFT JOIN usuarios U ON U.idusuario = M.fk_idusuario";
        if ($idProducto) {
            $sql .= " WHERE M.fk_idproducto = ?";
        }
        $sql .= " ORDER BY M.fecha DESC, M.idmovimiento DESC";

        $stmt = $mysqli->prepare($sql);
        if ($idProducto) {
            $idProducto = intval($idProducto);
            $stmt->bind_param("i", $idProducto);
        }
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
