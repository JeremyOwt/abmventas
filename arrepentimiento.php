<?php
// Botón de arrepentimiento (Res. SCI 424/2020): sin registrarse ni iniciar sesión, cualquiera
// puede pedir la revocación de lo contratado. Se le da un código de trámite en el momento y se
// le manda por correo (la norma pide hacerlo dentro de las 24 horas y por el mismo medio).
require_once __DIR__ . "/app/Core/legal.php";
require_once __DIR__ . "/app/Core/conexion.php";
require_once __DIR__ . "/app/Servicios/MailService.php";

$pg = "Botón de arrepentimiento · Sistema de Ventas";
$codigo = null;
$error = null;
$datos = ["nombre" => "", "correo" => "", "negocio" => "", "detalle" => ""];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        $error = "La página venció. Volvé a cargarla y enviá el pedido de nuevo.";
    } else {
        foreach ($datos as $campo => $_) {
            $datos[$campo] = trim((string)($_POST[$campo] ?? ""));
        }
        $ip = ipCliente();
        $mysqli = obtenerConexion();
        $stmt = $mysqli->prepare("SELECT COUNT(*) FROM arrepentimientos WHERE ip = ? AND fecha > NOW() - INTERVAL 1 HOUR");
        $stmt->bind_param("s", $ip);
        $stmt->execute();
        $recientes = intval($stmt->get_result()->fetch_row()[0]);
        $stmt->close();

        if ($datos["nombre"] === "" || $datos["correo"] === "") {
            $error = "Completá tu nombre y tu correo.";
        } elseif (!filter_var($datos["correo"], FILTER_VALIDATE_EMAIL) || mb_strlen($datos["correo"]) > 150) {
            $error = "El correo no es válido.";
        } elseif (mb_strlen($datos["nombre"]) > 150 || mb_strlen($datos["negocio"]) > 150 || mb_strlen($datos["detalle"]) > 2000) {
            $error = "Algún dato es demasiado largo.";
        } elseif ($recientes >= 5) {
            $error = "Recibimos varios pedidos desde tu conexión en la última hora. Escribinos a " . (SECRETO_SOPORTE_EMAIL ?: "soporte") . ".";
        } else {
            $codigo = "ARR-" . date("ymd") . "-" . strtoupper(bin2hex(random_bytes(3)));
            $negocio = $datos["negocio"] !== "" ? $datos["negocio"] : null;
            $detalle = $datos["detalle"] !== "" ? $datos["detalle"] : null;
            $stmt = $mysqli->prepare("INSERT INTO arrepentimientos (codigo, nombre, correo, negocio, detalle, ip) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $codigo, $datos["nombre"], $datos["correo"], $negocio, $detalle, $ip);
            if (!$stmt->execute()) {
                error_log("arrepentimiento: " . $stmt->error);
                $codigo = null;
                $error = "No pudimos registrar el pedido. Probá de nuevo o escribinos a " . (SECRETO_SOPORTE_EMAIL ?: "soporte") . ".";
            }
            $stmt->close();
        }

        if ($codigo) {
            $texto = "Hola " . $datos["nombre"] . ":\n\nRecibimos tu pedido de arrepentimiento (revocación de la contratación).\n"
                . "Código de trámite: $codigo\n\nVamos a dar de baja lo contratado y devolverte lo cobrado por el mismo medio de pago. "
                . "Si necesitamos algún dato te escribimos a este correo.\n\nSistema de Ventas";
            $html = "<p>Hola " . e($datos["nombre"]) . ":</p><p>Recibimos tu pedido de arrepentimiento (revocación de la contratación).</p>"
                . "<p><strong>Código de trámite: " . e($codigo) . "</strong></p><p>Vamos a dar de baja lo contratado y devolverte lo cobrado por el mismo medio de pago. "
                . "Si necesitamos algún dato te escribimos a este correo.</p><p>Sistema de Ventas</p>";
            MailService::enviar($datos["correo"], $datos["nombre"], "Tu pedido de arrepentimiento: $codigo", $html, $texto);
            if (SECRETO_SOPORTE_EMAIL !== "") {
                $aviso = "Nuevo pedido de arrepentimiento $codigo\nNombre: {$datos['nombre']}\nCorreo: {$datos['correo']}\nNegocio: {$datos['negocio']}\nDetalle: {$datos['detalle']}\nIP: $ip";
                MailService::enviar(SECRETO_SOPORTE_EMAIL, "Soporte", "Arrepentimiento $codigo", nl2br(e($aviso)), $aviso);
            }
        }
    }
}

include __DIR__ . "/publico-header.php";
?>
<article class="sv-legal">
  <h1>Botón de arrepentimiento</h1>
  <p class="sv-vigencia">Si contrataste un plan pago, tenés 10 días corridos desde la contratación para arrepentirte, sin dar explicaciones y sin costo (art. 34 de la Ley 24.240).</p>

  <?php if ($codigo): ?>
    <div class="alert alert-success" role="status">
      <strong>Recibimos tu pedido.</strong> Tu código de trámite es <strong><?php echo e($codigo); ?></strong>.
      También te lo mandamos a <?php echo e($datos["correo"]); ?>. Guardalo: lo vas a necesitar si hacés un reclamo.
    </div>
    <p><a href="bienvenida.php">Volver al inicio</a></p>
  <?php else: ?>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
    <p>Completá estos datos y te damos el código de trámite en el momento. No hace falta que inicies sesión.</p>
    <form method="POST" class="card"><div class="card-body">
      <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
      <div class="form-group">
        <label for="nombre">Nombre y apellido</label>
        <input type="text" class="form-control" id="nombre" name="nombre" required maxlength="150" autocomplete="name" value="<?php echo e($datos["nombre"]); ?>">
      </div>
      <div class="form-group">
        <label for="correo">Correo</label>
        <input type="email" class="form-control" id="correo" name="correo" required maxlength="150" autocomplete="email" value="<?php echo e($datos["correo"]); ?>">
        <small class="text-muted">Usá el correo con el que contrataste, así lo encontramos más rápido.</small>
      </div>
      <div class="form-group">
        <label for="negocio">Nombre del negocio (opcional)</label>
        <input type="text" class="form-control" id="negocio" name="negocio" maxlength="150" value="<?php echo e($datos["negocio"]); ?>">
      </div>
      <div class="form-group">
        <label for="detalle">Comentario (opcional)</label>
        <textarea class="form-control" id="detalle" name="detalle" maxlength="2000" rows="3"><?php echo e($datos["detalle"]); ?></textarea>
      </div>
      <button type="submit" class="btn btn-primary">Enviar pedido de arrepentimiento</button>
    </div></form>
    <p class="mt-3 small text-muted">¿Solo querés dejar de pagar tu plan? También podés cancelarlo cuando quieras desde <em>Mi plan</em> dentro del sistema.</p>
  <?php endif; ?>
</article>
<?php include __DIR__ . "/publico-footer.php"; ?>
