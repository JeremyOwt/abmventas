<?php
include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/empresa.php";
require_once "app/Servicios/FacturacionService.php";

$pg = "Datos del negocio";

$empresa = Empresa::obtenerActual();
if (!$empresa) {
    die("No se encontró la empresa.");
}

if ($_POST && isset($_POST["btnGuardar"])) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }

    [$datos, $error] = Empresa::validarDatos($_POST["txtRazonSocial"] ?? "", $_POST["txtCuit"] ?? "", $_POST["txtDomicilio"] ?? "");
    $fiscal = null;
    if (!$error) {
        [$fiscal, $error] = Empresa::validarFiscal($_POST["lstCondicionIva"] ?? "", $_POST["txtPuntoVenta"] ?? "",
            $_POST["txtInicioActividades"] ?? "", $_POST["txtIibb"] ?? "",
            ($_POST["chkFacturaAutomatica"] ?? "") === "1", ($_POST["chkEnvioAutomatico"] ?? "") === "1");
    }
    if (!$error && $fiscal["condicion_iva"] && $datos["cuit"] && !FacturacionService::cuitValido($datos["cuit"])) {
        $error = "El CUIT no es válido: revisá los 11 números (el último es el dígito verificador).";
    }
    if ($error) {
        $msg = $error;
        // Se re-muestra lo que escribió el usuario, no lo guardado.
        $empresa["razon_social"] = $_POST["txtRazonSocial"] ?? "";
        $empresa["cuit"] = $_POST["txtCuit"] ?? "";
        $empresa["domicilio"] = $_POST["txtDomicilio"] ?? "";
        $empresa["condicion_iva"] = $_POST["lstCondicionIva"] ?? "";
        $empresa["arca_punto_venta"] = $_POST["txtPuntoVenta"] ?? "";
        $empresa["inicio_actividades"] = $_POST["txtInicioActividades"] ?? "";
        $empresa["iibb"] = $_POST["txtIibb"] ?? "";
        $empresa["factura_automatica"] = ($_POST["chkFacturaAutomatica"] ?? "") === "1" ? 1 : 0;
        $empresa["factura_envio_automatico"] = ($_POST["chkEnvioAutomatico"] ?? "") === "1" ? 1 : 0;
    } else {
        if (Empresa::actualizarDatos($datos) && Empresa::actualizarFiscal($fiscal)) {
            setFlash("Datos del negocio guardados. Ya salen así en los comprobantes.");
        } else {
            setFlash("No se pudieron guardar los datos. Intentá de nuevo.", "danger");
        }
        header("Location: empresa-datos.php");
        exit;
    }
}

// Prueba la conexión con ARCA pidiendo el último comprobante autorizado del punto de venta.
// No emite nada.
if ($_POST && isset($_POST["btnProbarArca"])) {
    if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
        die("Error de seguridad (CSRF).");
    }
    $faltan = FacturacionService::faltantes($empresa);
    if ($faltan) {
        setFlash(implode(" ", $faltan), "warning");
    } else {
        $letra = $empresa["condicion_iva"] === "responsable_inscripto" ? "B" : "C";
        try {
            $ultimo = AfipService::ultimoAutorizado(AfipService::cuitNumero($empresa["cuit"]), intval($empresa["arca_punto_venta"]),
                FacturacionService::TIPOS["factura"][$letra]);
            setFlash("Conexión con ARCA correcta. Última Factura $letra autorizada en el punto de venta "
                . intval($empresa["arca_punto_venta"]) . ": N° $ultimo.");
        } catch (AfipException $e) {
            setFlash("ARCA respondió con un error: " . $e->getMessage(), "danger");
        } catch (Throwable $e) {
            error_log("Probar ARCA: " . $e->getMessage());
            setFlash("No se pudo conectar con ARCA. Probá de nuevo en unos minutos.", "danger");
        }
    }
    header("Location: empresa-datos.php");
    exit;
}

$cuitPlataforma = AfipService::cuitNumero(Config::ARCA_CUIT);

