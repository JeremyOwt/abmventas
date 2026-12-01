<?php

include_once "app/Core/config.php";
requerirLogin();
require_once "app/Servicios/FacturacionService.php";

$pg = "Factura electrónica";

$idVenta = intval($_GET["idventa"] ?? 0);
if ($idVenta <= 0) {
    die("Venta inválida.");
}

// Facturar lo puede hacer cualquier usuario (el que cobra en el mostrador). La nota de crédito
// acompaña a una anulación, que solo hace un administrador.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    if (isset($_POST["btnEnviar"])) {
        $claseEnvio = ($_POST["clase"] ?? "") === "nota_credito" ? "nota_credito" : "factura";
        try {
            if (FacturacionService::enviarPorCorreo($idVenta, $claseEnvio, $_POST["txtCorreo"] ?? "")) {
                setFlash("Listo, se envió el comprobante a " . trim($_POST["txtCorreo"] ?? "") . ".");
            } else {
                setFlash("No se pudo enviar el correo. Revisá la configuración de correo del sistema o probá más tarde.", "danger");
            }
        } catch (FacturacionException $e) {
            setFlash($e->getMessage(), "danger");
        } catch (Throwable $e) {
            error_log("factura-afip.php envío: " . $e->getMessage());
            setFlash("No se pudo enviar el correo. Probá de nuevo en unos minutos.", "danger");
        }
        header("Location: factura-afip.php?idventa=$idVenta");
        exit;
    }
    $clase = isset($_POST["btnNotaCredito"]) ? "nota_credito" : "factura";
    if ($clase === "nota_credito" && !esAdministrador()) {
        setFlash("Solo un administrador puede emitir notas de crédito.", "danger");
    } else {
        try {
            $c = FacturacionService::emitir($idVenta, $clase, $_SESSION["idusuario"] ?? null);
            $enviada = FacturacionService::enviarSiCorresponde($idVenta, $clase);
            setFlash(($clase === "factura" ? "Factura " : "Nota de crédito ") . $c["tipo"] . " autorizada por ARCA. CAE " . $c["cae"] . "."
                . ($enviada ? " Se le envió por correo al cliente." : ""));
        } catch (FacturacionException $e) {
            setFlash($e->getMessage(), "danger");
        } catch (Throwable $e) {
            error_log("factura-afip.php: " . $e->getMessage());
            setFlash("No se pudo completar la operación con ARCA. Probá de nuevo en unos minutos.", "danger");
        }
    }
    header("Location: factura-afip.php?idventa=$idVenta");
    exit;
}

try {
    $prep = FacturacionService::preparar($idVenta, "factura");
} catch (FacturacionException $e) {
    die(e($e->getMessage()));
}
$venta = $prep["venta"];
$empresa = $prep["empresa"];
$factura = FacturacionService::comprobante($idVenta, "factura");
$notaCredito = FacturacionService::comprobante($idVenta, "nota_credito");
$puedeFacturar = !$prep["errores"] && (!$factura || $factura["estado"] !== "autorizado");
$puedeNotaCredito = $factura && $factura["estado"] === "autorizado" && $venta["estado"] === "anulada"
    && (!$notaCredito || $notaCredito["estado"] !== "autorizado") && esAdministrador();
$esPrueba = AfipService::entorno() !== "produccion";

function numeroComprobante($c) {
    return str_pad((string)$c["punto_venta"], 5, "0", STR_PAD_LEFT) . "-" . str_pad((string)$c["numero"], 8, "0", STR_PAD_LEFT);
}
function plata($v) {
    return "$ " . number_format(floatval($v), 2, ",", ".");
}
function tarjetaComprobante($c, $titulo, $idVenta, $clase, $correoCliente) {
    $badge = ["autorizado" => "badge-success", "rechazado" => "badge-danger", "error" => "badge-danger", "pendiente" => "badge-secondary"][$c["estado"]] ?? "badge-secondary";
    $estado = ["autorizado" => "Autorizada", "rechazado" => "Rechazada por ARCA", "error" => "No se pudo enviar", "pendiente" => "Pendiente"][$c["estado"]] ?? $c["estado"];
    echo '<div class="border rounded p-3 mb-3">';
    echo '<div class="d-flex justify-content-between align-items-center flex-wrap"><strong>' . e($titulo . " " . $c["tipo"]) . '</strong>';
    echo '<span class="badge ' . e($badge) . '">' . e($estado) . '</span></div>';
    if ($c["estado"] === "autorizado") {
        echo '<p class="mb-1 mt-2">N° ' . e(numeroComprobante($c)) . ' — ' . e(date("d/m/Y", strtotime($c["fecha_cbte"]))) . '</p>';
        echo '<p class="mb-2">CAE <strong>' . e($c["cae"]) . '</strong> (vence ' . e(date("d/m/Y", strtotime($c["cae_vencimiento"]))) . ')</p>';
        echo '<a class="btn btn-primary btn-sm" target="_blank" rel="noopener" href="factura-pdf.php?idventa=' . e($idVenta) . '&clase=' . e($clase) . '"><i class="fas fa-file-pdf" aria-hidden="true"></i> Ver PDF</a>';
        if ($c["enviado_a"]) {
            echo '<p class="small text-muted mt-2 mb-0"><i class="fas fa-envelope" aria-hidden="true"></i> Enviada a ' . e($c["enviado_a"]) . ' el ' . e(date("d/m/Y H:i", strtotime($c["enviado_fecha"]))) . '</p>';
        }
        echo '<form method="POST" class="mt-2"><input type="hidden" name="csrf_token" value="' . e(obtenerCsrfToken()) . '">'
            . '<input type="hidden" name="clase" value="' . e($clase) . '">'
            . '<label class="small mb-1" for="txtCorreo' . e($clase) . '">Enviar por correo</label>'
            . '<div class="input-group"><input type="email" required maxlength="150" class="form-control" id="txtCorreo' . e($clase) . '" name="txtCorreo" placeholder="correo@cliente.com" value="' . e($c["enviado_a"] ?: $correoCliente) . '">'
            . '<div class="input-group-append"><button type="submit" name="btnEnviar" class="btn btn-secondary">Enviar</button></div></div></form>';
    }
    if ($c["detalle_error"]) {
        $clase = $c["estado"] === "autorizado" ? "alert-info" : "alert-danger";
        echo '<div class="alert ' . e($clase) . ' mt-2 mb-0 small">' . e($c["detalle_error"]) . '</div>';
    }
    echo '</div>';
}

