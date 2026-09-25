<?php
require_once __DIR__ . '/config.php'; // Config ya resuelve secretos.php + variables de entorno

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

function obtenerConexion() {
    static $conexion = null;
    if ($conexion !== null) {
        return $conexion;
    }

    $conexion = new ConexionCompartida(Config::BBDD_HOST, Config::BBDD_USUARIO, Config::BBDD_CLAVE, Config::BBDD_NOMBRE, (int)Config::BBDD_PORT);

    if ($conexion->connect_error) {
        error_log("Error de conexión a la base de datos: " . $conexion->connect_error);
        http_response_code(500);
        die("Error de conexión a la base de datos.");
    }

    $conexion->set_charset("utf8mb4");
    register_shutdown_function(function () use ($conexion) {
        $conexion->cerrarDeVerdad();
    });
    return $conexion;
}
?>
