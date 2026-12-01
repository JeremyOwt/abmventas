<?php
require_once __DIR__ . '/FacturacionService.php';

use Mpdf\Mpdf;

// PDF de una factura o nota de crédito autorizada (RG 1415 / RG 4892): lo usan factura-pdf.php
// para mostrarlo y el envío por correo para adjuntarlo.
class FacturaPdf {

    // Devuelve ["nombre" => "factura-B-00003-00000001.pdf", "contenido" => bytes del PDF].
    public static function generar($idVenta, $clase = "factura") {
        $autoload = __DIR__ . '/../../vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new FacturacionException("Falta instalar las dependencias (composer install) para generar el PDF.");
        }
        require_once $autoload;
        // mpdf 8.x emite avisos "deprecated" bajo PHP 8.2 que corrompen la salida binaria.
        $nivelAnterior = error_reporting(E_ALL & ~E_DEPRECATED);
        try {
            return self::armar(intval($idVenta), $clase === "nota_credito" ? "nota_credito" : "factura");
        } finally {
            error_reporting($nivelAnterior);
        }
    }

    private static function armar($idVenta, $clase) {
        $comprobante = $idVenta > 0 ? FacturacionService::comprobante($idVenta, $clase) : null;
        if (!$comprobante || $comprobante["estado"] !== "autorizado") {
            throw new FacturacionException("Este comprobante todavía no tiene CAE de ARCA.");
        }
        $venta = (new Venta())->obtenerParaComprobante($idVenta);
        if (!$venta) {
            throw new FacturacionException("No se encontró la venta.");
        }
        $empresa = Empresa::obtenerActual();
        $asociado = null;
        if ($clase === "nota_credito") {
            $asociado = FacturacionService::comprobante($idVenta, "factura");
        }

        $h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); };
        $plata = function ($v) { return "$ " . number_format(floatval($v), 2, ",", "."); };
        $numero = function ($c) { return str_pad((string)$c["punto_venta"], 5, "0", STR_PAD_LEFT) . "-" . str_pad((string)$c["numero"], 8, "0", STR_PAD_LEFT); };
        $fecha = function ($f) { return $f ? date("d/m/Y", strtotime($f)) : ""; };

        $letra = $comprobante["tipo"];
        $codigo = str_pad((string)$comprobante["cbte_tipo"], 2, "0", STR_PAD_LEFT);
        $titulo = $clase === "factura" ? "FACTURA" : "NOTA DE CRÉDITO";
        $condiciones = Empresa::CONDICIONES_IVA;
        $condicionEmisor = $condiciones[$empresa["condicion_iva"]] ?? "";
        if ($empresa["condicion_iva"] === "monotributo") {
            $condicionEmisor = "Responsable Monotributo";
        }
        $condicionReceptor = Cliente::CONDICIONES_IVA[intval($comprobante["condicion_iva_receptor"])] ?? "Consumidor Final";
        $docReceptor = ["80" => "CUIT", "96" => "DNI"][(string)$comprobante["doc_tipo"]] ?? null;
        $esPrueba = $comprobante["entorno"] !== "produccion";

        // Detalle. En A los precios van sin IVA (se discrimina abajo); en B y C, con IVA incluido.
        $filas = "";
        foreach ($venta["items"] as $item) {
            $subtotal = floatval($item["subtotal"]);
            $cantidad = floatval($item["cantidad"]);
            $alicuota = floatval($item["alicuota_iva"] ?? 21);
            if ($letra === "A") {
                $subtotal = round($subtotal / (1 + $alicuota / 100), 2);
            }
            $unitario = $cantidad > 0 ? $subtotal / $cantidad : $subtotal;
            $filas .= '<tr><td>' . $h($item["producto"]) . '</td>'
                . '<td class="num">' . $h(rtrim(rtrim(number_format($cantidad, 3, ",", "."), "0"), ",")) . '</td>'
                . '<td class="num">' . $plata($unitario) . '</td>'
                . ($letra === "A" ? '<td class="num">' . $h(str_replace(".", ",", (string)$alicuota)) . '%</td>' : '')
                . '<td class="num">' . $plata($subtotal) . '</td></tr>';
        }

        $alicuotas = json_decode((string)$comprobante["detalle_iva"], true) ?: [];
        $totales = "";
        if ($letra === "A") {
            $totales .= '<tr><td>Importe neto gravado</td><td class="num">' . $plata($comprobante["imp_neto"]) . '</td></tr>';
            foreach ($alicuotas as $a) {
                $totales .= '<tr><td>IVA ' . $h(str_replace(".", ",", (string)$a["porcentaje"])) . '%</td><td class="num">' . $plata($a["importe"]) . '</td></tr>';
            }
        }
        $totales .= '<tr class="total"><td>Importe total</td><td class="num">' . $plata($comprobante["imp_total"]) . '</td></tr>';

        $leyendas = "";
        if ($letra === "B") {
            // Ley 27.743 (Régimen de Transparencia Fiscal al Consumidor).
            $leyendas .= '<div class="caja"><strong>Régimen de Transparencia Fiscal al Consumidor (Ley 27.743)</strong><br>'
                . 'IVA Contenido: ' . $plata($comprobante["imp_iva"]) . ' &nbsp;—&nbsp; Otros Impuestos Nacionales Indirectos: ' . $plata(0) . '</div>';
        }
        if ($letra === "A" && in_array(intval($comprobante["condicion_iva_receptor"]), [6, 13, 16], true)) {
            $leyendas .= '<div class="caja">El crédito fiscal discriminado en el presente comprobante, sólo podrá ser computado a efectos del Régimen de Sostenimiento e Inclusión Fiscal para Pequeños Contribuyentes de la Ley Nº 27.618</div>';
        }

        $svgQr = FacturacionService::svgQr(FacturacionService::urlQr($comprobante, $empresa), 110);
        $qr = '<img src="data:image/svg+xml;base64,' . base64_encode($svgQr) . '" width="110" height="110">';

        $html = '
        <style>
          body { font-family: sans-serif; font-size: 10pt; color: #222; }
          table { border-collapse: collapse; }
          .cabecera { width: 100%; border: 1px solid #333; }
          .cabecera td { vertical-align: top; padding: 8px; }
          .letra { width: 60px; text-align: center; border-left: 1px solid #333; border-right: 1px solid #333; border-bottom: 1px solid #333; }
          .razon { font-size: 13pt; font-weight: bold; }
          .titulo { font-size: 14pt; font-weight: bold; }
          .receptor { width: 100%; border: 1px solid #333; border-top: none; }
          .receptor td { padding: 5px 8px; }
          .detalle { width: 100%; margin-top: 10px; }
          .detalle th { background: #eee; border-bottom: 1px solid #333; padding: 5px; text-align: left; font-size: 9pt; }
          .detalle th.num { text-align: right; }
          .detalle td { padding: 5px; border-bottom: 1px solid #ddd; }
          .num { text-align: right; }
          .totales { width: 100%; }
          .totales td { padding: 3px 5px; white-space: nowrap; }
          .totales .total td { font-weight: bold; font-size: 12pt; border-top: 1px solid #333; }
          .caja { border: 1px solid #999; padding: 6px; margin-top: 10px; font-size: 8.5pt; }
          .pie { width: 100%; margin-top: 15px; border-top: 1px solid #333; }
          .pie td { vertical-align: middle; padding-top: 8px; }
          .prueba { color: #b00; font-weight: bold; text-align: center; font-size: 11pt; margin-bottom: 6px; }
        </style>
        ' . ($esPrueba ? '<div class="prueba">COMPROBANTE DE PRUEBA (HOMOLOGACIÓN ARCA) — SIN VALIDEZ FISCAL</div>' : '') . '
        <table class="cabecera">
          <tr>
            <td style="width:46%">
              <div class="razon">' . $h($empresa["razon_social"]) . '</div>
              ' . (!empty($empresa["domicilio"]) ? '<div>' . $h($empresa["domicilio"]) . '</div>' : '') . '
              <div>' . $h($condicionEmisor) . '</div>
            </td>
            <td class="letra"><span style="font-size:26pt;font-weight:bold">' . $h($letra) . '</span><br><span style="font-size:7pt">COD. ' . $h($codigo) . '</span></td>
            <td>
              <div class="titulo">' . $h($titulo) . '</div>
              <div><strong>Punto de venta:</strong> ' . $h(str_pad((string)$comprobante["punto_venta"], 5, "0", STR_PAD_LEFT))
                . ' &nbsp; <strong>Comp. N°:</strong> ' . $h(str_pad((string)$comprobante["numero"], 8, "0", STR_PAD_LEFT)) . '</div>
              <div><strong>Fecha de emisión:</strong> ' . $h($fecha($comprobante["fecha_cbte"])) . '</div>
              <div><strong>CUIT:</strong> ' . $h($empresa["cuit"]) . '</div>
              ' . (!empty($empresa["iibb"]) ? '<div><strong>Ingresos Brutos:</strong> ' . $h($empresa["iibb"]) . '</div>' : '') . '
              ' . (!empty($empresa["inicio_actividades"]) ? '<div><strong>Inicio de actividades:</strong> ' . $h($fecha($empresa["inicio_actividades"])) . '</div>' : '') . '
            </td>
          </tr>
        </table>
        <table class="receptor">
          <tr>
            <td><strong>' . ($docReceptor ? $h($docReceptor) . ':</strong> ' . $h($comprobante["doc_nro"]) : 'Documento:</strong> —') . '</td>
            <td><strong>Apellido y nombre / Razón social:</strong> ' . $h($venta["cliente"]) . '</td>
          </tr>
          <tr>
            <td><strong>Condición frente al IVA:</strong> ' . $h($condicionReceptor) . '</td>
            <td><strong>Condición de venta:</strong> Contado</td>
          </tr>
          ' . ($asociado ? '<tr><td colspan="2"><strong>Comprobante asociado:</strong> Factura ' . $h($asociado["tipo"]) . ' N° ' . $h($numero($asociado)) . ' del ' . $h($fecha($asociado["fecha_cbte"])) . '</td></tr>' : '') . '
        </table>

        <table class="detalle">
          <thead><tr><th>Producto / Servicio</th><th class="num">Cant.</th><th class="num">' . ($letra === "A" ? "Precio unit. (sin IVA)" : "Precio unit.") . '</th>'
            . ($letra === "A" ? '<th class="num">IVA</th>' : '') . '<th class="num">Subtotal</th></tr></thead>
          <tbody>' . $filas . '</tbody>
        </table>

        <table style="width:100%; margin-top:10px"><tr><td style="width:55%"></td><td><table class="totales">' . $totales . '</table></td></tr></table>
        ' . $leyendas . '

        <table class="pie">
          <tr>
            <td style="width:120px">' . $qr . '</td>
            <td>
              <div><strong>Comprobante autorizado por ARCA</strong></div>
              <div><strong>CAE N°:</strong> ' . $h($comprobante["cae"]) . '</div>
              <div><strong>Fecha de vto. de CAE:</strong> ' . $h($fecha($comprobante["cae_vencimiento"])) . '</div>
            </td>
          </tr>
        </table>';


        $mpdf = new Mpdf(["format" => "A4", "margin_top" => 10, "margin_bottom" => 10, "margin_left" => 10, "margin_right" => 10,
            "tempDir" => sys_get_temp_dir() . "/mpdf"]);
        $mpdf->SetTitle($titulo . " " . $letra . " " . $numero($comprobante));
        $mpdf->WriteHTML($html);
        $nombre = ($clase === "factura" ? "factura" : "nota-credito") . "-" . $letra . "-" . $numero($comprobante) . ".pdf";
        return ["nombre" => $nombre, "contenido" => $mpdf->Output($nombre, \Mpdf\Output\Destination::STRING_RETURN)];
    }
}
