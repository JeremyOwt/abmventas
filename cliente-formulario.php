<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/cliente.php";
include_once "app/Modelos/venta.php";
include_once "app/Modelos/provincia.php";
include_once "app/Modelos/localidad.php";

$cliente = new Cliente();
$cliente->cargarFormulario($_REQUEST);

$pg = "Cliente";

if ($_POST) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    // Validación en el servidor (el navegador se puede saltear).
    $errorCliente = null;
    if (isset($_POST["btnGuardar"])) {
        $nombreCliente = trim($_POST["txtNombre"] ?? "");
        $correoCliente = trim($_POST["txtCorreo"] ?? "");
        $documentoCliente = preg_replace('/\D/', '', (string)($_POST["txtCuit"] ?? ""));
        if ($nombreCliente === "") {
            $errorCliente = "Cargá el nombre del cliente.";
        } elseif (mb_strlen($nombreCliente) > 150 || mb_strlen($correoCliente) > 150 || mb_strlen(trim($_POST["txtTelefono"] ?? "")) > 50) {
            $errorCliente = "Algún dato es demasiado largo.";
        } elseif ($correoCliente !== "" && !filter_var($correoCliente, FILTER_VALIDATE_EMAIL)) {
            $errorCliente = "El correo no es válido.";
        } elseif ($documentoCliente !== "" && !in_array(strlen($documentoCliente), [7, 8, 11], true)) {
            $errorCliente = "El CUIT tiene 11 números y el DNI 7 u 8.";
        }
    }

    if (isset($_POST["btnGuardar"]) && $errorCliente !== null) {
        $msg["texto"] = $errorCliente;
        $msg["codigo"] = "alert-danger";
    } else if (isset($_POST["btnGuardar"])) {
        if (isset($_GET["id"]) && $_GET["id"] > 0) {
            //Actualizo un cliente existente
            $cliente->actualizar();
            setFlash("Cliente actualizado correctamente");
        } else {
            //Es nuevo
            $cliente->insertar();
            setFlash("Cliente creado correctamente");
        }
        // Redirigir después de guardar (patrón POST/Redirect/GET): si la página quedaba
        // mostrando el formulario enviado, volver a tocar Guardar o F5 creaba un cliente duplicado.
        header("Location: cliente-formulario.php?id=" . intval($cliente->idcliente));
        exit;

    } else if (isset($_POST["btnBorrar"])) {
        //Si existen ventas asociadas al cliente que se intenta eliminar, muestra mensaje de alerta
        $venta = new Venta();
        if (count($venta->obtenerVentasPorCliente($cliente->idcliente)) > 0) {
            $msg["texto"] = "No se puede eliminar un cliente con ventas asociadas.";
            $msg["codigo"] = "alert-danger";
        } else {
            $cliente->eliminar();
            setFlash("Cliente eliminado correctamente");
            header("Location: cliente-listado.php");
            exit;
        }
    }
}

if (($_GET["do"] ?? "") === "buscarLocalidad") {
    $idProvincia = intval($_GET["id"] ?? 0);
    $localidad = new Localidad();
    header("Content-Type: application/json");
    echo json_encode($idProvincia > 0 ? $localidad->obtenerPorProvincia($idProvincia) : array());
    exit;
}
if (isset($_GET["id"]) && $_GET["id"] > 0) {
    $cliente->obtenerPorId();
}

$provincia = new Provincia();
$aProvincias = $provincia->obtenerTodos();

$aLocalidades = array();
if ($cliente->fk_idprovincia) {
    $localidadBusqueda = new Localidad();
    $aLocalidades = $localidadBusqueda->obtenerPorProvincia($cliente->fk_idprovincia);
}

