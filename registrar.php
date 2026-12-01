<?php

require_once __DIR__ . '/app/Core/config.php';
require_once __DIR__ . '/app/Modelos/usuario.php';
require_once __DIR__ . '/app/Core/conexion.php';
require_once __DIR__ . '/app/Core/legal.php';

// Alta pública = crear una empresa nueva + su primer usuario, siempre como administrador.
// Sumar más gente (vendedores u otros admins) a una empresa ya existente se hace después,
// logueado, desde usuario-formulario.php (protegido con requerirRol(["administrador"])).
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    // Límite de altas por IP: sin esto, un script puede crear miles de empresas (cada una con su
    // admin y su suscripción) en minutos. Cuenta cada intento, exitoso o no.
    $ipRegistro = ipCliente();
    $mysqliLimite = obtenerConexion();
    $stmtLimite = $mysqliLimite->prepare("SELECT COUNT(*) AS intentos FROM registro_intentos WHERE ip = ? AND fecha > NOW() - INTERVAL 1 HOUR");
    $stmtLimite->bind_param("s", $ipRegistro);
    $stmtLimite->execute();
    $registrosRecientes = intval($stmtLimite->get_result()->fetch_assoc()["intentos"]);
    $stmtLimite->close();
    if ($registrosRecientes < 5) {
        $stmtLimite = $mysqliLimite->prepare("INSERT INTO registro_intentos (ip) VALUES (?)");
        $stmtLimite->bind_param("s", $ipRegistro);
        $stmtLimite->execute();
        $stmtLimite->close();
    }
    $mysqliLimite->close();

    $razonSocial = trim($_POST["razon_social"] ?? "");
    $clave = $_POST["clave"] ?? "";
    $claveConfirmar = $_POST["clave_confirmar"] ?? "";

    $usuario = new Usuario();
    $usuario->usuario = trim($_POST["usuario"] ?? "");
    $usuario->nombre = trim($_POST["nombre"] ?? "");
    $usuario->apellido = trim($_POST["apellido"] ?? "");
    $usuario->correo = trim($_POST["correo"] ?? "");
    $usuario->rol = "administrador";

    if ($registrosRecientes >= 5) {
        $msg = "Hiciste demasiados intentos de registro. Esperá una hora y volvé a intentar.";
    } elseif (
        $razonSocial === "" ||
        $usuario->usuario === "" ||
        $clave === "" ||
        $usuario->nombre === "" ||
        $usuario->apellido === "" ||
        $usuario->correo === ""
    ) {
        $msg = "Todos los campos son obligatorios.";
    } elseif (mb_strlen($razonSocial) > 150 || mb_strlen($usuario->nombre) > 100 || mb_strlen($usuario->apellido) > 100
        || mb_strlen($usuario->usuario) > 100 || mb_strlen($usuario->correo) > 150) {
        $msg = "Algún dato es demasiado largo.";
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,100}$/', $usuario->usuario)) {
        $msg = "El usuario puede tener letras, números, punto, guion y guion bajo (mínimo 3), sin espacios.";
    } elseif (!filter_var($usuario->correo, FILTER_VALIDATE_EMAIL)) {
        $msg = "El correo no es válido.";
    } elseif (validarClave($clave) !== null) {
        $msg = validarClave($clave);
    } elseif ($clave !== $claveConfirmar) {
        $msg = "Las contraseñas no coinciden.";
    } elseif (($_POST["acepto"] ?? "") !== "1") {
        $msg = "Para crear la cuenta tenés que aceptar los Términos y condiciones y la Política de privacidad.";
    } elseif ($usuario->obtenerPorUsuario($usuario->usuario) || $usuario->obtenerPorCorreo($usuario->correo)) {
        $msg = "El usuario o el correo ya están registrados.";
    } else {
        $usuario->clave = $usuario->encriptarClave($clave);

        $mysqli = obtenerConexion();
        $mysqli->begin_transaction();
        // Queda registrado qué versión de los legales aceptó, cuándo y desde qué IP.
        $versionLegal = LEGAL_VERSION;
        $stmtEmpresa = $mysqli->prepare("INSERT INTO empresas (razon_social, terminos_version, terminos_aceptados, terminos_ip) VALUES (?, ?, NOW(), ?)");
        $stmtEmpresa->bind_param("sss", $razonSocial, $versionLegal, $ipRegistro);
        $okEmpresa = $stmtEmpresa->execute();
        $idEmpresaNueva = $mysqli->insert_id;
        $stmtEmpresa->close();

        if ($okEmpresa) {
            $usuario->fk_idempresa = $idEmpresaNueva;
            $okUsuario = false;
            $stmtUsuario = $mysqli->prepare(
                "INSERT INTO usuarios (fk_idempresa, usuario, clave, nombre, apellido, correo, rol) VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            // bind_param recibe referencias: se copian a variables comunes (con las propiedades
            // mágicas de Usuario, PHP tira un aviso de "indirect modification" por cada una).
            $uUsuario = $usuario->usuario;
            $uClave = $usuario->clave;
            $uNombre = $usuario->nombre;
            $uApellido = $usuario->apellido;
            $uCorreo = $usuario->correo;
            $uRol = $usuario->rol;
            $stmtUsuario->bind_param("issssss", $idEmpresaNueva, $uUsuario, $uClave, $uNombre, $uApellido, $uCorreo, $uRol);
            $okUsuario = $stmtUsuario->execute();
            $stmtUsuario->close();
        }

        $okSuscripcion = false;
        if ($okEmpresa && $okUsuario) {
            // Todo negocio nuevo arranca en el plan Básico — el cambio a otro plan es manual
            // por ahora (no hay checkout de suscripción todavía).
            $stmtSuscripcion = $mysqli->prepare(
                "INSERT INTO suscripciones (fk_idempresa, fk_idplan)
                 SELECT ?, idplan FROM planes WHERE nombre = 'Basico' LIMIT 1"
            );
            $stmtSuscripcion->bind_param("i", $idEmpresaNueva);
            $okSuscripcion = $stmtSuscripcion->execute() && $stmtSuscripcion->affected_rows === 1;
            $stmtSuscripcion->close();
        }

        if ($okEmpresa && $okUsuario && $okSuscripcion) {
            $mysqli->commit();
            $mysqli->close();
            header("Location: login.php?creada=1");
            exit;
        } else {
            $mysqli->rollback();
            $mysqli->close();
            $msg = "No se pudo crear la cuenta. Intentá de nuevo.";
        }
    }
}

