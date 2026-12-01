<?php
require_once __DIR__ . "/app/Core/legal.php";
$pg = "Términos y condiciones · Sistema de Ventas";
include __DIR__ . "/publico-header.php";
?>
<article class="sv-legal">
  <h1>Términos y condiciones</h1>
  <p class="sv-vigencia">Vigentes desde el <?php echo e(LEGAL_VIGENCIA); ?>.</p>

  <p>Estos términos regulan el uso de Sistema de Ventas (el "Servicio"), un sistema en línea para que comercios y pymes
    registren ventas, controlen su stock, cobren y emitan facturas electrónicas. El Servicio lo presta <?php echo legalIdentificacion(); ?>
    (en adelante, "nosotros"). Al crear una cuenta aceptás estos términos y la <a href="privacidad.php">Política de privacidad</a>.</p>

  <h2>1. La cuenta</h2>
  <ul>
    <li>Para usar el Servicio tenés que ser mayor de 18 años y cargar datos verdaderos.</li>
    <li>Quien crea la cuenta queda como administrador del negocio y puede sumar otros usuarios. Cada usuario es responsable de cuidar su contraseña; lo que se haga con un usuario se considera hecho por el negocio.</li>
    <li>Si sospechás que alguien entró a tu cuenta, cambiá la contraseña y avisanos enseguida.</li>
  </ul>

  <h2>2. Planes, precios y cobro</h2>
  <ul>
    <li>El plan Básico es gratuito, con los límites publicados en la página de precios. Los planes pagos se cobran por mes, por adelantado, con débito automático de Mercado Pago.</li>
    <li>Los precios están en pesos argentinos y son finales. Si cambiamos un precio, te avisamos por correo con al menos 30 días de anticipación; si no estás de acuerdo podés darte de baja sin costo antes de que rija.</li>
    <li>Si un cobro no se puede hacer, el plan pago sigue activo hasta el final del período ya pagado y después la cuenta pasa al plan Básico. No se borra ningún dato.</li>
  </ul>

  <h2>3. Baja y arrepentimiento</h2>
  <ul>
    <li>Podés cancelar tu plan cuando quieras desde <em>Mi plan</em>, con un solo paso. El plan sigue hasta la fecha ya pagada y no se vuelve a cobrar.</li>
    <li>Si contrataste un plan pago, tenés 10 días corridos desde la contratación para arrepentirte sin dar explicaciones (art. 34 de la Ley 24.240 y art. 1110 del Código Civil y Comercial). Usá el <a href="arrepentimiento.php">Botón de arrepentimiento</a>: te damos un código de trámite dentro de las 24 horas y te devolvemos lo cobrado por el mismo medio de pago.</li>
  </ul>

  <h2>4. Factura electrónica</h2>
  <ul>
    <li>Las facturas se emiten ante ARCA con el CUIT y el punto de venta de tu negocio. Para eso tenés que autorizarnos desde tu clave fiscal, como se explica en <em>Datos del negocio</em>. Podés quitar esa autorización cuando quieras.</li>
    <li>Sos responsable de que los datos fiscales cargados (tu condición frente al IVA, la de tus clientes, las alícuotas de tus productos) sean correctos. El Servicio calcula los importes y arma el comprobante según esos datos, pero no reemplaza el asesoramiento de tu contador.</li>
    <li>Si ARCA no está disponible, la factura queda pendiente y se puede reintentar. No respondemos por demoras o rechazos que dependan de ARCA.</li>
  </ul>

  <h2>5. Uso permitido</h2>
  <p>No se puede usar el Servicio para actividades ilegales, para cargar datos de terceros sin derecho a hacerlo, para intentar acceder a cuentas ajenas, para sobrecargar o atacar el sistema, ni para revender el acceso sin acuerdo previo. Podemos suspender una cuenta que incumpla esto, avisando antes salvo que haya un riesgo urgente.</p>

  <h2>6. Tus datos</h2>
  <ul>
    <li>Los datos que cargás (productos, clientes, ventas, comprobantes) son de tu negocio. Los tratamos solo para prestarte el Servicio, como se explica en la <a href="privacidad.php">Política de privacidad</a>.</li>
    <li>Podés pedirnos una copia de tus datos o que los borremos. Ojo: los comprobantes fiscales hay que conservarlos por el plazo que fija la ley; antes de pedir el borrado, descargalos.</li>
  </ul>

  <h2>7. Disponibilidad</h2>
  <p>Trabajamos para que el Servicio esté disponible todo el tiempo y hacemos copias de seguridad, pero puede haber cortes por mantenimiento o fallas de terceros (hosting, Internet, ARCA, Mercado Pago). Cuando podamos, avisamos los mantenimientos con anticipación.</p>

  <h2>8. Responsabilidad</h2>
  <p>Respondemos por los daños que causemos por no prestar el Servicio como corresponde, en los términos de la ley. No respondemos por decisiones comerciales o impositivas tomadas a partir de los datos que cargaste, ni por fallas de servicios de terceros que no controlamos. Nada de esto limita los derechos que te da la Ley de Defensa del Consumidor.</p>

  <h2>9. Cambios en estos términos</h2>
  <p>Si cambiamos estos términos en algo importante, te avisamos por correo y en el sistema con al menos 15 días de anticipación. Si no estás de acuerdo, podés darte de baja.</p>

  <h2>10. Ley aplicable</h2>
  <p>Se aplican las leyes de la República Argentina. Si sos consumidor, son competentes los tribunales de tu domicilio.</p>

  <div class="sv-aviso mt-4">
    Defensa de las y los Consumidores. Para reclamos ingrese <a href="https://www.argentina.gob.ar/produccion/defensadelconsumidor/formulario" target="_blank" rel="noopener">aquí</a>.
  </div>
</article>
<?php include __DIR__ . "/publico-footer.php"; ?>
