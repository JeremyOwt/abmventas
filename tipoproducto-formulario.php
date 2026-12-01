<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/tipoproducto.php";
$pg = "Categoría";

$tipoProducto = new tipoProducto();
$tipoProducto->cargarFormulario($_REQUEST);

if($_POST){
    requerirRol(["administrador"]);

    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    //CREO LOS DATOS
    if(isset($_POST["btnGuardar"])){
        if (isset($_GET["id"]) && $_GET["id"] > 0){
            //ACTUALIZO LOS DATOS
            $tipoProducto->actualizar();
            setFlash("Tipo de producto actualizado correctamente");
        } else {
            //INSERTO LOS DATOS
            $tipoProducto->insertar();
            setFlash("Tipo de producto creado correctamente");
        }

        header("Location: tipoproducto-listado.php");
        exit;
    } else if (isset($_POST["btnBorrar"])) {
        $tipoProducto->eliminar();
        setFlash("Tipo de producto eliminado correctamente");
        header("Location: tipoproducto-listado.php");
        exit;
    }
}
//OBTIENE LOS DATOS POR POSICION DEL ID PARA EDITARLO 
if (isset($_GET["id"]) && $_GET["id"]){
    $id = trim ($_GET["id"]);
    $tipoProducto->idtipoproducto = $id;
    $tipoProducto->obtenerPorId();
}

include_once("header.php"); 
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Categoría de productos</h1>
           <div class="row">
                <div class="col-12 mb-3">
                    <a href="tipoproducto-listado.php" class="btn btn-primary mr-2">Listado</a>
                    <?php if (esAdministrador()): ?>
                    <a href="tipoproducto-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <button type="submit" class="btn btn-success mr-2" id="btnGuardar" name="btnGuardar">Guardar</button>
                    <?php if (intval($_GET["id"] ?? 0) > 0): ?>
                    <button type="submit" class="btn btn-danger" id="btnBorrar" name="btnBorrar" onclick="return confirm('¿Seguro que querés borrarlo? No se puede deshacer.');">Borrar</button>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="col-12 form-group">
                    <label for="txtNombre">Nombre:</label>
                    <input type="text" required="" class="form-control" name="txtNombre" id="txtNombre" value="<?php echo e($tipoProducto->nombre); ?>">
                </div>
            </div>
          </form>
        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->

<?php include_once("footer.php"); ?>
