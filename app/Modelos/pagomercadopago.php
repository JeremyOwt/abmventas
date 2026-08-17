<?php
require_once __DIR__ . '/../Core/conexion.php';

class PagoMercadoPago {
    private $idpago;
    private $fk_idventa;
    private $preference_id;
    private $mp_payment_id;
    private $init_point;
    private $estado;
    private $monto;
    private $detalle_error;
    private $fecha_creacion;
    private $fecha_actualizacion;

    public function __get($atributo) {
        return $this->$atributo;
    }

    public function __set($atributo, $valor) {
        $this->$atributo = $valor;
        return $this;
    }

    public function crear($idVenta, $monto) {
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $monto = floatval($monto);
        $stmt = $mysqli->prepare(
            "INSERT INTO pagos_mercadopago (fk_idventa, estado, monto) VALUES (?, 'pendiente', ?)"
        );
        $stmt->bind_param("id", $idVenta, $monto);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $this->idpago = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
        return $this->idpago;
    }

    public function actualizarPreferencia($idPago, $preferenceId, $initPoint) {
        $mysqli = obtenerConexion();
        $idPago = intval($idPago);
        $stmt = $mysqli->prepare(
            "UPDATE pagos_mercadopago SET preference_id = ?, init_point = ?, fecha_actualizacion = NOW() WHERE idpago = ?"
        );
        $stmt->bind_param("ssi", $preferenceId, $initPoint, $idPago);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function actualizarError($idPago, $mensaje) {
        $mysqli = obtenerConexion();
        $idPago = intval($idPago);
        $stmt = $mysqli->prepare(
            "UPDATE pagos_mercadopago SET estado = 'error', detalle_error = ?, fecha_actualizacion = NOW() WHERE idpago = ?"
        );
        $stmt->bind_param("si", $mensaje, $idPago);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function actualizarEstadoPorVenta($idVenta, $estado, $mpPaymentId = null) {
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $stmt = $mysqli->prepare(
            "UPDATE pagos_mercadopago SET estado = ?, mp_payment_id = ?, fecha_actualizacion = NOW() WHERE fk_idventa = ?"
        );
        $stmt->bind_param("ssi", $estado, $mpPaymentId, $idVenta);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorVenta($idVenta) {
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $stmt = $mysqli->prepare("SELECT * FROM pagos_mercadopago WHERE fk_idventa = ? ORDER BY idpago DESC LIMIT 1");
        $stmt->bind_param("i", $idVenta);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $fila = $resultado->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        if ($fila) {
            foreach ($fila as $campo => $valor) {
                $this->$campo = $valor;
            }
        }
        return $fila ? $this : null;
    }
}
?>
