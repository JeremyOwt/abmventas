<?php
// Valores por instalación: secretos.php (no versionado, ver secretos.example.php) y, por encima,
// variables de entorno con el mismo nombre (Docker/Render). Nada sensible vive en este archivo.
if (!defined('SECRETOS_CARGADOS')) {
    $secretos = is_file(__DIR__ . '/secretos.php') ? require __DIR__ . '/secretos.php' : [];
    $claves = ["APP_DEBUG", "DB_HOST", "DB_PORT", "DB_USER", "DB_PASS", "DB_NAME",
        "MP_WEBHOOK_URL", "WOOCOMMERCE_WEBHOOK_URL", "APP_ENCRYPTION_KEY", "SOPORTE_EMAIL",
        "TRUSTED_PROXIES", "DB_SSL", "APP_URL", "MAIL_PROVIDER", "MAIL_API_KEY", "MAIL_FROM", "MAIL_FROM_NAME",
        "MP_PLATAFORMA_ACCESS_TOKEN", "MP_PLATAFORMA_WEBHOOK_SECRET",
        "ARCA_ENTORNO", "ARCA_CUIT", "ARCA_CERT", "ARCA_KEY",
        "LEGAL_TITULAR", "LEGAL_CUIT", "LEGAL_DOMICILIO"];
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

    // Facturación electrónica ARCA (ver app/Servicios/AfipService.php). El certificado es UNO,
    // el de la plataforma (tu CUIT): cada negocio delega en ese CUIT su servicio de Facturación
    // Electrónica y factura con su propio CUIT y punto de venta (datos en la tabla empresas).
    // ARCA_ENTORNO: homologacion (pruebas) | produccion.
    // ARCA_CERT / ARCA_KEY: el contenido PEM del certificado y de la clave privada, o la ruta a
    // cada archivo. En Render conviene el contenido (el disco del contenedor se borra).
    const ARCA_ENTORNO = SECRETO_ARCA_ENTORNO;
    const ARCA_CUIT = SECRETO_ARCA_CUIT;
    const ARCA_CERT = SECRETO_ARCA_CERT;
    const ARCA_KEY = SECRETO_ARCA_KEY;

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

    // URL pública del sistema, sin barra final (ej. https://app.midominio.com.ar). Se usa para
    // armar los links que van por mail (recuperar contraseña). NUNCA se arma con el encabezado
    // Host del request: un atacante podría mandarlo cambiado y recibir él el link de la víctima.
    const APP_URL = SECRETO_APP_URL;

    // Envío de mails (ver app/Servicios/MailService.php). MAIL_PROVIDER: brevo | resend | log.
    // "log" no manda nada: escribe el mail en el log de PHP (para desarrollo en XAMPP).
    const MAIL_PROVIDER = SECRETO_MAIL_PROVIDER;
    const MAIL_API_KEY = SECRETO_MAIL_API_KEY;
    const MAIL_FROM = SECRETO_MAIL_FROM;
    const MAIL_FROM_NAME = SECRETO_MAIL_FROM_NAME;

    // Cobro de las suscripciones al SaaS: cuenta de Mercado Pago de la PLATAFORMA (la tuya), no
    // la de cada empresa. El secret es la "clave secreta" de Webhooks de esa aplicación en el
    // panel de Mercado Pago; si está, se valida la firma de cada notificación.
    const MP_PLATAFORMA_ACCESS_TOKEN = SECRETO_MP_PLATAFORMA_ACCESS_TOKEN;
    const MP_PLATAFORMA_WEBHOOK_SECRET = SECRETO_MP_PLATAFORMA_WEBHOOK_SECRET;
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

// IP real del visitante, para los límites de intentos (login, registro, recuperar clave).
//
// En producción la app corre detrás de un proxy (el balanceador de Render, o Cloudflare si se
// agrega): REMOTE_ADDR es la IP del proxy, la misma para TODOS los visitantes. Con eso, 20 logins
// fallidos de cualquiera bloqueaban el login de toda la plataforma, y 5 altas por hora frenaban el
// registro para todo el mundo.
//
// La IP verdadera viene en X-Forwarded-For, pero ese encabezado lo puede escribir cualquiera: solo
// se le cree si el request llegó desde un proxy de confianza, y se lee de derecha a izquierda (cada
// proxy agrega al final la IP que le habló; lo de la izquierda lo pudo inventar el cliente). La
// primera IP que no es de un proxy de confianza es el visitante.
//
// Proxies de confianza: redes privadas/loopback (así llega el tráfico del balanceador de Render
// al contenedor) + lo que se liste en TRUSTED_PROXIES (rangos CIDR separados por coma, ej. los
// de Cloudflare). En XAMPP local no hay X-Forwarded-For y se usa REMOTE_ADDR tal cual.
if (!function_exists('ipEnRango')) {
    function ipEnRango($ip, $cidr)
    {
        $cidr = trim($cidr);
        if ($cidr === "") {
            return false;
        }
        if (strpos($cidr, "/") === false) {
            $cidr .= strpos($cidr, ":") !== false ? "/128" : "/32";
        }
        [$red, $bits] = explode("/", $cidr, 2);
        $ipBin = @inet_pton($ip);
        $redBin = @inet_pton($red);
        $bits = intval($bits);
        if ($ipBin === false || $redBin === false || strlen($ipBin) !== strlen($redBin)) {
            return false;
        }
        $bytesCompletos = intdiv($bits, 8);
        if (strncmp($ipBin, $redBin, $bytesCompletos) !== 0) {
            return false;
        }
        $resto = $bits % 8;
        if ($resto === 0) {
            return true;
        }
        $mascara = chr((0xFF << (8 - $resto)) & 0xFF);
        return (($ipBin[$bytesCompletos] & $mascara) === ($redBin[$bytesCompletos] & $mascara));
    }
}

if (!function_exists('esProxyDeConfianza')) {
    function esProxyDeConfianza($ip)
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        // Privada o reservada (10.x, 172.16-31.x, 192.168.x, 127.x, fc00::/7, ::1, etc.)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        foreach (explode(",", SECRETO_TRUSTED_PROXIES) as $rango) {
            if (ipEnRango($ip, $rango)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('ipCliente')) {
    function ipCliente()
    {
        $remota = $_SERVER["REMOTE_ADDR"] ?? "";
        if (!esProxyDeConfianza($remota)) {
            return $remota; // conexión directa (o de un proxy desconocido): no creerle a encabezados
        }
        $reenviadas = array_map("trim", explode(",", $_SERVER["HTTP_X_FORWARDED_FOR"] ?? ""));
        for ($i = count($reenviadas) - 1; $i >= 0; $i--) {
            $candidata = $reenviadas[$i];
            if (filter_var($candidata, FILTER_VALIDATE_IP) === false) {
                break; // basura en el encabezado: no seguir hacia la izquierda
            }
            if (!esProxyDeConfianza($candidata)) {
                return $candidata;
            }
        }
        return $remota;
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

// Manda ya la respuesta al que llamó (webhooks: Mercado Pago y WooCommerce esperan pocos
// segundos) y deja que el script siga trabajando, por ejemplo para pedir un CAE a ARCA.
if (!function_exists('terminarRespuesta')) {
    function terminarRespuesta($cuerpo, $codigo = 200, $tipo = "application/json") {
        ignore_user_abort(true);
        set_time_limit(120);
        http_response_code($codigo);
        header("Content-Type: $tipo");
        header("Content-Length: " . strlen($cuerpo));
        header("Connection: close");
        echo $cuerpo;
        if (function_exists("fastcgi_finish_request")) {
            fastcgi_finish_request();
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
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