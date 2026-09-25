<?php
require_once __DIR__ . '/../Core/config.php';

class WooCommerceNoConfiguradoException extends Exception {}
class WooCommerceApiException extends Exception {}

// Integración con la REST API de WooCommerce (API key por sitio, autenticación HTTP Basic con
// Consumer Key/Secret — es como WooCommerce lo documenta para sitios con HTTPS). A diferencia de
// Mercado Pago, WooCommerce no es un servicio central: cada empresa tiene su propio sitio
// WordPress, así que $credenciales siempre trae también site_url.
class WooCommerceService {

    public static function estaConfigurado($credenciales) {
        return !empty($credenciales["site_url"]) && !empty($credenciales["consumer_key"]) && !empty($credenciales["consumer_secret"]);
    }

    private static function verificarConfiguracion($credenciales) {
        if (!self::estaConfigurado($credenciales)) {
            throw new WooCommerceNoConfiguradoException(
                "WooCommerce no está configurado todavía para esta empresa. Completá la URL del sitio " .
                "y las API keys en Integraciones (WooCommerce > Ajustes > Avanzado > API REST)."
            );
        }
    }

    /**
     * Trae un pedido por id directo de la API — nunca hay que confiar solo en el payload que
     * manda el webhook, siempre re-consultar contra la fuente real (mismo principio que con
     * Mercado Pago).
     */
    public static function obtenerPedido($credenciales, $idPedido) {
        self::verificarConfiguracion($credenciales);
        return self::llamarApi($credenciales, "GET", "/wp-json/wc/v3/orders/" . urlencode($idPedido));
    }

    /**
     * Verifica que una notificación de webhook realmente venga de WooCommerce: WooCommerce firma
     * el cuerpo crudo del request con HMAC-SHA256 usando el secret configurado al crear el
     * webhook, codificado en base64, en el header X-WC-Webhook-Signature.
     */
    public static function verificarFirma($cuerpoCrudo, $firmaRecibida, $webhookSecret) {
        if (empty($webhookSecret) || empty($firmaRecibida)) {
            return false;
        }
        $firmaEsperada = base64_encode(hash_hmac("sha256", $cuerpoCrudo, $webhookSecret, true));
        return hash_equals($firmaEsperada, $firmaRecibida);
    }

    private static function llamarApi($credenciales, $metodo, $endpoint, $payload = null) {
        $url = $credenciales["site_url"] . $endpoint;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $metodo);
        curl_setopt($ch, CURLOPT_USERPWD, $credenciales["consumer_key"] . ":" . $credenciales["consumer_secret"]);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $respuestaCruda = curl_exec($ch);
        $error = curl_error($ch);
        $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($respuestaCruda === false) {
            throw new WooCommerceApiException("Error de conexión con WooCommerce: $error");
        }

        $respuesta = json_decode($respuestaCruda, true);
        if ($codigoHttp >= 400) {
            $mensaje = $respuesta["message"] ?? $respuestaCruda;
            throw new WooCommerceApiException("WooCommerce respondió $codigoHttp: $mensaje");
        }

        return $respuesta;
    }
}
?>
