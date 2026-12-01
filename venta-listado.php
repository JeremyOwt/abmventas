<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/venta.php";
$pg = "Ventas y facturas";

$venta = new Venta();
$aVentas = $venta->cargarGrilla();

include_once("header.php"); 
?>
        <!-- Begin Page Content -->
        <div class="container-fluid">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Listado de ventas</h1>
          <div class="row">
              <div class="col-12 mb-3">
                  <a href="venta-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
              </div>
          </div>
          <div class="table-responsive">
          <table class="table table-hover border sv-datatable">
            <thead>
            <tr>
                <th style="width: 170px;">Fecha</th>
                <th style="width: 90px;">Canal</th>
                <th style="width: 100px;">Unidades</th>
                <th>Productos</th>
                <th>Cliente</th>
                <th style="width: 150px;">Total</th>
                <th style="width: 100px;">Estado</th>
                <th style="width: 110px;">Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($aVentas as $venta): ?>
              <tr class="<?php echo e($venta->estado === 'anulada' ? 'text-muted' : ''); ?>">
                  <td><?php echo e(date_format(date_create($venta->fecha), "d/m/Y H:i")); ?></td>
                  <td>
                      <?php if ($venta->canal === 'woocommerce'): ?>
                      <span class="badge badge-info">WooCommerce</span>
                      <?php else: ?>
                      <span class="badge badge-light border">Manual</span>
                      <?php endif; ?>
                  </td>
                  <td><?php echo e($venta->cantidad_unidades); ?></td>
                  <td><?php echo htmlspecialchars($venta->resumen_productos ?? ""); ?></td>
                  <td><a href="cliente-formulario.php?id=<?php echo e($venta->fk_idcliente); ?>"><?php echo e($venta->nombre_cliente); ?></a></td>
                  <td>$ <?php echo e(number_format($venta->total, 2, ',', '.')); ?></td>
                  <td>
                      <?php if ($venta->estado === 'anulada'): ?>
                      <span class="badge badge-secondary">Anulada</span>
                      <?php else: ?>
                      <span class="badge badge-success">Completada</span>
                      <?php endif; ?>
                      <?php if ($venta->factura): ?>
                      <div class="small mt-1 text-nowrap" title="Factura autorizada por ARCA"><i class="fas fa-check-circle text-success" aria-hidden="true"></i> Fact. <?php echo e($venta->factura); ?></div>
                      <?php if ($venta->tiene_nota_credito): ?><div class="small text-muted text-nowrap">Con nota de crédito</div><?php endif; ?>
                      <?php elseif (in_array($venta->factura_estado, ["error", "rechazado", "pendiente"], true) && $venta->estado !== "anulada"): ?>
                      <div class="small mt-1"><a class="text-danger" href="factura-afip.php?idventa=<?php echo e($venta->idventa); ?>"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> Factura sin emitir: revisar</a></div>
                      <?php endif; ?>
                  </td>
                  <td>
                      <a href="venta-formulario.php?id=<?php echo e($venta->idventa); ?>" title="Ver detalle" aria-label="Ver detalle"><i class="fas fa-search"></i></a>
                      <a href="comprobante-pdf.php?id=<?php echo e($venta->idventa); ?>" target="_blank" title="Comprobante PDF (no válido como factura)" aria-label="Comprobante PDF" class="ml-2"><i class="fas fa-file-pdf"></i></a>
                      <?php if ($venta->estado !== 'anulada'): ?>
                      <a href="mercadopago-pagar.php?idventa=<?php echo e($venta->idventa); ?>" title="Cobrar con Mercado Pago" aria-label="Cobrar con Mercado Pago" class="ml-2"><i class="fas fa-money-bill-wave"></i></a>
                      <?php endif; ?>
                      <?php if ($venta->estado !== 'anulada' || ($venta->factura && esAdministrador())): ?>
                      <a href="factura-afip.php?idventa=<?php echo e($venta->idventa); ?>" title="Factura electrónica (ARCA)" aria-label="Factura electrónica" class="ml-2"><i class="fas fa-receipt"></i></a>
                      <?php endif; ?>
                  </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>