<?php
// Chequeo de salud para el hosting (render.yaml > healthCheckPath): responde 200 si la app
// arranca y llega a la base de datos, 503 si no. No muestra ningún detalle del error.
define("SIN_SESION", true);
require_once __DIR__ . '/app/Core/conexion.php'; // incluye config.php
mysqli_report(MYSQLI_REPORT_OFF);

header("Content-Type: text/plain; charset=utf-8");
header("Cache-Control: no-store");

$ok = false;
try {
    $conexion = abrirConexionMysql();
    if ($conexion) {
        $resultado = $conexion->query("SELECT 1");
        $ok = $resultado !== false;
        $conexion->cerrarDeVerdad();
    }
} catch (Throwable $e) {
    error_log("healthz: " . $e->getMessage());
}

http_response_code($ok ? 200 : 503);
echo $ok ? "ok" : "sin base de datos";
