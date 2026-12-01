  </main>
  <footer class="sv-pub-pie">
    <div class="sv-pub-contenedor">
      <div class="d-flex flex-wrap align-items-center" style="gap: 8px 20px">
        <span><strong>Sistema de Ventas</strong> · Hecho en Argentina</span>
        <a href="terminos.php">Términos y condiciones</a>
        <a href="privacidad.php">Política de privacidad</a>
        <?php if (SECRETO_SOPORTE_EMAIL !== ""): ?><a href="mailto:<?php echo e(SECRETO_SOPORTE_EMAIL); ?>">Contacto</a><?php endif; ?>
        <a class="sv-arrepentimiento ml-md-auto" href="arrepentimiento.php">Botón de arrepentimiento</a>
      </div>
      <?php if (SECRETO_LEGAL_TITULAR !== ""): ?>
      <p class="mt-3 mb-0 small">
        <?php echo e(SECRETO_LEGAL_TITULAR); ?><?php echo SECRETO_LEGAL_CUIT !== "" ? " · CUIT " . e(SECRETO_LEGAL_CUIT) : ""; ?><?php echo SECRETO_LEGAL_DOMICILIO !== "" ? " · " . e(SECRETO_LEGAL_DOMICILIO) : ""; ?>
      </p>
      <?php endif; ?>
      <p class="mt-2 mb-0 small">Defensa de las y los Consumidores. Para reclamos ingrese <a href="https://www.argentina.gob.ar/produccion/defensadelconsumidor/formulario" target="_blank" rel="noopener">aquí</a>.</p>
    </div>
  </footer>
</body>
</html>
