<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/usuario.php";
include_once "app/Modelos/plan.php";

$pg = "Usuario";

$usuario = new Usuario();
$usuario->cargarFormulario($_REQUEST);

if ($_POST) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    if (isset($_POST["btnBorrar"]) && intval($_REQUEST["id"] ?? 0) === intval($_SESSION["idusuario"] ?? -1)) {
        $msg = "No podés eliminar tu propio usuario mientras estás conectado con él.";
    } else if (isset($_POST["btnGuardar"])) {
        $usuarioAux = new Usuario();
        $esNuevo = !(isset($_GET["id"]) && $_GET["id"] > 0);
        if ($esNuevo) {
            Plan::bloquearLimites(); // conteo + alta de a uno por empresa (ver Plan::bloquearLimites)
        }
        $limiteUsuarios = Plan::estadoUsuarios();
        // Al editar, clave vacía = no cambiarla. Al crear es obligatoria (antes se guardaba vacía
        // y el usuario nunca podía entrar).
        $claveIngresada = $_POST["txtClave"] ?? "";

        if ($esNuevo && $claveIngresada === "") {
            $msg = "La contraseña es obligatoria para un usuario nuevo.";
        } elseif ($claveIngresada !== "" && validarClave($claveIngresada) !== null) {
            $msg = validarClave($claveIngresada);
        } elseif ($usuarioAux->obtenerPorUsuario($usuario->usuario, $usuario->idusuario)) {
            // YA EXISTE UN USUARIO CON ESTE NOMBRE
            $msg = "El usuario ya existe";
        } elseif ($usuarioAux->obtenerPorCorreo($usuario->correo, $usuario->idusuario)) {
            // YA EXISTE UN USUARIO CON ESTE CORREO
            $msg = "El correo ya existe";
        } elseif ($esNuevo && $limiteUsuarios["alcanzado"]) {
            $msg = "Llegaste al límite de usuarios de tu plan ({$limiteUsuarios['limite']}). Para sumar más, pedí un upgrade.";
        } else {
            if (!$esNuevo) {
                //Actualizo un usuario existente
                $usuario->actualizar();
                setFlash("Usuario actualizado correctamente");
            } else {
                //Es nuevo: siempre pertenece a la empresa del admin que lo está creando
                $usuario->fk_idempresa = empresaActual();
                $usuario->insertar();
                setFlash("Usuario creado correctamente");
            }
            header("Location: usuario-listado.php");
            exit;
        }
    } else if (isset($_POST["btnBorrar"])) {
        $usuario->eliminar();
        setFlash("Usuario eliminado correctamente");
        header("Location: usuario-listado.php");
        exit;
    }
}

if (isset($_GET["id"]) && $_GET["id"] > 0) {
    $usuario->obtenerPorId();
}


include_once "header.php";
?>
        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <!-- Page Heading -->
          <h1 class="h3 mb-4 text-gray-800">Usuario</h1>
            <div class="row">
                <div class="col-12 mb-3">
                    <a href="usuario-listado.php" class="btn btn-primary mr-2">Listado</a>
                    <a href="usuario-formulario.php" class="btn btn-primary mr-2">Nuevo</a>
                    <button type="submit" class="btn btn-success mr-2" id="btnGuardar" name="btnGuardar">Guardar</button>
                    <?php if (intval($_GET["id"] ?? 0) > 0): ?>
                    <button type="submit" class="btn btn-danger" id="btnBorrar" name="btnBorrar" onclick="return confirm('¿Seguro que querés borrarlo? No se puede deshacer.');">Borrar</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if(isset($msg)): ?>
                <div class="row">
                    <div class="col-12">
                        <div class="alert alert-danger" role="alert">
                            <?php echo e($msg); ?>
                        </div>
                    </div>
                </div>
			<?php endif; ?>
            <div class="row">
                <div class="col-6 form-group">
                    <label for="txtNombre">Usuario:</label>
                    <input type="text" required class="form-control" name="txtUsuario" id="txtUsuario" value="<?php echo e($usuario->usuario); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtCuit">Nombre:</label>
                    <input type="text" required class="form-control" name="txtNombre" id="txtNombre" value="<?php echo e($usuario->nombre); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtCuit">Apellido:</label>
                    <input type="text" required class="form-control" name="txtApellido" id="txtApellido" value="<?php echo e($usuario->apellido); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtCorreo">Correo:</label>
                    <input type="email" class="form-control" name="txtCorreo" id="txtCorreo" required value="<?php echo e($usuario->correo); ?>">
                </div>
                <div class="col-6 form-group">
                    <label for="txtCorreo">Clave:</label>
                    <input type="password" class="form-control" name="txtClave" id="txtClave" value="" minlength="8" placeholder="Mínimo 8 caracteres">
                    <small><?php echo isset($_GET["id"]) && $_GET["id"] > 0 ? "Completar únicamente para cambiar la clave" : "Obligatoria para un usuario nuevo"; ?></small>
                </div>
                <div class="col-6 form-group">
                    <label for="lstRol">Rol:</label>
                    <select class="form-control" name="lstRol" id="lstRol" required>
                        <option value="vendedor" <?php echo e($usuario->rol !== "administrador" ? "selected" : ""); ?>>Vendedor</option>
                        <option value="administrador" <?php echo e($usuario->rol === "administrador" ? "selected" : ""); ?>>Administrador</option>
                    </select>
                </div>
            </div>
          </form>
        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php";
