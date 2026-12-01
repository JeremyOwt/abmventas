<?php
// Endpoint público: lo llama WooCommerce server-to-server, nunca un usuario logueado.
// No debe incluir header.php ni requerirLogin(). Siempre responde 200 para evitar que
// WooCommerce reintente indefinidamente, incluso si internamente no se pudo procesar.
//
// Alcance actual: solo IMPORTA pedidos (WooCommerce -> nuestro sistema). Todavía no empuja
// stock de vuelta a WooCommerce — ver "De ABM a SaaS", sección de integraciones, para el
// paso siguiente cuando haga falta cerrar el círculo.

define("SIN_SESION", true);
include_once "app/Core/config.php";
include_once "app/Modelos/integracionempresa.php";
include_once "app/Modelos/venta.php";
include_once "app/Modelos/detalleventa.php";
include_once "app/Modelos/producto.php";
include_once "app/Modelos/cliente.php";
include_once "app/Modelos/movimientostock.php";
require_once "app/Servicios/WooCommerceService.php";

header("Content-Type: application/json");

function responder($procesado, $motivo = null) {
    http_response_code(200);
    $body = ["recibido" => true, "procesado" => $procesado];
    if ($motivo !== null) {
        $body["motivo"] = $motivo;
    }
    echo json_encode($body);
    exit;
}

// "?empresa=N" lo carga el admin a mano al crear el webhook en WooCommerce (se lo mostramos en
// Integraciones) — es la única forma que tiene este endpoint sin sesión de saber de qué empresa
// es el pedido, y por lo tanto qué credenciales/webhook secret usar para verificar la firma.
$idEmpresa = intval($_GET["empresa"] ?? 0);
$credenciales = $idEmpresa > 0 ? IntegracionEmpresa::obtenerWooCommerce($idEmpresa) : null;

if (!$credenciales) {
    error_log("Webhook WooCommerce recibido para empresa $idEmpresa pero no tiene credenciales configuradas.");
    responder(false, "WooCommerce no configurado para esta empresa");
}

$cuerpoCrudo = file_get_contents("php://input");
$firmaRecibida = $_SERVER["HTTP_X_WC_WEBHOOK_SIGNATURE"] ?? "";

// WooCommerce manda un "ping" sin pedido real al crear el webhook, para validar la URL — no
// tiene body de pedido, así que no hay nada que firmar/procesar todavía.
if ($cuerpoCrudo === "" || $cuerpoCrudo === null) {
    responder(true, "ping de verificación de WooCommerce");
}

if (!WooCommerceService::verificarFirma($cuerpoCrudo, $firmaRecibida, $credenciales["webhook_secret"] ?? "")) {
    error_log("Webhook WooCommerce con firma inválida para empresa $idEmpresa.");
    responder(false, "firma inválida");
}

$pedido = json_decode($cuerpoCrudo, true);
if (!$pedido || empty($pedido["id"])) {
    responder(false, "payload no reconocido como pedido");
}

// Solo importamos pedidos que ya representan una venta real (pagada / en curso de entrega).
// pending/on-hold/cancelled/failed/refunded se ignoran acá; si después pasan a "processing" o
// "completed", WooCommerce va a mandar un nuevo evento order.updated y se procesan en ese momento.
if (!in_array($pedido["status"] ?? "", ["processing", "completed"], true)) {
    responder(false, "estado del pedido no relevante todavía (" . ($pedido["status"] ?? "?") . ")");
}

$idPedidoExterno = (string) $pedido["id"];

if (Venta::existeVentaExterna($idEmpresa, "woocommerce", $idPedidoExterno)) {
    responder(true, "ya estaba importado");
}

// El fk_idempresa de cada modelo normalmente sale de la sesión (empresaActual()) — acá no hay
// sesión (ver SIN_SESION arriba: $_SESSION es un array común que no se persiste), así que se
// fuerza explícitamente antes de cualquier operación de escritura.
$_SESSION = ["idempresa" => $idEmpresa];

