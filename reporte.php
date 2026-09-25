<?php
include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/venta.php";

$dia = date("d");
$mes = date("m");
$anio = date("Y");
header("Content-Type: text/csv; charset=utf-8");
header("Content-Disposition: attachment; filename=reporte-$anio-$mes-$dia.csv");

$ventaEntidad = new Venta();
$aVentas = $ventaEntidad->cargarGrilla();

// Un texto que empieza con = + - @ (o tab/CR) Excel lo interpreta como fórmula al abrir el CSV —
// y los nombres de cliente pueden venir de afuera (compradores de WooCommerce). Se neutraliza
// anteponiendo una comilla simple.
function celdaSegura($valor) {
	$valor = (string)($valor ?? "");
	return preg_match('/^[=+\-@\t\r]/', $valor) ? "'" . $valor : $valor;
}

$fp = fopen('php://output', 'w');
fputs($fp, $bom =( chr(0xEF) . chr(0xBB) . chr(0xBF) ));
$aTitulos = array("Fecha", "Cliente", "Productos", "Unidades", "Total", "Estado");
fputcsv($fp, $aTitulos, ";");

foreach ($aVentas as $venta) {
	$aFila = array(
		$venta->fecha,
		celdaSegura($venta->nombre_cliente),
		celdaSegura($venta->resumen_productos),
		$venta->cantidad_unidades,
		$venta->total,
		$venta->estado === "anulada" ? "Anulada" : "Completada"
	);
   	fputcsv($fp, $aFila, ";");
}

fclose($fp);

?>