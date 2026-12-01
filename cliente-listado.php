<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/cliente.php";
$pg = "Clientes";

$cliente = new Cliente();
$aClientes = $cliente->obtenerTodos();

include_once("header.php"); 
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">
          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Listado de clientes</h1>
          <div class="row">
                <div class="col-12 mb-3">
                    <a href="cliente-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                </div>
            </div>
          <div class="table-responsive">
          <table class="table table-hover border sv-datatable">
            <thead>
            <tr>
                <th>CUIT</th>
                <th>Nombre</th>
                <th>Fecha nac.</th>
                <th>Teléfono</th>
                <th>Correo</th>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($aClientes as $cliente): ?>
              <tr>
                  <td><?php echo e($cliente->cuit); ?></td>
                  <td><?php echo e($cliente->nombre); ?></td>
                  <td><?php echo $cliente->fecha_nac ? e(date_format(date_create($cliente->fecha_nac), "d/m/Y")) : "—"; ?></td>
                  <td><?php echo e($cliente->telefono); ?></td>
                  <td><?php echo e($cliente->correo); ?></td>
                  <td style="width: 110px;">
                      <a href="cliente-formulario.php?id=<?php echo e($cliente->idcliente); ?>"><i class="fas fa-search"></i></a>   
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
