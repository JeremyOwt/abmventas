<?php
require_once __DIR__ . "/app/Core/config.php";
require_once __DIR__ . "/app/Modelos/plan.php";

$pg = "Sistema de Ventas · Ventas, stock y factura electrónica para tu negocio";
$pgDescripcion = "Registrá ventas, controlá tu stock y emití factura electrónica ARCA (A, B y C) desde la compu o el celular. Plan gratis para empezar.";

// Los precios salen de la tabla planes: si se cambian ahí, cambian acá.
$planes = [];
try {
    $planes = Plan::obtenerTodos();
} catch (Throwable $e) {
    error_log("bienvenida.php: " . $e->getMessage());
}
function precioPlan($valor) {
    return floatval($valor) > 0 ? "$ " . number_format(floatval($valor), 0, ",", ".") : "Gratis";
}
function limitePlan($valor, $unidad) {
    return $valor === null ? ucfirst($unidad) . " ilimitados" : number_format(intval($valor), 0, ",", ".") . " " . $unidad;
}

include __DIR__ . "/publico-header.php";
?>
  <section class="sv-hero">
    <div class="sv-pub-contenedor">
      <div class="row align-items-center">
        <div class="col-lg-6 mb-5 mb-lg-0">
          <span class="sv-etiqueta sv-aparece"><i class="fas fa-bolt" aria-hidden="true"></i> Hecho para pymes argentinas</span>
          <h1 class="sv-aparece d1">Vendé, controlá tu stock y <span>facturá en un clic</span>.</h1>
          <p class="sv-bajada sv-aparece d2">Todo tu negocio en un solo lugar: ventas, stock, clientes, cobros con Mercado Pago y factura electrónica ARCA. Desde la compu o el celular.</p>
          <div class="d-flex flex-wrap sv-aparece d2" style="gap: 12px">
            <a class="btn btn-primary" href="registrar.php">Crear mi cuenta gratis</a>
            <a class="btn btn-secondary" href="#precios">Ver precios</a>
          </div>
          <div class="sv-hero-notas">
            <span><i class="fas fa-check" aria-hidden="true"></i>Plan gratis para siempre</span>
            <span><i class="fas fa-check" aria-hidden="true"></i>Sin tarjeta</span>
            <span><i class="fas fa-check" aria-hidden="true"></i>Cancelás cuando quieras</span>
          </div>
        </div>
        <div class="col-lg-6">
          <div class="sv-preview sv-aparece d1" aria-hidden="true">
            <div class="sv-preview-barra"><span></span><span></span><span></span></div>
            <div class="sv-preview-cuerpo">
              <div class="sv-kpis">
                <div class="sv-kpi"><small>Ventas del mes</small><strong>$ 1.284.300</strong><br><em>▲ 12%</em></div>
                <div class="sv-kpi"><small>Ganancia</small><strong>$ 418.900</strong><br><em>▲ 8%</em></div>
                <div class="sv-kpi"><small>Sin stock</small><strong>3</strong><br><em style="color:var(--sv-warning)">a reponer</em></div>
              </div>
              <div class="sv-barras"><div style="height:35%"></div><div style="height:50%"></div><div style="height:42%"></div><div style="height:64%"></div><div style="height:58%"></div><div style="height:76%"></div><div class="alta" style="height:92%"></div></div>
              <div class="sv-fila-venta"><span>Martillo x2, Tornillos x100</span><span><strong>$ 26.400</strong><span class="badge badge-success">Factura B</span></span></div>
              <div class="sv-fila-venta"><span>Pintura látex 20 L</span><span><strong>$ 71.900</strong><span class="badge badge-primary">Mercado Pago</span></span></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="sv-seccion-pub alterna" id="funciones">
    <div class="sv-pub-contenedor">
      <h2>Lo que necesitás para el día a día</h2>
      <p class="sv-sub">Sin instalar nada. Lo usás desde el navegador y tus datos quedan guardados en la nube.</p>
      <div class="sv-funciones">
        <div class="sv-funcion"><i class="fas fa-file-invoice" aria-hidden="true"></i><h3>Factura electrónica ARCA</h3><p>Facturas A, B y C con CAE y QR. El sistema elige la letra según tu condición y la del cliente. Notas de crédito incluidas.</p></div>
        <div class="sv-funcion"><i class="fas fa-cash-register" aria-hidden="true"></i><h3>Ventas rápidas</h3><p>Cargá una venta con varios productos en segundos. El stock se descuenta solo y si anulás, se repone.</p></div>
        <div class="sv-funcion"><i class="fas fa-boxes" aria-hidden="true"></i><h3>Stock bajo control</h3><p>Stock mínimo por producto, aviso cuando hay que reponer e historial de cada movimiento.</p></div>
        <div class="sv-funcion"><i class="fas fa-money-bill-wave" aria-hidden="true"></i><h3>Cobros con Mercado Pago</h3><p>Generá el link de pago de una venta y mandáselo a tu cliente. Las ventas de tu tienda WooCommerce entran solas.</p></div>
        <div class="sv-funcion"><i class="fas fa-chart-line" aria-hidden="true"></i><h3>Ganancia real</h3><p>No solo cuánto vendiste: cuánto ganaste después del costo, las comisiones, el envío y los impuestos.</p></div>
        <div class="sv-funcion"><i class="fas fa-users" aria-hidden="true"></i><h3>Tu equipo</h3><p>Sumá vendedores con su propio usuario. Solo los administradores ven costos, anulan ventas y cambian la configuración.</p></div>
      </div>
    </div>
  </section>

  <section class="sv-seccion-pub" id="precios">
    <div class="sv-pub-contenedor">
      <h2>Precios simples, en pesos</h2>
      <p class="sv-sub">Empezá gratis y pasate de plan cuando lo necesites. Todos los planes incluyen todas las funciones.</p>
      <div class="sv-precios">
        <?php foreach ($planes as $i => $plan): $destacado = $plan["nombre"] === "Profesional"; ?>
        <div class="sv-plan<?php echo $destacado ? " destacado" : ""; ?>">
          <?php if ($destacado): ?><span class="sv-insignia">El más elegido</span><?php endif; ?>
          <h3><?php echo e($plan["nombre"] === "Basico" ? "Básico" : $plan["nombre"]); ?></h3>
          <div class="sv-precio"><?php echo e(precioPlan($plan["precio_mensual"])); ?><?php if (floatval($plan["precio_mensual"]) > 0): ?> <small>/ mes</small><?php endif; ?></div>
          <div class="sv-plan-nota"><?php echo floatval($plan["precio_mensual"]) > 0 ? "Precio final. Débito automático de Mercado Pago." : "Para siempre. Sin tarjeta."; ?></div>
          <ul>
            <li><i class="fas fa-check" aria-hidden="true"></i><span><?php echo e(limitePlan($plan["limite_ventas_mes"], "ventas por mes")); ?></span></li>
            <li><i class="fas fa-check" aria-hidden="true"></i><span><?php echo e(limitePlan($plan["limite_productos"], "productos")); ?></span></li>
            <li><i class="fas fa-check" aria-hidden="true"></i><span><?php echo e(limitePlan($plan["limite_usuarios"], "usuarios")); ?></span></li>
            <li><i class="fas fa-check" aria-hidden="true"></i><span>Factura electrónica ARCA</span></li>
            <li><i class="fas fa-check" aria-hidden="true"></i><span>Mercado Pago y WooCommerce</span></li>
          </ul>
          <a class="btn <?php echo $destacado ? "btn-primary" : "btn-secondary"; ?> btn-block" href="registrar.php"><?php echo floatval($plan["precio_mensual"]) > 0 ? "Empezar gratis y pasarme después" : "Crear mi cuenta gratis"; ?></a>
        </div>
        <?php endforeach; ?>
      </div>
      <p class="sv-precios-nota">Los planes pagos se contratan desde el sistema, en "Mi plan". Podés cancelar cuando quieras: el plan sigue hasta la fecha pagada y después pasás al Básico sin perder datos.</p>
    </div>
  </section>

  <section class="sv-seccion-pub alterna">
    <div class="sv-pub-contenedor sv-faq" style="max-width: 820px">
      <h2>Preguntas frecuentes</h2>
      <p class="sv-sub">Si te queda alguna duda, escribinos.</p>
      <details><summary>¿Necesito instalar algo?</summary><p>No. Entrás desde el navegador de la compu, la tablet o el celular. Funciona con modo claro y oscuro.</p></details>
      <details><summary>¿Cómo conecto la factura electrónica?</summary><p>Una sola vez, desde tu clave fiscal: creás un punto de venta "Web Services" en ARCA y nos autorizás a facturar en tu nombre. En el sistema tenés los pasos explicados. Las facturas salen con tu CUIT.</p></details>
      <details><summary>Soy monotributista, ¿me sirve?</summary><p>Sí. Si sos monotributista el sistema emite Factura C; si sos Responsable Inscripto, A o B según el cliente.</p></details>
      <details><summary>¿Qué pasa si llego al límite del plan Básico?</summary><p>No perdés nada: el sistema te avisa y no deja cargar más ventas ese mes hasta que pases a un plan pago o empiece el mes siguiente.</p></details>
      <details><summary>¿Puedo cancelar cuando quiera?</summary><p>Sí, desde "Mi plan", con un solo paso. Y si contrataste un plan pago, tenés 10 días para arrepentirte y te devolvemos lo cobrado.</p></details>
      <details><summary>¿Mis datos están seguros?</summary><p>Cada negocio ve solo sus datos, las contraseñas se guardan cifradas y la conexión es segura. No vendemos ni compartimos tus datos. Más detalles en la <a href="privacidad.php">Política de privacidad</a>.</p></details>
    </div>
  </section>

  <section class="sv-seccion-pub">
    <div class="sv-pub-contenedor">
      <div class="sv-cta">
        <h2>Empezá hoy, gratis</h2>
        <p>Creás tu cuenta en un minuto y cargás tu primera venta enseguida.</p>
        <a class="btn btn-light" href="registrar.php">Crear mi cuenta gratis</a>
      </div>
    </div>
  </section>
<?php include __DIR__ . "/publico-footer.php"; ?>
