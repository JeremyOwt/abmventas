<?php
require_once __DIR__ . '/config.php'; // Config ya resuelve secretos.php + variables de entorno

// Restaura el comportamiento clásico de mysqli (retornar false en error) en vez
// de lanzar excepciones, que es el default desde PHP 8.1. Todo el código de las
// entidades está escrito para chequear el valor de retorno, no para capturar excepciones.
mysqli_report(MYSQLI_REPORT_OFF);

function obtenerConexion() {
    $conexion = new mysqli(Config::BBDD_HOST, Config::BBDD_USUARIO, Config::BBDD_CLAVE, Config::BBDD_NOMBRE, (int)Config::BBDD_PORT);

    if ($conexion->connect_error) {
        error_log("Error de conexión a la base de datos: " . $conexion->connect_error);
        http_response_code(500);
        die("Error de conexión a la base de datos.");
    }

    $conexion->set_charset("utf8mb4");
    return $conexion;
}
?>
