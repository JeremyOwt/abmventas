<?php
// Valores por instalación: secretos.php (no versionado, ver secretos.example.php) y, por encima,
// variables de entorno con el mismo nombre (Docker/Render). Nada sensible vive en este archivo.
if (!defined('SECRETOS_CARGADOS')) {
    $secretos = is_file(__DIR__ . '/secretos.php') ? require __DIR__ . '/secretos.php' : [];
    $claves = ["APP_DEBUG", "DB_HOST", "DB_PORT", "DB_USER", "DB_PASS", "DB_NAME",
        "MP_WEBHOOK_URL", "WOOCOMMERCE_WEBHOOK_URL", "APP_ENCRYPTION_KEY", "SOPORTE_EMAIL"];
    foreach ($claves as $clave) {
        $deEntorno = getenv($clave);
        $valor = $deEntorno !== false ? $deEntorno : ($secretos[$clave] ?? "");
        define("SECRETO_" . $clave, $clave === "APP_DEBUG" ? filter_var($valor, FILTER_VALIDATE_BOOLEAN) : (string)$valor);
    }
    define('SECRETOS_CARGADOS', true);
    unset($secretos, $claves, $clave, $deEntorno, $valor);
}

// Errores en pantalla solo con APP_DEBUG — en producción filtrarían rutas, SQL y datos internos.
// Siempre se registran en el log de PHP.
error_reporting(E_ALL);
ini_set('display_errors', SECRETO_APP_DEBUG ? '1' : '0');
ini_set('display_startup_errors', SECRETO_APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

date_default_timezone_set('America/Argentina/Buenos_Aires');

// Encabezados de seguridad para todas las respuestas:
// - frame-ancestors / X-Frame-Options: ninguna otra web puede mostrar el panel dentro de un
//   iframe (clickjacking: engañar al admin para que haga clic en botones invisibles).
// - nosniff: el navegador no "adivina" tipos de archivo (ej. ejecutar como script algo que no lo es).
// - Referrer-Policy: no filtrar URLs internas (con ids) a sitios externos.
if (!headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("Content-Security-Policy: frame-ancestors 'self'");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
}

// Cookie de sesión: inaccesible desde JS, no se manda en requests cross-site de terceros, y solo
// por HTTPS cuando el sitio se sirve por HTTPS. Los endpoints server-to-server (webhooks) definen
// SIN_SESION antes de incluir este archivo: no mandan cookie, así que cada llamada crearía un
// archivo de sesión nuevo que nadie vuelve a usar.
if (!defined('SIN_SESION') && session_status() === PHP_SESSION_NONE) {
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $esHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

class Config {
    const BBDD_HOST = SECRETO_DB_HOST;
    const BBDD_PORT = SECRETO_DB_PORT;
    const BBDD_USUARIO = SECRETO_DB_USER;
    const BBDD_CLAVE = SECRETO_DB_PASS;
    const BBDD_NOMBRE = SECRETO_DB_NAME;

    // Los datos del negocio para los comprobantes (razón social, CUIT, domicilio) NO van acá: son
    // de cada empresa y se cargan en "Datos del negocio" (tabla empresas, ver Modelos/empresa.php).

    // Facturación electrónica AFIP (WSFEv1). Completar cuando exista certificado de homologación/producción.
    // Sin AFIP_CUIT ni AFIP_CERT_PATH configurados, AfipService rechaza cualquier intento de emisión.
    const AFIP_CUIT = "";
    const AFIP_PUNTO_VENTA = 1;
    const AFIP_CERT_PATH = "";
    const AFIP_KEY_PATH = "";
    const AFIP_MODO = "homologacion"; // homologacion | produccion

    // Las credenciales de Mercado Pago (y de cualquier integración futura) ya NO van acá — son
    // por empresa, se cargan desde "Integraciones" logueado como admin, y se guardan cifradas en
    // la tabla integraciones_empresa (ver app/Modelos/integracionempresa.php).

    // URL pública base del webhook (debe ser accesible desde internet, no localhost). Es la misma
    // para todas las empresas de esta instalación — a cada preferencia se le agrega "?empresa=N"
    // al crearla, para que el webhook sepa de qué empresa es el pago sin depender de una sesión.
    const MP_WEBHOOK_URL = SECRETO_MP_WEBHOOK_URL;
    const WOOCOMMERCE_WEBHOOK_URL = SECRETO_WOOCOMMERCE_WEBHOOK_URL;

    // Clave simétrica (AES-256) para cifrar credenciales de integraciones en la base de datos.
    // Si se pierde o se cambia, hay que volver a cargar todas las credenciales — no hay forma de
    // recuperarlas. Viene de secretos.php / variable de entorno APP_ENCRYPTION_KEY.
    const APP_ENCRYPTION_KEY = SECRETO_APP_ENCRYPTION_KEY;

    // Correo al que los admins piden cambios de plan (ver empresa-plan.php). Vacío = sin botón.
    const SOPORTE_EMAIL = SECRETO_SOPORTE_EMAIL;
}

// Escapa cualquier valor antes de imprimirlo en HTML (texto o atributo). Todo dato que venga de
// la base, de la sesión o del request tiene que pasar por acá — incluye datos importados de
// canales externos (un comprador de WooCommerce elige su propio nombre de facturación).
if (!function_exists('e')) {
    function e($valor)
    {
        return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, 'UTF-8');
    }
}

// Regla única de contraseñas (alta pública en registrar.php y alta/edición en
// usuario-formulario.php). Devuelve el mensaje de error, o null si la clave es válida.
// Segundos sin actividad después de los cuales la sesión se cierra sola (2 horas).
if (!defined('SESION_INACTIVIDAD_MAX')) {
    define('SESION_INACTIVIDAD_MAX', 2 * 60 * 60);
}

if (!defined('CLAVE_LONGITUD_MINIMA')) {
    define('CLAVE_LONGITUD_MINIMA', 8);
}
if (!function_exists('validarClave')) {
    function validarClave($clave)
    {
        if (mb_strlen((string)$clave) < CLAVE_LONGITUD_MINIMA) {
            return "La contraseña tiene que tener al menos " . CLAVE_LONGITUD_MINIMA . " caracteres.";
        }
        return null;
    }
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

        // Cierre por inactividad: una PC que quedó abierta no puede seguir logueada indefinidamente.
        if (isset($_SESSION["ultima_actividad"]) && time() - $_SESSION["ultima_actividad"] > SESION_INACTIVIDAD_MAX) {
            $_SESSION = [];
            session_destroy();
            header("Location: login.php?expirada=1");
            exit;
        }
        $_SESSION["ultima_actividad"] = time();

        // La sesión solo guarda datos copiados al momento del login. Si después el usuario fue
        // borrado, cambiado de rol, o su empresa ya no existe, la sesión no se entera sola: un
        // vendedor dado de baja seguiría adentro, y la app mostraría una empresa inexistente
        // (vacía). Se revalida contra la base en cada request (una consulta por PK, barata).
        require_once __DIR__ . '/conexion.php';
        $mysqli = obtenerConexion();
        $idUsuario = intval($_SESSION["idusuario"] ?? 0);
        $idEmpresa = intval($_SESSION["idempresa"] ?? 0);
        $stmt = $mysqli->prepare(
            "SELECT U.rol FROM usuarios U INNER JOIN empresas E ON E.idempresa = U.fk_idempresa
             WHERE U.idusuario = ? AND U.fk_idempresa = ? AND E.estado = 'activa'"
        );
        $stmt->bind_param("ii", $idUsuario, $idEmpresa);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $mysqli->close();

        if (!$fila) {
            $_SESSION = [];
            session_destroy();
            header("Location: login.php");
            exit;
        }
        $_SESSION["rol"] = $fila["rol"];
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

// Empresa (tenant) del usuario logueado. Todo modelo que lea o escriba datos de negocio
// (productos, clientes, ventas, stock, comprobantes, pagos, usuarios) tiene que filtrar/asignar
// por este id — nunca confiar en un empresa_id que venga de un formulario o de la URL.
if (!function_exists('empresaActual')) {
    function empresaActual()
    {
        return isset($_SESSION["idempresa"]) ? intval($_SESSION["idempresa"]) : null;
    }
}
?>