// Se valida y resuelve TODO (líneas por SKU) antes de crear nada — ni el cliente ni la venta —
// para que un pedido rechazado no deje restos a medio crear en la base (un cliente "huérfano"
// sin ninguna venta real, por ejemplo).
$lineas = [];
foreach ($pedido["line_items"] ?? [] as $item) {
    $sku = trim($item["sku"] ?? "");
    if ($sku === "") {
        responder(false, "línea de pedido sin SKU (" . ($item["name"] ?? "?") . ")");
    }
    $producto = (new Producto())->obtenerPorSku($sku);
    if (!$producto) {
        responder(false, "SKU sin vincular a ningún producto propio: $sku");
    }
    $lineas[] = [
        "producto" => $producto,
        "cantidad" => intval($item["quantity"]),
        "precio_unitario" => floatval($item["price"]),
    ];
}
if (empty($lineas)) {
    responder(false, "pedido sin líneas de producto");
}

$total = array_sum(array_map(function($l) { return $l["precio_unitario"] * $l["cantidad"]; }, $lineas));

// Recién acá, con las líneas ya validadas, se busca/crea el cliente.
$correoComprador = trim($pedido["billing"]["email"] ?? "");
$nombreComprador = trim(($pedido["billing"]["first_name"] ?? "") . " " . ($pedido["billing"]["last_name"] ?? ""));
if ($nombreComprador === "") {
    $nombreComprador = $correoComprador !== "" ? $correoComprador : "Cliente WooCommerce #" . $idPedidoExterno;
}

$cliente = $correoComprador !== "" ? (new Cliente())->obtenerPorCorreo($correoComprador) : null;
if (!$cliente) {
    $cliente = new Cliente();
    $cliente->nombre = $nombreComprador;
    $cliente->correo = $correoComprador !== "" ? $correoComprador : null;
    $cliente->telefono = $pedido["billing"]["phone"] ?? null;
    $cliente->cuit = null;
    $cliente->fk_idprovincia = null;
    $cliente->fk_idlocalidad = null;
    $cliente->fecha_nac = null;
    $cliente->insertar();
}

$venta = new Venta();
$venta->fk_idempresa = $idEmpresa;
$venta->fk_idcliente = $cliente->idcliente;
$venta->canal = "woocommerce";
$venta->id_externo = $idPedidoExterno;
$venta->fecha = date("Y-m-d H:i:s", strtotime($pedido["date_created"] ?? "now"));
$venta->total = $total;
$venta->costo_envio = floatval($pedido["shipping_total"] ?? 0);
$venta->impuestos = floatval($pedido["total_tax"] ?? 0);

$mysqli = obtenerConexion();
$mysqli->begin_transaction();
$exito = $venta->insertar($mysqli);
foreach ($lineas as $linea) {
    if (!$exito) {
        break;
    }
    $producto = $linea["producto"];
    $cantidadAnterior = $producto->cantidad;
    // permitirNegativo=true: el pedido ya está pagado del lado de WooCommerce, no se puede
    // rechazar acá por falta de stock local — si el stock queda negativo, es una señal real de
    // que hay que revisar la sincronización, no un motivo para perder la venta.
    $exito = $producto->descontarStock($linea["cantidad"], $mysqli, true);
    if ($exito) {
        DetalleVenta::insertar($venta->idventa, $producto->idproducto, $linea["cantidad"], $linea["precio_unitario"], $producto->costo, 0, $mysqli);
        MovimientoStock::registrar(
            $producto->idproducto,
            "salida",
            $cantidadAnterior,
            $producto->cantidad,
            "Pedido WooCommerce #" . $idPedidoExterno,
            null,
            $mysqli
        );
    }
}

if ($exito) {
    $mysqli->commit();
    $mysqli->close();
    // Primero se le contesta a WooCommerce y después, si el negocio lo activó, se factura.
    terminarRespuesta(json_encode(["recibido" => true, "procesado" => true]));
    require_once __DIR__ . "/app/Servicios/FacturacionService.php";
    FacturacionService::facturarAutomaticamente($venta->idventa);
    exit;
} else {
    $mysqli->rollback();
    $mysqli->close();
    error_log("Error importando pedido WooCommerce #$idPedidoExterno para empresa $idEmpresa.");
    responder(false, "error al guardar la venta");
}
