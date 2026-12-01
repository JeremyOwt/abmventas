<?php
require_once __DIR__ . '/../Core/conexion.php';
require_once __DIR__ . '/MercadoPagoService.php';

class SuscripcionException extends Exception {}

// Cobro mensual de los planes del SaaS con Suscripciones de Mercado Pago ("preapproval" sin plan
// asociado, pago pendiente): el admin de la empresa elige un plan, lo mandamos al checkout de
// Mercado Pago, y Mercado Pago cobra todos los meses solo. El dinero va a la cuenta de la
// PLATAFORMA (Config::MP_PLATAFORMA_ACCESS_TOKEN), no a la de la empresa.
//
// Reglas:
// - El plan Básico es gratis y no pasa por acá.
// - La verdad sobre el estado de una suscripción es siempre la API de Mercado Pago: el webhook y
//   la vuelta del checkout solo avisan "algo cambió" y acá se vuelve a consultar (sincronizar).
// - La empresa y el plan de cada suscripción salen de nuestra tabla suscripciones_mp, nunca de
//   datos que vengan de afuera.
// - authorized  -> el plan pago queda activo sin vencimiento (vigente_hasta = NULL).
// - cancelled / paused (la cancela el admin, o Mercado Pago después de no poder cobrar) -> el
//   plan sigue hasta la fecha ya pagada (vigente_hasta) y después la empresa queda en Básico.
class SuscripcionService {

    public static function estaConfigurado() {
        return Config::MP_PLATAFORMA_ACCESS_TOKEN !== "" && Config::APP_URL !== "";
    }

    public static function idPlanBasico() {
        $mysqli = obtenerConexion();
        $fila = $mysqli->query("SELECT idplan FROM planes WHERE nombre = 'Basico' LIMIT 1")->fetch_assoc();
        return $fila ? intval($fila["idplan"]) : null;
    }

    public static function obtenerPlan($idPlan) {
        $mysqli = obtenerConexion();
        $idPlan = intval($idPlan);
        $stmt = $mysqli->prepare("SELECT idplan, nombre, precio_mensual FROM planes WHERE idplan = ?");
        $stmt->bind_param("i", $idPlan);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $fila ?: null;
    }

    // Suscripción paga al día (authorized) de la empresa, o null.
    public static function obtenerAutorizada($idEmpresa) {
        return self::obtenerUltimaPorEstado($idEmpresa, ["authorized"]);
    }

    // Última suscripción iniciada que todavía no se pagó (el admin fue al checkout y no terminó).
    public static function obtenerPendiente($idEmpresa) {
        return self::obtenerUltimaPorEstado($idEmpresa, ["pending"]);
    }

