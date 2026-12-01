
      <!-- Footer -->
      <footer class="sticky-footer sv-pie">
        <div class="container my-auto">
          <div class="copyright text-center my-auto">
            <span>Sistema de Ventas</span> ·
            <a href="terminos.php">Términos y condiciones</a> ·
            <a href="privacidad.php">Privacidad</a> ·
            <a href="mailto:<?php echo e(SECRETO_SOPORTE_EMAIL); ?>">Soporte</a>
          </div>
        </div>
      </footer>
      <!-- End of Footer -->

    </div>
    <!-- End of Content Wrapper -->

  </div>
  <!-- End of Page Wrapper -->

  <!-- Scroll to Top Button-->
  <a class="scroll-to-top rounded" href="#page-top">
    <i class="fas fa-angle-up"></i>
  </a>
  <!-- Logout Modal-->
  <form action="" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
    <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="exampleModalLabel">¿Cerrar sesión?</h5>
            <button class="close" type="button" data-dismiss="modal" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
          <div class="modal-body">Vas a salir del sistema en este dispositivo.</div>
          <div class="modal-footer">
            <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary" name="btnCerrar">Cerrar sesión</button>
          </div>
        </div>
      </div>
    </div>
  </form>
  <script>
  // Listados: búsqueda, orden y paginación. order: [] respeta el orden que ya trae el servidor.
  if (window.jQuery && jQuery.fn.DataTable) {
    jQuery(".sv-datatable").each(function () {
      var tabla = jQuery(this);
      // En celulares cada fila se muestra como tarjeta: cada celda lleva el título de su columna.
      var titulos = tabla.find("thead th").map(function () { return jQuery(this).text().trim(); }).get();
      tabla.find("tbody tr").each(function () {
        jQuery(this).children("td").each(function (i) { if (titulos[i]) { this.setAttribute("data-label", titulos[i]); } });
      });
      if (tabla.find("tbody tr").length > 0) {
        tabla.DataTable({ pageLength: 25, order: [], autoWidth: false, columnDefs: [{ targets: -1, orderable: false }] });
      }
    });
  }
  // Evita envíos dobles (doble clic en Guardar mientras el servidor todavía está procesando):
  // el segundo envío del mismo formulario se ignora. Se escucha en document para correr después
  // de los onclick="return confirm(...)": si el usuario canceló, el envío ya viene prevenido.
  document.addEventListener("submit", function (e) {
    var formulario = e.target;
    if (e.defaultPrevented) { return; }
    if (formulario.dataset.enviando === "1") { e.preventDefault(); return; }
    formulario.dataset.enviando = "1";
    // Por si la respuesta no navega (ej. descarga de un archivo), se libera al rato.
    setTimeout(function () { delete formulario.dataset.enviando; }, 8000);
  });
  // Al volver con el botón "atrás" el navegador puede restaurar la página tal cual quedó.
  window.addEventListener("pageshow", function () {
    document.querySelectorAll("form[data-enviando]").forEach(function (f) { delete f.dataset.enviando; });
  });
  </script>
</body>

</html>