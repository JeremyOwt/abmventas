<?php
require_once __DIR__ . '/../Core/conexion.php';

class Venta {
    private $idventa;
    private $fk_idcliente;
    private $fk_idproducto;
    private $fecha;
    private $cantidad;
    private $preciounitario;
    private $total;

    private $nombre_cliente;
    private $nombre_producto;

    public function __construct(){
        $this->cantidad = 0;
        $this->preciounitario = 0.0;
        $this->total = 0.0;
    }

    public function __get($atributo) {
        return $this->$atributo;
    }

    public function __set($atributo, $valor) {
        $this->$atributo = $valor;
        return $this;
    }

    public function cargarFormulario($request){
        $this->idventa = isset($request["id"])? $request["id"] : "";
        $this->fk_idcliente = isset($request["lstCliente"])? $request["lstCliente"] : "";
        $this->fk_idproducto = isset($request["lstProducto"])? $request["lstProducto"]: "";
        if(isset($request["txtAnio"]) && isset($request["txtMes"]) && isset($request["txtDia"])){
            $this->fecha = $request["txtAnio"] . "-" .  $request["txtMes"] . "-" .  $request["txtDia"] . " " . $request["txtHora"];
        }
        $this->cantidad = isset($request["txtCantidad"])? $request["txtCantidad"] : 0;
        $this->preciounitario = isset($request["txtPrecioUni"])? $request["txtPrecioUni"] : 0.0;
        $this->total = $this->preciounitario * $this->cantidad;
    }

