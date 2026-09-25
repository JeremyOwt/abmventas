<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/venta.php";
include_once "app/Modelos/pagomercadopago.php";
include_once "app/Modelos/integracionempresa.php";
require_once "app/Servicios/MercadoPagoService.php";

$pg = "Cobrar con Mercado Pago";

$idVenta = intval($_GET["idventa"] ?? 0);
if ($idVenta <= 0) {
    die("Venta inválida.");
}

$venta = new Venta();
$datosVenta = $venta->obtenerParaComprobante($idVenta);
if (!$datosVenta) {
    die("No se encontró la venta solicitada.");
}

$credencialesMp = IntegracionEmpresa::obtenerMercadoPago(empresaActual());
$accessToken = $credencialesMp["access_token"] ?? "";

// ¿Se puede generar un link nuevo para esta venta? Devuelve null si sí, o el motivo si no.
// Se usa tanto para mostrar/ocultar el botón como para rechazar el POST en el servidor (el botón
// oculto no alcanza: un POST armado a mano generaría links igual).
function motivoNoGenerarLink($datosVenta, $pago) {
    if ($datosVenta["estado"] === "anulada") {
        return "Esta venta está anulada: no se puede cobrar.";
    }
    if ($pago && $pago->estado === "aprobado") {
        return "Esta venta ya está pagada.";
    }
    if ($pago && $pago->estado === "pendiente" && $pago->init_point) {
        return "Ya hay un link de pago vigente para esta venta.";
    }
    // Sin pago previo, o el último fue error / rechazado / cancelado: se puede reintentar.
    return null;
}

$pago = (new PagoMercadoPago())->obtenerPorVenta($idVenta);

if ($_POST && isset($_POST["btnGenerarLink"])) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    $motivo = motivoNoGenerarLink($datosVenta, $pago);
    if ($motivo !== null) {
        setFlash($motivo, "danger");
        header("Location: mercadopago-pagar.php?idventa=$idVenta");
        exit;
    }

    $pago = new PagoMercadoPago();
    $idPago = $pago->crear($idVenta, $datosVenta["total"]);

    try {
        $itemsMp = array_map(function($item) {
            return [
                "titulo" => $item["producto"],
                "cantidad" => $item["cantidad"],
                "precio_unitario" => $item["precio_unitario"],
            ];
        }, $datosVenta["items"]);
        $resultado = MercadoPagoService::crearPreferencia($accessToken, [
            "idventa" => $idVenta,
            "idempresa" => empresaActual(),
            "items" => $itemsMp,
        ]);
        $pago->actualizarPreferencia($idPago, $resultado["preference_id"], $resultado["init_point"]);
    } catch (MercadoPagoNoConfiguradoException $e) {
        $pago->actualizarError($idPago, $e->getMessage());
    } catch (MercadoPagoApiException $e) {
        $pago->actualizarError($idPago, $e->getMessage());
    }

    header("Location: mercadopago-pagar.php?idventa=$idVenta");
    exit;
}


include_once "header.php";
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <h1 class="h3 mb-4 text-gray-800">Cobrar con Mercado Pago - Venta #<?php echo e($idVenta); ?></h1>

          <div class="row">
            <div class="col-12 col-lg-8">
              <div class="card shadow mb-4">
                <div class="card-body">
                  <p><strong>Cliente:</strong> <?php echo htmlspecialchars($datosVenta["cliente"]); ?></p>
                  <p><strong>Productos:</strong></p>
                  <ul>
                    <?php foreach ($datosVenta["items"] as $item): ?>
                    <li><?php echo htmlspecialchars($item["producto"]); ?> x <?php echo intval($item["cantidad"]); ?></li>
                    <?php endforeach; ?>
                  </ul>
                  <p><strong>Total a cobrar:</strong> $ <?php echo e(number_format($datosVenta["total"], 2, ",", ".")); ?></p>

                  <?php if (!MercadoPagoService::estaConfigurado($accessToken)): ?>
                    <div class="alert alert-warning">
                      <i class="fas fa-exclamation-triangle"></i>
                      Mercado Pago todavía no está configurado para tu negocio.
                      Se puede simular el flujo, pero no se puede generar un link de pago real hasta
                      <a href="integraciones.php">cargar tus credenciales</a>.
                    </div>
                  <?php endif; ?>

                  <?php if ($pago): ?>
                    <hr>
                    <h5>Estado del pago</h5>
                    <p>
                      Estado:
                      <span class="badge <?php echo e($pago->estado === "aprobado" ? "badge-success" : ($pago->estado === "error" || $pago->estado === "rechazado" ? "badge-danger" : "badge-secondary")); ?>">
                        <?php echo e(ucfirst($pago->estado)); ?>
                      </span>
                    </p>
                    <?php if ($pago->init_point && $pago->estado === "pendiente"): ?>
                      <p>
                        <a href="<?php echo htmlspecialchars($pago->init_point); ?>" target="_blank" class="btn btn-primary">
                          <i class="fas fa-external-link-alt"></i> Abrir link de pago
                        </a>
                      </p>
                    <?php endif; ?>
                    <?php if ($pago->detalle_error): ?>
                      <div class="alert alert-danger"><?php echo htmlspecialchars($pago->detalle_error); ?></div>
                    <?php endif; ?>
                  <?php endif; ?>

                  <?php $motivoNoLink = motivoNoGenerarLink($datosVenta, $pago); ?>
                  <?php if ($motivoNoLink === null): ?>
                    <hr>
                    <button type="submit" name="btnGenerarLink" class="btn btn-primary"><?php echo $pago ? "Generar un link nuevo" : "Generar link de pago"; ?></button>
                  <?php elseif ($datosVenta["estado"] === "anulada"): ?>
                    <div class="alert alert-secondary mt-3"><?php echo e($motivoNoLink); ?></div>
                  <?php endif; ?>

                  <a href="venta-listado.php" class="btn btn-secondary mt-3">Volver al listado de ventas</a>
                </div>
              </div>
            </div>
          </div>
          </form>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php"; ?>
