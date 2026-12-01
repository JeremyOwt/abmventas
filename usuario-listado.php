<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/usuario.php";
$pg = "Usuarios";

$entidadUsuario = new Usuario();
$aUsuarios = $entidadUsuario->obtenerTodos();

include_once "header.php";
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">
          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Listado de usuarios</h1>
          <div class="row">
                <div class="col-12 mb-3">
                    <a href="usuario-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                </div>
            </div>
          <div class="table-responsive">
          <table class="table table-hover border sv-datatable">
            <thead>
            <tr>
                <th>Usuario</th>
                <th>Nombre</th>
                <th>Apellido</th>
                <th>Correo</th>
                <th>Rol</th>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($aUsuarios as $usuario): ?>
              <tr>
                  <td><?php echo e($usuario->usuario); ?></td>
                  <td><?php echo e($usuario->nombre); ?></td>
                  <td><?php echo e($usuario->apellido); ?></td>
                  <td><?php echo e($usuario->correo); ?></td>
                  <td>
                      <span class="badge <?php echo e($usuario->rol === 'administrador' ? 'badge-primary' : 'badge-secondary'); ?>">
                          <?php echo e($usuario->rol === 'administrador' ? 'Administrador' : 'Vendedor'); ?>
                      </span>
                  </td>
                  <td style="width: 110px;">
                      <a href="usuario-formulario.php?id=<?php echo e($usuario->idusuario); ?>"><i class="fas fa-search"></i></a>
                  </td>
              </tr>
            <?php endforeach;?>
            </tbody>
          </table>
          </div>
        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php";?>
