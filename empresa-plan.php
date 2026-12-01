<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/plan.php";
include_once "app/Modelos/empresa.php";
require_once "app/Servicios/SuscripcionService.php";

$pg = "Mi plan";

// Contratar, cambiar o cancelar el plan. El plan pago se cobra todos los meses con Suscripciones
// de Mercado Pago (ver SuscripcionService). El plan solo cambia cuando Mercado Pago confirma el
// pago: acá nunca se asigna un plan directamente.
$empresaActual = Empresa::obtenerActual();
$idEmpresa = intval(empresaActual());

function linkPedirUpgrade($nombrePlan, $empresa) {
    if (Config::SOPORTE_EMAIL === "") {
        return null;
    }
    $asunto = "Pedido de cambio al plan " . $nombrePlan;
    $cuerpo = "Hola, quiero pasar al plan " . $nombrePlan . ".\n\nNegocio: " . ($empresa["razon_social"] ?? "") . "\nEmpresa N° " . ($empresa["idempresa"] ?? "");
    return "mailto:" . Config::SOPORTE_EMAIL . "?subject=" . rawurlencode($asunto) . "&body=" . rawurlencode($cuerpo);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    try {
        if (isset($_POST["btnContratar"])) {
            $initPoint = SuscripcionService::iniciar(
                $idEmpresa,
                intval($_POST["idplan"] ?? 0),
                trim($_POST["payer_email"] ?? ""),
                $empresaActual["razon_social"] ?? ""
            );
            // Al checkout de Mercado Pago. Solo se redirige a dominios de Mercado Pago.
            $host = strtolower((string)parse_url($initPoint, PHP_URL_HOST));
            if (!preg_match('/(^|\.)mercadopago\.com(\.[a-z]{2})?$/', $host) && !(SECRETO_APP_DEBUG && getenv("MP_API_BASE_TEST"))) {
                throw new SuscripcionException("Mercado Pago devolvió un link inesperado. Probá de nuevo.");
            }
            header("Location: " . $initPoint);
            exit;
        } elseif (isset($_POST["btnCancelar"])) {
            SuscripcionService::cancelar($idEmpresa);
            setFlash("Cancelaste tu suscripción. Tu plan sigue activo hasta la fecha que ya pagaste; después pasás al plan Básico. No se borra ningún dato.");
        } elseif (isset($_POST["btnActualizar"])) {
            $pendiente = SuscripcionService::obtenerPendiente($idEmpresa);
            if ($pendiente) {
                SuscripcionService::sincronizar($pendiente["preapproval_id"]);
            }
            setFlash("Estado actualizado.");
        }
    } catch (SuscripcionException $e) {
        setFlash($e->getMessage(), "danger");
    } catch (Exception $e) {
        error_log("empresa-plan.php: " . $e->getMessage());
        setFlash("No se pudo completar la operación con Mercado Pago. Probá de nuevo en unos minutos.", "danger");
    }
    header("Location: empresa-plan.php");
    exit;
}

// Vuelta desde el checkout de Mercado Pago: se consulta el estado en el momento (sin esperar al
// webhook) para que el admin vea el plan nuevo enseguida.
if (($_GET["mp"] ?? "") === "volver") {
    $pendiente = SuscripcionService::obtenerPendiente($idEmpresa);
    if ($pendiente) {
        try {
            $estado = SuscripcionService::sincronizar($pendiente["preapproval_id"]);
            if ($estado === "authorized") {
                setFlash("¡Listo! Tu plan " . $pendiente["plan_nombre"] . " ya está activo.");
            } else {
                setFlash("Todavía no vemos el pago confirmado. Si ya pagaste, puede tardar unos minutos: tocá \"Ya pagué, actualizar\".", "warning");
            }
        } catch (Exception $e) {
            error_log("empresa-plan.php (volver): " . $e->getMessage());
        }
    }
    header("Location: empresa-plan.php");
    exit;
}

$planActual = Plan::obtenerActual();
$todosLosPlanes = Plan::obtenerTodos();
$usoVentas = Plan::estadoVentasMes();
$usoProductos = Plan::estadoProductos();
$usoUsuarios = Plan::estadoUsuarios();
$autorizada = SuscripcionService::obtenerAutorizada($idEmpresa);
$pendiente = SuscripcionService::obtenerPendiente($idEmpresa);
$cobroHabilitado = SuscripcionService::estaConfigurado();

// Cancelada pero todavía vigente: plan pago con fecha de fin.
$vigenteHasta = $planActual["vigente_hasta"] ?? null;
$canceladaVigente = $vigenteHasta && !$autorizada && strtotime($vigenteHasta) >= strtotime(date("Y-m-d"));

$correoAdmin = "";
if (isset($_SESSION["idusuario"])) {
    include_once "app/Modelos/usuario.php";
    $admin = new Usuario();
    $admin->idusuario = intval($_SESSION["idusuario"]);
    $admin->obtenerPorId();
    $correoAdmin = (string)$admin->correo;
}

