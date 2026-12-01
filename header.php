<?php
include_once "app/Core/config.php";
requerirLogin();

if (isset($_POST["btnCerrar"])){
  if (!verificarCsrfToken($_POST["csrf_token"] ?? "")) {
    die("Error de seguridad (CSRF).");
  }
  session_destroy();
  header("Location: login.php");
  exit;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#2f54eb">
  <title><?php echo e($pg); ?> · Sistema de Ventas</title>

  <script src="js/tema.js"></script>
  <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="css/sb-admin-2.min.css" rel="stylesheet">
  <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.10.21/css/jquery.dataTables.min.css"/>
  <link href="css/estilos.css" rel="stylesheet" type="text/css">
  <link href="css/tema.css" rel="stylesheet" type="text/css">

  <script src="vendor/jquery/jquery.min.js"></script>
  <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="vendor/jquery-easing/jquery.easing.min.js"></script>
  <script type="text/javascript" src="https://cdn.datatables.net/1.10.21/js/jquery.dataTables.min.js"></script>
  <script src="js/sb-admin-2.min.js"></script>
  <script src="vendor/chart.js/Chart.min.js"></script>
  <script>
    // DataTables en castellano para todas las tablas.
    if (window.jQuery && jQuery.fn.dataTable) {
      jQuery.extend(true, jQuery.fn.dataTable.defaults, { language: {
        search: "Buscar:", lengthMenu: "Mostrar _MENU_", info: "_START_ a _END_ de _TOTAL_",
        infoEmpty: "Sin resultados", infoFiltered: "(de _MAX_ en total)", zeroRecords: "No hay coincidencias",
        emptyTable: "Todavía no hay datos", paginate: { first: "Primera", last: "Última", next: "Siguiente", previous: "Anterior" }
      }});
    }
  </script>
</head>

<body id="page-top">
  <a href="#content" class="sr-only sr-only-focusable">Saltar al contenido</a>

  <div id="wrapper">

    <?php include_once "menu.php";?>

    <div id="content-wrapper" class="d-flex flex-column">

      <div id="content" role="main">

        <nav class="navbar navbar-expand topbar sv-topbar static-top">
          <button type="button" class="sv-boton-icono sv-hamburguesa" data-sv-menu aria-controls="menuLateral" aria-expanded="false" aria-label="Abrir menú">
            <i class="fas fa-bars" aria-hidden="true"></i>
          </button>
          <span class="sv-titulo-pagina"><?php echo e($pg); ?></span>

          <ul class="navbar-nav ml-auto align-items-center">
            <li class="nav-item mr-1">
              <button type="button" class="sv-boton-icono sv-tema" data-sv-tema aria-pressed="false" title="Cambiar a modo oscuro">
                <i class="fas fa-moon" aria-hidden="true"></i><i class="fas fa-sun" aria-hidden="true"></i>
                <span class="sr-only">Modo oscuro</span>
              </button>
            </li>
            <li class="nav-item dropdown no-arrow">
              <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <span class="mr-2 d-none d-lg-inline small"><?php echo e($_SESSION['nombre'] ?? ''); ?></span>
                <span class="sv-avatar" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($_SESSION['nombre'] ?? 'U', 0, 1))); ?></span>
                <span class="sr-only">Menú de usuario</span>
              </a>
              <div class="dropdown-menu dropdown-menu-right animated--grow-in" aria-labelledby="userDropdown">
                <a class="dropdown-item" href="mi-cuenta.php">
                  <i class="fas fa-user fa-sm fa-fw mr-2" aria-hidden="true"></i> Mi cuenta
                </a>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item" href="#" data-toggle="modal" data-target="#logoutModal">
                  <i class="fas fa-sign-out-alt fa-sm fa-fw mr-2" aria-hidden="true"></i> Cerrar sesión
                </a>
              </div>
            </li>
          </ul>
        </nav>

        <?php if (isset($_SESSION['flash'])): $flash = $_SESSION['flash']; unset($_SESSION['flash']); ?>
        <div class="container-fluid">
          <div class="alert alert-<?php echo htmlspecialchars($flash['tipo']); ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($flash['texto']); ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
        </div>
        <?php endif; ?>