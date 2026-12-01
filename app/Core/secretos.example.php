<?php
// Molde de configuración por instalación. Copiar como secretos.php (que NO se versiona) y
// completar. En Docker/Render se pueden dejar vacíos y definir variables de entorno con estos
// mismos nombres — las variables de entorno tienen prioridad sobre este archivo.
return [
    "APP_DEBUG" => false, // true solo en desarrollo: muestra errores de PHP en pantalla

    "DB_HOST" => "127.0.0.1",
    "DB_PORT" => "3306",
    "DB_USER" => "root",
    "DB_PASS" => "",
    "DB_NAME" => "abmventas",

    // URLs públicas (accesibles desde internet, no localhost) de los webhooks.
    "MP_WEBHOOK_URL" => "",
    "WOOCOMMERCE_WEBHOOK_URL" => "",

    // 64 caracteres hex (AES-256). Generar con: php -r "echo bin2hex(random_bytes(32));"
    // Si se pierde o se cambia, hay que volver a cargar todas las credenciales de integraciones.
    "APP_ENCRYPTION_KEY" => "",

    // Correo de soporte para pedidos de cambio de plan (vacío = no se muestra el botón).
    "SOPORTE_EMAIL" => "",

    // Rangos CIDR de proxies de confianza, separados por coma, además de las redes privadas
    // (que ya se confían solas — así llega el balanceador de Render). Solo hace falta si se pone
    // otro proxy público adelante, por ejemplo Cloudflare. Ver ipCliente() en config.php.
    "TRUSTED_PROXIES" => "",

    // URL pública del sistema, sin barra final. En XAMPP: "http://localhost/sistema_ventas".
    // Se usa para los links que van por mail (recuperar contraseña).
    "APP_URL" => "http://localhost/sistema_ventas",

    // Envío de mails. MAIL_PROVIDER: "brevo", "resend" o "log" (no envía: escribe el mail en el
    // log de PHP, útil en desarrollo). MAIL_FROM tiene que ser una dirección de un dominio
    // verificado en el proveedor (ej. no-responder@midominio.com.ar).
    "MAIL_PROVIDER" => "log",
    "MAIL_API_KEY" => "",
    "MAIL_FROM" => "",
    "MAIL_FROM_NAME" => "Sistema de Ventas",

    // Cobro de los planes (suscripciones) a TU cuenta de Mercado Pago, la de la plataforma: no
    // la de cada negocio. Access token de producción de tu aplicación en el panel de
    // desarrolladores de Mercado Pago. El secret es la "clave secreta" de la sección Webhooks
    // (opcional pero recomendado: valida que las notificaciones vengan de Mercado Pago).
    "MP_PLATAFORMA_ACCESS_TOKEN" => "",
    "MP_PLATAFORMA_WEBHOOK_SECRET" => "",

    // Facturación electrónica ARCA (ver DEPLOY.md, sección ARCA).
    // ARCA_ENTORNO: "homologacion" para pruebas, "produccion" para facturar de verdad.
    // ARCA_CUIT: tu CUIT (el titular del certificado, al que los negocios delegan la facturación).
    // ARCA_CERT y ARCA_KEY: ruta al archivo .crt y .key, o su contenido PEM completo.
    // La clave privada nunca se sube a git.
    "ARCA_ENTORNO" => "homologacion",
    "ARCA_CUIT" => "",
    "ARCA_CERT" => "",
    "ARCA_KEY" => "",

    // Quién presta el servicio: aparece en Términos, Privacidad y el botón de arrepentimiento
    // (Ley 24.240 y Ley 25.326 exigen identificar al proveedor).
    "LEGAL_TITULAR" => "",      // tu nombre y apellido o razón social
    "LEGAL_CUIT" => "",
    "LEGAL_DOMICILIO" => "",    // domicilio legal (calle, número, localidad, provincia)
];
