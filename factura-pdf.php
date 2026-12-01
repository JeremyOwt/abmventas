<?php

include_once "app/Core/config.php";
requerirLogin();
require_once "app/Servicios/FacturaPdf.php";

// Los avisos de PHP no pueden mezclarse con el PDF.
ini_set('display_errors', '0');

$idVenta = intval($_GET["idventa"] ?? 0);
$clase = ($_GET["clase"] ?? "factura") === "nota_credito" ? "nota_credito" : "factura";

try {
    $pdf = FacturaPdf::generar($idVenta, $clase);
} catch (FacturacionException $e) {
    http_response_code(404);
    die(e($e->getMessage()));
}

header("Content-Type: application/pdf");
header('Content-Disposition: inline; filename="' . $pdf["nombre"] . '"');
header("Content-Length: " . strlen($pdf["contenido"]));
header("Cache-Control: private, no-store");
echo $pdf["contenido"];
