<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/venta.php";
include_once "app/Modelos/cliente.php";
include_once "app/Modelos/producto.php";
include_once "app/Modelos/movimientostock.php";
include_once "app/Modelos/detalleventa.php";
include_once "app/Modelos/plan.php";

$pg = "Edición de venta";

$venta = new Venta();
$venta->cargarFormulario($_REQUEST);

if($_POST){
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    if(isset($_POST["btnGuardar"])){
        if (!(isset($_GET["id"]) && $_GET["id"] > 0)) {
            Plan::bloquearLimites(); // conteo de ventas del mes + alta de a uno por empresa
        }
        if(!$venta->fecha){
            $msg["texto"] = "Elegí una fecha y hora válidas para la venta.";
            $msg["codigo"] = "alert-danger";
        } else if(!Cliente::perteneceAEmpresaActual($venta->fk_idcliente)){
            $msg["texto"] = "Elegí un cliente válido.";
            $msg["codigo"] = "alert-danger";
        } else if(isset($_GET["id"]) && $_GET["id"] > 0){
              //Actualizo una venta existente (solo fecha/cliente — los productos no se editan)
              $ventaExistente = new Venta();
              $ventaExistente->idventa = $_GET["id"];
              $ventaExistente->obtenerPorId();
              if ($ventaExistente->estado === "anulada") {
                  $msg["texto"] = "Esta venta está anulada, no se puede editar.";
                  $msg["codigo"] = "alert-danger";
              } else if($venta->actualizar()){
                  setFlash("Venta actualizada correctamente");
                  header("Location: venta-formulario.php?id=" . intval($_GET["id"]));
                  exit;
              } else {
                  $msg["texto"] = "No se pudo actualizar la venta. Intentá de nuevo.";
                  $msg["codigo"] = "alert-danger";
              }
        } else if (Plan::estadoVentasMes()["alcanzado"]) {
            $limiteVentas = Plan::estadoVentasMes();
            $msg["texto"] = "Llegaste al límite de ventas mensuales de tu plan ({$limiteVentas['limite']}). Para seguir vendiendo este mes, pedí un upgrade.";
            $msg["codigo"] = "alert-danger";
        } else {
            //Es nueva: arma el carrito a partir de producto[]/cantidad[]. El precio y el costo
            //NUNCA se toman del formulario — siempre se releen del producto en el servidor, para
            //que nadie pueda mandar un precio manipulado.
            $idsProducto = $_POST["producto"] ?? [];
            $cantidades = $_POST["cantidad"] ?? [];

            $lineas = [];
            $errorLinea = null;
            foreach ($idsProducto as $i => $idProd) {
                $idProd = intval($idProd);
                $cant = intval($cantidades[$i] ?? 0);
                if ($idProd <= 0 || $cant <= 0) {
                    continue; // fila vacía (el usuario agregó una línea de más y no la completó)
                }
                $prod = new Producto();
                $prod->idproducto = $idProd;
                $prod->obtenerPorId();
                if (!$prod->idproducto) {
                    $errorLinea = "Uno de los productos seleccionados ya no existe.";
                    break;
                }
                if ($cant > $prod->cantidad) {
                    $errorLinea = "No hay stock suficiente de \"" . $prod->nombre . "\" (disponible: " . $prod->cantidad . ").";
                    break;
                }
                $lineas[] = ["producto" => $prod, "cantidad" => $cant, "subtotal" => $prod->precio * $cant];
            }

            if ($errorLinea) {
                $msg["texto"] = $errorLinea;
                $msg["codigo"] = "alert-danger";
            } elseif (empty($lineas)) {
                $msg["texto"] = "Agregá al menos un producto.";
                $msg["codigo"] = "alert-danger";
            } else {
                $venta->total = array_sum(array_column($lineas, "subtotal"));

                // Venta + cada línea de detalle + descuento de stock + movimiento, todo como una
                // única transacción. Si cualquier paso falla (incluido que el stock ya no
                // alcance por una venta concurrente), no queda nada a medio camino.
                $mysqli = obtenerConexion();
                $mysqli->begin_transaction();
                $exito = $venta->insertar($mysqli);
                foreach ($lineas as $linea) {
                    if (!$exito) {
                        break;
                    }
                    $prod = $linea["producto"];
                    $cantidadAnterior = $prod->cantidad;
                    $exito = $prod->descontarStock($linea["cantidad"], $mysqli);
                    if ($exito) {
                        DetalleVenta::insertar($venta->idventa, $prod->idproducto, $linea["cantidad"], $prod->precio, $prod->costo, 0, $mysqli);
                        MovimientoStock::registrar(
                            $prod->idproducto,
                            "salida",
                            $cantidadAnterior,
                            $prod->cantidad,
                            "Venta #" . $venta->idventa,
                            $_SESSION["idusuario"] ?? null,
                            $mysqli
                        );
                    }
                }
                if ($exito) {
                    $mysqli->commit();
                    $mysqli->close();
                    // Redirigir a la venta creada (POST/Redirect/GET): antes la página quedaba
                    // sobre el POST, y un F5 o un segundo Guardar registraba la venta de nuevo y
                    // descontaba el stock dos veces.
                    setFlash("Venta registrada correctamente");
                    header("Location: venta-formulario.php?id=" . intval($venta->idventa));
                    exit;
                }
                $mysqli->rollback();
                $mysqli->close();
                $msg["texto"] = "No se pudo registrar la venta (puede que el stock haya cambiado justo ahora). No se descontó nada.";
                $msg["codigo"] = "alert-danger";
            }
        }
    } else if(isset($_POST["btnBorrar"])){
        // Se relee la venta y sus líneas de la base en vez de confiar en el formulario.
        $ventaAAnular = new Venta();
        $ventaAAnular->idventa = intval($_REQUEST["id"] ?? 0);
        $ventaAAnular->obtenerPorId();
        $lineasAAnular = DetalleVenta::obtenerPorVenta($ventaAAnular->idventa);
        $motivo = trim($_POST["txtMotivoAnulacion"] ?? "");

        $mysqli = obtenerConexion();
        $mysqli->begin_transaction();
        $anulada = $ventaAAnular->anular($motivo !== "" ? $motivo : null, $_SESSION["idusuario"] ?? null, $mysqli);
        if ($anulada) {
            foreach ($lineasAAnular as $linea) {
                $producto = new Producto();
                $producto->idproducto = $linea["fk_idproducto"];
                $producto->obtenerPorId();
                $cantidadAnterior = $producto->cantidad;
                $producto->reponerStock($linea["cantidad"], $mysqli);
                MovimientoStock::registrar(
                    $producto->idproducto,
                    "entrada",
                    $cantidadAnterior,
                    $producto->cantidad,
                    "Anulación venta #" . $ventaAAnular->idventa . ($motivo !== "" ? " — $motivo" : ""),
                    $_SESSION["idusuario"] ?? null,
                    $mysqli
                );
            }
            $mysqli->commit();
            $mysqli->close();
            setFlash("Venta anulada correctamente. Se repuso el stock.");
        } else {
            $mysqli->rollback();
            $mysqli->close();
            setFlash("Esa venta ya estaba anulada.", "danger");
        }
        header("Location: venta-listado.php");
        exit;
    }
}

