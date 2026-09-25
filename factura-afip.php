<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/venta.php";
include_once "app/Modelos/comprobantefiscal.php";
require_once "app/Servicios/AfipService.php";

$pg = "Factura AFIP";

$idVenta = intval($_GET["idventa"] ?? 0);
if ($idVenta <= 0) {
    die("Venta inválida.");
}

$venta = new Venta();
$datosVenta = $venta->obtenerParaComprobante($idVenta);
if (!$datosVenta) {
    die("No se encontró la venta solicitada.");
}

$comprobanteExistente = new ComprobanteFiscal();
$comprobanteExistente = $comprobanteExistente->obtenerPorVenta($idVenta);

if ($_POST && isset($_POST["btnEmitir"]) && !$comprobanteExistente) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    $tipo = in_array($_POST["tipo"] ?? "", ["A", "B", "C"], true) ? $_POST["tipo"] : "B";

    $comprobante = new ComprobanteFiscal();
    $idComprobante = $comprobante->crearPendiente($idVenta, $tipo, Config::AFIP_PUNTO_VENTA, $_SESSION["idusuario"] ?? null);

    try {
        AfipService::solicitarCae($comprobante, [
            "importe_total" => $datosVenta["total"],
            "doc_tipo" => 99,
            "doc_nro" => $datosVenta["cliente_cuit"] ?: "0",
            "fecha" => date("Ymd"),
        ]);
    } catch (AfipNoConfiguradoException $e) {
        $comprobante->actualizarResultado($idComprobante, "error", null, null, null, $e->getMessage());
    }

    header("Location: factura-afip.php?idventa=$idVenta");
    exit;
}

if ($_POST && isset($_POST["btnEmitir"]) && $comprobanteExistente) {
    header("Location: factura-afip.php?idventa=$idVenta");
    exit;
}

$comprobante = (new ComprobanteFiscal())->obtenerPorVenta($idVenta);

include_once "header.php";
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <h1 class="h3 mb-4 text-gray-800">Factura AFIP - Venta #<?php echo e($idVenta); ?></h1>

          <div class="row">
            <div class="col-12 col-lg-8">
              <div class="card shadow mb-4">
                <div class="card-body">
                  <p><strong>Cliente:</strong> <?php echo htmlspecialchars($datosVenta["cliente"]); ?> (<?php echo htmlspecialchars($datosVenta["cliente_cuit"] ?: "sin CUIT/DNI"); ?>)</p>
                  <p><strong>Productos:</strong></p>
                  <ul>
                    <?php foreach ($datosVenta["items"] as $item): ?>
                    <li><?php echo htmlspecialchars($item["producto"]); ?> x <?php echo intval($item["cantidad"]); ?></li>
                    <?php endforeach; ?>
                  </ul>
                  <p><strong>Total:</strong> $ <?php echo e(number_format($datosVenta["total"], 2, ",", ".")); ?></p>

                  <?php if (!AfipService::estaConfigurado()): ?>
                    <div class="alert alert-warning">
                      <i class="fas fa-exclamation-triangle"></i>
                      La facturación electrónica AFIP todavía no está configurada en este sistema
                      (falta CUIT y certificado digital en <code>app/Core/config.php</code>).
                      Los comprobantes se pueden registrar como "pendientes", pero no se puede solicitar el CAE real hasta configurarla.
                    </div>
                  <?php endif; ?>

                  <?php if ($comprobante): ?>
                    <hr>
                    <h5>Estado del comprobante</h5>
                    <p>
                      Tipo: <strong><?php echo htmlspecialchars($comprobante->tipo); ?></strong> —
                      Estado:
                      <span class="badge <?php echo e($comprobante->estado === "autorizado" ? "badge-success" : ($comprobante->estado === "error" || $comprobante->estado === "rechazado" ? "badge-danger" : "badge-secondary")); ?>">
                        <?php echo e(ucfirst($comprobante->estado)); ?>
                      </span>
                    </p>
                    <?php if ($comprobante->cae): ?>
                      <p>CAE: <strong><?php echo htmlspecialchars($comprobante->cae); ?></strong> (vence <?php echo htmlspecialchars($comprobante->cae_vencimiento); ?>)</p>
                    <?php endif; ?>
                    <?php if ($comprobante->detalle_error): ?>
                      <div class="alert alert-danger"><?php echo htmlspecialchars($comprobante->detalle_error); ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    <hr>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(obtenerCsrfToken()); ?>">
                      <div class="form-group">
                        <label for="tipo">Tipo de comprobante:</label>
                        <select name="tipo" id="tipo" class="form-control" style="max-width: 200px;">
                          <option value="B">Factura B</option>
                          <option value="A">Factura A</option>
                          <option value="C">Factura C</option>
                        </select>
                      </div>
                      <button type="submit" name="btnEmitir" class="btn btn-primary">Solicitar CAE a AFIP</button>
                    </form>
                  <?php endif; ?>

                  <a href="venta-listado.php" class="btn btn-secondary mt-3">Volver al listado de ventas</a>
                </div>
              </div>
            </div>
          </div>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php"; ?>