    public function insertar(){
        $mysqli = obtenerConexion();
        $fkIdCliente = intval($this->fk_idcliente);
        $fkIdProducto = intval($this->fk_idproducto);
        $cantidad = intval($this->cantidad);
        $precioUnitario = floatval($this->preciounitario);
        $total = floatval($this->total);
        $stmt = $mysqli->prepare(
            "INSERT INTO ventas (fk_idcliente, fk_idproducto, fecha, cantidad, preciounitario, total) VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iisidd", $fkIdCliente, $fkIdProducto, $this->fecha, $cantidad, $precioUnitario, $total);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $this->idventa = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar(){
        $mysqli = obtenerConexion();
        $fkIdCliente = intval($this->fk_idcliente);
        $fkIdProducto = intval($this->fk_idproducto);
        $cantidad = intval($this->cantidad);
        $precioUnitario = floatval($this->preciounitario);
        $total = floatval($this->total);
        $idventa = intval($this->idventa);
        $stmt = $mysqli->prepare(
            "UPDATE ventas SET fk_idcliente = ?, fk_idproducto = ?, fecha = ?, cantidad = ?, preciounitario = ?, total = ? WHERE idventa = ?"
        );
        $stmt->bind_param("iisiddi", $fkIdCliente, $fkIdProducto, $this->fecha, $cantidad, $precioUnitario, $total, $idventa);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar(){
        $mysqli = obtenerConexion();
        $idventa = intval($this->idventa);
        $stmt = $mysqli->prepare("DELETE FROM ventas WHERE idventa = ?");
        $stmt->bind_param("i", $idventa);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $idventa = intval($this->idventa);
        $stmt = $mysqli->prepare(
            "SELECT idventa, fk_idcliente, fk_idproducto, fecha, cantidad, preciounitario, total FROM ventas WHERE idventa = ?"
        );
        $stmt->bind_param("i", $idventa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idventa = $fila["idventa"];
            $this->fk_idcliente = $fila["fk_idcliente"];
            $this->fk_idproducto = $fila["fk_idproducto"];
            $this->fecha = $fila["fecha"];
            $this->cantidad = $fila["cantidad"];
            $this->preciounitario = $fila["preciounitario"];
            $this->total = $fila["total"];
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerTodos(){
        $mysqli = obtenerConexion();
        $sql = "SELECT idventa, 
                        fk_idcliente, 
                        fk_idproducto, 
                        fecha, 
                        cantidad,
                        preciounitario,
                        total
                FROM ventas";
        if (!$resultado = $mysqli->query($sql)) {
            printf("Error en query: %s\n", $mysqli->error . " " . $sql);
        }
        $aResultado = array();
        if($resultado){
            while($fila = $resultado->fetch_assoc()){
                $entidadAux = new Venta();
                $entidadAux->idventa = $fila["idventa"];
                $entidadAux->fk_idcliente = $fila["fk_idcliente"];
                $entidadAux->fk_idproducto = $fila["fk_idproducto"];
                $entidadAux->fecha = $fila["fecha"];
                $entidadAux->cantidad = $fila["cantidad"];
                $entidadAux->preciounitario = $fila["preciounitario"];
                $entidadAux->total = $fila["total"];
                $aResultado[] = $entidadAux;
            }
        }
        $mysqli->close();
        return $aResultado;
    }

    public function cargarGrilla(){
        $mysqli = obtenerConexion();
        $sql = "SELECT 
                    V.idventa,
                    V.fecha,
                    V.cantidad, 
                    V.fk_idproducto, 
                    P.nombre AS nombre_producto, 
                    V.fk_idcliente, 
                    C.nombre AS nombre_cliente, 
                    V.total  
                FROM ventas V
                INNER JOIN clientes C ON C.idcliente = V.fk_idcliente 
                INNER JOIN productos P ON P.idproducto = V.fk_idproducto";
        if (!$resultado = $mysqli->query($sql)) {
            printf("Error en query: %s\n", $mysqli->error . " " . $sql);
        }
        $aResultado = array();
        if($resultado){
            while($fila = $resultado->fetch_assoc()){
                $entidadAux = new Venta();
                $entidadAux->idventa = $fila["idventa"];
                $entidadAux->fk_idcliente = $fila["fk_idcliente"];
                $entidadAux->fk_idproducto = $fila["fk_idproducto"];
                $entidadAux->fecha = $fila["fecha"];
                $entidadAux->cantidad = $fila["cantidad"];
                $entidadAux->total = $fila["total"];
                $entidadAux->nombre_producto = $fila["nombre_producto"];
                $entidadAux->nombre_cliente = $fila["nombre_cliente"];
                $aResultado[] = $entidadAux;
            }
        }
        $mysqli->close();
        return $aResultado;
    }

    public function obtenerParaComprobante($idVenta){
        $mysqli = obtenerConexion();
        $idVenta = intval($idVenta);
        $stmt = $mysqli->prepare(
            "SELECT
                V.idventa, V.fecha, V.cantidad, V.preciounitario, V.total,
                P.nombre AS producto,
                C.nombre AS cliente, C.cuit AS cliente_cuit, C.correo AS cliente_correo
             FROM ventas V
             INNER JOIN productos P ON P.idproducto = V.fk_idproducto
             INNER JOIN clientes C ON C.idcliente = V.fk_idcliente
             WHERE V.idventa = ?"
        );
        $stmt->bind_param("i", $idVenta);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $fila = $resultado->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        return $fila;
    }

    public function obtenerFacturacionMensual($mesActual, $anioActual){
        $mysqli = obtenerConexion();
        $mesActual = intval($mesActual);
        $anioActual = intval($anioActual);
        $stmt = $mysqli->prepare("SELECT SUM(total) AS cantidad FROM ventas WHERE MONTH(fecha) = ? AND YEAR(fecha) = ?");
        $stmt->bind_param("ii", $mesActual, $anioActual);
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
        $stmt = $mysqli->prepare("SELECT SUM(total) AS cantidad FROM ventas WHERE YEAR(fecha) = ?");
        $stmt->bind_param("i", $anioActual);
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

    // Ganancia real = precio de venta menos el costo ACTUAL del producto (no el costo histórico al momento de la venta)
    public function obtenerGananciaMensual($mesActual, $anioActual){
        $mysqli = obtenerConexion();
        $mesActual = intval($mesActual);
        $anioActual = intval($anioActual);
        $stmt = $mysqli->prepare(
            "SELECT SUM((V.preciounitario - P.costo) * V.cantidad) AS ganancia
             FROM ventas V INNER JOIN productos P ON P.idproducto = V.fk_idproducto
             WHERE MONTH(V.fecha) = ? AND YEAR(V.fecha) = ?"
        );
        $stmt->bind_param("ii", $mesActual, $anioActual);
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

    public function obtenerFacturacionPorPeriodo($fechaDesde, $fechaHasta){
        $mysqli = obtenerConexion();
        $fechaHastaFin = $fechaHasta . " 23:59:59";
        $stmt = $mysqli->prepare("SELECT SUM(total) AS sumarizacion FROM ventas WHERE fecha >= ? AND fecha <= ?");
        $stmt->bind_param("ss", $fechaDesde, $fechaHastaFin);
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
        $stmt = $mysqli->prepare(
            "SELECT MONTH(fecha) AS mes, SUM(total) AS total FROM ventas WHERE YEAR(fecha) = ? GROUP BY MONTH(fecha)"
        );
        $stmt->bind_param("i", $anio);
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

    // Top productos por facturación en un año, para el gráfico de torta del dashboard
    public function obtenerFacturacionPorProducto($anio, $limite = 5){
        $mysqli = obtenerConexion();
        $anio = intval($anio);
        $limite = intval($limite);
        $stmt = $mysqli->prepare(
            "SELECT P.nombre AS producto, SUM(V.total) AS total
             FROM ventas V
             INNER JOIN productos P ON P.idproducto = V.fk_idproducto
             WHERE YEAR(V.fecha) = ?
             GROUP BY V.fk_idproducto, P.nombre
             ORDER BY total DESC
             LIMIT ?"
        );
        $stmt->bind_param("ii", $anio, $limite);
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
        $sql = "SELECT * FROM ventas WHERE fk_idcliente = " . intval($idCliente);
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
