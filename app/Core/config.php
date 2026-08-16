<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

//Iniciamos la session

date_default_timezone_set('America/Argentina/Buenos_Aires');
//date_default_timezone_set("America/Bogota");


class Config {
    const BBDD_HOST = "127.0.0.1"; //127.0.0.1
    const BBDD_PORT = "3306"; //3306
    const BBDD_USUARIO = "root"; //root
    const BBDD_CLAVE = "";
    const BBDD_NOMBRE = "abmventas";

    // Datos del negocio para los comprobantes en PDF. Editar con los datos reales antes de usar en producción.
    const NEGOCIO_NOMBRE = "Mi Negocio";
    const NEGOCIO_CUIT = "";
    const NEGOCIO_DOMICILIO = "";

    // Facturación electrónica AFIP (WSFEv1). Completar cuando exista certificado de homologación/producción.
    // Sin AFIP_CUIT ni AFIP_CERT_PATH configurados, AfipService rechaza cualquier intento de emisión.
    const AFIP_CUIT = "";
    const AFIP_PUNTO_VENTA = 1;
    const AFIP_CERT_PATH = "";
    const AFIP_KEY_PATH = "";
    const AFIP_MODO = "homologacion"; // homologacion | produccion

    // Mercado Pago (Checkout Pro). Completar con las credenciales de la cuenta de MP del negocio
    // (Panel de desarrolladores > Tus integraciones > credenciales de prueba o de producción).
    const MP_ACCESS_TOKEN = "";
    const MP_PUBLIC_KEY = "";
    // URL pública donde MP puede llamar al webhook (debe ser accesible desde internet, no localhost).
    const MP_WEBHOOK_URL = "";
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('obtenerCsrfToken')) {
    function obtenerCsrfToken()
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('verificarCsrfToken')) {
    function verificarCsrfToken($tokenRecibido)
    {
        return isset($_SESSION['csrf_token']) && is_string($tokenRecibido) && hash_equals($_SESSION['csrf_token'], $tokenRecibido);
    }
}

if (!function_exists('requerirLogin')) {
    function requerirLogin()
    {
        if (!isset($_SESSION["nombre"]) || $_SESSION["nombre"] === "") {
            header("Location: login.php");
            exit;
        }
    }
}

if (!function_exists('setFlash')) {
    function setFlash($texto, $tipo = 'success')
    {
        $_SESSION['flash'] = array('texto' => $texto, 'tipo' => $tipo);
    }
}

if (!function_exists('requerirRol')) {
    function requerirRol($rolesPermitidos)
    {
        requerirLogin();
        if (!isset($_SESSION["rol"]) || !in_array($_SESSION["rol"], $rolesPermitidos, true)) {
            setFlash("No tenés permisos para acceder a esa sección.", "danger");
            header("Location: index.php");
            exit;
        }
    }
}

if (!function_exists('esAdministrador')) {
    function esAdministrador()
    {
        return isset($_SESSION["rol"]) && $_SESSION["rol"] === "administrador";
    }
}
?>