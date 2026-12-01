<?php
// Solo desde la consola: nunca desde el navegador.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Crea la empresa de demo "Gamer Store Demo" con datos ficticios para mostrar en vivo.
// Uso (desde la carpeta del proyecto):
//      php database/seeds/crear_demo.php           (crea)
//      php database/seeds/crear_demo.php --borrar  (elimina la empresa demo y todo lo suyo)
// Para regenerarla con fechas actualizadas: primero --borrar, después crear.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli("127.0.0.1", "root", "", "abmventas");
$db->set_charset("utf8mb4");

const RAZON = "Gamer Store Demo";
const USUARIO = "demo";
const CLAVE = "DemoLive26";

$existente = $db->query("SELECT idempresa FROM empresas WHERE razon_social = '" . RAZON . "'")->fetch_assoc();

if (in_array("--borrar", $argv)) {
    if (!$existente) { echo "No existe la empresa demo.\n"; exit; }
    $e = intval($existente["idempresa"]);
    $db->begin_transaction();
    $db->query("DELETE FROM pagos_mercadopago WHERE fk_idempresa = $e");
    $db->query("DELETE FROM detalle_venta WHERE fk_idventa IN (SELECT idventa FROM ventas WHERE fk_idempresa = $e)");
    $db->query("DELETE FROM ventas WHERE fk_idempresa = $e");
    $db->query("DELETE FROM movimientos_stock WHERE fk_idempresa = $e");
    $db->query("DELETE FROM productos WHERE fk_idempresa = $e");
    $db->query("DELETE FROM tipo_productos WHERE fk_idempresa = $e");
    $db->query("DELETE FROM clientes WHERE fk_idempresa = $e");
    $db->query("DELETE FROM suscripciones WHERE fk_idempresa = $e");
    $db->query("DELETE FROM usuarios WHERE fk_idempresa = $e");
    $db->query("DELETE FROM empresas WHERE idempresa = $e");
    $db->commit();
    echo "Empresa demo $e eliminada.\n";
    exit;
}

if ($existente) { echo "La empresa demo ya existe (id {$existente['idempresa']}). Borrala primero con --borrar.\n"; exit(1); }
if ($db->query("SELECT 1 FROM usuarios WHERE usuario = '" . USUARIO . "'")->fetch_row()) { echo "El usuario '" . USUARIO . "' ya existe en otra empresa.\n"; exit(1); }

mt_srand(2026); // datos reproducibles
$db->begin_transaction();

$db->query("INSERT INTO empresas (razon_social, cuit, domicilio) VALUES ('" . RAZON . "', '30-00000000-0', 'Av. Siempreviva 742, CABA')");
$e = $db->insert_id;

$hash = $db->real_escape_string(password_hash(CLAVE, PASSWORD_DEFAULT));
$db->query("INSERT INTO usuarios (fk_idempresa, usuario, clave, nombre, apellido, correo, rol) VALUES ($e, '" . USUARIO . "', '$hash', 'Demo', 'Admin', 'demo@example.com', 'administrador')");
$idAdmin = $db->insert_id;
$hash2 = $db->real_escape_string(password_hash(CLAVE, PASSWORD_DEFAULT));
$db->query("INSERT INTO usuarios (fk_idempresa, usuario, clave, nombre, apellido, correo, rol) VALUES ($e, 'demo_vendedor', '$hash2', 'Lucía', 'Vendedora', 'vendedor@example.com', 'vendedor')");

$db->query("INSERT INTO suscripciones (fk_idempresa, fk_idplan) SELECT $e, idplan FROM planes WHERE nombre = 'Profesional'");

