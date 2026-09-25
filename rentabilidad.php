<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/venta.php";

$pg = "Rentabilidad";

$fechaDesde = $_GET["desde"] ?? date("Y-m-01");
$fechaHasta = $_GET["hasta"] ?? date("Y-m-d");

$venta = new Venta();
$detalle = $venta->obtenerRentabilidadPorPeriodo($fechaDesde, $fechaHasta);

$totales = [
    "total" => 0, "costo_productos" => 0, "comision_pago" => 0,
    "costo_envio" => 0, "impuestos" => 0, "comision_canal" => 0,
    "margen_bruto" => 0, "ganancia_real" => 0,
];
foreach ($detalle as $fila) {
    foreach ($totales as $clave => $valor) {
        $totales[$clave] += $fila[$clave];
    }
}

include_once("header.php");
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <h1 class="h3 mb-4 text-gray-800">Rentabilidad</h1>

          <div class="row mb-4">
            <div class="col-12">
              <!-- Sin <form>: ver el comentario equivalente en movimiento-listado.php (form anidado). -->
              <div class="form-inline">
                <label class="mr-2" for="desde">Desde:</label>
                <input type="date" class="form-control mr-3" name="desde" id="desde" value="<?php echo htmlspecialchars($fechaDesde); ?>">
                <label class="mr-2" for="hasta">Hasta:</label>
                <input type="date" class="form-control mr-3" name="hasta" id="hasta" value="<?php echo htmlspecialchars($fechaHasta); ?>">
                <button type="button" class="btn btn-primary" onclick="location.href = 'rentabilidad.php?desde=' + encodeURIComponent(document.getElementById('desde').value) + '&hasta=' + encodeURIComponent(document.getElementById('hasta').value)">Filtrar</button>
              </div>
            </div>
          </div>

          <div class="row">
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                  <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Facturación</div>
                  <div class="h5 mb-0 font-weight-bold text-gray-800">$ <?php echo e(number_format($totales["total"], 2, ",", ".")); ?></div>
                </div>
              </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                  <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Margen bruto</div>
                  <div class="h5 mb-0 font-weight-bold text-gray-800">$ <?php echo e(number_format($totales["margen_bruto"], 2, ",", ".")); ?></div>
                </div>
              </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                  <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Gastos (comisión + envío + impuestos)</div>
                  <div class="h5 mb-0 font-weight-bold text-gray-800">
                    $ <?php echo e(number_format($totales["comision_pago"] + $totales["costo_envio"] + $totales["impuestos"] + $totales["comision_canal"], 2, ",", ".")); ?>
                  </div>
                </div>
              </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-<?php echo e($totales["ganancia_real"] >= 0 ? "success" : "danger"); ?> shadow h-100 py-2">
                <div class="card-body">
                  <div class="text-xs font-weight-bold <?php echo e($totales["ganancia_real"] >= 0 ? "text-success" : "text-danger"); ?> text-uppercase mb-1">Ganancia real</div>
                  <div class="h5 mb-0 font-weight-bold text-gray-800">$ <?php echo e(number_format($totales["ganancia_real"], 2, ",", ".")); ?></div>
                </div>
              </div>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-hover border bg-white">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Cliente</th>
                  <th>Total</th>
                  <th>Costo productos</th>
                  <th>Comisión pago</th>
                  <th>Envío</th>
                  <th>Impuestos</th>
                  <th>Margen bruto</th>
                  <th>Ganancia real</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($detalle)): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">No hay ventas completadas en este período.</td></tr>
                <?php endif; ?>
                <?php foreach ($detalle as $fila): ?>
                <tr>
                  <td><a href="venta-formulario.php?id=<?php echo e($fila["idventa"]); ?>"><?php echo e(date_format(date_create($fila["fecha"]), "d/m/Y H:i")); ?></a></td>
                  <td><?php echo htmlspecialchars($fila["cliente"]); ?></td>
                  <td>$ <?php echo e(number_format($fila["total"], 2, ",", ".")); ?></td>
                  <td>$ <?php echo e(number_format($fila["costo_productos"], 2, ",", ".")); ?></td>
                  <td>$ <?php echo e(number_format($fila["comision_pago"], 2, ",", ".")); ?></td>
                  <td>$ <?php echo e(number_format($fila["costo_envio"], 2, ",", ".")); ?></td>
                  <td>$ <?php echo e(number_format($fila["impuestos"], 2, ",", ".")); ?></td>
                  <td>$ <?php echo e(number_format($fila["margen_bruto"], 2, ",", ".")); ?></td>
                  <td class="<?php echo e($fila["ganancia_real"] >= 0 ? "text-success" : "text-danger"); ?> font-weight-bold">$ <?php echo e(number_format($fila["ganancia_real"], 2, ",", ".")); ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <p class="text-muted small">
            "Comisión pago" solo se completa cuando Mercado Pago confirma el cobro real de esa venta —
            hasta entonces figura en $0 aunque la venta esté completada. Envío e impuestos se cargan a mano
            al crear o editar la venta.
          </p>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>
