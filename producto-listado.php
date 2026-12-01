<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/producto.php";
$pg = "Productos";

$producto = new Producto();

if ($_POST) {
    requerirRol(["administrador"]);

    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    if (isset($_POST["btnBorrarProducto"])) {
        $productoEliminar = new Producto();
        $productoEliminar->idproducto = intval($_POST["btnBorrarProducto"] ?? 0);
        $productoEliminar->obtenerPorId();
        $imagenProducto = $productoEliminar->imagen;
        $resultado = $productoEliminar->eliminar();
        // La imagen se borra SOLO si el producto se borró de verdad (antes se borraba siempre, y un
        // producto con ventas quedaba sin foto).
        if ($resultado === "eliminado" && $imagenProducto != "" && file_exists("storage/uploads/" . basename($imagenProducto))) {
            unlink("storage/uploads/" . basename($imagenProducto));
        }
        setFlash(mensajeEliminarProducto($resultado), $resultado === "eliminado" ? "success" : "danger");
        header("Location: producto-listado.php");
        exit;
    }
}

$aProductos = $producto->obtenerTodos();

include_once("header.php"); 
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Listado de productos</h1>
          <div class="row">
                <div class="col-12 mb-3">
                    <?php if (esAdministrador()): ?>
                    <a href="producto-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <?php endif; ?>
                </div>
            </div>
          <div class="table-responsive">
          <table class="table table-hover border sv-datatable">
            <thead>
            <tr>
                <th>Foto</th>
                <th>Nombre</th>
                <th>SKU</th>
                <th>Cantidad</th>
                <th>Precio</th>
                <?php if (esAdministrador()): ?><th>Margen</th><?php endif; ?>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($aProductos as $producto): ?>
              <tr>
                  <td>
                      <?php if ($producto->imagen != "" && file_exists("storage/uploads/" . $producto->imagen)): ?>
                        <img src="storage/uploads/<?php echo e($producto->imagen); ?>" class="img-thumbnail">
                      <?php else: ?>
                        <span class="text-muted">Sin imagen</span>
                      <?php endif; ?>
                  </td>
                  <td><?php echo e($producto->nombre); ?></td>
                  <td class="text-muted"><?php echo htmlspecialchars($producto->sku ?? ""); ?></td>
                  <td>
                      <?php echo e($producto->cantidad); ?>
                      <?php if ($producto->stockBajo()): ?>
                        <span class="badge badge-danger ml-1" title="Stock mínimo: <?php echo e($producto->stock_minimo); ?>">Stock bajo</span>
                      <?php endif; ?>
                  </td>
                  <td>$ <?php echo e(number_format($producto->precio, 2, ",", ".")); ?></td>
                  <?php if (esAdministrador()): ?>
                  <td class="<?php echo e($producto->margen() >= 0 ? 'text-success' : 'text-danger'); ?>">
                      <?php echo e(number_format($producto->margen(), 1, ",", ".")); ?>%
                  </td>
                  <?php endif; ?>
                  <td style="width: 110px;">
                      <a class="btn btn-link btn-sm p-0 mr-2" href="producto-formulario.php?id=<?php echo e($producto->idproducto); ?>" title="Ver/editar"><i class="fas fa-search"></i></a>
                      <?php if (esAdministrador()): ?>
                      <button type="submit" class="btn btn-danger btn-sm" name="btnBorrarProducto" value="<?php echo e($producto->idproducto); ?>" title="Eliminar" onclick="return confirm('¿Eliminar este producto?');"><i class="fas fa-trash-alt"></i> Eliminar</button>
                      <?php endif; ?>
                  </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          </form>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>