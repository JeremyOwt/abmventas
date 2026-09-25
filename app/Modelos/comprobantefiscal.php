<?php
require_once __DIR__ . '/../Core/conexion.php';

class ComprobanteFiscal {
    private $idcomprobante;
    private $fk_idempresa;
    private $fk_idventa;
    private $tipo;
    private $punto_venta;
    private $numero;
    private $cae;
    private $cae_vencimiento;
    private $estado;
    private $detalle_error;
    private $fecha_emision;
    private $fk_idusuario;

    public function __get($atributo) {
        return $this->$atributo;
    }

    public function __set($atributo, $valor) {
        $this->$atributo = $valor;
        return $this;
    }

    // Crea el registro en estado "pendiente", antes de intentar autorizarlo contra AFIP.
    public function crearPendiente($idVenta, $tipo, $puntoVenta, $idUsuario = null) {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $idVenta = intval($idVenta);
        $puntoVenta = intval($puntoVenta);
        $idUsuario = $idUsuario !== null ? intval($idUsuario) : null;
        $stmt = $mysqli->prepare(
            "INSERT INTO comprobantes (fk_idempresa, fk_idventa, tipo, punto_venta, estado, fk_idusuario) VALUES (?, ?, ?, ?, 'pendiente', ?)"
        );
        $stmt->bind_param("iisii", $fkIdEmpresa, $idVenta, $tipo, $puntoVenta, $idUsuario);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $this->idcomprobante = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
        return $this->idcomprobante;
    }

    // Actualiza el comprobante una vez que AFIP respondió (autorizado, rechazado o error de comunicación).
    public function actualizarResultado($idComprobante, $estado, $numero = null, $cae = null, $caeVencimiento = null, $detalleError = null) {
        $mysqli = obtenerConexion();
        $idComprobante = intval($idComprobante);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "UPDATE comprobantes SET estado = ?, numero = ?, cae = ?, cae_vencimiento = ?, detalle_error = ? WHERE idcomprobante = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("sisssii", $estado, $numero, $cae, $caeVencimiento, $detalleError, $idComprobante, $fkIdEmpresa);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorVenta($idVenta) {
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT * FROM comprobantes WHERE fk_idventa = ? AND fk_idempresa = ?");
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
