<?php
// Encabezado de las páginas públicas (sin sesión): bienvenida, legales, arrepentimiento.
// Antes de incluirlo: $pg (título) y opcionalmente $pgDescripcion.
require_once __DIR__ . "/app/Core/config.php";
$haySesion = !empty($_SESSION["nombre"]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#2f54eb">
  <title><?php echo e($pg); ?></title>
  <meta name="description" content="<?php echo e($pgDescripcion ?? "Sistema de ventas, stock y factura electrónica ARCA para pymes argentinas."); ?>">
  <script src="js/tema.js"></script>
  <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="css/sb-admin-2.min.css" rel="stylesheet">
  <link href="css/tema.css" rel="stylesheet">
  <link href="css/publico.css" rel="stylesheet">
</head>
<body class="sv-publico">
  <a href="#principal" class="sr-only sr-only-focusable">Saltar al contenido</a>
  <header class="sv-pub-barra">
    <div class="sv-pub-contenedor d-flex align-items-center">
      <a class="sv-marca p-0" href="bienvenida.php"><span class="sv-logo" aria-hidden="true">SV</span><strong>Sistema de Ventas</strong></a>
      <nav class="sv-pub-nav ml-auto d-flex align-items-center" aria-label="Principal">
        <a class="d-none d-md-inline" href="bienvenida.php#funciones">Funciones</a>
        <a class="d-none d-md-inline" href="bienvenida.php#precios">Precios</a>
        <button type="button" class="sv-boton-icono sv-tema" data-sv-tema aria-pressed="false" title="Cambiar a modo oscuro"><i class="fas fa-moon" aria-hidden="true"></i><i class="fas fa-sun" aria-hidden="true"></i><span class="sr-only">Modo oscuro</span></button>
        <?php if ($haySesion): ?>
        <a class="btn btn-primary" href="index.php">Ir al sistema</a>
        <?php else: ?>
        <a href="login.php">Ingresar</a>
        <a class="btn btn-primary" href="registrar.php">Empezar gratis</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>
  <main id="principal">
