<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/localidad.php";
$pg = "Listado de localidades";

$localidad = new Localidad();
$aLocalidades = $localidad->obtenerTodos();

include_once("header.php");
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Listado de localidades</h1>
          <div class="row">
                <div class="col-12 mb-3">
                    <a href="localidad-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                </div>
            </div>
          <table class="table table-hover border">
            <tr>
                <th>Provincia</th>
                <th>Localidad</th>
                <th>Código postal</th>
                <th>Acciones</th>
            </tr>
            <?php foreach ($aLocalidades as $localidad): ?>
              <tr>
                  <td><?php echo e($localidad->provincia); ?></td>
                  <td><?php echo e($localidad->nombre); ?></td>
                  <td><?php echo e($localidad->cod_postal); ?></td>
                  <td style="width: 110px;">
                      <a href="localidad-formulario.php?id=<?php echo e($localidad->idlocalidad); ?>"><i class="fas fa-search"></i></a>
                  </td>
              </tr>
            <?php endforeach; ?>
          </table>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>
