<?php
// Endpoint público: lo llama Mercado Pago server-to-server, nunca un usuario logueado.
// No debe incluir header.php ni requerirLogin(). Siempre responde 200 para evitar que
// Mercado Pago reintente indefinidamente, incluso si internamente no se pudo procesar
// (por ejemplo, si la empresa todavía no cargó sus credenciales de Mercado Pago).

define("SIN_SESION", true);
include_once "app/Core/config.php";
include_once "app/Modelos/pagomercadopago.php";
include_once "app/Modelos/integracionempresa.php";
include_once "app/Modelos/venta.php";
require_once "app/Servicios/MercadoPagoService.php";

// "?empresa=N" viene de la notification_url que armamos al crear la preferencia (ver
// MercadoPagoService::crearPreferencia) — es la única forma que tiene este endpoint sin sesión
// de saber de qué empresa es el pago, y por lo tanto qué access token usar para ir a
// consultarlo. Sin esto no hay forma de resolver el huevo-o-la-gallina (hace falta el token
// para preguntarle a la API de MP a quién pertenece el pago).
$idEmpresa = intval($_GET["empresa"] ?? 0);
$credenciales = $idEmpresa > 0 ? IntegracionEmpresa::obtenerMercadoPago($idEmpresa) : null;
$accessToken = $credenciales["access_token"] ?? "";

header("Content-Type: application/json");

// Mercado Pago manda la notificación de dos formas según la integración:
//  - IPN (histórica): querystring ?topic=payment&id=123
//  - Webhooks (actual): POST con body JSON {"type":"payment","data":{"id":"123"}}
$tipo = $_GET["topic"] ?? $_GET["type"] ?? null;
$idRecurso = $_GET["id"] ?? $_GET["data_id"] ?? null;

if ($tipo === null || $idRecurso === null) {
    $cuerpo = json_decode(file_get_contents("php://input"), true);
    $tipo = $tipo ?? ($cuerpo["type"] ?? null);
    $idRecurso = $idRecurso ?? ($cuerpo["data"]["id"] ?? null);
}

if ($tipo !== "payment" || !$idRecurso) {
    http_response_code(200);
    echo json_encode(["recibido" => true, "procesado" => false, "motivo" => "notificación ignorada (no es de tipo payment)"]);
    exit;
}

try {
    $datosPago = MercadoPagoService::obtenerPago($accessToken, $idRecurso);

    // external_reference es el idventa que mandamos al crear la preferencia (ver
    // MercadoPagoService::crearPreferencia). No usar datosPago["order"]["id"]: ese es el id del
    // merchant_order, no el de nuestra preferencia, y nunca va a matchear con lo que guardamos.
    $idVenta = intval($datosPago["external_reference"] ?? 0);
    $estadoMp = $datosPago["status"] ?? "pendiente"; // approved | rejected | pending | cancelled ...
    $mapaEstados = [
        "approved" => "aprobado",
        "rejected" => "rechazado",
        "cancelled" => "cancelado",
        "pending" => "pendiente",
        "in_process" => "pendiente",
    ];
    $estado = $mapaEstados[$estadoMp] ?? "pendiente";

    $pago = new PagoMercadoPago();
    if ($idVenta > 0) {
        // Ambos updates filtran por $idEmpresa: si el external_reference apunta a una venta de
        // otra empresa, simplemente no matchean ninguna fila.
        $pago->actualizarEstadoPorVenta($idEmpresa, $idVenta, $estado, $idRecurso);

        // Recién cuando el pago está aprobado sabemos la comisión REAL que cobró Mercado Pago
        // (fee_details en la respuesta de la API) — es la pieza clave de "ganancia real" vs.
        // "ganancia estimada". No se calcula ni se estima: se toma tal cual la devuelve MP.
        if ($estado === "aprobado" && !empty($datosPago["fee_details"])) {
            $comisionTotal = array_sum(array_column($datosPago["fee_details"], "amount"));
            $venta = new Venta();
            $venta->actualizarComisionPago($idEmpresa, $idVenta, $comisionTotal);
        }
    }

    terminarRespuesta(json_encode(["recibido" => true, "procesado" => true]));
    // Cobro aprobado: si el negocio activó la facturación automática, se factura la venta.
    if ($idVenta > 0 && $estado === "aprobado") {
        $_SESSION = ["idempresa" => $idEmpresa];
        require_once __DIR__ . "/app/Servicios/FacturacionService.php";
        FacturacionService::facturarAutomaticamente($idVenta);
    }
} catch (MercadoPagoNoConfiguradoException $e) {
    error_log("Webhook Mercado Pago recibido para empresa $idEmpresa pero no tiene credenciales configuradas: " . $e->getMessage());
    http_response_code(200);
    echo json_encode(["recibido" => true, "procesado" => false, "motivo" => "Mercado Pago no configurado"]);
} catch (Exception $e) {
    error_log("Error procesando webhook de Mercado Pago: " . $e->getMessage());
    http_response_code(200);
    echo json_encode(["recibido" => true, "procesado" => false, "motivo" => "error interno"]);
}