    private static function obtenerUltimaPorEstado($idEmpresa, array $estados) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $marcadores = implode(",", array_fill(0, count($estados), "?"));
        $stmt = $mysqli->prepare(
            "SELECT S.*, P.nombre AS plan_nombre FROM suscripciones_mp S INNER JOIN planes P ON P.idplan = S.fk_idplan
             WHERE S.fk_idempresa = ? AND S.estado IN ($marcadores) ORDER BY S.idsuscripcionmp DESC LIMIT 1"
        );
        $tipos = "i" . str_repeat("s", count($estados));
        $stmt->bind_param($tipos, $idEmpresa, ...$estados);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $fila ?: null;
    }

    // Crea la suscripción en Mercado Pago y devuelve la URL del checkout (init_point) a la que
    // hay que mandar al admin. Lanza SuscripcionException con un mensaje para mostrar.
    public static function iniciar($idEmpresa, $idPlan, $payerEmail, $razonSocial) {
        if (!self::estaConfigurado()) {
            throw new SuscripcionException("El cobro de planes todavía no está habilitado. Escribinos a soporte.");
        }
        $plan = self::obtenerPlan($idPlan);
        if (!$plan || floatval($plan["precio_mensual"]) <= 0) {
            throw new SuscripcionException("Ese plan no se puede contratar online.");
        }
        if (!filter_var($payerEmail, FILTER_VALIDATE_EMAIL)) {
            throw new SuscripcionException("Ingresá el correo de tu cuenta de Mercado Pago.");
        }
        $autorizada = self::obtenerAutorizada($idEmpresa);
        if ($autorizada && intval($autorizada["fk_idplan"]) === intval($plan["idplan"])) {
            throw new SuscripcionException("Ya tenés contratado ese plan.");
        }

        // Si había un checkout sin terminar, se descarta: queda solo el nuevo.
        $pendiente = self::obtenerPendiente($idEmpresa);
        if ($pendiente) {
            self::cancelarEnMercadoPago($pendiente["preapproval_id"]);
            self::marcarEstadoLocal($pendiente["preapproval_id"], "cancelled");
        }

        $monto = round(floatval($plan["precio_mensual"]), 2);
        $razon = mb_substr("Plan " . $plan["nombre"] . " - " . $razonSocial, 0, 120);
        $respuesta = MercadoPagoService::solicitud(Config::MP_PLATAFORMA_ACCESS_TOKEN, "POST", "/preapproval", [
            "reason" => $razon,
            "external_reference" => "empresa-" . intval($idEmpresa) . "-plan-" . intval($plan["idplan"]),
            "payer_email" => $payerEmail,
            "auto_recurring" => [
                "frequency" => 1,
                "frequency_type" => "months",
                "transaction_amount" => $monto,
                "currency_id" => "ARS",
            ],
            "back_url" => rtrim(Config::APP_URL, "/") . "/empresa-plan.php?mp=volver",
            "status" => "pending",
        ]);

        if (empty($respuesta["id"]) || empty($respuesta["init_point"])) {
            error_log("Suscripción: Mercado Pago no devolvió id/init_point: " . json_encode($respuesta));
            throw new SuscripcionException("Mercado Pago no pudo iniciar la suscripción. Probá de nuevo en unos minutos.");
        }

        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $idPlanInt = intval($plan["idplan"]);
        $stmt = $mysqli->prepare(
            "INSERT INTO suscripciones_mp (fk_idempresa, fk_idplan, preapproval_id, monto, payer_email, estado, init_point)
             VALUES (?, ?, ?, ?, ?, 'pending', ?)"
        );
        $stmt->bind_param("iisdss", $idEmpresa, $idPlanInt, $respuesta["id"], $monto, $payerEmail, $respuesta["init_point"]);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            error_log("Suscripción: no se pudo guardar la preapproval " . $respuesta["id"]);
            throw new SuscripcionException("No se pudo iniciar la suscripción. Probá de nuevo.");
        }
        self::registrarEvento($idEmpresa, "checkout_iniciado", "Plan " . $plan["nombre"] . " $" . number_format($monto, 2, ",", "."));
        return $respuesta["init_point"];
    }

    // Vuelve a leer la suscripción en Mercado Pago y aplica su estado. Idempotente: se puede
    // llamar las veces que sea, en cualquier orden. Devuelve el estado, o null si no es nuestra.
    public static function sincronizar($preapprovalId) {
        $preapprovalId = (string)$preapprovalId;
        if ($preapprovalId === "" || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $preapprovalId)) {
            return null;
        }
        $datos = MercadoPagoService::solicitud(Config::MP_PLATAFORMA_ACCESS_TOKEN, "GET", "/preapproval/" . rawurlencode($preapprovalId));
        if (($datos["id"] ?? null) !== $preapprovalId) {
            error_log("Suscripción: la API devolvió otra preapproval al pedir $preapprovalId.");
            return null;
        }
        $estado = (string)($datos["status"] ?? "");
        $proximoCobro = !empty($datos["next_payment_date"]) ? date("Y-m-d H:i:s", strtotime($datos["next_payment_date"])) : null;
        $montoMp = round(floatval($datos["auto_recurring"]["transaction_amount"] ?? 0), 2);
        $monedaMp = $datos["auto_recurring"]["currency_id"] ?? "";

        $mysqli = obtenerConexion();
        $mysqli->begin_transaction();

        $stmt = $mysqli->prepare("SELECT * FROM suscripciones_mp WHERE preapproval_id = ? FOR UPDATE");
        $stmt->bind_param("s", $preapprovalId);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$fila) {
            $mysqli->rollback();
            error_log("Suscripción: notificación de una preapproval que no es nuestra ($preapprovalId).");
            return null;
        }

        $idEmpresa = intval($fila["fk_idempresa"]);
        $idPlan = intval($fila["fk_idplan"]);
        $estadoAnterior = $fila["estado"];
        $proximoCobroAnterior = $fila["proximo_cobro"];

        // Si alguien cambió el monto o la moneda del lado de Mercado Pago, no se activa nada.
        if ($estado === "authorized" && ($monedaMp !== "ARS" || abs($montoMp - floatval($fila["monto"])) > 0.009)) {
            $mysqli->rollback();
            error_log("Suscripción $preapprovalId: monto/moneda no coinciden ($montoMp $monedaMp vs {$fila['monto']} ARS). No se activa.");
            self::registrarEvento($idEmpresa, "monto_no_coincide", "$montoMp $monedaMp");
            return $estado;
        }

        $stmt = $mysqli->prepare("UPDATE suscripciones_mp SET estado = ?, proximo_cobro = ?, fecha_actualizacion = NOW() WHERE idsuscripcionmp = ?");
        $idFila = intval($fila["idsuscripcionmp"]);
        $stmt->bind_param("ssi", $estado, $proximoCobro, $idFila);
        $stmt->execute();
        $stmt->close();

        $otrasACancelar = [];
        if ($estado === "authorized") {
            $proximaFecha = $proximoCobro ? substr($proximoCobro, 0, 10) : null;
            $stmt = $mysqli->prepare(
                "UPDATE suscripciones SET fk_idplan = ?, estado = 'activa', vigente_hasta = NULL, fecha_proxima_facturacion = ? WHERE fk_idempresa = ?"
            );
            $stmt->bind_param("isi", $idPlan, $proximaFecha, $idEmpresa);
            $stmt->execute();
            $stmt->close();

            // Cambio de plan: la suscripción anterior se da de baja para no cobrar dos veces.
            $stmt = $mysqli->prepare("SELECT preapproval_id FROM suscripciones_mp WHERE fk_idempresa = ? AND estado = 'authorized' AND idsuscripcionmp <> ?");
            $stmt->bind_param("ii", $idEmpresa, $idFila);
            $stmt->execute();
            $resultado = $stmt->get_result();
            while ($otra = $resultado->fetch_assoc()) {
                $otrasACancelar[] = $otra["preapproval_id"];
            }
            $stmt->close();
        } elseif (in_array($estado, ["cancelled", "paused"], true) && $estadoAnterior === "authorized") {
            // ¿Era ésta la que sostenía el plan pago? (puede haber otra autorizada si fue un cambio de plan)
            $stmt = $mysqli->prepare("SELECT COUNT(*) AS c FROM suscripciones_mp WHERE fk_idempresa = ? AND estado = 'authorized' AND idsuscripcionmp <> ?");
            $stmt->bind_param("ii", $idEmpresa, $idFila);
            $stmt->execute();
            $otrasAutorizadas = intval($stmt->get_result()->fetch_assoc()["c"]);
            $stmt->close();

            if ($otrasAutorizadas === 0) {
                // Lo ya pagado se respeta: el plan sigue hasta la fecha del cobro que ya no va a ocurrir.
                $hasta = ($proximoCobroAnterior && strtotime($proximoCobroAnterior) > time())
                    ? substr($proximoCobroAnterior, 0, 10)
                    : date("Y-m-d");
                $stmt = $mysqli->prepare(
                    "UPDATE suscripciones SET vigente_hasta = ?, fecha_proxima_facturacion = NULL WHERE fk_idempresa = ? AND fk_idplan = ?"
                );
                $stmt->bind_param("sii", $hasta, $idEmpresa, $idPlan);
                $stmt->execute();
                $stmt->close();
            }
        }

        $mysqli->commit();

        if ($estado !== $estadoAnterior) {
            self::registrarEvento($idEmpresa, "estado_" . $estado, "Plan id $idPlan, preapproval $preapprovalId");
        }

        foreach ($otrasACancelar as $idOtra) {
            if (self::cancelarEnMercadoPago($idOtra)) {
                self::marcarEstadoLocal($idOtra, "cancelled");
                self::registrarEvento($idEmpresa, "reemplazada", "preapproval $idOtra");
            }
        }

        return $estado;
    }

    // El admin cancela su plan pago. Sigue activo hasta la fecha ya pagada.
    public static function cancelar($idEmpresa) {
        $autorizada = self::obtenerAutorizada($idEmpresa);
        if (!$autorizada) {
            throw new SuscripcionException("No tenés una suscripción paga activa.");
        }
        if (!self::cancelarEnMercadoPago($autorizada["preapproval_id"])) {
            throw new SuscripcionException("Mercado Pago no pudo cancelar la suscripción. Probá de nuevo en unos minutos.");
        }
        self::registrarEvento($idEmpresa, "cancelacion_pedida", "Plan " . $autorizada["plan_nombre"]);
        self::sincronizar($autorizada["preapproval_id"]);
    }

    // Para un webhook de cobro ("subscription_authorized_payment"): busca a qué suscripción
    // pertenece el cobro y la sincroniza (así se actualiza la fecha del próximo cobro).
    public static function sincronizarPorCobro($idCobro) {
        if (!preg_match('/^[0-9]{1,30}$/', (string)$idCobro)) {
            return null;
        }
        $cobro = MercadoPagoService::solicitud(Config::MP_PLATAFORMA_ACCESS_TOKEN, "GET", "/authorized_payments/" . $idCobro);
        $preapprovalId = $cobro["preapproval_id"] ?? "";
        return $preapprovalId !== "" ? self::sincronizar($preapprovalId) : null;
    }

    private static function cancelarEnMercadoPago($preapprovalId) {
        try {
            MercadoPagoService::solicitud(Config::MP_PLATAFORMA_ACCESS_TOKEN, "PUT", "/preapproval/" . rawurlencode($preapprovalId), ["status" => "cancelled"]);
            return true;
        } catch (Exception $e) {
            error_log("Suscripción: no se pudo cancelar $preapprovalId en Mercado Pago: " . $e->getMessage());
            return false;
        }
    }

    private static function marcarEstadoLocal($preapprovalId, $estado) {
        $mysqli = obtenerConexion();
        $stmt = $mysqli->prepare("UPDATE suscripciones_mp SET estado = ?, fecha_actualizacion = NOW() WHERE preapproval_id = ?");
        $stmt->bind_param("ss", $estado, $preapprovalId);
        $stmt->execute();
        $stmt->close();
    }

    public static function registrarEvento($idEmpresa, $tipo, $detalle = null) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $detalle = $detalle !== null ? mb_substr($detalle, 0, 255) : null;
        $stmt = $mysqli->prepare("INSERT INTO suscripcion_eventos (fk_idempresa, tipo, detalle) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $idEmpresa, $tipo, $detalle);
        $stmt->execute();
        $stmt->close();
    }

    // Valida la firma x-signature de una notificación de Mercado Pago. Si no hay secret
    // configurado devuelve true (igual todo se re-consulta contra la API antes de aplicarse).
    public static function firmaValida($xSignature, $xRequestId, $dataId) {
        $secret = Config::MP_PLATAFORMA_WEBHOOK_SECRET;
        if ($secret === "") {
            return true;
        }
        $ts = null;
        $v1 = null;
        foreach (explode(",", (string)$xSignature) as $parte) {
            $par = explode("=", trim($parte), 2);
            if (count($par) === 2) {
                if ($par[0] === "ts") { $ts = $par[1]; }
                if ($par[0] === "v1") { $v1 = $par[1]; }
            }
        }
        if ($ts === null || $v1 === null) {
            return false;
        }
        // Plantilla documentada por Mercado Pago; los pares que no vienen se omiten.
        $manifiesto = "";
        if ((string)$dataId !== "") { $manifiesto .= "id:" . strtolower((string)$dataId) . ";"; }
        if ((string)$xRequestId !== "") { $manifiesto .= "request-id:" . $xRequestId . ";"; }
        $manifiesto .= "ts:" . $ts . ";";
        return hash_equals(hash_hmac("sha256", $manifiesto, $secret), $v1);
    }
}
?>
