<?php

include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/integracionempresa.php";
require_once "app/Servicios/MercadoPagoService.php";
require_once "app/Servicios/WooCommerceService.php";

$pg = "Integraciones";

if ($_POST && isset($_POST["btnGuardarMp"])) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    $accessToken = trim($_POST["txtAccessToken"] ?? "");
    $publicKey = trim($_POST["txtPublicKey"] ?? "");
    if ($accessToken === "") {
        setFlash("El access token es obligatorio.", "danger");
    } elseif (IntegracionEmpresa::guardarMercadoPago($accessToken, $publicKey)) {
        setFlash("Credenciales de Mercado Pago guardadas correctamente.");
    } else {
        setFlash("No se pudieron guardar las credenciales.", "danger");
    }
    header("Location: integraciones.php");
    exit;
}

if ($_POST && isset($_POST["btnGuardarWoo"])) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    $siteUrl = trim($_POST["txtSiteUrl"] ?? "");
    $consumerKey = trim($_POST["txtConsumerKey"] ?? "");
    $consumerSecret = trim($_POST["txtConsumerSecret"] ?? "");
    if ($siteUrl === "" || $consumerKey === "" || $consumerSecret === "") {
        setFlash("La URL del sitio y las dos claves son obligatorias.", "danger");
    } else {
        // El secreto del webhook lo generamos nosotros (no lo escribe el admin a mano) y se
        // muestra una sola vez para que lo copie en WooCommerce — mantenemos el que ya había si
        // está reconectando con las mismas claves, para no invalidar un webhook ya configurado.
        $existente = IntegracionEmpresa::obtenerWooCommerce(empresaActual());
        $webhookSecret = $existente["webhook_secret"] ?? bin2hex(random_bytes(20));
        if (IntegracionEmpresa::guardarWooCommerce($siteUrl, $consumerKey, $consumerSecret, $webhookSecret)) {
            setFlash("Credenciales de WooCommerce guardadas correctamente.");
        } else {
            setFlash("No se pudieron guardar las credenciales.", "danger");
        }
    }
    header("Location: integraciones.php");
    exit;
}

$credencialesMp = IntegracionEmpresa::obtenerMercadoPago(empresaActual());
$credencialesWoo = IntegracionEmpresa::obtenerWooCommerce(empresaActual());
$webhookUrlWoo = Config::WOOCOMMERCE_WEBHOOK_URL . "?empresa=" . empresaActual();

