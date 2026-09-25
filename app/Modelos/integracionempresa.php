<?php
require_once __DIR__ . '/../Core/conexion.php';

// Credenciales de integraciones externas (hoy Mercado Pago, mañana AFIP/WooCommerce/etc.),
// una fila por empresa+tipo, cifradas en reposo con AES-256-GCM usando Config::APP_ENCRYPTION_KEY.
// El array de credenciales nunca sale de esta clase sin pasar por descifrar(); nadie más debería
// tocar la columna "credenciales" directamente.
class IntegracionEmpresa {

    // Sin una clave válida (64 hex) openssl cifraría con basura sin avisar y las credenciales
    // quedarían irrecuperables — mejor cortar acá con un error claro.
    private static function clave() {
        $clave = Config::APP_ENCRYPTION_KEY;
        if (!is_string($clave) || !preg_match('/^[0-9a-fA-F]{64}$/', $clave)) {
            throw new RuntimeException("APP_ENCRYPTION_KEY no configurada o inválida (ver app/Core/secretos.example.php).");
        }
        return hex2bin($clave);
    }

    private static function cifrar($datosArray) {
        $iv = random_bytes(12);
        $tag = "";
        $cifrado = openssl_encrypt(json_encode($datosArray), "aes-256-gcm", self::clave(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cifrado);
    }

    private static function descifrar($valorGuardado) {
        $crudo = base64_decode($valorGuardado);
        $iv = substr($crudo, 0, 12);
        $tag = substr($crudo, 12, 16);
        $cifrado = substr($crudo, 28);
        $json = openssl_decrypt($cifrado, "aes-256-gcm", self::clave(), OPENSSL_RAW_DATA, $iv, $tag);
        return $json !== false ? json_decode($json, true) : null;
    }

    // Guarda (o reemplaza) las credenciales de Mercado Pago de la empresa actual.
    public static function guardarMercadoPago($accessToken, $publicKey) {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $credenciales = self::cifrar(["access_token" => $accessToken, "public_key" => $publicKey]);
        $stmt = $mysqli->prepare(
            "INSERT INTO integraciones_empresa (fk_idempresa, tipo, credenciales, estado, fecha_conexion)
             VALUES (?, 'mercadopago', ?, 'activa', NOW())
             ON DUPLICATE KEY UPDATE credenciales = VALUES(credenciales), estado = 'activa', fecha_conexion = NOW()"
        );
        $stmt->bind_param("is", $fkIdEmpresa, $credenciales);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al guardar credenciales de Mercado Pago: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
        return $exito;
    }

    // ['access_token' => string, 'public_key' => string] de la empresa dada, o null si no
    // configuró Mercado Pago. $idEmpresa es explícito (no siempre hay sesión — el webhook de MP
    // no la tiene) en vez de asumir empresaActual().
    public static function obtenerMercadoPago($idEmpresa) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $stmt = $mysqli->prepare(
            "SELECT credenciales FROM integraciones_empresa WHERE fk_idempresa = ? AND tipo = 'mercadopago' AND estado = 'activa'"
        );
        $stmt->bind_param("i", $idEmpresa);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        if (!$fila) {
            return null;
        }
        return self::descifrar($fila["credenciales"]);
    }

    // Guarda (o reemplaza) las credenciales de WooCommerce de la empresa actual. $webhookSecret
    // es el que el admin define al crear el webhook del lado de WooCommerce — se usa para
    // verificar la firma de cada notificación entrante (ver woocommerce-webhook.php).
    public static function guardarWooCommerce($siteUrl, $consumerKey, $consumerSecret, $webhookSecret) {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $credenciales = self::cifrar([
            "site_url" => rtrim($siteUrl, "/"),
            "consumer_key" => $consumerKey,
            "consumer_secret" => $consumerSecret,
            "webhook_secret" => $webhookSecret,
        ]);
        $stmt = $mysqli->prepare(
            "INSERT INTO integraciones_empresa (fk_idempresa, tipo, credenciales, estado, fecha_conexion)
             VALUES (?, 'woocommerce', ?, 'activa', NOW())
             ON DUPLICATE KEY UPDATE credenciales = VALUES(credenciales), estado = 'activa', fecha_conexion = NOW()"
        );
        $stmt->bind_param("is", $fkIdEmpresa, $credenciales);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al guardar credenciales de WooCommerce: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
        return $exito;
    }

    // ['site_url', 'consumer_key', 'consumer_secret', 'webhook_secret'] de la empresa dada, o
    // null. $idEmpresa explícito por la misma razón que obtenerMercadoPago (el webhook de
    // WooCommerce tampoco tiene sesión).
    public static function obtenerWooCommerce($idEmpresa) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $stmt = $mysqli->prepare(
            "SELECT credenciales FROM integraciones_empresa WHERE fk_idempresa = ? AND tipo = 'woocommerce' AND estado = 'activa'"
        );
        $stmt->bind_param("i", $idEmpresa);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        if (!$fila) {
            return null;
        }
        return self::descifrar($fila["credenciales"]);
    }
}
?>
