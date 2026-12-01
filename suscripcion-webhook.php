<?php
// Notificaciones de Mercado Pago sobre las suscripciones al SaaS (cuenta de la PLATAFORMA).
// Se configura en el panel de Mercado Pago > Tus integraciones > (tu aplicación) > Webhooks, con
// esta URL y los eventos "Planes y suscripciones" (subscription_preapproval y
// subscription_authorized_payment). Ver DEPLOY.md.
//
// No se confía en el contenido de la notificación: solo se toma el id y se vuelve a consultar
// la suscripción en la API (SuscripcionService::sincronizar). Responde 200 aunque no se pueda
// procesar, para que Mercado Pago no reintente para siempre; los problemas quedan en el log.

define("SIN_SESION", true);
include_once "app/Core/config.php";
require_once "app/Servicios/SuscripcionService.php";

header("Content-Type: application/json");

function responderWebhook($codigo, $procesado, $motivo = null) {
    http_response_code($codigo);
    $cuerpo = ["recibido" => true, "procesado" => $procesado];
    if ($motivo !== null) {
        $cuerpo["motivo"] = $motivo;
    }
    echo json_encode($cuerpo);
    exit;
}

$cuerpo = json_decode(file_get_contents("php://input"), true) ?: [];
// PHP convierte "data.id" de la URL en "data_id".
$tipo = $_GET["type"] ?? $_GET["topic"] ?? ($cuerpo["type"] ?? null);
$idRecurso = $_GET["data_id"] ?? $_GET["id"] ?? ($cuerpo["data"]["id"] ?? null);

if (!$tipo || !$idRecurso) {
    responderWebhook(200, false, "sin tipo o id");
}

if (!SuscripcionService::firmaValida($_SERVER["HTTP_X_SIGNATURE"] ?? "", $_SERVER["HTTP_X_REQUEST_ID"] ?? "", $_GET["data_id"] ?? "")) {
    error_log("Webhook de suscripciones con firma inválida (tipo $tipo).");
    responderWebhook(401, false, "firma inválida");
}

if (!SuscripcionService::estaConfigurado()) {
    error_log("Webhook de suscripciones recibido pero MP_PLATAFORMA_ACCESS_TOKEN / APP_URL no están configurados.");
    responderWebhook(200, false, "no configurado");
}

try {
    if (in_array($tipo, ["subscription_preapproval", "preapproval"], true)) {
        $estado = SuscripcionService::sincronizar($idRecurso);
    } elseif (in_array($tipo, ["subscription_authorized_payment", "authorized_payment"], true)) {
        $estado = SuscripcionService::sincronizarPorCobro($idRecurso);
    } else {
        responderWebhook(200, false, "tipo ignorado");
    }
    responderWebhook(200, $estado !== null);
} catch (Exception $e) {
    error_log("Webhook de suscripciones: " . $e->getMessage());
    responderWebhook(200, false, "error interno");
}
