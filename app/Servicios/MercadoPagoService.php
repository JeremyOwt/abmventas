<?php
require_once __DIR__ . '/../Core/config.php';

class MercadoPagoNoConfiguradoException extends Exception {}
class MercadoPagoApiException extends Exception {}

// Integración con Mercado Pago vía Checkout Pro (API REST directa por cURL, sin el SDK oficial
// mercadopago/dx-php — este entorno no tiene acceso a internet para instalarlo por Composer,
// pero la API de Checkout Pro es JSON plano y no lo requiere). Se puede migrar al SDK más
// adelante sin cambiar la forma de uso de este servicio.
//
// El access token es siempre un parámetro explícito, nunca una constante global: cada empresa
// tiene su propia cuenta de Mercado Pago (ver IntegracionEmpresa). Esto también es lo que hace
// posible que mercadopago-webhook.php funcione sin sesión — recibe el token de la empresa dueña
// de la venta, resuelto por idventa, no por empresaActual().
class MercadoPagoService {

    const API_BASE = "https://api.mercadopago.com";

    public static function estaConfigurado($accessToken) {
        return $accessToken !== null && $accessToken !== "";
    }

    private static function verificarConfiguracion($accessToken) {
        if (!self::estaConfigurado($accessToken)) {
            throw new MercadoPagoNoConfiguradoException(
                "Mercado Pago no está configurado todavía para esta empresa. Completá el access token " .
                "en Integraciones (Panel de desarrolladores de Mercado Pago > Tus integraciones > Credenciales)."
            );
        }
    }

    /**
     * Crea una preferencia de pago (Checkout Pro) para una venta puntual y devuelve
     * ['preference_id' => ..., 'init_point' => ...] — init_point es la URL a la que se
     * redirige al cliente para pagar. La confirmación real del pago llega después, de forma
     * asíncrona, al webhook (ver mercadopago-webhook.php), nunca en esta misma llamada.
     *
     * $datosVenta esperado: ['idventa' => int, 'idempresa' => int, 'items' => [['titulo' => string, 'cantidad' => int, 'precio_unitario' => float], ...]]
     * Una venta puede tener varios productos (carrito) — cada uno se manda como un ítem separado
     * de la preferencia, Checkout Pro ya soporta esto de forma nativa.
     */
    public static function crearPreferencia($accessToken, array $datosVenta) {
        self::verificarConfiguracion($accessToken);

        $items = [];
        foreach ($datosVenta["items"] as $item) {
            $items[] = [
                "title" => $item["titulo"],
                "quantity" => intval($item["cantidad"]),
                "unit_price" => floatval($item["precio_unitario"]),
                "currency_id" => "ARS",
            ];
        }

        $payload = [
            "items" => $items,
            "external_reference" => (string) $datosVenta["idventa"],
        ];
        if (Config::MP_WEBHOOK_URL !== "") {
            // "?empresa=N" es lo único que le permite al webhook (que no tiene sesión) saber de
            // qué empresa es este pago, para ir a buscar el access token correcto antes de
            // siquiera poder consultar la API de MP.
            $payload["notification_url"] = Config::MP_WEBHOOK_URL . "?empresa=" . intval($datosVenta["idempresa"]);
        }

        $respuesta = self::llamarApi($accessToken, "POST", "/checkout/preferences", $payload);

        if (!isset($respuesta["id"]) || !isset($respuesta["init_point"])) {
            throw new MercadoPagoApiException(
                "Mercado Pago no devolvió una preferencia válida: " . json_encode($respuesta)
            );
        }

        return [
            "preference_id" => $respuesta["id"],
            "init_point" => $respuesta["init_point"],
        ];
    }

    /**
     * Consulta el estado de un pago por su id (se usa desde el webhook, que solo recibe el id
     * y tiene que ir a buscar los detalles — nunca hay que confiar en los datos que manda la
     * notificación en sí, siempre re-consultar contra la API).
     */
    public static function obtenerPago($accessToken, $mpPaymentId) {
        self::verificarConfiguracion($accessToken);
        return self::llamarApi($accessToken, "GET", "/v1/payments/" . urlencode($mpPaymentId));
    }

    // Llamada genérica a la API (la usa también SuscripcionService, con el token de la plataforma).
    public static function solicitud($accessToken, $metodo, $endpoint, $payload = null) {
        self::verificarConfiguracion($accessToken);
        return self::llamarApi($accessToken, $metodo, $endpoint, $payload);
    }

    // Solo para pruebas automáticas: con APP_DEBUG activo se puede apuntar a un Mercado Pago
    // simulado (variable de entorno MP_API_BASE_TEST). En producción siempre es la API real.
    private static function apiBase() {
        $base = getenv("MP_API_BASE_TEST");
        return (SECRETO_APP_DEBUG && $base) ? rtrim($base, "/") : self::API_BASE;
    }

    private static function llamarApi($accessToken, $metodo, $endpoint, $payload = null) {
        $ch = curl_init(self::apiBase() . $endpoint);
        $headers = [
            "Authorization: Bearer " . $accessToken,
            "Content-Type: application/json",
        ];
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $metodo);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $respuestaCruda = curl_exec($ch);
        $error = curl_error($ch);
        $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($respuestaCruda === false) {
            throw new MercadoPagoApiException("Error de conexión con Mercado Pago: $error");
        }

        $respuesta = json_decode($respuestaCruda, true);
        if ($codigoHttp >= 400) {
            $mensaje = $respuesta["message"] ?? $respuestaCruda;
            throw new MercadoPagoApiException("Mercado Pago respondió $codigoHttp: $mensaje");
        }

        return $respuesta;
    }
}
?>