include_once "header.php";
?>
        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <h1 class="h3 mb-2 text-gray-800">Datos del negocio</h1>
          <p class="mb-4 text-gray-600">Estos datos aparecen en el encabezado de los comprobantes y las facturas que emitís.</p>

          <?php if (isset($msg)): ?>
          <div class="alert alert-danger" role="alert"><?php echo e($msg); ?></div>
          <?php endif; ?>

          <div class="row">
            <div class="col-lg-6">
              <div class="card shadow mb-4">
                <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Negocio</h6></div>
                <div class="card-body">
                  <div class="form-group">
                    <label for="txtRazonSocial">Razón social o nombre del negocio:</label>
                    <input type="text" class="form-control" name="txtRazonSocial" id="txtRazonSocial" maxlength="150" required value="<?php echo e($empresa["razon_social"]); ?>">
                  </div>
                  <div class="form-group">
                    <label for="txtCuit">CUIT:</label>
                    <input type="text" class="form-control" name="txtCuit" id="txtCuit" maxlength="13" placeholder="20-12345678-9" value="<?php echo e($empresa["cuit"]); ?>">
                    <small class="text-muted">Con o sin guiones. Obligatorio para facturar.</small>
                  </div>
                  <div class="form-group">
                    <label for="txtDomicilio">Domicilio comercial:</label>
                    <input type="text" class="form-control" name="txtDomicilio" id="txtDomicilio" maxlength="255" value="<?php echo e($empresa["domicilio"]); ?>">
                  </div>
                </div>
              </div>
            </div>

            <div class="col-lg-6">
              <div class="card shadow mb-4">
                <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Facturación electrónica (ARCA)</h6></div>
                <div class="card-body">
                  <div class="form-group">
                    <label for="lstCondicionIva">Condición frente al IVA:</label>
                    <select class="form-control" name="lstCondicionIva" id="lstCondicionIva">
                      <option value="">— Elegí —</option>
                      <?php foreach (Empresa::CONDICIONES_IVA as $clave => $texto): ?>
                      <option value="<?php echo e($clave); ?>" <?php echo ($empresa["condicion_iva"] ?? "") === $clave ? "selected" : ""; ?>><?php echo e($texto); ?></option>
                      <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Monotributo y exento emiten Factura C. Responsable Inscripto emite A o B según el cliente.</small>
                  </div>
                  <div class="form-group">
                    <label for="txtPuntoVenta">Punto de venta para facturar por sistema:</label>
                    <input type="number" class="form-control" name="txtPuntoVenta" id="txtPuntoVenta" min="1" max="99998" value="<?php echo e($empresa["arca_punto_venta"]); ?>">
                    <small class="text-muted">Tiene que ser uno de tipo "Web Services" (no sirve el de Factura en línea).</small>
                  </div>
                  <div class="form-row">
                    <div class="form-group col-sm-6">
                      <label for="txtInicioActividades">Inicio de actividades:</label>
                      <input type="date" class="form-control" name="txtInicioActividades" id="txtInicioActividades" value="<?php echo e($empresa["inicio_actividades"]); ?>">
                    </div>
                    <div class="form-group col-sm-6">
                      <label for="txtIibb">Ingresos Brutos N°:</label>
                      <input type="text" class="form-control" name="txtIibb" id="txtIibb" maxlength="50" value="<?php echo e($empresa["iibb"]); ?>">
                    </div>
                  </div>
                  <div class="custom-control custom-checkbox mb-2">
                    <input type="checkbox" class="custom-control-input" id="chkFacturaAutomatica" name="chkFacturaAutomatica" value="1" <?php echo !empty($empresa["factura_automatica"]) ? "checked" : ""; ?>>
                    <label class="custom-control-label" for="chkFacturaAutomatica">Facturar solas las ventas de la tienda online (WooCommerce) y las cobradas con Mercado Pago</label>
                  </div>
                  <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="chkEnvioAutomatico" name="chkEnvioAutomatico" value="1" <?php echo !empty($empresa["factura_envio_automatico"]) ? "checked" : ""; ?>>
                    <label class="custom-control-label" for="chkEnvioAutomatico">Mandar la factura por correo al cliente apenas se emite (si tiene correo cargado)</label>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <button type="submit" class="btn btn-success mb-4" name="btnGuardar">Guardar</button>
          <button type="submit" class="btn btn-outline-primary mb-4 ml-2" name="btnProbarArca" formnovalidate>Probar conexión con ARCA</button>
          </form>

          <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Cómo habilitar la facturación (se hace una sola vez)</h6></div>
            <div class="card-body">
              <ol class="mb-0 pl-3">
                <li class="mb-2">Entrá a <strong>arca.gob.ar</strong> con tu clave fiscal y abrí <strong>Administración de Puntos de Venta y Domicilios</strong>.
                  Creá un punto de venta nuevo del tipo <em>"Factura Electrónica – Monotributo – Web Services"</em> (monotributistas) o
                  <em>"RECE para aplicativo y web services"</em> (responsables inscriptos). Anotá el número y cargalo arriba.</li>
                <li class="mb-2">En el <strong>Administrador de Relaciones de Clave Fiscal</strong> tocá <em>Nueva relación</em>, buscá el servicio
                  <strong>ARCA → WebServices → Facturación Electrónica</strong> y como representante poné el CUIT
                  <strong><?php echo e($cuitPlataforma !== "" ? $cuitPlataforma : "(pedíselo a soporte)"); ?></strong>. Confirmá.</li>
                <li>Guardá los datos y tocá <strong>Probar conexión con ARCA</strong>. Si da bien, ya podés facturar desde cada venta.</li>
              </ol>
            </div>
          </div>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php"; ?>
