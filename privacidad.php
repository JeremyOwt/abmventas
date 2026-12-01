<?php
require_once __DIR__ . "/app/Core/legal.php";
$pg = "Política de privacidad · Sistema de Ventas";
include __DIR__ . "/publico-header.php";
?>
<article class="sv-legal">
  <h1>Política de privacidad</h1>
  <p class="sv-vigencia">Vigente desde el <?php echo e(LEGAL_VIGENCIA); ?>.</p>

  <p>Esta política explica qué datos personales trata Sistema de Ventas, para qué y qué derechos tenés, según la
    Ley 25.326 de Protección de los Datos Personales. El responsable es <?php echo legalIdentificacion(); ?>.</p>

  <h2>1. Qué datos tratamos</h2>
  <ul>
    <li><strong>De tu cuenta:</strong> nombre, apellido, correo y usuario. La contraseña se guarda cifrada con un algoritmo de un solo sentido: nadie puede leerla, ni nosotros.</li>
    <li><strong>De tu negocio:</strong> razón social, CUIT, domicilio, condición frente al IVA, punto de venta y demás datos que cargues para facturar.</li>
    <li><strong>De tus clientes:</strong> los que vos cargues (nombre, CUIT o DNI, correo, teléfono, condición frente al IVA) y sus compras.</li>
    <li><strong>Técnicos:</strong> la dirección IP desde la que entrás (para frenar intentos de acceso indebido) y una cookie de sesión necesaria para mantenerte conectado. Tu preferencia de modo claro u oscuro se guarda solo en tu navegador. No usamos cookies de publicidad ni de seguimiento.</li>
  </ul>

  <h2>2. Para qué los usamos</h2>
  <p>Para prestarte el Servicio: registrar tus ventas y tu stock, emitir tus facturas ante ARCA, cobrar tu plan, mandarte correos necesarios (por ejemplo, para recuperar tu contraseña o avisarte un cambio de precio) y mantener la seguridad del sistema. No vendemos ni alquilamos datos a nadie, y no los usamos para publicidad.</p>

  <h2>3. Los datos de tus clientes</h2>
  <p>Sobre los datos de tus clientes, tu negocio es el responsable y nosotros los tratamos solo por cuenta tuya y según tus indicaciones (art. 25 de la Ley 25.326): no los usamos para otro fin ni se los damos a terceros, salvo a ARCA cuando emitís una factura. Si un cliente tuyo quiere ejercer sus derechos, te vamos a ayudar a responderle.</p>

  <h2>4. Con quién los compartimos</h2>
  <ul>
    <li><strong>ARCA</strong>, al emitir facturas electrónicas (datos del comprobante y del receptor).</li>
    <li><strong>Mercado Pago</strong>, para cobrar tu plan o los cobros que generes a tus clientes.</li>
    <li>Proveedores que necesitamos para funcionar: el servicio de alojamiento y base de datos, y el de envío de correos. Algunos están fuera de la Argentina; en ese caso trabajamos con empresas que se comprometen a proteger los datos con un nivel adecuado.</li>
    <li>Autoridades, solo si una ley o una orden judicial lo exige.</li>
  </ul>

  <h2>5. Cómo los cuidamos</h2>
  <p>Usamos conexiones cifradas (HTTPS), contraseñas cifradas, las credenciales de tus integraciones se guardan cifradas, cada negocio ve solo sus propios datos, y limitamos los intentos de acceso. Hacemos copias de seguridad periódicas.</p>

  <h2>6. Cuánto tiempo los guardamos</h2>
  <p>Mientras tu cuenta exista. Si pedís darla de baja definitiva, borramos los datos dentro de los 30 días, salvo los que una ley nos obligue a conservar. Las copias de seguridad se renuevan solas en ese plazo.</p>

  <h2>7. Tus derechos</h2>
  <p>Podés pedir acceso, rectificación, actualización o supresión de tus datos escribiendo a
    <?php if (SECRETO_SOPORTE_EMAIL !== ""): ?><a href="mailto:<?php echo e(SECRETO_SOPORTE_EMAIL); ?>"><?php echo e(SECRETO_SOPORTE_EMAIL); ?></a><?php else: ?>nuestro correo de soporte<?php endif; ?>.
    Te respondemos dentro de los plazos de la ley (10 días corridos para el acceso y 5 días hábiles para rectificar o suprimir).</p>
  <div class="sv-aviso">
    El titular de los datos personales tiene la facultad de ejercer el derecho de acceso a los mismos en forma gratuita a intervalos no inferiores a seis meses, salvo que se acredite un interés legítimo al efecto conforme lo establecido en el artículo 14, inciso 3 de la Ley Nº 25.326. La AGENCIA DE ACCESO A LA INFORMACIÓN PÚBLICA, en su carácter de Órgano de Control de la Ley Nº 25.326, tiene la atribución de atender las denuncias y reclamos que interpongan quienes resulten afectados en sus derechos por incumplimiento de las normas vigentes en materia de protección de datos personales.
  </div>

  <h2>8. Cambios</h2>
  <p>Si cambiamos esta política en algo importante, te avisamos por correo y en el sistema antes de que rija.</p>
</article>
<?php include __DIR__ . "/publico-footer.php"; ?>