include_once "header.php";
?>
        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Cliente</h1>
          <?php if (isset($msg)): ?>
            <div class="row">
                <div class="col-12">
                    <div class="alert <?php echo e($msg["codigo"]); ?>" role="alert">
                        <?php echo e($msg["texto"]); ?>
                    </div>
                </div>
            </div>
            <?php endif;?>
            <div class="row">
                <div class="col-12 mb-3">
                    <a href="cliente-listado.php" class="btn btn-primary mr-2">Listado</a>
                    <a href="cliente-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <button type="submit" class="btn btn-success mr-2" id="btnGuardar" name="btnGuardar">Guardar</button>
                    <?php if (intval($_GET["id"] ?? 0) > 0): ?>
                    <button type="submit" class="btn btn-danger" id="btnBorrar" name="btnBorrar" onclick="return confirm('¿Seguro que querés borrarlo? No se puede deshacer.');">Borrar</button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="col-6 form-group">
                    <label for="txtNombre">Nombre:</label>
                    <input type="text" required class="form-control" name="txtNombre" id="txtNombre" value="<?php echo e($cliente->nombre); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtCuit">CUIT o DNI:</label>
                    <input type="text" required class="form-control" name="txtCuit" id="txtCuit" value="<?php echo e($cliente->cuit); ?>" maxlength="13" inputmode="numeric">
                    <small class="text-muted">CUIT (11 dígitos) para Factura A; DNI o CUIT para Factura B.</small>
                </div>
                <div class="col-6 form-group">
                    <label for="lstCondicionIva">Condición frente al IVA:</label>
                    <select class="form-control" name="lstCondicionIva" id="lstCondicionIva">
                        <?php $condicionActual = intval($cliente->condicion_iva_id ?: 5); foreach (Cliente::CONDICIONES_IVA as $codigo => $nombreCondicion): ?>
                        <option value="<?php echo e($codigo); ?>" <?php echo $codigo === $condicionActual ? "selected" : ""; ?>><?php echo e($nombreCondicion); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">ARCA exige informarla en cada factura.</small>
                </div>
                <div class="col-6 form-group">
                    <label for="txtCorreo">Correo:</label>
                    <input type="" class="form-control" name="txtCorreo" id="txtCorreo" required value="<?php echo e($cliente->correo); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtTelefono">Teléfono:</label>
                    <input type="number" class="form-control" name="txtTelefono" id="txtTelefono" value="<?php echo e($cliente->telefono); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtFechaNac" class="d-block">Fecha de nacimiento:</label>
                    <select class="form-control d-inline"  name="txtDiaNac" id="txtDiaNac" style="width: 80px">
                        <option selected="" disabled="">DD</option>
                        <?php for ($i = 1; $i <= 31; $i++): ?>
                            <?php if ($cliente->fecha_nac != "" && $i == date_format(date_create($cliente->fecha_nac), "d")): ?>
                            <option selected><?php echo e($i); ?></option>
                            <?php else: ?>
                            <option><?php echo e($i); ?></option>
                            <?php endif;?>
                        <?php endfor;?>
                    </select>
                    <select class="form-control d-inline"  name="txtMesNac" id="txtMesNac" style="width: 80px">
                        <option selected="" disabled="">MM</option>
                        <?php for ($i = 1; $i <= 12; $i++): ?>
                            <?php if ($cliente->fecha_nac != "" && $i == date_format(date_create($cliente->fecha_nac), "m")): ?>
                            <option selected><?php echo e($i); ?></option>
                            <?php else: ?>
                            <option><?php echo e($i); ?></option>
                            <?php endif;?>
                        <?php endfor;?>
                    </select>
                    <select class="form-control d-inline"  name="txtAnioNac" id="txtAnioNac" style="width: 100px">
                        <option selected="" disabled="">YYYY</option>
                        <?php for ($i = 1900; $i <= date("Y"); $i++): ?>
                         <?php if ($cliente->fecha_nac != "" && $i == date_format(date_create($cliente->fecha_nac), "Y")): ?>
                            <option selected><?php echo e($i); ?></option>
                            <?php else: ?>
                            <option><?php echo e($i); ?></option>
                            <?php endif;?>
                        <?php endfor;?>
                    </select>
                </div>
            </div>
            <div class="row">
            <div class="col-12">
                <div class="card mb-3">
                    <div class="card-header">
                        <i class="fa fa-table"></i> Domicilios
                    </div>
                    <div class="row panel-body p-3">
                        <div class="col-6 form-group">
                            <label for="txtTelefono">Provincia:</label>
                            <select class="form-control" name="lstProvincia" id="lstProvincia" onchange="fBuscarLocalidad()" required>
                                <option value="" disabled selected>Seleccionar</option>
                                <?php foreach ($aProvincias as $provincia): ?>
                                    <?php if ($cliente->fk_idprovincia == $provincia->idprovincia): ?>
                                        <option selected value="<?php echo e($provincia->idprovincia); ?>"><?php echo e($provincia->nombre); ?></option>
                                    <?php else: ?>
                                        <option value="<?php echo e($provincia->idprovincia); ?>"><?php echo e($provincia->nombre); ?></option>
                                    <?php endif;?>
                                <?php endforeach;?>
                            </select>
                        </div>
                        <div class="col-6 form-group">
                            <label for="txtTelefono">Localidad:</label>
                            <select class="form-control" name="lstLocalidad" id="lstLocalidad" required>
                                <option value="" disabled <?php echo e(!$cliente->fk_idlocalidad ? "selected" : ""); ?>>Seleccionar</option>
                                <?php foreach ($aLocalidades as $loc): ?>
                                    <?php if ($cliente->fk_idlocalidad == $loc["idlocalidad"]): ?>
                                        <option selected value="<?php echo e($loc["idlocalidad"]); ?>"><?php echo e($loc["nombre"]); ?></option>
                                    <?php else: ?>
                                        <option value="<?php echo e($loc["idlocalidad"]); ?>"><?php echo e($loc["nombre"]); ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 form-group">
                            <label for="txtTelefono">Dirección:</label>
                            <input type="text" class="form-control" name="txtDomicilio" id="txtDomicilio" value="<?php echo e($cliente->domicilio); ?>">
                        </div>
                    </div>
                </div>
            </div>
            </div>
          </form>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<script>
$(document).ready( function () {
    var idCliente = '<?php echo e(isset($cliente) && $cliente->idcliente > 0 ? $cliente->idcliente : 0); ?>';

} );

 function fBuscarLocalidad(){
            idProvincia = $("#lstProvincia option:selected").val();
            $.ajax({
                type: "GET",
                url: "cliente-formulario.php?do=buscarLocalidad",
                data: { id:idProvincia },
                async: true,
                dataType: "json",
                success: function (respuesta) {
                    // Opciones armadas como nodos (textContent), nunca concatenando HTML: el
                    // nombre viene de la base y así no puede inyectar código en la página.
                    const lista = document.getElementById("lstLocalidad");
                    lista.innerHTML = "";
                    const inicial = new Option("Seleccionar", "0", true, true);
                    inicial.disabled = true;
                    lista.add(inicial);
                    (respuesta || []).forEach(function(valor){
                        lista.add(new Option(valor.nombre, valor.idlocalidad));
                    });
                }
            });
        }

</script>
<?php include_once "footer.php";?>