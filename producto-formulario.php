<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/producto.php";
include_once "app/Modelos/tipoproducto.php";
include_once "app/Modelos/movimientostock.php";
include_once "app/Modelos/plan.php";

$pg = "Producto";

$producto = new Producto();
$producto->cargarFormulario($_REQUEST);

if ($_POST) {
    requerirRol(["administrador"]);

    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    if (isset($_POST["btnGuardar"])) {
        $esNuevoProducto = !(isset($_GET["id"]) && $_GET["id"] > 0);
        if ($esNuevoProducto) {
            Plan::bloquearLimites(); // conteo + alta de a uno por empresa (ver Plan::bloquearLimites)
        }
        $limiteProductos = Plan::estadoProductos();

        if (intval($_POST["txtCantidad"] ?? 0) < 0) {
            $msg["texto"] = "La cantidad no puede ser negativa.";
            $msg["codigo"] = "alert-danger";
        } elseif (floatval(str_replace(",", ".", $_POST["txtPrecio"] ?? 0)) < 0) {
            $msg["texto"] = "El precio no puede ser negativo.";
            $msg["codigo"] = "alert-danger";
        } elseif (floatval(str_replace(",", ".", $_POST["txtCosto"] ?? 0)) < 0 || intval($_POST["txtStockMinimo"] ?? 0) < 0) {
            $msg["texto"] = "El costo y el stock mínimo no pueden ser negativos.";
            $msg["codigo"] = "alert-danger";
        } elseif (!tipoProductoValido($producto->fk_idtipoproducto)) {
            // El tipo viene del formulario: se verifica que exista y sea de esta empresa.
            $msg["texto"] = "Elegí un tipo de producto válido.";
            $msg["codigo"] = "alert-danger";
        } elseif ($esNuevoProducto && $limiteProductos["alcanzado"]) {
            $msg["texto"] = "Llegaste al límite de productos de tu plan ({$limiteProductos['limite']}). Para cargar más, pedí un upgrade.";
            $msg["codigo"] = "alert-danger";
        }

        $nombreImagen = "";
        $errorSubida = $_FILES["imagen"]["error"] ?? UPLOAD_ERR_NO_FILE;
        //Almacenamos la imagen en el servidor — solo si el resto del formulario es válido; antes se
        //subía igual aunque fallara una validación y el archivo quedaba huérfano en storage/uploads.
        if ($errorSubida === UPLOAD_ERR_OK && !isset($msg)) {
            $archivoTmp = $_FILES["imagen"]["tmp_name"];
            $nombreArchivo = $_FILES["imagen"]["name"];
            $extension = strtolower(pathinfo($nombreArchivo, PATHINFO_EXTENSION));
            $extensionesPermitidas = array("jpg", "jpeg", "png", "gif", "webp");
            $mimePermitidos = array("image/jpeg", "image/png", "image/gif", "image/webp");
            $mimeArchivo = mime_content_type($archivoTmp);

            if (!in_array($extension, $extensionesPermitidas) || !in_array($mimeArchivo, $mimePermitidos)) {
                $msg["texto"] = "La imagen debe ser JPG, PNG, GIF o WEBP.";
                $msg["codigo"] = "alert-danger";
            } elseif ($_FILES["imagen"]["size"] > 2 * 1024 * 1024) {
                $msg["texto"] = "La imagen no puede superar los 2MB.";
                $msg["codigo"] = "alert-danger";
            } else {
                if (!is_dir("storage/uploads")) {
                    mkdir("storage/uploads", 0755, true);
                }
                $nombreRandom = bin2hex(random_bytes(16));
                $nombreImagen = "$nombreRandom.$extension";
                // Se vuelve a dibujar la imagen con GD: lo que se guarda son solo los píxeles, así que
                // cualquier código escondido dentro del archivo (imágenes "políglotas") se descarta.
                $guardada = false;
                if (function_exists("imagecreatefromstring") && $extension !== "gif") {
                    $lienzo = @imagecreatefromstring((string)file_get_contents($archivoTmp));
                    if ($lienzo === false) {
                        $msg["texto"] = "El archivo no es una imagen válida.";
                        $msg["codigo"] = "alert-danger";
                        $nombreImagen = "";
                    } else {
                        $nombreImagen = "$nombreRandom.png";
                        if ($extension === "jpg" || $extension === "jpeg") {
                            $nombreImagen = "$nombreRandom.jpg";
                            $guardada = imagejpeg($lienzo, "storage/uploads/$nombreImagen", 88);
                        } elseif ($extension === "webp" && function_exists("imagewebp")) {
                            $nombreImagen = "$nombreRandom.webp";
                            $guardada = imagewebp($lienzo, "storage/uploads/$nombreImagen", 88);
                        } else {
                            imagesavealpha($lienzo, true);
                            $guardada = imagepng($lienzo, "storage/uploads/$nombreImagen");
                        }
                        imagedestroy($lienzo);
                    }
                } else {
                    $guardada = move_uploaded_file($archivoTmp, "storage/uploads/$nombreImagen");
                }
                if (!isset($msg) && !$guardada) {
                    error_log("No se pudo guardar la imagen en storage/uploads (¿permisos de la carpeta?).");
                    $nombreImagen = "";
                    $msg["texto"] = "No se pudo guardar la imagen. Probá de nuevo; si sigue pasando, avisá a soporte.";
                    $msg["codigo"] = "alert-danger";
                }
            }
        } elseif (in_array($errorSubida, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $msg["texto"] = "La imagen no puede superar los 2MB.";
            $msg["codigo"] = "alert-danger";
        } elseif ($errorSubida !== UPLOAD_ERR_NO_FILE && $errorSubida !== UPLOAD_ERR_OK) {
            $msg["texto"] = "No se pudo subir la imagen. Probá de nuevo.";
            $msg["codigo"] = "alert-danger";
        }

        if (isset($_GET["id"]) && $_GET["id"] > 0) {
            $productoAnt = new Producto();
            $productoAnt->idproducto = $_GET["id"];
            $productoAnt->obtenerPorId();
            $imagenAnterior = $productoAnt->imagen;

            //Si es una actualizacion y se sube una imagen, elimina la anterior
            if ($errorSubida === UPLOAD_ERR_OK && !isset($msg)) {
                if ($imagenAnterior != "") {
                    if(file_exists("storage/uploads/$imagenAnterior"))
                        unlink("storage/uploads/$imagenAnterior");
                }
            } else {
                //Si no viene ninguna imagen, setea como imagen la que habia previamente
                $nombreImagen = $imagenAnterior;
            }

            if (!isset($msg)) {
                $producto->imagen = $nombreImagen;
                //Actualizo un producto existente
                $producto->actualizar();
                if (intval($productoAnt->cantidad) !== intval($producto->cantidad)) {
                    MovimientoStock::registrar(
                        $producto->idproducto,
                        "ajuste",
                        $productoAnt->cantidad,
                        $producto->cantidad,
                        "Ajuste manual desde edición de producto",
                        $_SESSION["idusuario"] ?? null
                    );
                }
                setFlash("Producto actualizado correctamente");
                header("Location: producto-formulario.php?id=" . intval($producto->idproducto));
                exit;
            }
        } else {
            //Es nuevo
            if (!isset($msg)) {
                $producto->imagen = $nombreImagen;
                $producto->insertar();
                if (intval($producto->cantidad) > 0) {
                    MovimientoStock::registrar(
                        $producto->idproducto,
                        "entrada",
                        0,
                        $producto->cantidad,
                        "Alta de producto",
                        $_SESSION["idusuario"] ?? null
                    );
                }
                // Redirigir después de crear (POST/Redirect/GET): si no, F5 o un segundo Guardar
                // creaba el producto duplicado.
                setFlash("Producto creado correctamente");
                header("Location: producto-formulario.php?id=" . intval($producto->idproducto));
                exit;
            }
        }
    } else if (isset($_POST["btnBorrar"])) {
        $productoEliminar = new Producto();
        $productoEliminar->idproducto = intval($_GET["id"] ?? 0);
        $productoEliminar->obtenerPorId();
        $imagenProducto = $productoEliminar->imagen;
        $resultado = $productoEliminar->eliminar();
        if ($resultado === "eliminado" && $imagenProducto != "" && file_exists("storage/uploads/" . basename($imagenProducto))) {
            unlink("storage/uploads/" . basename($imagenProducto));
        }
        setFlash(mensajeEliminarProducto($resultado), $resultado === "eliminado" ? "success" : "danger");
        header("Location: " . ($resultado === "eliminado" ? "producto-listado.php" : "producto-formulario.php?id=" . intval($productoEliminar->idproducto)));
        exit;
    }
}
if (isset($_GET["id"]) && $_GET["id"] > 0) {
    $producto->obtenerPorId();
}

$tipoProducto = new Tipoproducto();
$aTipoProductos = $tipoProducto->obtenerTodos();

include_once "header.php";
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Productos</h1>
          <?php if (isset($msg)): ?>
            <div class="row">
                <div class="col-12">
                    <div class="alert <?php echo e($msg["codigo"]); ?>" role="alert">
                        <?php echo e($msg["texto"]); ?>
                    </div>
                </div>
            </div>
          <?php endif; ?>
           <div class="row">
                <div class="col-12 mb-3">
                    <a href="producto-listado.php" class="btn btn-primary mr-2">Listado</a>
                    <?php if (esAdministrador()): ?>
                    <a href="producto-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <button type="submit" class="btn btn-success mr-2" id="btnGuardar" name="btnGuardar">Guardar</button>
                    <?php if (intval($_GET["id"] ?? 0) > 0): ?>
                    <button type="submit" class="btn btn-danger" id="btnBorrar" name="btnBorrar" onclick="return confirm('¿Seguro que querés borrarlo? No se puede deshacer.');">Borrar</button>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="col-6 form-group">
                    <label for="txtNombre">Nombre:</label>
                    <input type="text" required="" class="form-control" name="txtNombre" id="txtNombre" value="<?php echo e($producto->nombre); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtSku">SKU:</label>
                    <input type="text" class="form-control" name="txtSku" id="txtSku" value="<?php echo e($producto->sku); ?>">
                    <small class="text-muted">Tiene que coincidir con el SKU en WooCommerce para vincularlos automáticamente.</small>
                </div>
                <div class="col-6 form-group">
                    <label for="txtNombre">Tipo de producto:</label>
                    <select name="lstTipoProducto" id="lstTipoProducto" class="form-control" data-live-search="true" required>
                        <option value="" disabled selected>Seleccionar</option>
                        <?php foreach ($aTipoProductos as $tipo): ?>
                            <?php if ($tipo->idtipoproducto == $producto->fk_idtipoproducto): ?>
                                <option selected value="<?php echo e($tipo->idtipoproducto); ?>"><?php echo e($tipo->nombre); ?></option>
                            <?php else: ?>
                                <option value="<?php echo e($tipo->idtipoproducto); ?>"><?php echo e($tipo->nombre); ?></option>
                            <?php endif;?>
                        <?php endforeach;?>
                    </select>
                </div>

                <div class="col-6 form-group">
                    <label for="txtCantidad">Cantidad:</label>
                    <input type="number" required="" min="0" step="1" class="form-control" name="txtCantidad" id="txtCantidad" value="<?php echo e($producto->cantidad); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtStockMinimo">Stock mínimo (alerta):</label>
                    <input type="number" min="0" step="1" class="form-control" name="txtStockMinimo" id="txtStockMinimo" value="<?php echo e($producto->stock_minimo); ?>">
                    <small class="text-muted">Dejar en 0 para no recibir alerta de stock bajo.</small>
                </div>
                <div class="col-6 form-group">
                    <label for="txtPrecio">Precio:</label>
                    <input type="number" min="0" step="0.01" class="form-control" name="txtPrecio" id="txtPrecio" value="<?php echo e($producto->precio); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="lstAlicuotaIva">IVA incluido en el precio:</label>
                    <select class="form-control" name="lstAlicuotaIva" id="lstAlicuotaIva">
                        <?php foreach (Producto::ALICUOTAS_IVA as $claveAlicuota => $porcentaje): ?>
                        <option value="<?php echo e($claveAlicuota); ?>" <?php echo abs(floatval($producto->alicuota_iva ?? 21) - $porcentaje) < 0.001 ? "selected" : ""; ?>><?php echo e(str_replace(".", ",", $claveAlicuota)); ?>%</option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">El precio se carga final, con IVA. Solo importa si el negocio es Responsable Inscripto.</small>
                </div>
                <?php if (esAdministrador()): ?>
                <div class="col-6 form-group">
                    <label for="txtCosto">Costo:</label>
                    <input type="number" min="0" step="0.01" class="form-control" name="txtCosto" id="txtCosto" value="<?php echo e($producto->costo); ?>">
                </div>
                <div class="col-6 form-group">
                    <label>Margen de ganancia:</label>
                    <div class="form-control-plaintext font-weight-bold <?php echo e($producto->margen() >= 0 ? 'text-success' : 'text-danger'); ?>">
                        <?php echo e(number_format($producto->margen(), 1, ",", ".")); ?>%
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-12 form-group">
                    <label for="txtCorreo">Descripción:</label>
                    <textarea type="text" name="txtDescripcion" id="txtDescripcion"><?php echo e($producto->descripcion); ?></textarea>
                </div>
                <div class="col-6 form-group">
                    <label for="fileImagen">Imagen:</label>
                    <input type="file" class="form-control-file" name="imagen" id="imagen" accept="image/*" onchange="previsualizarImagen(event)">
                    <div id="contenedorImagenActual" style="max-width: 150px;">
                        <?php if ($producto->imagen != "" && file_exists("storage/uploads/" . $producto->imagen)): ?>
                            <img src="storage/uploads/<?php echo e($producto->imagen); ?>" class="img-thumbnail">
                        <?php else: ?>
                            <div class="text-muted border rounded p-3">Sin imagen cargada</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
          </form>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
        <script src="https://cdn.ckeditor.com/ckeditor5/38.0.1/classic/ckeditor.js"></script>
        <script>
        ClassicEditor
            .create( document.querySelector( '#txtDescripcion' ) )
            .catch( error => {
            console.error( error );
            } );

        function previsualizarImagen(event) {
            var archivo = event.target.files[0];
            var contenedor = document.getElementById('contenedorImagenActual');
            if (!archivo) {
                return;
            }
            var lector = new FileReader();
            lector.onload = function (e) {
                contenedor.innerHTML = '<img src="' + e.target.result + '" class="img-thumbnail">';
            };
            lector.readAsDataURL(archivo);
        }
        </script>
<?php include_once "footer.php";?>