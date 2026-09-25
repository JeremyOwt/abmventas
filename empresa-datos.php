<?php
include_once "app/Core/config.php";
requerirRol(["administrador"]);
include_once "app/Modelos/empresa.php";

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
    if ($error) {
        $msg = $error;
        // Se re-muestra lo que escribió el usuario, no lo guardado.
        $empresa["razon_social"] = $_POST["txtRazonSocial"] ?? "";
        $empresa["cuit"] = $_POST["txtCuit"] ?? "";
        $empresa["domicilio"] = $_POST["txtDomicilio"] ?? "";
    } else {
        if (Empresa::actualizarDatos($datos)) {
            setFlash("Datos del negocio guardados. Ya salen así en los comprobantes.");
        } else {
            setFlash("No se pudieron guardar los datos. Intentá de nuevo.", "danger");
        }
        header("Location: empresa-datos.php");
        exit;
    }
}

include_once "header.php";
?>
        <!-- Begin Page Content -->
        <div class="container-fluid">
          <form method="POST" action="" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">

          <h1 class="h3 mb-2 text-gray-800">Datos del negocio</h1>
          <p class="mb-4 text-gray-600">Estos datos aparecen en el encabezado de los comprobantes PDF que emitís.</p>

          <?php if (isset($msg)): ?>
          <div class="alert alert-danger" role="alert"><?php echo e($msg); ?></div>
          <?php endif; ?>

          <div class="row">
            <div class="col-lg-8">
              <div class="card shadow mb-4">
                <div class="card-body">
                  <div class="form-group">
                    <label for="txtRazonSocial">Razón social o nombre del negocio:</label>
                    <input type="text" class="form-control" name="txtRazonSocial" id="txtRazonSocial" maxlength="150" required value="<?php echo e($empresa["razon_social"]); ?>">
                  </div>
                  <div class="form-group">
                    <label for="txtCuit">CUIT:</label>
                    <input type="text" class="form-control" name="txtCuit" id="txtCuit" maxlength="13" placeholder="20-12345678-9" value="<?php echo e($empresa["cuit"]); ?>">
                    <small class="text-muted">Opcional. Con o sin guiones.</small>
                  </div>
                  <div class="form-group">
                    <label for="txtDomicilio">Domicilio:</label>
                    <input type="text" class="form-control" name="txtDomicilio" id="txtDomicilio" maxlength="255" value="<?php echo e($empresa["domicilio"]); ?>">
                    <small class="text-muted">Opcional.</small>
                  </div>
                  <button type="submit" class="btn btn-success" name="btnGuardar">Guardar</button>
                </div>
              </div>
            </div>
          </div>
          </form>

        </div>
        <!-- /.container-fluid -->

      </div>
      <!-- End of Main Content -->
<?php include_once "footer.php"; ?>
