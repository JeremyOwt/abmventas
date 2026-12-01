<?php

require_once __DIR__ . '/app/Core/config.php';
require_once __DIR__ . '/app/Modelos/recuperacionclave.php';
require_once __DIR__ . '/app/Servicios/MailService.php';

// Pedido de link para restablecer la contraseña. La respuesta es SIEMPRE la misma, exista o no
// el correo, para que este formulario no sirva para averiguar quién está registrado.
$enviado = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        $msg = "La sesión expiró. Volvé a intentar.";
    } else {
        $correo = trim($_POST["correo"] ?? "");
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $msg = "Ingresá un correo válido.";
        } elseif (!RecuperacionClave::registrarIntentoIp(ipCliente())) {
            $msg = "Hiciste demasiados pedidos. Esperá una hora y volvé a intentar.";
        } elseif (Config::APP_URL === "") {
            error_log("olvide-clave.php: falta configurar APP_URL, no se puede armar el link.");
            $msg = "La recuperación de contraseña no está disponible en este momento. Escribinos a soporte.";
        } else {
            $pedido = RecuperacionClave::crearParaCorreo($correo);
            if ($pedido) {
                $link = rtrim(Config::APP_URL, "/") . "/restablecer-clave.php?token=" . $pedido["token"];
                $minutos = RecuperacionClave::RECUPERACION_MINUTOS;
                $asunto = "Restablecé tu contraseña";
                $texto = "Hola " . $pedido["nombre"] . ",\n\n"
                    . "Pediste restablecer la contraseña de tu usuario \"" . $pedido["usuario"] . "\".\n"
                    . "Entrá a este link para elegir una nueva (vence en $minutos minutos y sirve una sola vez):\n\n"
                    . $link . "\n\n"
                    . "Si no fuiste vos, ignorá este mail: tu contraseña no cambia.";
                $html = "<p>Hola " . e($pedido["nombre"]) . ",</p>"
                    . "<p>Pediste restablecer la contraseña de tu usuario <strong>" . e($pedido["usuario"]) . "</strong>.</p>"
                    . "<p><a href=\"" . e($link) . "\">Elegir una contraseña nueva</a></p>"
                    . "<p>El link vence en $minutos minutos y sirve una sola vez.</p>"
                    . "<p>Si no fuiste vos, ignorá este mail: tu contraseña no cambia.</p>";
                if (!MailService::enviar($pedido["correo"], $pedido["nombre"], $asunto, $html, $texto)) {
                    error_log("olvide-clave.php: no se pudo enviar el mail de recuperación.");
                }
            }
            $enviado = true;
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
  <title>Sistema de Ventas - Olvidé mi contraseña</title>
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
              <h1 class="h4 text-gray-900 mb-2">¿Olvidaste tu contraseña?</h1>
            </div>

            <?php if ($enviado): ?>
              <div class="alert alert-success" role="alert">
                Si ese correo corresponde a un usuario, te mandamos un link para elegir una contraseña nueva.
                Revisá también la carpeta de spam. El link vence en <?php echo e(RecuperacionClave::RECUPERACION_MINUTOS); ?> minutos.
              </div>
            <?php else: ?>
              <p class="mb-4 text-center">Ingresá el correo de tu usuario y te mandamos un link para elegir una nueva.</p>
              <?php if (isset($msg)): ?>
                <div class="alert alert-danger" role="alert"><?php echo e($msg); ?></div>
              <?php endif; ?>
              <form action="" method="POST" class="user">
                <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
                <div class="form-group">
                  <input aria-label="Correo electrónico" type="email" class="form-control form-control-user" name="correo" placeholder="Correo electrónico" required value="<?php echo e($_POST["correo"] ?? ""); ?>">
                </div>
                <button type="submit" class="btn btn-primary btn-user btn-block">Enviarme el link</button>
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

  <script src="vendor/jquery/jquery.min.js"></script>
  <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="js/sb-admin-2.min.js"></script>
</body>

</html>