?>
<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Sistema de Ventas - Crear mi negocio</title>
  <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="js/tema.js"></script>
  <link href="css/sb-admin-2.min.css" rel="stylesheet">
  <link href="css/tema.css" rel="stylesheet">
</head>

<body class="sv-acceso">
  <button type="button" class="sv-boton-icono sv-tema sv-acceso-tema" data-sv-tema aria-pressed="false" title="Cambiar a modo oscuro"><i class="fas fa-moon" aria-hidden="true"></i><i class="fas fa-sun" aria-hidden="true"></i><span class="sr-only">Modo oscuro</span></button>
  <a class="sv-acceso-marca" href="bienvenida.php"><span class="sv-logo" aria-hidden="true">SV</span> Sistema de Ventas</a>

  <div class="container">
    <div class="row justify-content-center">
      <div class="col-xl-8 col-lg-10 col-md-9">
        <div class="card o-hidden border-0 shadow-lg my-5">
          <div class="card-body p-4 p-sm-5">
            <div class="text-center">
              <h1 class="h4 mb-1">Creá tu negocio</h1>
              <p class="text-muted mb-4">Plan Básico gratis, sin tarjeta. Vas a ser el administrador.</p>
            </div>
            <?php if (isset($msg)): ?>
              <div class="alert alert-danger" role="alert">
                <?php echo e($msg); ?>
              </div>
            <?php endif; ?>
            <form action="" method="POST" class="user">
              <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

              <div class="form-group">
                <label for="razon_social">Nombre del negocio</label>
                <input type="text" class="form-control form-control-user" id="razon_social" name="razon_social" required maxlength="150" autocomplete="organization" value="<?php echo e($_POST["razon_social"] ?? ""); ?>">
              </div>

              <div class="form-row">
                <div class="col-sm-6 form-group">
                  <label for="nombre">Tu nombre</label>
                  <input type="text" class="form-control form-control-user" id="nombre" name="nombre" required maxlength="100" autocomplete="given-name" value="<?php echo e($_POST["nombre"] ?? ""); ?>">
                </div>
                <div class="col-sm-6 form-group">
                  <label for="apellido">Apellido</label>
                  <input type="text" class="form-control form-control-user" id="apellido" name="apellido" required maxlength="100" autocomplete="family-name" value="<?php echo e($_POST["apellido"] ?? ""); ?>">
                </div>
              </div>
              <div class="form-group">
                <label for="correo">Correo</label>
                <input type="email" class="form-control form-control-user" id="correo" name="correo" required maxlength="150" autocomplete="email" value="<?php echo e($_POST["correo"] ?? ""); ?>">
                <small class="text-muted">Lo usamos para recuperar tu contraseña y avisos de tu cuenta.</small>
              </div>
              <div class="form-group">
                <label for="usuario">Usuario para entrar</label>
                <input type="text" class="form-control form-control-user" id="usuario" name="usuario" required maxlength="100" pattern="[A-Za-z0-9._\-]{3,100}" autocomplete="username" autocapitalize="none" spellcheck="false" value="<?php echo e($_POST["usuario"] ?? ""); ?>">
                <small class="text-muted">Sin espacios. Ej.: ana.perez</small>
              </div>
              <div class="form-row">
                <div class="col-sm-6 form-group">
                  <label for="clave">Contraseña</label>
                  <input type="password" class="form-control form-control-user" id="clave" name="clave" required minlength="<?php echo e(CLAVE_LONGITUD_MINIMA); ?>" maxlength="200" autocomplete="new-password">
                  <small class="text-muted">Mínimo <?php echo e(CLAVE_LONGITUD_MINIMA); ?> caracteres.</small>
                </div>
                <div class="col-sm-6 form-group">
                  <label for="clave_confirmar">Repetir contraseña</label>
                  <input type="password" class="form-control form-control-user" id="clave_confirmar" name="clave_confirmar" required minlength="<?php echo e(CLAVE_LONGITUD_MINIMA); ?>" maxlength="200" autocomplete="new-password">
                </div>
              </div>
              <div class="custom-control custom-checkbox mb-3">
                <input type="checkbox" class="custom-control-input" id="acepto" name="acepto" value="1" required <?php echo ($_POST["acepto"] ?? "") === "1" ? "checked" : ""; ?>>
                <label class="custom-control-label" for="acepto">Acepto los <a href="terminos.php" target="_blank">Términos y condiciones</a> y la <a href="privacidad.php" target="_blank">Política de privacidad</a>.</label>
              </div>
              <button type="submit" class="btn btn-primary btn-user btn-block">Crear mi negocio gratis</button>
            </form>
            <hr>
            <div class="text-center">
              <a class="small" href="login.php">Ya tengo una cuenta</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script src="vendor/jquery/jquery.min.js"></script>
  <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="vendor/jquery-easing/jquery.easing.min.js"></script>
  <script src="js/sb-admin-2.min.js"></script>
</body>

</html>
