<?php

require_once __DIR__ . '/app/Core/config.php';
require_once __DIR__ . '/app/Modelos/recuperacionclave.php';

// Página del link que llega por mail. El token viaja en la URL (?token=...) y en un campo oculto
// del formulario; se valida de nuevo al enviar, dentro de una transacción (ver
// RecuperacionClave::restablecer).
$token = (string)($_POST["token"] ?? $_GET["token"] ?? "");
$restablecida = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $clave = $_POST["clave"] ?? "";
    $claveConfirmar = $_POST["clave_confirmar"] ?? "";

    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        $msg = "La sesión expiró. Volvé a intentar.";
    } elseif (validarClave($clave) !== null) {
        $msg = validarClave($clave);
    } elseif ($clave !== $claveConfirmar) {
        $msg = "Las contraseñas no coinciden.";
    } elseif (RecuperacionClave::restablecer($token, $clave)) {
        $restablecida = true;
    } else {
        $msg = "El link ya se usó o venció. Pedí uno nuevo.";
    }
}

$tokenValido = $restablecida ? false : RecuperacionClave::tokenValido($token);

?>
<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <!-- El token está en la URL: que no viaje a ningún otro sitio como referrer. -->
  <meta name="referrer" content="no-referrer">
  <title>Sistema de Ventas - Elegir contraseña nueva</title>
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
      <div class="col-xl-6 col-lg-8 col-md-9">
        <div class="card o-hidden border-0 shadow-lg my-5">
          <div class="card-body p-5">
            <div class="text-center">
              <h1 class="h4 text-gray-900 mb-4">Elegí una contraseña nueva</h1>
            </div>

            <?php if ($restablecida): ?>
              <div class="alert alert-success" role="alert">
                Listo, tu contraseña se cambió. Ya podés iniciar sesión con la nueva.
              </div>
              <a href="login.php" class="btn btn-primary btn-user btn-block">Iniciar sesión</a>
            <?php elseif (!$tokenValido): ?>
              <div class="alert alert-warning" role="alert">
                <?php echo e($msg ?? "Este link no es válido, ya se usó o venció."); ?>
              </div>
              <a href="olvide-clave.php" class="btn btn-primary btn-user btn-block">Pedir un link nuevo</a>
            <?php else: ?>
              <?php if (isset($msg)): ?>
                <div class="alert alert-danger" role="alert"><?php echo e($msg); ?></div>
              <?php endif; ?>
              <form action="restablecer-clave.php" method="POST" class="user">
                <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                <input type="hidden" name="token" value="<?php echo e($token); ?>">
                <div class="form-group">
                  <input type="password" class="form-control form-control-user" name="clave" placeholder="Contraseña nueva (mín. <?php echo e(CLAVE_LONGITUD_MINIMA); ?> caracteres)" minlength="<?php echo e(CLAVE_LONGITUD_MINIMA); ?>" required autocomplete="new-password">
                </div>
                <div class="form-group">
                  <input aria-label="Repetir contraseña" type="password" class="form-control form-control-user" name="clave_confirmar" placeholder="Repetir contraseña" minlength="<?php echo e(CLAVE_LONGITUD_MINIMA); ?>" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-user btn-block">Guardar contraseña</button>
              </form>
            <?php endif; ?>

            <hr>
            <div class="text-center">
              <a class="small" href="login.php">Volver a iniciar sesión</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

</body>

</html>
