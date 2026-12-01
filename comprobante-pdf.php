<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/venta.php";
include_once "app/Modelos/empresa.php";
require_once "vendor/autoload.php";

// mpdf 8.x emite avisos "deprecated" internos bajo PHP 8.2 (strpos/preg_split con null).
// Con display_errors activo (APP_DEBUG en desarrollo) esos avisos se imprimen como HTML antes
// del PDF y corrompen la salida binaria. Se silencian solo acá.
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED);

use Mpdf\Mpdf;

$idVenta = intval($_GET["id"] ?? 0);
if ($idVenta <= 0) {
    die("Comprobante inválido.");
}

$venta = new Venta();
$datos = $venta->obtenerParaComprobante($idVenta);

if (!$datos) {
    die("No se encontró la venta solicitada.");
}

// Emisor = la empresa dueña de la venta (obtenerParaComprobante ya garantiza que la venta es de
// la empresa actual). Nunca datos globales: cada empresa del SaaS emite a su propio nombre.
$emisor = Empresa::obtenerActual();

$fecha = date_create($datos["fecha"]);
$numeroComprobante = str_pad($datos["idventa"], 8, "0", STR_PAD_LEFT);

$filasDetalle = "";
foreach ($datos["items"] as $item) {
    $filasDetalle .= '
    <tr>
        <td>' . htmlspecialchars($item["producto"]) . '</td>
        <td>' . intval($item["cantidad"]) . '</td>
        <td>$ ' . number_format($item["precio_unitario"], 2, ",", ".") . '</td>
        <td>$ ' . number_format($item["subtotal"], 2, ",", ".") . '</td>
    </tr>';
}

$html = '
<style>
    body { font-family: sans-serif; font-size: 13px; color: #2c2c2c; }
    .encabezado { text-align: center; margin-bottom: 20px; }
    .encabezado h1 { font-size: 18px; margin: 0; }
    .encabezado p { margin: 2px 0; color: #555; }
    .datos-comprobante { width: 100%; margin-bottom: 15px; }
    .datos-comprobante td { padding: 3px 0; }
    table.detalle { width: 100%; border-collapse: collapse; margin-top: 10px; }
    table.detalle th { background-color: #4e73df; color: #fff; padding: 8px; text-align: left; }
    table.detalle td { padding: 8px; border-bottom: 1px solid #ddd; }
    .total { text-align: right; font-size: 16px; font-weight: bold; margin-top: 15px; }
    .footer-nota { margin-top: 40px; font-size: 10px; color: #888; text-align: center; }
</style>

<div class="encabezado">
    <h1>' . htmlspecialchars($emisor["razon_social"] ?? "") . '</h1>
    ' . (!empty($emisor["cuit"]) ? '<p>CUIT: ' . htmlspecialchars($emisor["cuit"]) . '</p>' : '') . '
    ' . (!empty($emisor["domicilio"]) ? '<p>' . htmlspecialchars($emisor["domicilio"]) . '</p>' : '') . '
    <h2>Comprobante de venta N° ' . $numeroComprobante . '</h2>
    <p><strong>DOCUMENTO NO VÁLIDO COMO FACTURA</strong></p>
</div>

<table class="datos-comprobante">
    <tr>
        <td><strong>Fecha:</strong> ' . date_format($fecha, "d/m/Y H:i") . '</td>
        <td><strong>Cliente:</strong> ' . htmlspecialchars($datos["cliente"]) . '</td>
    </tr>
    <tr>
        <td></td>
        <td><strong>CUIT/DNI:</strong> ' . htmlspecialchars($datos["cliente_cuit"] ?: "-") . '</td>
    </tr>
</table>

<table class="detalle">
    <tr>
        <th>Producto</th>
        <th>Cantidad</th>
        <th>Precio unitario</th>
        <th>Subtotal</th>
    </tr>
    ' . $filasDetalle . '
</table>

<div class="total">Total: $ ' . number_format($datos["total"], 2, ",", ".") . '</div>

<div class="footer-nota">
    Este comprobante no tiene validez fiscal como factura. Documento generado por el sistema de ventas.
</div>
';

$mpdf = new Mpdf(['format' => 'A5']);
$mpdf->WriteHTML($html);
$mpdf->Output("comprobante-$numeroComprobante.pdf", \Mpdf\Output\Destination::INLINE);
