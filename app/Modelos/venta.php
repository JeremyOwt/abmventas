<?php
require_once __DIR__ . '/../Core/conexion.php';

// Venta = cabecera. El detalle (productos, cantidades, precio/costo congelados) vive en
// DetalleVenta (tabla detalle_venta) — ver ese modelo. Una venta puede tener uno o varios
// productos ("carrito"); el total de la cabecera es la suma de los subtotales de sus líneas,
// mantenido por el controlador al armar la venta (ver venta-formulario.php), no recalculado acá.
class Venta {
    private $idventa;
    private $fk_idempresa;
    private $fk_idcliente;
    private $canal;
    private $id_externo;
    private $fecha;
    private $total;
    private $comision_pago;
    private $costo_envio;
    private $impuestos;
    private $comision_canal;
    private $estado;
    private $motivo_anulacion;

    private $nombre_cliente;
    private $cantidad_lineas;
    private $cantidad_unidades;
    private $resumen_productos;
    private $factura;
    private $tiene_nota_credito;
    private $factura_estado;

    public function __construct(){
        $this->total = 0.0;
        $this->comision_pago = 0.0;
        $this->costo_envio = 0.0;
        $this->impuestos = 0.0;
        $this->comision_canal = 0.0;
        $this->canal = "manual";
    }

    public function __get($atributo) {
        return $this->$atributo;
    }

    public function __set($atributo, $valor) {
        $this->$atributo = $valor;
        return $this;
    }

    // Ya no carga producto/cantidad acá — eso es el carrito, armado por el controlador a partir
    // de los campos producto[]/cantidad[] del formulario (ver venta-formulario.php).
    public function cargarFormulario($request){
        $this->idventa = isset($request["id"])? $request["id"] : "";
        $this->fk_idcliente = isset($request["lstCliente"])? $request["lstCliente"] : "";
        if(!empty($request["txtAnio"]) && ctype_digit((string)$request["txtAnio"])
            && !empty($request["txtMes"]) && ctype_digit((string)$request["txtMes"])
            && !empty($request["txtDia"]) && ctype_digit((string)$request["txtDia"])){
            $this->fecha = $request["txtAnio"] . "-" .  $request["txtMes"] . "-" .  $request["txtDia"] . " " . ($request["txtHora"] ?? "00:00");
        }
        // Gastos asociados a la venta que no vienen de un producto puntual. La comisión de pago
        // no se carga acá — la completa el webhook de Mercado Pago cuando confirma el cobro real
        // (ver actualizarComisionPago), porque recién ahí se sabe cuánto cobró la pasarela de verdad.
        $this->costo_envio = isset($request["txtEnvio"]) && $request["txtEnvio"] !== "" ? floatval($request["txtEnvio"]) : 0.0;
        $this->impuestos = isset($request["txtImpuestos"]) && $request["txtImpuestos"] !== "" ? floatval($request["txtImpuestos"]) : 0.0;
    }

