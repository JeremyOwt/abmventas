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
];
