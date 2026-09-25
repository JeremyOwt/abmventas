<?php
require_once __DIR__ . '/../Core/conexion.php';

class PagoMercadoPago {
    private $idpago;
    private $fk_idempresa;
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
        $fkIdEmpresa = empresaActual();
        $idVenta = intval($idVenta);
        $monto = floatval($monto);
        $stmt = $mysqli->prepare(
            "INSERT INTO pagos_mercadopago (fk_idempresa, fk_idventa, estado, monto) VALUES (?, ?, 'pendiente', ?)"
        );
        $stmt->bind_param("iid", $fkIdEmpresa, $idVenta, $monto);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $this->idpago = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
        return $this->idpago;
    }

    public function actualizarPreferencia($idPago, $preferenceId, $initPoint) {
        $mysqli = obtenerConexion();
        $idPago = intval($idPago);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "UPDATE pagos_mercadopago SET preference_id = ?, init_point = ?, fecha_actualizacion = NOW() WHERE idpago = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("ssii", $preferenceId, $initPoint, $idPago, $fkIdEmpresa);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function actualizarError($idPago, $mensaje) {
        $mysqli = obtenerConexion();
        $idPago = intval($idPago);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "UPDATE pagos_mercadopago SET estado = 'error', detalle_error = ?, fecha_actualizacion = NOW() WHERE idpago = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("sii", $mensaje, $idPago, $fkIdEmpresa);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    // OJO: a diferencia del resto de los métodos, este lo llama mercadopago-webhook.php, que
    // recibe la notificación directo del servidor de Mercado Pago sin sesión de usuario — no hay
    // empresaActual() disponible ahí. Por eso $idEmpresa es explícito (el "?empresa=N" del
    // webhook) y SIEMPRE se filtra por él: idVenta sale del external_reference del pago, que lo
    // elige quien crea la preferencia — otra empresa podría crear un pago en su propia cuenta de
    // MP apuntando a un idventa ajeno. Devuelve la cantidad de filas actualizadas (0 = no es de
    // esa empresa o no tiene pago registrado).
    public function actualizarEstadoPorVenta($idEmpresa, $idVenta, $estado, $mpPaymentId = null) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $idVenta = intval($idVenta);
        $stmt = $mysqli->prepare(
            "UPDATE pagos_mercadopago SET estado = ?, mp_payment_id = ?, fecha_actualizacion = NOW() WHERE fk_idventa = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("ssii", $estado, $mpPaymentId, $idVenta, $idEmpresa);
        $filas = 0;
        if ($stmt->execute()) {
            $filas = $stmt->affected_rows;
        } else {
            error_log("Error al actualizar estado de pago MP: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
        return $filas;
    }

    public function obtenerPorVenta($idVenta) {
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT * FROM pagos_mercadopago WHERE fk_idventa = ? AND fk_idempresa = ? ORDER BY idpago DESC LIMIT 1");
        $stmt->bind_param("ii", $idVenta, $fkIdEmpresa);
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
