
      <!-- Footer -->
      <footer class="sticky-footer bg-white">
        <div class="container my-auto">
          <div class="copyright text-center my-auto">
            <span><a href="https://depcsuite.com" target="_blank">Patrocinado por JeremyOwt</a></span>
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
  </form>
  <!-- Logout Modal-->
  <form action="" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo e(obtenerCsrfToken()); ?>">
    <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="exampleModalLabel">Desea salir del sistema?</h5>
            <button class="close" type="button" data-dismiss="modal" aria-label="Close">
              <span aria-hidden="true">×</span>
            </button>
          </div>
          <div class="modal-body">Hacer clic en "Cerrar sesión" si deseas finalizar tu sesión actual.</div>
          <div class="modal-footer">
            <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary" name="btnCerrar">Cerrar sesión</button>
          </div>
        </div>
      </div>
    </div>
  </form>
  <script>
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