<?php
require_once __DIR__ . '/../Core/config.php';

class MercadoPagoNoConfiguradoException extends Exception {}
class MercadoPagoApiException extends Exception {}

// Integración con Mercado Pago vía Checkout Pro (API REST directa por cURL, sin el SDK oficial
// mercadopago/dx-php — este entorno no tiene acceso a internet para instalarlo por Composer,
// pero la API de Checkout Pro es JSON plano y no lo requiere). Se puede migrar al SDK más
// adelante sin cambiar la forma de uso de este servicio.
//
// Hasta que Config::MP_ACCESS_TOKEN tenga una credencial real (de prueba o de producción),
// crearPreferencia() lanza MercadoPagoNoConfiguradoException sin intentar ninguna llamada de red.
class MercadoPagoService {

    const API_BASE = "https://api.mercadopago.com";

    public static function estaConfigurado() {
        return Config::MP_ACCESS_TOKEN !== "";
    }

    private static function verificarConfiguracion() {
        if (!self::estaConfigurado()) {
            throw new MercadoPagoNoConfiguradoException(
                "Mercado Pago no está configurado todavía. Falta completar MP_ACCESS_TOKEN en " .
                "app/Core/config.php con el access token de la cuenta de Mercado Pago del negocio " .
                "(Panel de desarrolladores > Tus integraciones > Credenciales)."
            );
        }
    }

    /**
     * Crea una preferencia de pago (Checkout Pro) para una venta puntual y devuelve
     * ['preference_id' => ..., 'init_point' => ...] — init_point es la URL a la que se
     * redirige al cliente para pagar. La confirmación real del pago llega después, de forma
     * asíncrona, al webhook (ver mercadopago-webhook.php), nunca en esta misma llamada.
     *
     * $datosVenta esperado: ['idventa' => int, 'titulo' => string, 'cantidad' => int, 'precio_unitario' => float]
     */
    public static function crearPreferencia(array $datosVenta) {
        self::verificarConfiguracion();

        $payload = [
            "items" => [[
                "title" => $datosVenta["titulo"],
                "quantity" => intval($datosVenta["cantidad"]),
                "unit_price" => floatval($datosVenta["precio_unitario"]),
                "currency_id" => "ARS",
            ]],
            "external_reference" => (string) $datosVenta["idventa"],
        ];
        if (Config::MP_WEBHOOK_URL !== "") {
            $payload["notification_url"] = Config::MP_WEBHOOK_URL;
        }

        $respuesta = self::llamarApi("POST", "/checkout/preferences", $payload);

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
    public static function obtenerPago($mpPaymentId) {
        self::verificarConfiguracion();
        return self::llamarApi("GET", "/v1/payments/" . urlencode($mpPaymentId));
    }

    private static function llamarApi($metodo, $endpoint, $payload = null) {
        $ch = curl_init(self::API_BASE . $endpoint);
        $headers = [
            "Authorization: Bearer " . Config::MP_ACCESS_TOKEN,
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
