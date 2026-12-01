<?php
include_once "app/Core/config.php";
include_once "app/Modelos/usuario.php";

// Límite de intentos fallidos en una ventana de tiempo, por usuario (frena fuerza bruta contra
// una cuenta) y por IP (frena probar muchas cuentas desde el mismo origen). Ver login_intentos.
const LOGIN_VENTANA_MINUTOS = 15;
const LOGIN_MAX_POR_USUARIO = 5;
const LOGIN_MAX_POR_IP = 20;

function loginBloqueado($mysqli, $ip, $usuario) {
  $stmt = $mysqli->prepare(
    "SELECT
       SUM(ip = ?) AS por_ip,
       SUM(usuario = ?) AS por_usuario
     FROM login_intentos
     WHERE fecha > NOW() - INTERVAL " . LOGIN_VENTANA_MINUTOS . " MINUTE AND (ip = ? OR usuario = ?)"
  );
  $stmt->bind_param("ssss", $ip, $usuario, $ip, $usuario);
  $stmt->execute();
  $fila = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  return intval($fila["por_ip"]) >= LOGIN_MAX_POR_IP || intval($fila["por_usuario"]) >= LOGIN_MAX_POR_USUARIO;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $txtUsuario = trim($_POST["txtUsuario"] ?? "");
  $txtClave = $_POST["txtClave"] ?? "";
  $ip = ipCliente();

  $mysqli = obtenerConexion();

  if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
    $msg = "La sesión expiró. Volvé a intentar.";
  } elseif (loginBloqueado($mysqli, $ip, $txtUsuario)) {
    $msg = "Demasiados intentos fallidos. Esperá " . LOGIN_VENTANA_MINUTOS . " minutos y volvé a intentar.";
  } else {
    $entidadUsuario = new Usuario();
    $existe = $txtUsuario !== "" && $entidadUsuario->obtenerPorUsuario($txtUsuario);

    if ($existe && password_verify($txtClave, $entidadUsuario->clave)) {
      $stmt = $mysqli->prepare("DELETE FROM login_intentos WHERE usuario = ?");
      $stmt->bind_param("s", $txtUsuario);
      $stmt->execute();
      $stmt->close();
      $mysqli->close();

      // Id de sesión nuevo al autenticar: evita que alguien que haya fijado de antemano el id de
      // sesión de la víctima (session fixation) quede logueado con ella.
      session_regenerate_id(true);
      $_SESSION["nombre"] = $entidadUsuario->nombre . " " . $entidadUsuario->apellido;
      $_SESSION["rol"] = $entidadUsuario->rol;
      $_SESSION["idusuario"] = $entidadUsuario->idusuario;
      $_SESSION["idempresa"] = $entidadUsuario->fk_idempresa;
      $_SESSION["ultima_actividad"] = time();
      unset($_SESSION["csrf_token"]);
      header("Location: index.php");
      exit;
    }

    $stmt = $mysqli->prepare("INSERT INTO login_intentos (ip, usuario) VALUES (?, ?)");
    $stmt->bind_param("ss", $ip, $txtUsuario);
    $stmt->execute();
    $stmt->close();
    $msg = "Usuario o clave incorrecto";
  }
  $mysqli->close();
}



?>
<!DOCTYPE html>
<html lang="es">

<head>

  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="description" content="">
  <meta name="author" content="">

  <title>Sistema de Ventas - Iniciar sesión</title>

  <!-- Custom fonts for this template-->
  <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Custom styles for this template-->
  <script src="js/tema.js"></script>
  <link href="css/sb-admin-2.min.css" rel="stylesheet">
  <link href="css/tema.css" rel="stylesheet">

</head>

<body class="sv-acceso">
  <button type="button" class="sv-boton-icono sv-tema sv-acceso-tema" data-sv-tema aria-pressed="false" title="Cambiar a modo oscuro"><i class="fas fa-moon" aria-hidden="true"></i><i class="fas fa-sun" aria-hidden="true"></i><span class="sr-only">Modo oscuro</span></button>

  <div class="container">
    <div class="row justify-content-center">
      <div class="col-xl-10 col-lg-12 col-md-9">
        <a class="sv-acceso-marca" href="bienvenida.php"><span class="sv-logo" aria-hidden="true">SV</span> Sistema de Ventas</a>
        <div class="card o-hidden mb-5">
          <div class="card-body p-0">
            <div class="row no-gutters">
              <div class="col-lg-6 d-none d-lg-flex bg-login-image sv-panel-acceso">
                <div>
                  <h2>Vendé, controlá el stock y facturá en un solo lugar.</h2>
                  <ul>
                    <li><i class="fas fa-check" aria-hidden="true"></i> Factura electrónica ARCA (A, B y C)</li>
                    <li><i class="fas fa-check" aria-hidden="true"></i> Stock al día en cada venta</li>
                    <li><i class="fas fa-check" aria-hidden="true"></i> Ventas de Mercado Pago y tu tienda online</li>
                  </ul>
                </div>
              </div>

              <div class="col-lg-6">
                <div class="p-4 p-sm-5">
                  <h1 class="h4 mb-1">Iniciá sesión</h1>
                  <p class="text-muted mb-4">Entrá con el usuario de tu negocio.</p>
                  <form action="" method="POST" class="user" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                    <?php if (isset($_GET["expirada"])): ?>
                      <div class="alert alert-warning" role="alert">Tu sesión se cerró por inactividad. Volvé a iniciar sesión.</div>
                    <?php endif; ?>
                    <?php if (isset($_GET["creada"])): ?>
                      <div class="alert alert-success" role="alert">Tu negocio se creó correctamente. Iniciá sesión para empezar.</div>
                    <?php endif; ?>
                    <?php if (isset($msg)): ?>
                      <div class="alert alert-danger" role="alert"><?php echo e($msg); ?></div>
                    <?php endif; ?>
                    <div class="form-group">
                      <label for="txtUsuario">Usuario</label>
                      <input type="text" class="form-control form-control-user" id="txtUsuario" name="txtUsuario" autocomplete="username" autocapitalize="none" spellcheck="false" required maxlength="100" autofocus>
                    </div>
                    <div class="form-group">
                      <label for="txtClave">Contraseña</label>
                      <input type="password" class="form-control form-control-user" id="txtClave" name="txtClave" autocomplete="current-password" required maxlength="200">
                    </div>
                    <button type="submit" class="btn btn-primary btn-user btn-block">Entrar</button>
                  </form>
                  <div class="text-center mt-3">
                    <a class="small" href="olvide-clave.php">¿Olvidaste tu contraseña?</a>
                  </div>
                  <hr>
                  <div class="text-center small">
                    ¿Todavía no tenés cuenta? <a href="registrar.php">Creá tu negocio gratis</a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
        <p class="text-center small text-muted mb-4"><a class="text-muted" href="terminos.php">Términos y condiciones</a> · <a class="text-muted" href="privacidad.php">Privacidad</a></p>
      </div>
    </div>
  </div>

  <script src="vendor/jquery/jquery.min.js"></script>
  <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>

</html>