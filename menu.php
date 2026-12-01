<?php
// Menú lateral. Se incluye desde header.php (ya hay sesión iniciada).
include_once __DIR__ . "/app/Modelos/empresa.php";
include_once __DIR__ . "/app/Modelos/plan.php";

$menuEmpresa = Empresa::obtenerActual();
$menuPlan = Plan::obtenerActual();
$menuPagina = basename($_SERVER["SCRIPT_NAME"] ?? "");
$menuEsNuevaVenta = $menuPagina === "venta-formulario.php" && empty($_GET["id"]);

// Qué entrada del menú queda resaltada según la página actual.
$menuActivo = [
    "index.php" => "inicio",
    "venta-formulario.php" => $menuEsNuevaVenta ? "nueva-venta" : "ventas",
    "venta-listado.php" => "ventas", "factura-afip.php" => "ventas",
    "rentabilidad.php" => "rentabilidad",
    "producto-listado.php" => "productos", "producto-formulario.php" => "productos",
    "tipoproducto-listado.php" => "tipos", "tipoproducto-formulario.php" => "tipos",
    "movimiento-listado.php" => "movimientos",
    "cliente-listado.php" => "clientes", "cliente-formulario.php" => "clientes",
    "usuario-listado.php" => "usuarios", "usuario-formulario.php" => "usuarios",
    "empresa-datos.php" => "negocio", "empresa-plan.php" => "plan", "integraciones.php" => "integraciones",
    "mi-cuenta.php" => "cuenta",
][$menuPagina] ?? "";

function menuLink($clave, $activo, $url, $icono, $texto) {
    $esActivo = $clave === $activo;
    echo '<a class="sv-link' . ($esActivo ? ' activo' : '') . '" href="' . e($url) . '"' . ($esActivo ? ' aria-current="page"' : '') . '>'
        . '<i class="fas ' . e($icono) . '" aria-hidden="true"></i><span>' . e($texto) . '</span></a>';
}

$menuNombre = $menuEmpresa["razon_social"] ?? "Mi negocio";
$menuIniciales = mb_strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N} ]/u', '', $menuNombre), 0, 1) ?: "S");
$palabras = preg_split('/\s+/', trim(preg_replace('/[^\p{L}\p{N} ]/u', '', $menuNombre)));
if (count($palabras) > 1 && $palabras[1] !== "") {
    $menuIniciales .= mb_strtoupper(mb_substr($palabras[1], 0, 1));
}
?>
<div class="sv-fondo-menu" aria-hidden="true"></div>
<nav class="sv-sidebar" id="menuLateral" aria-label="Menú principal">
  <div class="d-flex align-items-start">
    <a class="sv-marca" href="index.php">
      <span class="sv-logo" aria-hidden="true"><?php echo e($menuIniciales); ?></span>
      <span><strong><?php echo e($menuNombre); ?></strong><small>Plan <?php echo e($menuPlan["nombre"] ?? "Básico"); ?></small></span>
    </a>
    <button type="button" class="sv-cerrar-menu" data-sv-cerrar-menu aria-label="Cerrar menú"><i class="fas fa-times" aria-hidden="true"></i></button>
  </div>

  <?php menuLink("inicio", $menuActivo, "index.php", "fa-home", "Inicio"); ?>
  <?php menuLink("nueva-venta", $menuActivo, "venta-formulario.php", "fa-cash-register", "Nueva venta"); ?>

  <div class="sv-seccion">Ventas</div>
  <?php menuLink("ventas", $menuActivo, "venta-listado.php", "fa-receipt", "Ventas y facturas"); ?>
  <?php menuLink("clientes", $menuActivo, "cliente-listado.php", "fa-user-friends", "Clientes"); ?>
  <?php if (esAdministrador()): menuLink("rentabilidad", $menuActivo, "rentabilidad.php", "fa-chart-line", "Rentabilidad"); endif; ?>

  <div class="sv-seccion">Stock</div>
  <?php menuLink("productos", $menuActivo, "producto-listado.php", "fa-boxes", "Productos"); ?>
  <?php menuLink("tipos", $menuActivo, "tipoproducto-listado.php", "fa-tags", "Categorías"); ?>
  <?php if (esAdministrador()): menuLink("movimientos", $menuActivo, "movimiento-listado.php", "fa-exchange-alt", "Movimientos de stock"); endif; ?>

  <?php if (esAdministrador()): ?>
  <div class="sv-seccion">Negocio</div>
  <?php menuLink("negocio", $menuActivo, "empresa-datos.php", "fa-store", "Datos y facturación"); ?>
  <?php menuLink("usuarios", $menuActivo, "usuario-listado.php", "fa-users", "Usuarios"); ?>
  <?php menuLink("integraciones", $menuActivo, "integraciones.php", "fa-plug", "Integraciones"); ?>
  <?php menuLink("plan", $menuActivo, "empresa-plan.php", "fa-layer-group", "Mi plan"); ?>
  <?php endif; ?>
</nav>
