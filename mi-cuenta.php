<?php

include_once "app/Core/config.php";
requerirLogin();
include_once "app/Modelos/usuario.php";

$pg = "Mi cuenta";

// Cualquier usuario (también los vendedores, que no entran a usuario-formulario.php) puede ver
// sus datos y cambiar su propia contraseña, confirmando la actual.
$usuario = new Usuario();
$usuario->idusuario = intval($_SESSION["idusuario"] ?? 0);
$usuario->obtenerPorId();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["btnCambiarClave"])) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    $claveActual = $_POST["clave_actual"] ?? "";
    $claveNueva = $_POST["clave_nueva"] ?? "";
    $claveConfirmar = $_POST["clave_confirmar"] ?? "";

    if (!$usuario->idusuario || !password_verify($claveActual, (string)$usuario->clave)) {
        $msg = ["texto" => "La contraseña actual no es correcta.", "codigo" => "alert-danger"];
    } elseif (validarClave($claveNueva) !== null) {
        $msg = ["texto" => validarClave($claveNueva), "codigo" => "alert-danger"];
    } elseif ($claveNueva !== $claveConfirmar) {
        $msg = ["texto" => "Las contraseñas nuevas no coinciden.", "codigo" => "alert-danger"];
    } else {
        $mysqli = obtenerConexion();
        $hash = password_hash($claveNueva, PASSWORD_DEFAULT);
        $idUsuario = intval($usuario->idusuario);
        $idEmpresa = intval(empresaActual());
        $stmt = $mysqli->prepare("UPDATE usuarios SET clave = ? WHERE idusuario = ? AND fk_idempresa = ?");
        $stmt->bind_param("sii", $hash, $idUsuario, $idEmpresa);
        $ok = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
        if ($ok) {
            // Id de sesión nuevo: si alguien tenía robada la sesión anterior, queda afuera.
            session_regenerate_id(true);
            setFlash("Tu contraseña se cambió correctamente.");
            header("Location: mi-cuenta.php");
            exit;
        }
        $msg = ["texto" => "No se pudo cambiar la contraseña. Intentá de nuevo.", "codigo" => "alert-danger"];
    }
}

include_once "header.php";
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <h1 class="h3 mb-4 text-gray-800">Mi cuenta</h1>

          <?php if (isset($msg)): ?>
            <div class="alert <?php echo e($msg["codigo"]); ?>" role="alert"><?php echo e($msg["texto"]); ?></div>
          <?php endif; ?>

          <div class="row">
            <div class="col-12 col-lg-5">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Mis datos</h6>
                </div>
                <div class="card-body">
                  <p class="mb-1"><strong>Nombre:</strong> <?php echo e($usuario->nombre . " " . $usuario->apellido); ?></p>
                  <p class="mb-1"><strong>Usuario:</strong> <?php echo e($usuario->usuario); ?></p>
                  <p class="mb-1"><strong>Correo:</strong> <?php echo e($usuario->correo); ?></p>
                  <p class="mb-0"><strong>Rol:</strong> <?php echo e(ucfirst((string)$usuario->rol)); ?></p>
                  <?php if (!esAdministrador()): ?>
                    <small class="text-muted d-block mt-3">Para cambiar tu nombre o correo, pedíselo a un administrador del negocio.</small>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="col-12 col-lg-5">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Cambiar contraseña</h6>
                </div>
                <div class="card-body">
                  <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                    <div class="form-group">
                      <label for="clave_actual">Contraseña actual</label>
                      <input type="password" class="form-control" id="clave_actual" name="clave_actual" required autocomplete="current-password">
                    </div>
                    <div class="form-group">
                      <label for="clave_nueva">Contraseña nueva</label>
                      <input type="password" class="form-control" id="clave_nueva" name="clave_nueva" minlength="<?php echo e(CLAVE_LONGITUD_MINIMA); ?>" required autocomplete="new-password">
                      <small class="text-muted">Mínimo <?php echo e(CLAVE_LONGITUD_MINIMA); ?> caracteres.</small>
                    </div>
                    <div class="form-group">
                      <label for="clave_confirmar">Repetir contraseña nueva</label>
                      <input type="password" class="form-control" id="clave_confirmar" name="clave_confirmar" minlength="<?php echo e(CLAVE_LONGITUD_MINIMA); ?>" required autocomplete="new-password">
                    </div>
                    <button type="submit" name="btnCambiarClave" class="btn btn-primary">Cambiar contraseña</button>
                  </form>
                </div>
              </div>
            </div>
          </div>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php"; ?>