if(isset($_GET["do"]) && $_GET["do"] == "buscarProducto"){
    $aResultado = array();
    $idProducto = $_GET["id"];
    $producto = new Producto();
    $producto->idproducto = $idProducto;
    $producto->obtenerPorId();
    $aResultado["precio"] = $producto->precio;
    $aResultado["cantidad"] = $producto->cantidad;
    echo json_encode($aResultado);
    exit;
}

$detalle = [];
if(isset($_GET["id"]) && $_GET["id"] > 0){
    $venta->obtenerPorId();
    $detalle = DetalleVenta::obtenerPorVenta($venta->idventa);
}

$cliente = new Cliente();
$aClientes = $cliente->obtenerTodos();

$producto = new Producto();
$aProductos = $producto->obtenerTodos();

$esNueva = !(isset($_GET["id"]) && $_GET["id"] > 0);

include_once("header.php");
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Venta</h1>
            <?php if ($venta->estado === "anulada"): ?>
            <div class="row">
                <div class="col-12">
                    <div class="alert alert-secondary" role="alert">
                        <i class="fas fa-ban"></i> Esta venta está <strong>anulada</strong><?php echo e($venta->motivo_anulacion ? " (" . $venta->motivo_anulacion . ")" : ""); ?>. Ya no se puede editar; el stock fue repuesto.
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <div class="row">
                <div class="col-12 mb-3">
                    <a href="venta-listado.php" class="btn btn-primary mr-2">Listado</a>
                    <a href="venta-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <?php if ($venta->estado !== "anulada"): ?>
                    <button type="submit" class="btn btn-success mr-2" id="btnGuardar" name="btnGuardar">Guardar</button>
                    <?php if (!$esNueva): ?>
                    <input type="hidden" name="txtMotivoAnulacion" id="txtMotivoAnulacion" value="">
                    <button type="submit" class="btn btn-danger" id="btnBorrar" name="btnBorrar" onclick="return fConfirmarAnulacion();">Anular</button>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="col-12 form-group">
                    <?php if(isset($msg)): ?>
                    <div class="alert <?php echo e($msg["codigo"]); ?>" role="alert">
                        <?php echo e($msg["texto"]); ?>
                    </div>
                <?php endif; ?>
                    <label for="txtFechaNac" class="d-block">Fecha y hora:</label>
                    <select required class="form-control d-inline" name="txtDia" id="txtDia" style="width: 80px">
                        <option value="" selected disabled>DD</option>
                        <?php for($i=1; $i <= 31; $i++): ?>
                            <?php if($venta->fecha != "" && $i == date_format(date_create($venta->fecha), "d")): ?>
                            <option selected><?php echo e($i); ?></option>
                            <?php else: ?>
                            <option><?php echo e($i); ?></option>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </select>
                    <select required class="form-control d-inline" name="txtMes" id="txtMes" style="width: 80px">
                        <option value="" selected disabled>MM</option>
                        <?php for($i=1; $i <= 12; $i++): ?>
                            <?php if($venta->fecha != "" && $i == date_format(date_create($venta->fecha), "m")): ?>
                            <option selected><?php echo e($i); ?></option>
                            <?php else: ?>
                            <option><?php echo e($i); ?></option>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </select>
                    <select required class="form-control d-inline" name="txtAnio" id="txtAnio" style="width: 100px">
                        <option value="" selected disabled>YYYY</option>
                        <?php for($i=1900; $i <= date("Y"); $i++): ?>
                         <?php if($venta->fecha != "" && $i == date_format(date_create($venta->fecha), "Y")): ?>
                            <option selected><?php echo e($i); ?></option>
                            <?php else: ?>
                            <option><?php echo e($i); ?></option>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </select>
                    <?php if($venta->fecha == ""): ?>
                    <input type="time" required="" class="form-control d-inline" style="width: 120px" name="txtHora" id="txtHora" value="00:00">
                    <?php else: ?>
                    <input type="time" required="" class="form-control d-inline" style="width: 120px" name="txtHora" id="txtHora" value="<?php echo e(date_format(date_create($venta->fecha), "H:i")); ?>">
                    <?php endif; ?>
                </div>
                <div class="col-6 form-group">
                    <label for="lstCliente">Cliente:</label>
                    <select required="" class="form-control" data-live-search="true" name="lstCliente" id="lstCliente" <?php echo e($venta->estado === "anulada" ? "disabled" : ""); ?>>
                        <option value="" disabled selected>Seleccionar</option>
                        <?php foreach($aClientes as $clienteOpcion): ?>
                            <?php if($clienteOpcion->idcliente == $venta->fk_idcliente): ?>
                                <option selected value="<?php echo e($clienteOpcion->idcliente); ?>"><?php echo e($clienteOpcion->nombre); ?></option>
                            <?php else: ?>
                                <option value="<?php echo e($clienteOpcion->idcliente); ?>"><?php echo e($clienteOpcion->nombre); ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-3 form-group">
                    <label for="txtEnvio">Costo de envío:</label>
                    <input type="number" min="0" step="0.01" class="form-control" name="txtEnvio" id="txtEnvio" value="<?php echo e($venta->costo_envio); ?>" <?php echo e($venta->estado === "anulada" ? "disabled" : ""); ?>>
                </div>
                <div class="col-3 form-group">
                    <label for="txtImpuestos">Impuestos:</label>
                    <input type="number" min="0" step="0.01" class="form-control" name="txtImpuestos" id="txtImpuestos" value="<?php echo e($venta->impuestos); ?>" <?php echo e($venta->estado === "anulada" ? "disabled" : ""); ?>>
                    <small class="text-muted">Gastos de la venta, no se le cobran al cliente — solo restan de la ganancia real.</small>
                </div>

                <?php if ($esNueva): ?>
                <div class="col-12 form-group">
                    <label>Productos:</label>
                    <div class="table-responsive">
                        <table class="table table-sm" id="tablaCarrito">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th style="width: 110px;">Cantidad</th>
                                    <th style="width: 150px;">Precio unit.</th>
                                    <th style="width: 150px;">Subtotal</th>
                                    <th style="width: 40px;"></th>
                                </tr>
                            </thead>
                            <tbody id="cuerpoCarrito"></tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" id="btnAgregarLinea"><i class="fas fa-plus"></i> Agregar producto</button>
                </div>
                <div class="col-6 form-group">
                    <label>Total:</label>
                    <input type="text" class="form-control" id="txtTotalDisplay" value="$ 0,00" disabled>
                </div>
                <?php else: ?>
                <div class="col-12 form-group">
                    <label>Productos:</label>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th style="width: 110px;">Cantidad</th>
                                    <th style="width: 150px;">Precio unit.</th>
                                    <th style="width: 150px;">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($detalle as $linea): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($linea["producto"]); ?></td>
                                    <td><?php echo intval($linea["cantidad"]); ?></td>
                                    <td>$ <?php echo e(number_format($linea["precio_unitario"], 2, ",", ".")); ?></td>
                                    <td>$ <?php echo e(number_format($linea["subtotal"], 2, ",", ".")); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="col-6 form-group">
                    <label>Total:</label>
                    <input type="text" class="form-control" value="$ <?php echo e(number_format($venta->total, 2, ",", ".")); ?>" disabled>
                </div>
                <?php
                    $costoProductosVenta = array_sum(array_map(function($linea) {
                        return $linea["costo_unitario"] * $linea["cantidad"];
                    }, $detalle));
                    $margenBrutoVenta = $venta->total - $costoProductosVenta;
                    $gananciaRealVenta = $margenBrutoVenta - $venta->comision_pago - $venta->costo_envio - $venta->impuestos - $venta->comision_canal;
                ?>
                <div class="col-12">
                    <div class="card bg-light">
                        <div class="card-body py-2">
                            <span class="text-xs font-weight-bold text-uppercase text-muted">Rentabilidad de esta venta</span>
                            <span class="ml-3">Costo productos: $ <?php echo e(number_format($costoProductosVenta, 2, ",", ".")); ?></span>
                            <span class="ml-3">Comisión de pago: $ <?php echo e(number_format($venta->comision_pago, 2, ",", ".")); ?><?php echo e($venta->comision_pago == 0 ? " (sin confirmar aún)" : ""); ?></span>
                            <span class="ml-3">Margen bruto: $ <?php echo e(number_format($margenBrutoVenta, 2, ",", ".")); ?></span>
                            <span class="ml-3 font-weight-bold <?php echo e($gananciaRealVenta >= 0 ? "text-success" : "text-danger"); ?>">Ganancia real: $ <?php echo e(number_format($gananciaRealVenta, 2, ",", ".")); ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
          </form>
        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<script>

