<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/movimientostock.php";
include_once "app/Modelos/producto.php";

$pg = "Movimientos de stock";

$idProductoFiltro = isset($_GET["idproducto"]) ? intval($_GET["idproducto"]) : 0;
$aMovimientos = MovimientoStock::obtenerTodos($idProductoFiltro > 0 ? $idProductoFiltro : null);

$producto = new Producto();
$aProductos = $producto->obtenerTodos();

$etiquetasTipo = array(
    "entrada" => array("Entrada", "badge-success"),
    "salida" => array("Salida", "badge-danger"),
    "ajuste" => array("Ajuste", "badge-warning"),
);

include_once "header.php";
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Movimientos de stock</h1>

          <div class="row mb-3">
            <div class="col-12">
              <!-- Sin <form>: header.php ya envuelve toda la página en un form y el navegador ignora
                   un form anidado (el filtro terminaba enviándose como POST y no filtraba). -->
              <div class="form-inline">
                <label for="idproducto" class="mr-2">Filtrar por producto:</label>
                <select name="idproducto" id="idproducto" class="form-control mr-2" onchange="location.href = 'movimiento-listado.php' + (this.value !== '0' ? '?idproducto=' + encodeURIComponent(this.value) : '')">
                    <option value="0">Todos los productos</option>
                    <?php foreach ($aProductos as $p): ?>
                        <option value="<?php echo e($p->idproducto); ?>" <?php echo e($idProductoFiltro == $p->idproducto ? "selected" : ""); ?>><?php echo e($p->nombre); ?></option>
                    <?php endforeach; ?>
                </select>
              </div>
            </div>
          </div>

          <table class="table table-hover border">
            <tr>
                <th>Fecha</th>
                <th>Producto</th>
                <th>Tipo</th>
                <th>Cantidad</th>
                <th>Stock resultante</th>
                <th>Usuario</th>
                <th>Motivo</th>
            </tr>
            <?php foreach ($aMovimientos as $mov): ?>
              <tr>
                  <td><?php echo e(date_format(date_create($mov["fecha"]), "d/m/Y H:i")); ?></td>
                  <td><?php echo htmlspecialchars($mov["producto"]); ?></td>
                  <td>
                      <span class="badge <?php echo e($etiquetasTipo[$mov["tipo"]][1]); ?>">
                          <?php echo e($etiquetasTipo[$mov["tipo"]][0]); ?>
                      </span>
                  </td>
                  <td><?php echo e($mov["cantidad_anterior"]); ?> &rarr; <?php echo e($mov["cantidad_nueva"]); ?></td>
                  <td><?php echo e($mov["cantidad_nueva"]); ?></td>
                  <td><?php echo e($mov["usuario"] ? htmlspecialchars($mov["usuario"]) : "-"); ?></td>
                  <td><?php echo htmlspecialchars($mov["motivo"]); ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (count($aMovimientos) === 0): ?>
              <tr><td colspan="7" class="text-center text-muted py-3">Todavía no hay movimientos de stock registrados.</td></tr>
            <?php endif; ?>
          </table>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php"; ?>
