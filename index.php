<?php
include_once "app/Core/config.php";
// Quien entra a la raíz del sitio sin sesión ve la página de presentación, no el login.
if (empty($_SESSION["nombre"])) {
    header("Location: bienvenida.php");
    exit;
}
requerirLogin();
include_once "app/Modelos/venta.php";
include_once "app/Modelos/producto.php";
include_once "app/Modelos/plan.php";

function calcularVariacion($actual, $anterior) {
    if ($anterior > 0) {
        return (($actual - $anterior) / $anterior) * 100;
    }
    return $actual > 0 ? 100 : 0;
}

if (esAdministrador()) {
    $venta = new Venta();

    $mesActual = intval(date("n"));
    $anioActual = intval(date("Y"));
    $mesAnterior = $mesActual == 1 ? 12 : $mesActual - 1;
    $anioDelMesAnterior = $mesActual == 1 ? $anioActual - 1 : $anioActual;

    $facturacionMensual = $venta->obtenerFacturacionMensual($mesActual, $anioActual);
    $facturacionAnual = $venta->obtenerFacturacionAnual($anioActual);

    // Las variaciones comparan contra el MISMO tramo del período anterior (1 al día de hoy), no
    // contra el período anterior completo: el mes/año en curso está incompleto, y comparar 25 días
    // contra un mes entero daba caída casi siempre hacia fin de mes aunque el negocio creciera.
    $diaActual = intval(date("j"));
    $diaTopeMesAnterior = min($diaActual, intval(date("t", mktime(0, 0, 0, $mesAnterior, 1, $anioDelMesAnterior))));
    $facturacionMesAnterior = $venta->obtenerFacturacionPorPeriodo(
        sprintf("%04d-%02d-01", $anioDelMesAnterior, $mesAnterior),
        sprintf("%04d-%02d-%02d", $anioDelMesAnterior, $mesAnterior, $diaTopeMesAnterior)
    );

    $diaTopeAnioAnterior = min($diaActual, intval(date("t", mktime(0, 0, 0, $mesActual, 1, $anioActual - 1)))); // 29-feb
    $facturacionAnioAnterior = $venta->obtenerFacturacionPorPeriodo(
        sprintf("%04d-01-01", $anioActual - 1),
        sprintf("%04d-%02d-%02d", $anioActual - 1, $mesActual, $diaTopeAnioAnterior)
    );

    $gananciaMensual = $venta->obtenerGananciaMensual($mesActual, $anioActual);
    $gananciaRealMensual = $venta->obtenerGananciaRealMensual($mesActual, $anioActual);

    $variacionMensual = calcularVariacion($facturacionMensual, $facturacionMesAnterior);
    $variacionAnual = calcularVariacion($facturacionAnual, $facturacionAnioAnterior);

    $nombresMeses = array(1 => "Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic");
    $facturacionPorMes = $venta->obtenerFacturacionPorMes($anioActual);
    // Solo hasta el mes actual: los meses futuros no tienen ventas todavía, y graficarlos en $0
    // hacía que la curva se desplomara a cero como si el negocio se hubiera caído.
    $etiquetasMeses = array_values(array_slice($nombresMeses, 0, $mesActual));
    $datosPorMes = array_values(array_slice($facturacionPorMes, 0, $mesActual));

    $topProductos = $venta->obtenerFacturacionPorProducto($anioActual, 5);
    $etiquetasProductos = array_column($topProductos, "producto");
    $datosProductos = array_column($topProductos, "total");
    $coloresProductos = array("#2f54eb", "#12855a", "#c2570c", "#7a3fd1", "#0e8fa8");

    $productoParaStock = new Producto();
    $productosStockBajo = $productoParaStock->obtenerConStockBajo();

    $planActual = Plan::obtenerActual();
    $usoVentas = Plan::estadoVentasMes();
    $usoProductos = Plan::estadoProductos();
    $usoUsuarios = Plan::estadoUsuarios();
}

$pg = "Inicio";

include_once("header.php");

