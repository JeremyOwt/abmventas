<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/localidad.php";
include_once "app/Modelos/provincia.php";
$pg = "Localidad";

$localidad = new Localidad();
$localidad->cargarFormulario($_REQUEST);

if ($_POST) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    if (isset($_POST["btnGuardar"])) {
        if (isset($_GET["id"]) && $_GET["id"] > 0) {
            $localidad->actualizar();
            setFlash("Localidad actualizada correctamente");
        } else {
            $localidad->insertar();
            setFlash("Localidad creada correctamente");
        }
        header("Location: localidad-listado.php");
        exit;
    } else if (isset($_POST["btnBorrar"])) {
        $localidad->eliminar();
        setFlash("Localidad eliminada correctamente");
        header("Location: localidad-listado.php");
        exit;
    }
}

if (isset($_GET["id"]) && $_GET["id"] > 0) {
    $localidad->obtenerPorId();
}

$provincia = new Provincia();
$aProvincias = $provincia->obtenerTodos();

include_once "header.php";
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Localidad</h1>
            <div class="row">
                <div class="col-12 mb-3">
                    <a href="localidad-listado.php" class="btn btn-primary mr-2">Listado</a>
                    <a href="localidad-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <button type="submit" class="btn btn-success mr-2" id="btnGuardar" name="btnGuardar">Guardar</button>
                    <button type="submit" class="btn btn-danger" id="btnBorrar" name="btnBorrar">Borrar</button>
                </div>
            </div>
            <div class="row">
                <div class="col-6 form-group">
                    <label for="txtNombre">Nombre:</label>
                    <input type="text" required class="form-control" name="txtNombre" id="txtNombre" value="<?php echo e($localidad->nombre); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtCodPostal">Código postal:</label>
                    <input type="text" class="form-control" name="txtCodPostal" id="txtCodPostal" value="<?php echo e($localidad->cod_postal); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="lstProvincia">Provincia:</label>
                    <select class="form-control" name="lstProvincia" id="lstProvincia" required>
                        <option value="" disabled <?php echo e(!$localidad->fk_idprovincia ? "selected" : ""); ?>>Seleccionar</option>
                        <?php foreach ($aProvincias as $prov): ?>
                            <?php if ($localidad->fk_idprovincia == $prov->idprovincia): ?>
                                <option selected value="<?php echo e($prov->idprovincia); ?>"><?php echo e($prov->nombre); ?></option>
                            <?php else: ?>
                                <option value="<?php echo e($prov->idprovincia); ?>"><?php echo e($prov->nombre); ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->

<?php include_once "footer.php"; ?>