include_once("header.php");
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <h1 class="h3 mb-4 text-gray-800">Mi plan</h1>

          <div class="row">
            <div class="col-12 col-lg-6">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Uso actual — Plan <?php echo e($planActual["nombre"] ?? "—"); ?></h6>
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
                  <p class="mb-0">
                    Usuarios:
                    <strong class="<?php echo e($usoUsuarios["alcanzado"] ? "text-danger" : ""); ?>">
                      <?php echo e($usoUsuarios["usado"] ?? "—"); ?><?php echo e($usoUsuarios["limite"] !== null ? " / " . $usoUsuarios["limite"] : " (sin límite)"); ?>
                    </strong>
                  </p>
                </div>
              </div>
            </div>

            <div class="col-12 col-lg-6">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Suscripción</h6>
                </div>
                <div class="card-body">
                  <?php if ($autorizada): ?>
                    <p>Plan <strong><?php echo e($autorizada["plan_nombre"]); ?></strong>:
                      $ <?php echo e(number_format($autorizada["monto"], 2, ",", ".")); ?> por mes, con débito automático de Mercado Pago.</p>
                    <?php if (!empty($autorizada["proximo_cobro"])): ?>
                      <p>Próximo cobro: <strong><?php echo e(date("d/m/Y", strtotime($autorizada["proximo_cobro"]))); ?></strong></p>
                    <?php endif; ?>
                    <form method="POST" onsubmit="return confirm('¿Cancelar la suscripción? Tu plan sigue hasta la fecha ya pagada y después pasás al Básico.');">
                      <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                      <button type="submit" name="btnCancelar" class="btn btn-outline-danger btn-sm">Cancelar suscripción</button>
                    </form>
                  <?php elseif ($canceladaVigente): ?>
                    <p>Cancelaste tu suscripción. Tu plan <strong><?php echo e($planActual["nombre"]); ?></strong> sigue activo hasta el
                      <strong><?php echo e(date("d/m/Y", strtotime($vigenteHasta))); ?></strong>. Después pasás al plan Básico (no se borra ningún dato).</p>
                  <?php else: ?>
                    <p class="mb-0">Estás en el plan <strong><?php echo e($planActual["nombre"] ?? "Básico"); ?></strong>, sin cargo.</p>
                  <?php endif; ?>

                  <?php if ($pendiente): ?>
                    <hr>
                    <p class="mb-2">Empezaste a contratar el plan <strong><?php echo e($pendiente["plan_nombre"]); ?></strong> y el pago todavía no está confirmado.</p>
                    <a href="<?php echo e($pendiente["init_point"]); ?>" class="btn btn-primary btn-sm">Terminar el pago</a>
                    <form method="POST" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                      <button type="submit" name="btnActualizar" class="btn btn-outline-secondary btn-sm">Ya pagué, actualizar</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <div class="row">
            <?php foreach ($todosLosPlanes as $plan): ?>
            <?php
              $esActual = $planActual && intval($planActual["idplan"]) === intval($plan["idplan"]);
              $precio = floatval($plan["precio_mensual"]);
              $sePuedeContratar = $cobroHabilitado && $precio > 0 && !($autorizada && intval($autorizada["fk_idplan"]) === intval($plan["idplan"]));
            ?>
            <div class="col-12 col-md-4 mb-4">
              <div class="card shadow h-100 <?php echo e($esActual ? "border-left-primary" : ""); ?>">
                <div class="card-body d-flex flex-column">
                  <h5 class="font-weight-bold mb-1"><?php echo e($plan["nombre"]); ?></h5>
                  <p class="h6 text-gray-800 mb-3">
                    <?php echo $precio > 0 ? "$ " . e(number_format($precio, 2, ",", ".")) . " <small>/ mes</small>" : "Gratis"; ?>
                  </p>
                  <ul class="list-unstyled small text-gray-600 flex-grow-1">
                    <li>Usuarios: <?php echo e($plan["limite_usuarios"] !== null ? $plan["limite_usuarios"] : "Sin límite"); ?></li>
                    <li>Productos: <?php echo e($plan["limite_productos"] !== null ? $plan["limite_productos"] : "Sin límite"); ?></li>
                    <li>Ventas/mes: <?php echo e($plan["limite_ventas_mes"] !== null ? $plan["limite_ventas_mes"] : "Sin límite"); ?></li>
                  </ul>
                  <?php if ($esActual): ?>
                    <span class="badge badge-primary">Plan actual</span>
                  <?php elseif ($sePuedeContratar): ?>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                      <input type="hidden" name="idplan" value="<?php echo e($plan["idplan"]); ?>">
                      <div class="form-group mb-2">
                        <label class="small mb-1" for="payer_email_<?php echo e($plan["idplan"]); ?>">Correo de tu cuenta de Mercado Pago</label>
                        <input type="email" required class="form-control form-control-sm" id="payer_email_<?php echo e($plan["idplan"]); ?>" name="payer_email" value="<?php echo e($correoAdmin); ?>">
                      </div>
                      <button type="submit" name="btnContratar" class="btn btn-primary btn-sm btn-block">
                        <?php echo $autorizada ? "Cambiar a este plan" : "Contratar"; ?>
                      </button>
                    </form>
                  <?php elseif ($precio > 0 && ($linkUpgrade = linkPedirUpgrade($plan["nombre"], $empresaActual))): ?>
                    <a href="<?php echo e($linkUpgrade); ?>" class="btn btn-outline-primary btn-sm btn-block">Pedir cambio a este plan</a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>

          <p class="text-muted small">
            Los planes pagos se cobran por mes con débito automático de Mercado Pago (tarjeta o dinero en cuenta).
            Podés cancelar cuando quieras: el plan sigue hasta la fecha ya pagada y después pasás al Básico, sin perder datos.
            <?php if ($autorizada): ?>Al cambiar de plan, la suscripción anterior se cancela sola cuando se confirma la nueva.<?php endif; ?>
          </p>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>
