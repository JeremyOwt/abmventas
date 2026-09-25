<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/plan.php";

$pg = "Mi plan";

if ($_POST && isset($_POST["btnCambiarPlan"])) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    if (Plan::cambiarPlan($_POST["idplan"] ?? 0)) {
        setFlash("Plan actualizado correctamente");
    } else {
        setFlash("No se pudo cambiar el plan", "danger");
    }
    header("Location: empresa-plan.php");
    exit;
}

$planActual = Plan::obtenerActual();
$todosLosPlanes = Plan::obtenerTodos();
$usoVentas = Plan::estadoVentasMes();
$usoProductos = Plan::estadoProductos();
$usoUsuarios = Plan::estadoUsuarios();

include_once("header.php");
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <h1 class="h3 mb-4 text-gray-800">Mi plan</h1>

          <div class="row">
            <div class="col-12 col-lg-6">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Uso actual — Plan <?php echo htmlspecialchars($planActual["nombre"] ?? "—"); ?></h6>
                </div>
                <div class="card-body">
                  <p>
                    Ventas este mes:
                    <strong class="<?php echo e($usoVentas["alcanzado"] ? "text-danger" : ""); ?>">
                      <?php echo e($usoVentas["usado"] ?? "—"); ?><?php echo e($usoVentas["limite"] !== null ? " / " . $usoVentas["limite"] : " (sin límite)"); ?>
                    </strong>
                  </p>
                  <p>
                    Productos cargados:
                    <strong class="<?php echo e($usoProductos["alcanzado"] ? "text-danger" : ""); ?>">
                      <?php echo e($usoProductos["usado"] ?? "—"); ?><?php echo e($usoProductos["limite"] !== null ? " / " . $usoProductos["limite"] : " (sin límite)"); ?>
                    </strong>
                  </p>
                  <p>
                    Usuarios:
                    <strong class="<?php echo e($usoUsuarios["alcanzado"] ? "text-danger" : ""); ?>">
                      <?php echo e($usoUsuarios["usado"] ?? "—"); ?><?php echo e($usoUsuarios["limite"] !== null ? " / " . $usoUsuarios["limite"] : " (sin límite)"); ?>
                    </strong>
                  </p>
                </div>
              </div>
            </div>
          </div>

          <div class="row">
            <?php foreach ($todosLosPlanes as $plan): ?>
            <div class="col-12 col-md-4 mb-4">
              <div class="card shadow h-100 <?php echo e(($planActual && $planActual["idplan"] == $plan["idplan"]) ? "border-left-primary" : ""); ?>">
                <div class="card-body d-flex flex-column">
                  <h5 class="font-weight-bold"><?php echo htmlspecialchars($plan["nombre"]); ?></h5>
                  <ul class="list-unstyled small text-gray-600 flex-grow-1">
                    <li>Usuarios: <?php echo e($plan["limite_usuarios"] !== null ? $plan["limite_usuarios"] : "Sin límite"); ?></li>
                    <li>Productos: <?php echo e($plan["limite_productos"] !== null ? $plan["limite_productos"] : "Sin límite"); ?></li>
                    <li>Ventas/mes: <?php echo e($plan["limite_ventas_mes"] !== null ? $plan["limite_ventas_mes"] : "Sin límite"); ?></li>
                  </ul>
                  <?php if ($planActual && $planActual["idplan"] == $plan["idplan"]): ?>
                    <span class="badge badge-primary">Plan actual</span>
                  <?php else: ?>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(obtenerCsrfToken()); ?>">
                      <input type="hidden" name="idplan" value="<?php echo e($plan["idplan"]); ?>">
                      <button type="submit" name="btnCambiarPlan" class="btn btn-outline-primary btn-sm btn-block">Cambiar a este plan</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>

          <p class="text-muted small">
            El cambio de plan es manual por ahora — todavía no hay cobro automático de suscripción.
          </p>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>
