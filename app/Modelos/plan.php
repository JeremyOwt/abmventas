<?php
require_once __DIR__ . '/../Core/conexion.php';

// Límites del plan de la empresa actual. Un límite NULL significa "sin tope" (plan Premium).
// No hay cobro automático todavía: el plan lo cambia a mano el dueño de la plataforma
// (ver empresa-plan.php), no un checkout de verdad.
class Plan {

    // Llamar ANTES de chequear un límite y crear el registro (producto, usuario, venta). Toma un
    // candado de MySQL por empresa, así el "¿llegó al límite?" + el alta de dos requests
    // simultáneos de la misma empresa pasan de a uno (si no, los dos veían "queda 1 lugar" y el
    // plan se pasaba). El candado vive en la conexión compartida del request y MySQL lo libera
    // solo al cerrarse, así que no hace falta soltarlo a mano. Espera hasta 10 segundos.
    public static function bloquearLimites() {
        $mysqli = obtenerConexion();
        $nombre = "limites_plan_empresa_" . intval(empresaActual());
        $stmt = $mysqli->prepare("SELECT GET_LOCK(?, 10)");
        $stmt->bind_param("s", $nombre);
        $stmt->execute();
        $obtenido = intval($stmt->get_result()->fetch_row()[0] ?? 0) === 1;
        $stmt->close();
        if (!$obtenido) {
            error_log("No se pudo tomar el candado de límites del plan ($nombre).");
        }
        return $obtenido;
    }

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

    // No hay cambiarPlan(): el admin de una empresa no puede cambiarse el plan (sería pasarse
    // gratis a Premium). Mientras no exista cobro de suscripciones, el dueño de la plataforma
    // cambia el plan a mano en la tabla suscripciones.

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