// Tipos y productos: [nombre, sku, tipo, precio, costo, stock, stock_minimo, popularidad]
$tipos = [];
foreach (["Periféricos", "Audio", "Monitores", "Sillas", "Accesorios"] as $t) {
    $db->query("INSERT INTO tipo_productos (fk_idempresa, nombre) VALUES ($e, '$t')");
    $tipos[$t] = $db->insert_id;
}
$catalogo = [
    ["Mouse Gamer RGB 12000 DPI", "MOU-RGB-01", "Periféricos", 28500, 15200, 42, 10, 9],
    ["Teclado Mecánico Switch Red", "TEC-MEC-RED", "Periféricos", 64900, 38000, 18, 5, 7],
    ["Teclado Membrana Retroiluminado", "TEC-MEM-01", "Periféricos", 21900, 11500, 25, 8, 5],
    ["Mousepad XL 90x40", "PAD-XL-01", "Accesorios", 12500, 5200, 60, 15, 8],
    ["Auriculares 7.1 USB", "AUR-71-USB", "Audio", 45900, 26000, 14, 5, 7],
    ["Auriculares Inalámbricos Pro", "AUR-WL-PRO", "Audio", 98900, 61000, 3, 4, 3],
    ["Micrófono Condensador USB", "MIC-USB-01", "Audio", 52500, 30500, 9, 3, 4],
    ["Monitor 24\" 144Hz", "MON-24-144", "Monitores", 289000, 205000, 6, 2, 3],
    ["Monitor 27\" 165Hz QHD", "MON-27-165", "Monitores", 459000, 338000, 2, 3, 2],
    ["Silla Gamer Ergonómica", "SIL-ERG-01", "Sillas", 239000, 158000, 5, 2, 2],
    ["Joystick Inalámbrico PC/PS", "JOY-WL-01", "Periféricos", 38900, 21000, 21, 6, 6],
    ["Webcam Full HD", "WEB-FHD-01", "Accesorios", 34900, 19800, 11, 4, 4],
    ["Hub USB-C 7 en 1", "HUB-USBC-7", "Accesorios", 26500, 12900, 30, 8, 5],
    ["Soporte para Auriculares RGB", "SOP-AUR-RGB", "Accesorios", 15900, 6800, 1, 5, 4],
];
$productos = [];
$stmt = $db->prepare("INSERT INTO productos (fk_idempresa, nombre, sku, fk_idtipoproducto, cantidad, stock_minimo, precio, costo, descripcion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
foreach ($catalogo as [$nombre, $sku, $tipo, $precio, $costo, $stock, $min, $pop]) {
    $desc = "Producto de demostración.";
    $stmt->bind_param("issiiidds", $e, $nombre, $sku, $tipos[$tipo], $stock, $min, $precio, $costo, $desc);
    $stmt->execute();
    $productos[] = ["id" => $db->insert_id, "nombre" => $nombre, "precio" => $precio, "costo" => $costo, "pop" => $pop, "stock" => $stock];
}

// Clientes ficticios (correos en example.com, dominio reservado que no pertenece a nadie)
$nombres = ["Martina López", "Tomás Fernández", "Valentina Gómez", "Santiago Díaz", "Camila Romero", "Mateo Sosa",
    "Julieta Álvarez", "Benjamín Ruiz", "Sofía Torres", "Joaquín Castro", "Micaela Herrera", "Franco Medina",
    "Agustina Rojas", "Nicolás Vega", "Florencia Molina", "Lautaro Suárez"];
$clientes = [];
$stmt = $db->prepare("INSERT INTO clientes (fk_idempresa, nombre, correo, telefono, fk_idprovincia) VALUES (?, ?, ?, ?, ?)");
foreach ($nombres as $i => $n) {
    $correo = strtolower(str_replace([" ", "á", "é", "í", "ó", "ú"], [".", "a", "e", "i", "o", "u"], $n)) . "@example.com";
    $tel = "11" . str_pad((string)mt_rand(40000000, 69999999), 8, "0");
    $prov = [1, 2, 2, 1, 12, 21][$i % 6];
    $stmt->bind_param("isssi", $e, $n, $correo, $tel, $prov);
    $stmt->execute();
    $clientes[] = $db->insert_id;
}

// Elige un producto ponderado por popularidad
$pesos = array_column($productos, "pop");
function elegirProducto($productos, $pesos) {
    $r = mt_rand(1, array_sum($pesos));
    foreach ($productos as $i => $p) { $r -= $pesos[$i]; if ($r <= 0) return $p; }
    return $productos[0];
}

// Ventas: ene-2025 a hoy, con crecimiento mes a mes
$hoy = new DateTime();
$inicio = new DateTime("2025-01-01");
$stmtV = $db->prepare("INSERT INTO ventas (fk_idempresa, fk_idcliente, canal, id_externo, fecha, total, comision_pago, costo_envio, impuestos) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmtD = $db->prepare("INSERT INTO detalle_venta (fk_idventa, fk_idproducto, cantidad, precio_unitario, costo_unitario, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
$stmtP = $db->prepare("INSERT INTO pagos_mercadopago (fk_idempresa, fk_idventa, preference_id, mp_payment_id, estado, monto, fecha_creacion, fecha_actualizacion) VALUES (?, ?, ?, ?, 'aprobado', ?, ?, ?)");
$idPedidoWoo = 1040;
$totalVentas = 0;
$ventasRecientes = [];

for ($mes = clone $inicio, $n = 0; $mes <= $hoy; $mes->modify("+1 month"), $n++) {
    $diasMes = (int)$mes->format("t");
    $esMesActual = $mes->format("Y-m") === $hoy->format("Y-m");
    $ultimoDia = $esMesActual ? (int)$hoy->format("j") : $diasMes;
    $cantidad = (int)round((12 + $n * 2.1 + mt_rand(-3, 4)) * ($esMesActual ? 1.35 : 1));
    if ($mes->format("m") === "12") $cantidad = (int)round($cantidad * 1.5); // fiestas

    for ($k = 0; $k < $cantidad; $k++) {
        $fecha = sprintf("%s-%02d %02d:%02d:00", $mes->format("Y-m"), mt_rand(1, $ultimoDia), mt_rand(9, 21), mt_rand(0, 59));
        if ($esMesActual && $fecha > $hoy->format("Y-m-d H:i:s")) $fecha = (clone $hoy)->modify("-" . mt_rand(1, 8) . " hours")->format("Y-m-d H:i:s");
        $cliente = $clientes[array_rand($clientes)];
        $esWoo = mt_rand(1, 100) <= 40;
        $canal = $esWoo ? "woocommerce" : "manual";
        $idExterno = $esWoo ? (string)($idPedidoWoo++) : null;

        $lineas = [];
        $usados = [];
        $nLineas = mt_rand(1, 100) <= 65 ? 1 : (mt_rand(1, 100) <= 75 ? 2 : 3);
        while (count($lineas) < $nLineas) {
            $p = elegirProducto($productos, $pesos);
            if (isset($usados[$p["id"]])) continue;
            $usados[$p["id"]] = true;
            $cant = $p["precio"] < 40000 && mt_rand(1, 100) <= 25 ? 2 : 1;
            $lineas[] = [$p, $cant];
        }
        $total = 0;
        foreach ($lineas as [$p, $cant]) $total += $p["precio"] * $cant;

        $pagaConMp = $esWoo || mt_rand(1, 100) <= 45;
        $comision = $pagaConMp ? round($total * 0.0629, 2) : 0.0;
        $envio = $esWoo ? (float)[0, 4500, 6200, 8900][mt_rand(0, 3)] : 0.0;
        $impuestos = round($total * (mt_rand(1, 100) <= 50 ? 0.03 : 0.0), 2);

        $stmtV->bind_param("iisssdddd", $e, $cliente, $canal, $idExterno, $fecha, $total, $comision, $envio, $impuestos);
        $stmtV->execute();
        $idVenta = $db->insert_id;
        foreach ($lineas as [$p, $cant]) {
            $sub = $p["precio"] * $cant;
            $stmtD->bind_param("iiiddd", $idVenta, $p["id"], $cant, $p["precio"], $p["costo"], $sub);
            $stmtD->execute();
        }
        if ($pagaConMp) {
            $pref = "DEMO-PREF-$idVenta";
            $pay = (string)(90000000000 + $idVenta);
            $stmtP->bind_param("iissdss", $e, $idVenta, $pref, $pay, $total, $fecha, $fecha);
            $stmtP->execute();
        }
        $totalVentas++;
        if ($esMesActual || $mes->format("Y-m") === (clone $hoy)->modify("-1 month")->format("Y-m")) $ventasRecientes[] = $idVenta;
    }
}

// Dos ventas anuladas recientes, con motivo
shuffle($ventasRecientes);
$motivos = ["El cliente se arrepintió de la compra", "Producto con falla, se devolvió el dinero"];
foreach (array_slice($ventasRecientes, 0, 2) as $i => $idV) {
    $m = $db->real_escape_string($motivos[$i]);
    $db->query("UPDATE ventas SET estado = 'anulada', fecha_anulacion = fecha + INTERVAL 1 DAY, fk_idusuario_anulacion = $idAdmin, motivo_anulacion = '$m' WHERE idventa = $idV");
}

// Movimientos de stock de ejemplo (reposiciones recientes)
foreach (array_slice($productos, 0, 6) as $i => $p) {
    $entrada = [20, 10, 15, 30, 8, 5][$i];
    $anterior = max(0, $p["stock"] - $entrada);
    $fecha = (clone $hoy)->modify("-" . (3 + $i * 2) . " days")->format("Y-m-d 10:15:00");
    $db->query("INSERT INTO movimientos_stock (fk_idempresa, fk_idproducto, fk_idusuario, tipo, cantidad, cantidad_anterior, cantidad_nueva, motivo, fecha)
                VALUES ($e, {$p['id']}, $idAdmin, 'entrada', $entrada, $anterior, {$p['stock']}, 'Reposición de proveedor', '$fecha')");
}

$db->commit();
echo "Empresa demo creada: id $e, $totalVentas ventas, " . count($productos) . " productos, " . count($clientes) . " clientes.\n";
echo "Login: " . USUARIO . " / " . CLAVE . "  (vendedor: demo_vendedor / " . CLAVE . ")\n";
