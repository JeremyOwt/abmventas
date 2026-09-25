<?php
require_once __DIR__ . '/../Core/conexion.php';

// Límites del plan de la empresa actual. Un límite NULL significa "sin tope" (plan Premium).
// No hay cobro automático todavía: cambiar de plan es una acción manual de un administrador
// (ver empresa-plan.php), no un checkout de verdad.
class Plan {

    // Datos del plan vigente de la empresa actual, o null si por algún motivo no tiene
    // suscripción (no debería pasar para una empresa dada de alta por registrar.php).
    public static function obtenerActual() {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT P.idplan, P.nombre, P.limite_usuarios, P.limite_productos, P.limite_ventas_mes
             FROM suscripciones S INNER JOIN planes P ON P.idplan = S.fk_idplan
             WHERE S.fk_idempresa = ?"
        );
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $fila = $resultado->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        return $fila ?: null;
    }

    public static function obtenerTodos() {
        $mysqli = obtenerConexion();
        $resultado = $mysqli->query("SELECT idplan, nombre, limite_usuarios, limite_productos, limite_ventas_mes, precio_mensual FROM planes ORDER BY orden ASC");
        $aResultado = array();
        while ($fila = $resultado->fetch_assoc()) {
            $aResultado[] = $fila;
        }
        $mysqli->close();
        return $aResultado;
    }

    // Cambia el plan de la empresa actual. No mueve dinero — es la asignación manual de un
    // admin hasta que exista un checkout de suscripción real.
    public static function cambiarPlan($idPlan) {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $idPlan = intval($idPlan);
        $stmt = $mysqli->prepare("UPDATE suscripciones SET fk_idplan = ? WHERE fk_idempresa = ?");
        $stmt->bind_param("ii", $idPlan, $fkIdEmpresa);
        $exito = $stmt->execute();
        $stmt->close();
        $mysqli->close();
        return $exito;
    }

    // Las tres funciones de abajo devuelven ['alcanzado' => bool, 'usado' => int, 'limite' => int|null]
    // — se usan tanto para bloquear en el servidor como para mostrar el uso en el dashboard.

    public static function estadoUsuarios() {
        $plan = self::obtenerActual();
        if (!$plan || $plan["limite_usuarios"] === null) {
            return ["alcanzado" => false, "usado" => null, "limite" => null];
        }
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT COUNT(*) AS cantidad FROM usuarios WHERE fk_idempresa = ?");
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $usado = intval($stmt->get_result()->fetch_assoc()["cantidad"]);
        $stmt->close();
        $mysqli->close();
        return ["alcanzado" => $usado >= $plan["limite_usuarios"], "usado" => $usado, "limite" => $plan["limite_usuarios"]];
    }

    public static function estadoProductos() {
        $plan = self::obtenerActual();
        if (!$plan || $plan["limite_productos"] === null) {
            return ["alcanzado" => false, "usado" => null, "limite" => null];
        }
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT COUNT(*) AS cantidad FROM productos WHERE fk_idempresa = ?");
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $usado = intval($stmt->get_result()->fetch_assoc()["cantidad"]);
        $stmt->close();
        $mysqli->close();
        return ["alcanzado" => $usado >= $plan["limite_productos"], "usado" => $usado, "limite" => $plan["limite_productos"]];
    }

    // Ventas del mes calendario en curso (no anuladas) — es el límite que más le importa al
    // negocio: cuánto se está usando el sistema, no cuántos datos maestros tiene cargados.
    public static function estadoVentasMes() {
        $plan = self::obtenerActual();
        if (!$plan || $plan["limite_ventas_mes"] === null) {
            return ["alcanzado" => false, "usado" => null, "limite" => null];
        }
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT COUNT(*) AS cantidad FROM ventas
             WHERE fk_idempresa = ? AND estado != 'anulada' AND MONTH(fecha) = MONTH(CURDATE()) AND YEAR(fecha) = YEAR(CURDATE())"
        );
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $usado = intval($stmt->get_result()->fetch_assoc()["cantidad"]);
        $stmt->close();
        $mysqli->close();
        return ["alcanzado" => $usado >= $plan["limite_ventas_mes"], "usado" => $usado, "limite" => $plan["limite_ventas_mes"]];
    }
}
?>