    // El llamador tiene que setear $this->total (suma de subtotales del carrito) antes de
    // llamar a esto. $conexionExterna: pasar una conexión abierta (con transacción en curso)
    // para que este insert participe de la misma transacción que las líneas de detalle y el
    // descuento de stock. Si se pasa, el llamador es responsable de hacer commit/rollback y
    // cerrar la conexión.
    //
    // fk_idempresa normalmente sale de empresaActual() (sesión), pero se puede setear a mano
    // ($venta->fk_idempresa = N) antes de llamar a insertar() — lo usa woocommerce-webhook.php,
    // que no tiene sesión y ya resolvió la empresa por otra vía (el "?empresa=N" de la URL).
    public function insertar($conexionExterna = null){
        $mysqli = $conexionExterna ?? obtenerConexion();
        $fkIdEmpresa = $this->fk_idempresa ?: empresaActual();
        $fkIdCliente = intval($this->fk_idcliente);
        $total = floatval($this->total);
        $costoEnvio = floatval($this->costo_envio);
        $impuestos = floatval($this->impuestos);
        $canal = $this->canal ?: "manual";
        // INSERT ... SELECT desde clientes filtrando por empresa: si fk_idcliente es de otra
        // empresa (id manipulado en el formulario), no se inserta nada. La FK de la base solo
        // garantiza que el cliente exista, no que sea de esta empresa.
        $stmt = $mysqli->prepare(
            "INSERT INTO ventas (fk_idempresa, fk_idcliente, canal, id_externo, fecha, total, costo_envio, impuestos)
             SELECT ?, idcliente, ?, ?, ?, ?, ?, ? FROM clientes WHERE idcliente = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("isssdddii", $fkIdEmpresa, $canal, $this->id_externo, $this->fecha, $total, $costoEnvio, $impuestos, $fkIdCliente, $fkIdEmpresa);
        $exito = $stmt->execute() && $stmt->affected_rows === 1;
        if (!$exito) {
            error_log("Error al insertar venta (o cliente $fkIdCliente ajeno a la empresa $fkIdEmpresa): " . $stmt->error);
        }
        $this->idventa = $mysqli->insert_id;
        $stmt->close();
        if (!$conexionExterna) {
            $mysqli->close();
        }
        return $exito;
    }

    // Idempotencia para pedidos de canales externos: WooCommerce (y cualquier webhook) puede
    // reintentar la misma notificación más de una vez — antes de insertar, el llamador chequea
    // si ya existe una venta para ese (canal, id_externo) y si es así, no la vuelve a crear.
    public static function existeVentaExterna($idEmpresa, $canal, $idExterno) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $stmt = $mysqli->prepare("SELECT idventa FROM ventas WHERE fk_idempresa = ? AND canal = ? AND id_externo = ?");
        $stmt->bind_param("iss", $idEmpresa, $canal, $idExterno);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        return $fila ? intval($fila["idventa"]) : null;
    }

    // Edita datos de cabecera (cliente/fecha/envío/impuestos). Cambiar los productos de una
    // venta ya creada no está soportado todavía — la corrección es anular y cargar una venta nueva.
    public function actualizar(){
        $mysqli = obtenerConexion();
        $fkIdCliente = intval($this->fk_idcliente);
        $costoEnvio = floatval($this->costo_envio);
        $impuestos = floatval($this->impuestos);
        $idventa = intval($this->idventa);
        $fkIdEmpresa = empresaActual();
        // El EXISTS evita reasignar la venta a un cliente de otra empresa (mismo motivo que insertar()).
        $stmt = $mysqli->prepare(
            "UPDATE ventas SET fk_idcliente = ?, fecha = ?, costo_envio = ?, impuestos = ?
             WHERE idventa = ? AND fk_idempresa = ?
               AND EXISTS (SELECT 1 FROM clientes WHERE idcliente = ? AND fk_idempresa = ?)"
        );
        $stmt->bind_param("isddiiii", $fkIdCliente, $this->fecha, $costoEnvio, $impuestos, $idventa, $fkIdEmpresa, $fkIdCliente, $fkIdEmpresa);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al actualizar venta: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
        return $exito;
    }