?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <!-- Page Heading -->
          <div class="d-sm-flex align-items-center justify-content-between mb-4">
            <h1 class="h3 mb-0 text-gray-800">Inicio</h1>
            <?php if (esAdministrador()): ?>
            <a href="reporte.php" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm"><i class="fas fa-download fa-sm text-white-50"></i> Generar Reporte</a>
            <?php endif; ?>
          </div>

          <?php if (!esAdministrador()): ?>
          <div class="row">
            <div class="col-12">
              <div class="card shadow mb-4">
                <div class="card-body">
                  <h5 class="font-weight-bold mb-3">¿Qué querés hacer?</h5>
                  <a href="venta-formulario.php" class="btn btn-primary mr-2 mb-2"><i class="fas fa-cash-register"></i> Nueva venta</a>
                  <a href="cliente-formulario.php" class="btn btn-primary mr-2 mb-2"><i class="fas fa-user-plus"></i> Nuevo cliente</a>
                  <a href="venta-listado.php" class="btn btn-secondary mr-2 mb-2"><i class="fas fa-list"></i> Ver ventas</a>
                  <a href="producto-listado.php" class="btn btn-secondary mr-2 mb-2"><i class="fas fa-boxes"></i> Ver stock</a>
                </div>
              </div>
            </div>
          </div>
          <?php else: ?>
          <?php if ($planActual): ?>
          <div class="row">
            <div class="col-12">
              <div class="card shadow mb-4">
                <div class="card-body py-2">
                  <div class="d-flex align-items-center justify-content-between flex-wrap">
                    <div>
                      <span class="text-xs font-weight-bold text-primary text-uppercase">Plan <?php echo htmlspecialchars($planActual["nombre"]); ?></span>
                      <span class="ml-3 <?php echo e($usoVentas["alcanzado"] ? "text-danger font-weight-bold" : "text-gray-600"); ?>">
                        Ventas este mes: <?php echo e($usoVentas["usado"] ?? "—"); ?><?php echo e($usoVentas["limite"] !== null ? " / " . $usoVentas["limite"] : " (sin límite)"); ?>
                      </span>
                      <span class="ml-3 <?php echo e($usoProductos["alcanzado"] ? "text-danger font-weight-bold" : "text-gray-600"); ?>">
                        Productos: <?php echo e($usoProductos["usado"] ?? "—"); ?><?php echo e($usoProductos["limite"] !== null ? " / " . $usoProductos["limite"] : " (sin límite)"); ?>
                      </span>
                      <span class="ml-3 <?php echo e($usoUsuarios["alcanzado"] ? "text-danger font-weight-bold" : "text-gray-600"); ?>">
                        Usuarios: <?php echo e($usoUsuarios["usado"] ?? "—"); ?><?php echo e($usoUsuarios["limite"] !== null ? " / " . $usoUsuarios["limite"] : " (sin límite)"); ?>
                      </span>
                    </div>
                    <a href="empresa-plan.php" class="btn btn-sm btn-outline-primary">Ver planes</a>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <?php endif; ?>
          <?php if (count($productosStockBajo) > 0): ?>
          <div class="row">
            <div class="col-12">
              <div class="alert alert-warning" role="alert">
                <i class="fas fa-exclamation-triangle"></i>
                <strong><?php echo e(count($productosStockBajo)); ?> producto<?php echo e(count($productosStockBajo) > 1 ? "s" : ""); ?> con stock bajo:</strong>
                <?php foreach ($productosStockBajo as $indice => $p): ?>
                    <?php echo htmlspecialchars($p["nombre"]); ?> (<?php echo e($p["cantidad"]); ?>/<?php echo e($p["stock_minimo"]); ?>)<?php echo e($indice < count($productosStockBajo) - 1 ? ", " : ""); ?>
                <?php endforeach; ?>
                <a href="producto-listado.php" class="alert-link ml-2">Ver listado</a>
              </div>
            </div>
          </div>
          <?php endif; ?>
          <!-- Content Row -->
          <div class="row">

            <!-- Facturación mensual -->
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                  <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                      <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Facturación (mensual)</div>
                      <div class="h5 mb-0 font-weight-bold text-gray-800">
                        $ <?php echo e(number_format($facturacionMensual, 2, ",", ".")); ?>
                      </div>
                      <div class="small mt-1 <?php echo e($variacionMensual >= 0 ? "text-success" : "text-danger"); ?>">
                        <i class="fas <?php echo e($variacionMensual >= 0 ? "fa-arrow-up" : "fa-arrow-down"); ?>"></i>
                        <?php echo e(number_format(abs($variacionMensual), 1, ",", ".")); ?>% vs. mismos días del mes anterior
                      </div>
                    </div>
                    <div class="col-auto">
                      <i class="fas fa-calendar fa-2x text-gray-300"></i>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Facturación anual -->
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                  <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                      <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Facturación (anual)</div>
                      <div class="h5 mb-0 font-weight-bold text-gray-800">
                        $ <?php echo e(number_format($facturacionAnual, 2, ",", ".")); ?>
                      </div>
                      <div class="small mt-1 <?php echo e($variacionAnual >= 0 ? "text-success" : "text-danger"); ?>">
                        <i class="fas <?php echo e($variacionAnual >= 0 ? "fa-arrow-up" : "fa-arrow-down"); ?>"></i>
                        <?php echo e(number_format(abs($variacionAnual), 1, ",", ".")); ?>% vs. mismo período del año anterior
                      </div>
                    </div>
                    <div class="col-auto">
                      <i class="fas fa-dollar-sign fa-2x text-gray-300"></i>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Ganancia mensual (margen bruto) -->
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                  <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                      <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Margen bruto (mensual)</div>
                      <div class="h5 mb-0 font-weight-bold text-gray-800">
                        $ <?php echo e(number_format($gananciaMensual, 2, ",", ".")); ?>
                      </div>
                      <div class="small mt-1 text-muted">
                        precio - costo, sin descontar comisión/envío/impuestos
                      </div>
                    </div>
                    <div class="col-auto">
                      <i class="fas fa-chart-line fa-2x text-gray-300"></i>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Ganancia real -->
            <div class="col-xl-3 col-md-6 mb-4">
              <div class="card border-left-<?php echo e($gananciaRealMensual >= 0 ? "success" : "danger"); ?> shadow h-100 py-2">
                <div class="card-body">
                  <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                      <div class="text-xs font-weight-bold <?php echo e($gananciaRealMensual >= 0 ? "text-success" : "text-danger"); ?> text-uppercase mb-1">Ganancia real (mensual)</div>
                      <div class="h5 mb-0 font-weight-bold text-gray-800">
                        $ <?php echo e(number_format($gananciaRealMensual, 2, ",", ".")); ?>
                      </div>
                      <div class="small mt-1 text-muted">
                        <a href="rentabilidad.php">ver desglose por venta</a>
                      </div>
                    </div>
                    <div class="col-auto">
                      <i class="fas fa-hand-holding-usd fa-2x text-gray-300"></i>
                    </div>
                  </div>
                </div>
              </div>
            </div>

          </div>

          <!-- Content Row -->

          <div class="row">

            <!-- Gráfico de facturación mensual -->
            <div class="col-xl-8 col-lg-7">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Facturación mensual (<?php echo e($anioActual); ?>)</h6>
                </div>
                <!-- Card Body -->
                <div class="card-body">
                  <div class="chart-area">
                    <?php if (array_sum($datosPorMes) > 0): ?>
                      <canvas id="graficoFacturacion"></canvas>
                    <?php else: ?>
                      <div class="text-center text-muted py-5">Todavía no hay ventas cargadas este año.</div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>

            <!-- Gráfico de productos -->
            <div class="col-xl-4 col-lg-5">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Top productos por facturación</h6>
                </div>
                <!-- Card Body -->
                <div class="card-body">
                  <div class="chart-pie pt-4 pb-2">
                    <?php if (count($topProductos) > 0): ?>
                      <canvas id="graficoProductos"></canvas>
                    <?php else: ?>
                      <div class="text-center text-muted py-5">Todavía no hay ventas cargadas este año.</div>
                    <?php endif; ?>
                  </div>
                  <?php if (count($topProductos) > 0): ?>
                  <div class="mt-4 text-center small">
                    <?php foreach ($topProductos as $indice => $prod): ?>
                      <span class="mr-2">
                        <i class="fas fa-circle" style="color: <?php echo e($coloresProductos[$indice % count($coloresProductos)]); ?>"></i>
                        <?php echo htmlspecialchars($prod["producto"]); ?>
                      </span>
                    <?php endforeach; ?>
                  </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
          <?php endif; ?>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->

      <?php if (esAdministrador() && (array_sum($datosPorMes) > 0 || count($topProductos) > 0)): ?>
      <script>
        // Colores del tema actual (claro u oscuro), leídos de css/tema.css.
        var svCss = getComputedStyle(document.documentElement);
        var svColor = function (v) { return svCss.getPropertyValue(v).trim(); };
        Chart.defaults.global.defaultFontFamily = 'Inter, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';
        Chart.defaults.global.defaultFontColor = svColor('--sv-muted');

        <?php if (array_sum($datosPorMes) > 0): ?>
        new Chart(document.getElementById("graficoFacturacion"), {
          type: 'line',
          data: {
            labels: <?php echo json_encode($etiquetasMeses); ?>,
            datasets: [{
              label: "Facturación",
              lineTension: 0.3,
              backgroundColor: "rgba(47, 84, 235, 0.08)",
              borderColor: svColor('--sv-primary'),
              pointRadius: 3,
              pointBackgroundColor: svColor('--sv-primary'),
              pointBorderColor: svColor('--sv-primary'),
              pointHoverRadius: 3,
              pointHoverBackgroundColor: svColor('--sv-primary'),
              pointHoverBorderColor: svColor('--sv-primary'),
              pointHitRadius: 10,
              pointBorderWidth: 2,
              data: <?php echo json_encode($datosPorMes); ?>,
            }],
          },
          options: {
            maintainAspectRatio: false,
            layout: { padding: { left: 10, right: 25, top: 25, bottom: 0 } },
            scales: {
              xAxes: [{ gridLines: { display: false, drawBorder: false }, ticks: { maxTicksLimit: 12 } }],
              yAxes: [{
                ticks: {
                  maxTicksLimit: 5,
                  padding: 10,
                  callback: function(value) { return '$' + value.toLocaleString('es-AR'); }
                },
                gridLines: { color: svColor('--sv-border'), zeroLineColor: svColor('--sv-border'), drawBorder: false, borderDash: [2], zeroLineBorderDash: [2] }
              }],
            },
            legend: { display: false },
            tooltips: {
              backgroundColor: svColor('--sv-surface'),
              bodyFontColor: svColor('--sv-text-2'),
              titleMarginBottom: 10,
              titleFontColor: svColor('--sv-text'),
              titleFontSize: 14,
              borderColor: svColor('--sv-border'),
              borderWidth: 1,
              xPadding: 15,
              yPadding: 15,
              displayColors: false,
              intersect: false,
              mode: 'index',
              caretPadding: 10,
              callbacks: {
                label: function(tooltipItem) {
                  return 'Facturación: $' + Number(tooltipItem.yLabel).toLocaleString('es-AR');
                }
              }
            }
          }
        });
        <?php endif; ?>

        <?php if (count($topProductos) > 0): ?>
        new Chart(document.getElementById("graficoProductos"), {
          type: 'doughnut',
          data: {
            labels: <?php echo json_encode($etiquetasProductos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            datasets: [{
              data: <?php echo json_encode($datosProductos); ?>,
              backgroundColor: <?php echo json_encode(array_slice($coloresProductos, 0, max(count($etiquetasProductos), 1))); ?>,
              hoverBorderColor: "rgba(234, 236, 244, 1)",
            }],
          },
          options: {
            maintainAspectRatio: false,
            tooltips: {
              backgroundColor: svColor('--sv-surface'),
              bodyFontColor: svColor('--sv-text-2'),
              borderColor: svColor('--sv-border'),
              borderWidth: 1,
              xPadding: 15,
              yPadding: 15,
              displayColors: false,
              caretPadding: 10,
              callbacks: {
                label: function(tooltipItem, data) {
                  var label = data.labels[tooltipItem.index];
                  var valor = data.datasets[0].data[tooltipItem.index];
                  return label + ': $' + Number(valor).toLocaleString('es-AR');
                }
              }
            },
            legend: { display: false },
            cutoutPercentage: 70,
          },
        });
        <?php endif; ?>
      </script>
      <?php endif; ?>

<?php include_once("footer.php"); ?>
