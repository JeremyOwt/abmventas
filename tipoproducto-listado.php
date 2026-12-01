<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/tipoproducto.php";
$pg = "Categorías";

$tipoproducto = new Tipoproducto();
$aTipoProductos = $tipoproducto->obtenerTodos();

include_once("header.php"); 
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Categorías de productos</h1>
          <div class="row">
                <div class="col-12 mb-3">
                    <?php if (esAdministrador()): ?>
                    <a href="tipoproducto-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <?php endif; ?>
                </div>
            </div>
          <div class="table-responsive">
          <table class="table table-hover border sv-datatable">
            <thead>
            <tr>
                <th>Nombre</th>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($aTipoProductos as $tipo): ?>
              <tr>
                  <td><?php echo e($tipo->nombre); ?></td>
                  <td style="width: 110px;">
                      <a href="tipoproducto-formulario.php?id=<?php echo e($tipo->idtipoproducto); ?>"><i class="fas fa-search"></i></a>   
                  </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>