function fConfirmarAnulacion(){
    var motivo = prompt("Motivo de la anulación (opcional):");
    if (motivo === null) {
        return false;
    }
    document.getElementById("txtMotivoAnulacion").value = motivo;
    return confirm("¿Confirmás anular esta venta? El stock se va a reponer automáticamente.");
}

<?php if ($esNueva): ?>
const productosDisponibles = <?php echo json_encode(array_map(function($p) { return ["id" => $p->idproducto, "nombre" => $p->nombre]; }, $aProductos)); ?>;

function fFormatoMoneda(valor){
    return Intl.NumberFormat("es-AR", {style: 'currency', currency: 'ARS'}).format(valor);
}

// Llena el <select> de productos creando nodos (new Option usa texto plano): el nombre del
// producto viene de la base y concatenarlo como HTML permitía inyectar código en la página.
function fCargarOpcionesProducto(select){
    const inicial = new Option("Seleccionar", "", true, true);
    inicial.disabled = true;
    select.add(inicial);
    productosDisponibles.forEach(function(p){
        select.add(new Option(p.nombre, p.id));
    });
}

function fRecalcularFila(fila){
    const precio = parseFloat(fila.dataset.precio || 0);
    const stock = parseInt(fila.dataset.stock || 0);
    const cantidad = parseInt(fila.querySelector('.txtCantidadLinea').value) || 0;
    fila.querySelector('.txtPrecioLinea').value = fFormatoMoneda(precio);
    fila.querySelector('.txtSubtotalLinea').value = fFormatoMoneda(precio * cantidad);
    fila.querySelector('.txtCantidadLinea').classList.toggle('is-invalid', cantidad > stock);
    fCalcularTotalGeneral();
}

