<?php
require_once __DIR__ . '/config.php'; // Config ya resuelve secretos.php + variables de entorno
require_once __DIR__ . '/migraciones.php';

// Restaura el comportamiento clásico de mysqli (retornar false en error) en vez
// de lanzar excepciones, que es el default desde PHP 8.1. Todo el código de las
// entidades está escrito para chequear el valor de retorno, no para capturar excepciones.
mysqli_report(MYSQLI_REPORT_OFF);

// Una sola conexión por request, compartida por todos los modelos. Antes cada método abría y
// cerraba la suya (el dashboard abría 16 por carga). Los modelos siguen llamando a close() al
// terminar — acá eso no hace nada, y la conexión se cierra de verdad al final del request.
//
// Consecuencia a tener en cuenta: si un controlador abre una transacción, cualquier consulta de
// un modelo hecha antes del commit/rollback participa de esa misma transacción (antes corría en
// una conexión aparte). Y un begin_transaction() dentro de otra transacción abierta la confirma
// implícitamente (así funciona MySQL): no anidar transacciones.
class ConexionCompartida extends mysqli {
    #[\ReturnTypeWillChange]
    public function close() {
        return true;
    }

    public function cerrarDeVerdad() {
        return parent::close();
    }
}

// Abre una conexión nueva, o devuelve null si falla (el error queda en el log).
//
// - DB_SSL=1: conexión cifrada. La exigen casi todos los MySQL administrados en la nube, donde la
//   base no está en la misma máquina que la app y las contraseñas viajarían en claro por internet.
// - Zona horaria de la sesión MySQL = Argentina. Los servidores en la nube corren en UTC: sin
//   esto, NOW() y CURDATE() (vencimientos de links, "ventas de este mes" del plan, fechas por
//   defecto) quedaban 3 horas corridas respecto de las fechas que arma PHP.
function abrirConexionMysql() {
    $conexion = new ConexionCompartida();
    $conexion->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
    $flags = 0;
    if (filter_var(SECRETO_DB_SSL, FILTER_VALIDATE_BOOLEAN)) {
        // Sin certificados propios: se usan los del sistema (el proveedor usa una CA pública o
        // documenta cuál instalar).
        $conexion->ssl_set(null, null, null, null, null);
        $flags |= MYSQLI_CLIENT_SSL;
    }
    $ok = @$conexion->real_connect(
        Config::BBDD_HOST,
        Config::BBDD_USUARIO,
        Config::BBDD_CLAVE,
        Config::BBDD_NOMBRE,
        (int)(Config::BBDD_PORT ?: 3306),
        null,
        $flags
    );
    if (!$ok) {
        error_log("Error de conexión a la base de datos: " . mysqli_connect_error());
        return null;
    }
    $conexion->set_charset("utf8mb4");
    $conexion->query("SET time_zone = '-03:00'");
    return $conexion;
}

function obtenerConexion() {
    static $conexion = null;
    if ($conexion !== null) {
        return $conexion;
    }

    $conexion = abrirConexionMysql();
    if ($conexion === null) {
        http_response_code(500);
        die("Error de conexión a la base de datos.");
    }

    // Actualiza la base si el código trae migraciones nuevas (ver app/Core/migraciones.php).
    aplicarMigracionesPendientes($conexion);

    register_shutdown_function(function () use ($conexion) {
        $conexion->cerrarDeVerdad();
    });
    return $conexion;
}
?>