include_once "header.php";
?>

        <div class="container-fluid">

          <h1 class="h3 mb-3 text-gray-800">Factura electrónica — Venta #<?php echo e($idVenta); ?></h1>

          <?php if ($esPrueba): ?>
          <div class="alert alert-warning">
            <i class="fas fa-flask"></i> Modo de prueba (homologación de ARCA): los comprobantes que se emitan acá <strong>no tienen validez fiscal</strong>.
          </div>
          <?php endif; ?>

          <div class="row">
            <div class="col-12 col-lg-7">
              <div class="card shadow mb-4">
                <div class="card-body">
                  <p class="mb-1"><strong>Cliente:</strong> <?php echo e($venta["cliente"]); ?></p>
                  <p class="mb-1"><strong>Condición frente al IVA:</strong> <?php echo e(Cliente::CONDICIONES_IVA[$prep["condicion_iva_receptor"]] ?? "Consumidor Final"); ?></p>
                  <p class="mb-3"><strong>Documento:</strong>
                    <?php echo e($prep["doc_tipo"] === 80 ? "CUIT " . $prep["doc_nro"] : ($prep["doc_tipo"] === 96 ? "DNI " . $prep["doc_nro"] : "Sin identificar (consumidor final)")); ?>
                  </p>

                  <table class="table table-sm">
                    <thead><tr><th>Producto</th><th class="text-right">Cant.</th><th class="text-right">Subtotal</th></tr></thead>
                    <tbody>
                      <?php foreach ($venta["items"] as $item): ?>
                      <tr><td><?php echo e($item["producto"]); ?></td><td class="text-right"><?php echo e(rtrim(rtrim(number_format($item["cantidad"], 3, ",", "."), "0"), ",")); ?></td><td class="text-right"><?php echo e(plata($item["subtotal"])); ?></td></tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>

                  <?php if ($prep["letra"] !== "C"): ?>
                  <p class="mb-1 text-right">Neto gravado: <?php echo e(plata($prep["importes"]["neto"])); ?></p>
                  <?php foreach ($prep["importes"]["alicuotas"] as $a): ?>
                  <p class="mb-1 text-right">IVA <?php echo e(str_replace(".", ",", (string)$a["porcentaje"])); ?>%: <?php echo e(plata($a["importe"])); ?></p>
                  <?php endforeach; ?>
                  <?php endif; ?>
                  <p class="h5 text-right">Total: <?php echo e(plata($prep["importes"]["total"])); ?></p>
                </div>
              </div>
            </div>

            <div class="col-12 col-lg-5">
              <div class="card shadow mb-4">
                <div class="card-body">
                  <?php if ($factura): tarjetaComprobante($factura, "Factura", $idVenta, "factura", $venta["cliente_correo"] ?? ""); endif; ?>
                  <?php if ($notaCredito): tarjetaComprobante($notaCredito, "Nota de crédito", $idVenta, "nota_credito", $venta["cliente_correo"] ?? ""); endif; ?>

                  <?php if ($puedeFacturar): ?>
                    <p>Corresponde <strong>Factura <?php echo e($prep["letra"]); ?></strong>
                      (el negocio es <?php echo e(Empresa::CONDICIONES_IVA[$empresa["condicion_iva"]] ?? "—"); ?>).</p>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                      <button type="submit" name="btnFacturar" class="btn btn-primary btn-block">
                        <?php echo $factura ? "Reintentar factura " : "Emitir Factura "; ?><?php echo e($prep["letra"]); ?> en ARCA
                      </button>
                    </form>
                  <?php elseif (!$factura || $factura["estado"] !== "autorizado"): ?>
                    <div class="alert alert-warning mb-2">
                      <strong>Antes de facturar:</strong>
                      <ul class="mb-0 pl-3">
                        <?php foreach ($prep["errores"] as $error): ?><li><?php echo e($error); ?></li><?php endforeach; ?>
                      </ul>
                    </div>
                    <?php if (esAdministrador()): ?><a href="empresa-datos.php" class="btn btn-outline-primary btn-sm">Datos del negocio</a><?php endif; ?>
                  <?php endif; ?>

                  <?php if ($puedeNotaCredito): ?>
                    <hr>
                    <p class="mb-2">La venta está anulada y tiene factura: para cancelarla ante ARCA hay que emitir una nota de crédito.</p>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                      <button type="submit" name="btnNotaCredito" class="btn btn-danger btn-block">Emitir Nota de crédito <?php echo e($factura["tipo"]); ?></button>
                    </form>
                  <?php endif; ?>

                  <a href="venta-listado.php" class="btn btn-secondary btn-block mt-3">Volver al listado de ventas</a>
                </div>
              </div>
            </div>
          </div>

        </div>

      </div>
<?php include_once "footer.php"; ?>