    // Anular es la única forma de dar de baja una venta: cambia el estado, deja constancia de
    // quién y por qué, y el llamador es responsable de reponer el stock de cada línea dentro de
    // la misma transacción (ver venta-formulario.php). La condición "estado != 'anulada'" evita
    // que la misma venta se anule dos veces aunque el usuario haga doble clic.
    public function anular($motivo, $idUsuario, $conexionExterna = null){
        $mysqli = $conexionExterna ?? obtenerConexion();
        $idventa = intval($this->idventa);
        $idUsuario = $idUsuario !== null ? intval($idUsuario) : null;
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "UPDATE ventas SET estado = 'anulada', fecha_anulacion = NOW(), fk_idusuario_anulacion = ?, motivo_anulacion = ?
             WHERE idventa = ? AND fk_idempresa = ? AND estado != 'anulada'"
        );
        $stmt->bind_param("isii", $idUsuario, $motivo, $idventa, $fkIdEmpresa);
        $exito = $stmt->execute();
        $anulada = $exito && $stmt->affected_rows === 1;
        if (!$exito) {
            error_log("Error al anular venta: " . $stmt->error);
        }
        $stmt->close();
        if ($anulada) {
            $this->estado = "anulada";
        }
        if (!$conexionExterna) {
            $mysqli->close();
        }
        return $anulada;
    }

    // Igual que PagoMercadoPago::actualizarEstadoPorVenta: lo llama el webhook de Mercado Pago,
    // sin sesión, así que no puede depender de empresaActual() — recibe la empresa explícita y
    // filtra por ella, por la misma razón (el idventa viene de un dato que controla un tercero).
    public function actualizarComisionPago($idEmpresa, $idVenta, $comisionPago) {
        $mysqli = obtenerConexion();
        $idEmpresa = intval($idEmpresa);
        $idVenta = intval($idVenta);
        $comisionPago = floatval($comisionPago);
        $stmt = $mysqli->prepare("UPDATE ventas SET comision_pago = ? WHERE idventa = ? AND fk_idempresa = ?");
        $stmt->bind_param("dii", $comisionPago, $idVenta, $idEmpresa);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al actualizar comisión de pago: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
        return $exito;
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $idventa = intval($this->idventa);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT idventa, fk_idcliente, canal, fecha, total, comision_pago, costo_envio, impuestos, comision_canal, estado, motivo_anulacion FROM ventas WHERE idventa = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("ii", $idventa, $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idventa = $fila["idventa"];
            $this->fk_idempresa = $fkIdEmpresa;
            $this->fk_idcliente = $fila["fk_idcliente"];
            $this->canal = $fila["canal"];
            $this->fecha = $fila["fecha"];
            $this->total = $fila["total"];
            $this->comision_pago = $fila["comision_pago"];
            $this->costo_envio = $fila["costo_envio"];
            $this->impuestos = $fila["impuestos"];
            $this->comision_canal = $fila["comision_canal"];
            $this->estado = $fila["estado"];
            $this->motivo_anulacion = $fila["motivo_anulacion"];
        }
        $stmt->close();
        $mysqli->close();
    }

    // Para el listado: cada venta puede tener varios productos, así que se resume con la
    // cantidad de líneas y un texto "Producto A, Producto B x2, ...". El detalle completo se ve
    // entrando a la venta.
    public function cargarGrilla(){
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT
                    V.idventa,
                    V.fecha,
                    V.fk_idcliente,
                    V.canal,
                    C.nombre AS nombre_cliente,
                    V.total,
                    V.estado,
                    COUNT(D.iddetalle) AS cantidad_lineas,
                    SUM(D.cantidad) AS cantidad_unidades,
                    GROUP_CONCAT(P.nombre, ' x', D.cantidad ORDER BY D.iddetalle SEPARATOR ', ') AS resumen_productos,
                    (SELECT CONCAT(F.tipo, ' ', LPAD(F.punto_venta, 5, '0'), '-', LPAD(F.numero, 8, '0')) FROM comprobantes F
                      WHERE F.fk_idventa = V.idventa AND F.clase = 'factura' AND F.estado = 'autorizado') AS factura,
                    (SELECT COUNT(*) FROM comprobantes N
                      WHERE N.fk_idventa = V.idventa AND N.clase = 'nota_credito' AND N.estado = 'autorizado') AS tiene_nota_credito,
                    (SELECT E.estado FROM comprobantes E WHERE E.fk_idventa = V.idventa AND E.clase = 'factura') AS factura_estado
                FROM ventas V
                INNER JOIN clientes C ON C.idcliente = V.fk_idcliente
                LEFT JOIN detalle_venta D ON D.fk_idventa = V.idventa
                LEFT JOIN productos P ON P.idproducto = D.fk_idproducto
                WHERE V.fk_idempresa = ?
                GROUP BY V.idventa, V.fecha, V.fk_idcliente, V.canal, C.nombre, V.total, V.estado
                ORDER BY V.fecha DESC, V.idventa DESC"
        );
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $aResultado = array();
        while($fila = $resultado->fetch_assoc()){
            $entidadAux = new Venta();
            $entidadAux->idventa = $fila["idventa"];
            $entidadAux->fk_idcliente = $fila["fk_idcliente"];
            $entidadAux->canal = $fila["canal"];
            $entidadAux->fecha = $fila["fecha"];
            $entidadAux->total = $fila["total"];
            $entidadAux->estado = $fila["estado"];
            $entidadAux->nombre_cliente = $fila["nombre_cliente"];
            $entidadAux->cantidad_lineas = intval($fila["cantidad_lineas"]);
            $entidadAux->cantidad_unidades = intval($fila["cantidad_unidades"]);
            $entidadAux->resumen_productos = $fila["resumen_productos"];
            $entidadAux->factura = $fila["factura"];
            $entidadAux->tiene_nota_credito = intval($fila["tiene_nota_credito"]) > 0;
            $entidadAux->factura_estado = $fila["factura_estado"];
            $aResultado[] = $entidadAux;
        }
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }

    // Cabecera + líneas, para comprobante PDF, Mercado Pago y factura AFIP. Devuelve null si la
    // venta no existe (o no es de la empresa actual).
    public function obtenerParaComprobante($idVenta){
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT
                V.idventa, V.fecha, V.total, V.estado,
                C.nombre AS cliente, C.cuit AS cliente_cuit, C.correo AS cliente_correo, C.condicion_iva_id AS cliente_condicion_iva
             FROM ventas V
             INNER JOIN clientes C ON C.idcliente = V.fk_idcliente
             WHERE V.idventa = ? AND V.fk_idempresa = ?"
        );
        $stmt->bind_param("ii", $idVenta, $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $fila = $resultado->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        if (!$fila) {
            return null;
        }
        require_once __DIR__ . '/detalleventa.php';
        $fila["items"] = DetalleVenta::obtenerPorVenta($idVenta);
        return $fila;
    }

    public function obtenerFacturacionMensual($mesActual, $anioActual){
        $mysqli = obtenerConexion();
        $mesActual = intval($mesActual);
        $anioActual = intval($anioActual);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT SUM(total) AS cantidad FROM ventas WHERE fk_idempresa = ? AND MONTH(fecha) = ? AND YEAR(fecha) = ? AND estado != 'anulada'");
        $stmt->bind_param("iii", $fkIdEmpresa, $mesActual, $anioActual);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $sumarizacion = 0;
        if ($fila = $resultado->fetch_assoc()) {
            $sumarizacion = $fila["cantidad"] > 0 ? $fila["cantidad"] : 0;
        }
        $stmt->close();
        $mysqli->close();
        return $sumarizacion;
    }

    public function obtenerFacturacionAnual($anioActual){
        $mysqli = obtenerConexion();
        $anioActual = intval($anioActual);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT SUM(total) AS cantidad FROM ventas WHERE fk_idempresa = ? AND YEAR(fecha) = ? AND estado != 'anulada'");
        $stmt->bind_param("ii", $fkIdEmpresa, $anioActual);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $sumarizacion = 0;
        if ($fila = $resultado->fetch_assoc()) {
            $sumarizacion = $fila["cantidad"] > 0 ? $fila["cantidad"] : 0;
        }
        $stmt->close();
        $mysqli->close();
        return $sumarizacion;
    }

    // Ganancia real, ahora a partir del costo congelado en cada línea al momento de la venta
    // (detalle_venta.costo_unitario) — ya no del costo actual del producto. Si el costo cambia
    // después, las ventas viejas no se mueven.
    public function obtenerGananciaMensual($mesActual, $anioActual){
        $mysqli = obtenerConexion();
        $mesActual = intval($mesActual);
        $anioActual = intval($anioActual);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT SUM(D.subtotal - (D.costo_unitario * D.cantidad)) AS ganancia
             FROM ventas V INNER JOIN detalle_venta D ON D.fk_idventa = V.idventa
             WHERE V.fk_idempresa = ? AND MONTH(V.fecha) = ? AND YEAR(V.fecha) = ? AND V.estado != 'anulada'"
        );
        $stmt->bind_param("iii", $fkIdEmpresa, $mesActual, $anioActual);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $ganancia = 0;
        if ($fila = $resultado->fetch_assoc()) {
            $ganancia = $fila["ganancia"] !== null ? $fila["ganancia"] : 0;
        }
        $stmt->close();
        $mysqli->close();
        return $ganancia;
    }

    // Ganancia real = margen bruto (obtenerGananciaMensual) menos los gastos de cabecera
    // (comisión de pago real que cobró MP, envío, impuestos, comisión de canal). Se resta aparte
    // en vez de sumarlo todo en un solo JOIN con detalle_venta porque una venta con varias líneas
    // haría que esos gastos de cabecera se contaran una vez por línea (fan-out del JOIN).
    public function obtenerGananciaRealMensual($mesActual, $anioActual){
        $gananciaBruta = $this->obtenerGananciaMensual($mesActual, $anioActual);

        $mysqli = obtenerConexion();
        $mesActual = intval($mesActual);
        $anioActual = intval($anioActual);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT SUM(comision_pago + costo_envio + impuestos + comision_canal) AS gastos
             FROM ventas WHERE fk_idempresa = ? AND MONTH(fecha) = ? AND YEAR(fecha) = ? AND estado != 'anulada'"
        );
        $stmt->bind_param("iii", $fkIdEmpresa, $mesActual, $anioActual);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $gastos = $fila["gastos"] !== null ? floatval($fila["gastos"]) : 0.0;
        $stmt->close();
        $mysqli->close();

        return $gananciaBruta - $gastos;
    }

    // Desglose de rentabilidad venta por venta para un período — es el detalle que arma la
    // pantalla de Rentabilidad. Cada fila trae todo lo necesario para mostrar facturación, costo
    // de productos, comisión de pago, envío, impuestos, margen bruto y ganancia real.
    public function obtenerRentabilidadPorPeriodo($fechaDesde, $fechaHasta){
        $mysqli = obtenerConexion();
        $fechaHastaFin = $fechaHasta . " 23:59:59";
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT
                V.idventa, V.fecha, C.nombre AS cliente, V.total,
                V.comision_pago, V.costo_envio, V.impuestos, V.comision_canal,
                COALESCE(SUM(D.subtotal), 0) AS subtotal_productos,
                COALESCE(SUM(D.costo_unitario * D.cantidad), 0) AS costo_productos
             FROM ventas V
             INNER JOIN clientes C ON C.idcliente = V.fk_idcliente
             LEFT JOIN detalle_venta D ON D.fk_idventa = V.idventa
             WHERE V.fk_idempresa = ? AND V.fecha >= ? AND V.fecha <= ? AND V.estado != 'anulada'
             GROUP BY V.idventa, V.fecha, C.nombre, V.total, V.comision_pago, V.costo_envio, V.impuestos, V.comision_canal
             ORDER BY V.fecha DESC, V.idventa DESC"
        );
        $stmt->bind_param("iss", $fkIdEmpresa, $fechaDesde, $fechaHastaFin);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $aResultado = array();
        while ($fila = $resultado->fetch_assoc()) {
            $margenBruto = floatval($fila["subtotal_productos"]) - floatval($fila["costo_productos"]);
            $gastos = floatval($fila["comision_pago"]) + floatval($fila["costo_envio"]) + floatval($fila["impuestos"]) + floatval($fila["comision_canal"]);
            $aResultado[] = [
                "idventa" => intval($fila["idventa"]),
                "fecha" => $fila["fecha"],
                "cliente" => $fila["cliente"],
                "total" => floatval($fila["total"]),
                "costo_productos" => floatval($fila["costo_productos"]),
                "comision_pago" => floatval($fila["comision_pago"]),
                "costo_envio" => floatval($fila["costo_envio"]),
                "impuestos" => floatval($fila["impuestos"]),
                "comision_canal" => floatval($fila["comision_canal"]),
                "margen_bruto" => $margenBruto,
                "ganancia_real" => $margenBruto - $gastos,
            ];
        }
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }

    public function obtenerFacturacionPorPeriodo($fechaDesde, $fechaHasta){
        $mysqli = obtenerConexion();
        $fechaHastaFin = $fechaHasta . " 23:59:59";
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT SUM(total) AS sumarizacion FROM ventas WHERE fk_idempresa = ? AND fecha >= ? AND fecha <= ? AND estado != 'anulada'");
        $stmt->bind_param("iss", $fkIdEmpresa, $fechaDesde, $fechaHastaFin);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $sumarizacion = 0;
        if ($fila = $resultado->fetch_assoc()) {
            $sumarizacion = $fila["sumarizacion"] > 0 ? $fila["sumarizacion"] : 0;
        }
        $stmt->close();
        $mysqli->close();
        return $sumarizacion;
    }

    // Facturación mes a mes de un año, para el gráfico de tendencia del dashboard
    public function obtenerFacturacionPorMes($anio){
        $mysqli = obtenerConexion();
        $anio = intval($anio);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT MONTH(fecha) AS mes, SUM(total) AS total FROM ventas WHERE fk_idempresa = ? AND YEAR(fecha) = ? AND estado != 'anulada' GROUP BY MONTH(fecha)"
        );
        $stmt->bind_param("ii", $fkIdEmpresa, $anio);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $porMes = array_fill(1, 12, 0.0);
        while ($fila = $resultado->fetch_assoc()) {
            $porMes[intval($fila["mes"])] = floatval($fila["total"]);
        }
        $stmt->close();
        $mysqli->close();
        return $porMes;
    }

    // Top productos por facturación en un año, para el gráfico de torta del dashboard. Ahora
    // suma por línea de detalle en vez de por venta completa (una venta puede tener varios
    // productos distintos).
    public function obtenerFacturacionPorProducto($anio, $limite = 5){
        $mysqli = obtenerConexion();
        $anio = intval($anio);
        $limite = intval($limite);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT P.nombre AS producto, SUM(D.subtotal) AS total
             FROM ventas V
             INNER JOIN detalle_venta D ON D.fk_idventa = V.idventa
             INNER JOIN productos P ON P.idproducto = D.fk_idproducto
             WHERE V.fk_idempresa = ? AND YEAR(V.fecha) = ? AND V.estado != 'anulada'
             GROUP BY D.fk_idproducto, P.nombre
             ORDER BY total DESC
             LIMIT ?"
        );
        $stmt->bind_param("iii", $fkIdEmpresa, $anio, $limite);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $aResultado = array();
        while ($fila = $resultado->fetch_assoc()) {
            $aResultado[] = array("producto" => $fila["producto"], "total" => floatval($fila["total"]));
        }
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }

    public function obtenerVentasPorCliente($idCliente) {
        $aVentas = array();
        $mysqli = obtenerConexion();
        $sql = "SELECT * FROM ventas WHERE fk_idcliente = " . intval($idCliente) . " AND fk_idempresa = " . intval(empresaActual());
        $resultado = $mysqli->query($sql);
        if ($resultado) {
            while ($row = $resultado->fetch_assoc()) {
                $aVentas[] = $row;
            }
        }
        $mysqli->close();
        return $aVentas;
    }
}
?>