function fCalcularTotalGeneral(){
    let total = 0;
    document.querySelectorAll('#cuerpoCarrito tr').forEach(function(fila){
        const precio = parseFloat(fila.dataset.precio || 0);
        const cantidad = parseInt(fila.querySelector('.txtCantidadLinea').value) || 0;
        total += precio * cantidad;
    });
    document.getElementById('txtTotalDisplay').value = fFormatoMoneda(total);
}

function fProductoCambiado(e){
    const fila = e.target.closest('tr');
    const idProducto = fila.querySelector('.lstProductoLinea').value;
    if (!idProducto) { return; }
    $.ajax({
        type: "GET",
        url: "venta-formulario.php?do=buscarProducto",
        data: { id: idProducto },
        dataType: "json",
        success: function(respuesta){
            fila.dataset.stock = respuesta.cantidad;
            fila.dataset.precio = respuesta.precio;
            fRecalcularFila(fila);
        }
    });
}

function fNuevaFila(){
    const fila = document.createElement('tr');
    fila.innerHTML =
        '<td><select class="form-control lstProductoLinea" name="producto[]" required></select></td>' +
        '<td><input type="number" class="form-control txtCantidadLinea" name="cantidad[]" min="1" value="1" required></td>' +
        '<td><input type="text" class="form-control txtPrecioLinea" value="$ 0,00" disabled></td>' +
        '<td><input type="text" class="form-control txtSubtotalLinea" value="$ 0,00" disabled></td>' +
        '<td><button type="button" class="btn btn-outline-danger btn-sm btnQuitarLinea">&times;</button></td>';
    fCargarOpcionesProducto(fila.querySelector('.lstProductoLinea'));
    document.getElementById('cuerpoCarrito').appendChild(fila);
    fila.querySelector('.lstProductoLinea').addEventListener('change', fProductoCambiado);
    fila.querySelector('.txtCantidadLinea').addEventListener('input', function(e){ fRecalcularFila(e.target.closest('tr')); });
    fila.querySelector('.btnQuitarLinea').addEventListener('click', function(){
        if (document.querySelectorAll('#cuerpoCarrito tr').length > 1) {
            fila.remove();
            fCalcularTotalGeneral();
        }
    });
}

document.getElementById('btnAgregarLinea').addEventListener('click', fNuevaFila);
fNuevaFila();
<?php endif; ?>

</script>
<?php include_once("footer.php"); ?>
