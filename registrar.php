<?php

require_once __DIR__ . '/app/Core/config.php';
require_once __DIR__ . '/app/Modelos/usuario.php';
require_once __DIR__ . '/app/Core/conexion.php';

// Alta pública = crear una empresa nueva + su primer usuario, siempre como administrador.
// Sumar más gente (vendedores u otros admins) a una empresa ya existente se hace después,
// logueado, desde usuario-formulario.php (protegido con requerirRol(["administrador"])).
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    // Límite de altas por IP: sin esto, un script puede crear miles de empresas (cada una con su
    // admin y su suscripción) en minutos. Cuenta cada intento, exitoso o no.
    $ipRegistro = $_SERVER["REMOTE_ADDR"] ?? "";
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
    } elseif (!filter_var($usuario->correo, FILTER_VALIDATE_EMAIL)) {
        $msg = "El correo no es válido.";
    } elseif (validarClave($clave) !== null) {
        $msg = validarClave($clave);
    } elseif ($clave !== $claveConfirmar) {
        $msg = "Las contraseñas no coinciden.";
    } elseif ($usuario->obtenerPorUsuario($usuario->usuario) || $usuario->obtenerPorCorreo($usuario->correo)) {
        $msg = "El usuario o el correo ya están registrados.";
    } else {
        $usuario->clave = $usuario->encriptarClave($clave);

        $mysqli = obtenerConexion();
        $mysqli->begin_transaction();
        $stmtEmpresa = $mysqli->prepare("INSERT INTO empresas (razon_social) VALUES (?)");
        $stmtEmpresa->bind_param("s", $razonSocial);
        $okEmpresa = $stmtEmpresa->execute();
        $idEmpresaNueva = $mysqli->insert_id;
        $stmtEmpresa->close();

        if ($okEmpresa) {
            $usuario->fk_idempresa = $idEmpresaNueva;
            $okUsuario = false;
            $stmtUsuario = $mysqli->prepare(
                "INSERT INTO usuarios (fk_idempresa, usuario, clave, nombre, apellido, correo, rol) VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmtUsuario->bind_param(
                "issssss",
                $idEmpresaNueva,
                $usuario->usuario,
                $usuario->clave,
                $usuario->nombre,
                $usuario->apellido,
                $usuario->correo,
                $usuario->rol
            );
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
  <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
  <link href="css/sb-admin-2.min.css" rel="stylesheet">
</head>

<body class="bg-gradient-primary">

  <div class="container">
    <div class="row justify-content-center">
      <div class="col-xl-8 col-lg-10 col-md-9">
        <div class="card o-hidden border-0 shadow-lg my-5">
          <div class="card-body p-5">
            <div class="text-center">
              <h1 class="h4 text-gray-900 mb-4">Crear mi negocio</h1>
            </div>
            <?php if (isset($msg)): ?>
              <div class="alert alert-danger" role="alert">
                <?php echo htmlspecialchars($msg); ?>
              </div>
            <?php endif; ?>
            <form action="" method="POST" class="user">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(obtenerCsrfToken()); ?>">

              <h6 class="text-gray-600">Tu negocio</h6>
              <div class="form-group">
                <input type="text" class="form-control form-control-user" name="razon_social" placeholder="Nombre del negocio" value="<?php echo htmlspecialchars($_POST["razon_social"] ?? ""); ?>">
              </div>

              <hr>
              <h6 class="text-gray-600">Tu usuario (vas a ser el administrador)</h6>
              <div class="form-row">
                <div class="col-sm-6 form-group">
                  <input type="text" class="form-control form-control-user" name="nombre" placeholder="Nombre" value="<?php echo htmlspecialchars($_POST["nombre"] ?? ""); ?>">
                </div>
                <div class="col-sm-6 form-group">
                  <input type="text" class="form-control form-control-user" name="apellido" placeholder="Apellido" value="<?php echo htmlspecialchars($_POST["apellido"] ?? ""); ?>">
                </div>
              </div>
              <div class="form-group">
                <input type="email" class="form-control form-control-user" name="correo" placeholder="Correo electrónico" value="<?php echo htmlspecialchars($_POST["correo"] ?? ""); ?>">
              </div>
              <div class="form-group">
                <input type="text" class="form-control form-control-user" name="usuario" placeholder="Usuario para entrar al sistema" value="<?php echo htmlspecialchars($_POST["usuario"] ?? ""); ?>">
              </div>
              <div class="form-row">
                <div class="col-sm-6 form-group">
                  <input type="password" class="form-control form-control-user" name="clave" placeholder="Contraseña (mín. 8 caracteres)" minlength="8">
                </div>
                <div class="col-sm-6 form-group">
                  <input type="password" class="form-control form-control-user" name="clave_confirmar" placeholder="Repetir contraseña" minlength="8">
                </div>
              </div>
              <button type="submit" class="btn btn-primary btn-user btn-block">
                Crear mi negocio
              </button>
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