include_once("header.php");
?>

        <!-- Begin Page Content -->
        <div class="container-fluid">

          <h1 class="h3 mb-4 text-gray-800">Integraciones</h1>

          <div class="row">
            <div class="col-12 col-lg-8">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">Mercado Pago</h6>
                </div>
                <div class="card-body">
                  <?php if ($credencialesMp): ?>
                    <div class="alert alert-success">
                      <i class="fas fa-check-circle"></i> Conectado — access token termina en
                      "<?php echo htmlspecialchars(substr($credencialesMp["access_token"], -6)); ?>".
                    </div>
                  <?php else: ?>
                    <div class="alert alert-warning">
                      <i class="fas fa-exclamation-triangle"></i> Todavía no cargaste tus credenciales de Mercado Pago —
                      "Cobrar con Mercado Pago" no va a poder generar links de pago reales hasta que lo hagas.
                    </div>
                  <?php endif; ?>
                  <p class="text-muted small">
                    Sacá estas credenciales de tu propia cuenta de Mercado Pago en
                    <a href="https://www.mercadopago.com.ar/developers/panel" target="_blank">Panel de desarrolladores &gt; Tus integraciones &gt; Credenciales</a>
                    (de prueba o de producción).
                  </p>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(obtenerCsrfToken()); ?>">
                    <div class="form-group">
                      <label for="txtAccessToken">Access Token:</label>
                      <input type="text" class="form-control" id="txtAccessToken" name="txtAccessToken" placeholder="APP_USR-... o TEST-...">
                    </div>
                    <div class="form-group">
                      <label for="txtPublicKey">Public Key:</label>
                      <input type="text" class="form-control" id="txtPublicKey" name="txtPublicKey" placeholder="APP_USR-... o TEST-...">
                    </div>
                    <button type="submit" name="btnGuardarMp" class="btn btn-primary">Guardar</button>
                  </form>
                </div>
              </div>
            </div>
          </div>

          <div class="row">
            <div class="col-12 col-lg-8">
              <div class="card shadow mb-4">
                <div class="card-header py-3">
                  <h6 class="m-0 font-weight-bold text-primary">WooCommerce</h6>
                </div>
                <div class="card-body">
                  <?php if ($credencialesWoo): ?>
                    <div class="alert alert-success">
                      <i class="fas fa-check-circle"></i> Conectado a <?php echo htmlspecialchars($credencialesWoo["site_url"]); ?>.
                    </div>
                    <p><strong>Pasos que faltan del lado de WooCommerce</strong> (si todavía no los hiciste):</p>
                    <ol class="small">
                      <li>WooCommerce &gt; Ajustes &gt; Avanzado &gt; Webhooks &gt; Agregar webhook.</li>
                      <li>Nombre: el que quieras. Estado: Activo. Tema: <strong>Pedido creado</strong> (repetí el paso con <strong>Pedido actualizado</strong> para no perderte pedidos que pasan a pagado después de creados).</li>
                      <li>URL de entrega:
                        <div class="input-group mt-1 mb-2">
                          <input type="text" class="form-control form-control-sm" readonly value="<?php echo htmlspecialchars($webhookUrlWoo); ?>" onclick="this.select()">
                        </div>
                      </li>
                      <li>Secreto:
                        <div class="input-group mt-1 mb-2">
                          <input type="text" class="form-control form-control-sm" readonly value="<?php echo htmlspecialchars($credencialesWoo["webhook_secret"]); ?>" onclick="this.select()">
                        </div>
                      </li>
                      <li>Versión de la API: WP REST API v3.</li>
                    </ol>
                    <p class="text-muted small">
                      Solo se importan pedidos en estado "Procesando" o "Completado" — los demás se ignoran hasta que cambien a uno de esos dos.
                      Cada línea del pedido tiene que tener un SKU que coincida con el SKU cargado acá en
                      <a href="producto-listado.php">Productos</a> para poder vincularse.
                    </p>
                  <?php else: ?>
                    <div class="alert alert-warning">
                      <i class="fas fa-exclamation-triangle"></i> Todavía no conectaste WooCommerce.
                    </div>
                  <?php endif; ?>
                  <p class="text-muted small">
                    Sacá el Consumer Key/Secret desde tu WordPress: WooCommerce &gt; Ajustes &gt; Avanzado &gt; API REST &gt; Agregar clave
                    (permisos: al menos "Lectura").
                  </p>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(obtenerCsrfToken()); ?>">
                    <div class="form-group">
                      <label for="txtSiteUrl">URL del sitio:</label>
                      <input type="text" class="form-control" id="txtSiteUrl" name="txtSiteUrl" placeholder="https://tutienda.com" value="<?php echo htmlspecialchars($credencialesWoo["site_url"] ?? ""); ?>">
                    </div>
                    <div class="form-group">
                      <label for="txtConsumerKey">Consumer Key:</label>
                      <input type="text" class="form-control" id="txtConsumerKey" name="txtConsumerKey" placeholder="ck_...">
                    </div>
                    <div class="form-group">
                      <label for="txtConsumerSecret">Consumer Secret:</label>
                      <input type="text" class="form-control" id="txtConsumerSecret" name="txtConsumerSecret" placeholder="cs_...">
                    </div>
                    <button type="submit" name="btnGuardarWoo" class="btn btn-primary">Guardar</button>
                  </form>
                </div>
              </div>
            </div>
          </div>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once("footer.php"); ?>
