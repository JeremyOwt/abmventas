<?php
// Endpoint público: lo llama Mercado Pago server-to-server, nunca un usuario logueado.
// No debe incluir header.php ni requerirLogin(). Siempre responde 200 para evitar que
// Mercado Pago reintente indefinidamente, incluso si internamente no se pudo procesar
// (por ejemplo, si todavía no hay MP_ACCESS_TOKEN configurado).

include_once "app/Core/config.php";
include_once "app/Modelos/pagomercadopago.php";
require_once "app/Servicios/MercadoPagoService.php";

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
    $datosPago = MercadoPagoService::obtenerPago($idRecurso);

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
        $pago->actualizarEstadoPorVenta($idVenta, $estado, $idRecurso);
    }

    http_response_code(200);
    echo json_encode(["recibido" => true, "procesado" => true]);
} catch (MercadoPagoNoConfiguradoException $e) {
    error_log("Webhook Mercado Pago recibido pero MP_ACCESS_TOKEN no está configurado: " . $e->getMessage());
    http_response_code(200);
    echo json_encode(["recibido" => true, "procesado" => false, "motivo" => "Mercado Pago no configurado"]);
} catch (Exception $e) {
    error_log("Error procesando webhook de Mercado Pago: " . $e->getMessage());
    http_response_code(200);
    echo json_encode(["recibido" => true, "procesado" => false, "motivo" => "error interno"]);
}
