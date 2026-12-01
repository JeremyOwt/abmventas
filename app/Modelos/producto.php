<?php
require_once __DIR__ . '/../Core/conexion.php';
// Texto para el usuario según el resultado de Producto::eliminar().
function mensajeEliminarProducto($resultado) {
    if ($resultado === "eliminado") {
        return "Producto eliminado correctamente.";
    }
    if ($resultado === "con_ventas") {
        return "No se puede eliminar: el producto tiene ventas registradas. Podés dejarlo sin stock.";
    }
    return "No se pudo eliminar el producto. Intentá de nuevo.";
}

class Producto {
    private $idproducto;
    private $fk_idempresa;
    private $nombre;
    private $sku;
    private $fk_idtipoproducto;
    private $cantidad;
    private $stock_minimo;
    private $precio;
    private $costo;
    private $alicuota_iva;
    private $descripcion;
    private $imagen;

    public function __construct(){
        $this->cantidad = 0;
        $this->stock_minimo = 0;
        $this->precio = 0.0;
        $this->costo = 0.0;
        $this->alicuota_iva = 21.0;
    }

    // Alícuotas de IVA que acepta ARCA (Id de FEParamGetTiposIva => porcentaje).
    const ALICUOTAS_IVA = ["21" => 21.0, "10.5" => 10.5, "27" => 27.0, "5" => 5.0, "2.5" => 2.5, "0" => 0.0];

    public function __get($atributo) {
        return $this->$atributo;
    }

    public function __set($atributo, $valor) {
        $this->$atributo = $valor;
        return $this;
    }

    public function margen() {
        $precio = floatval($this->precio);
        $costo = floatval($this->costo);
        if ($precio > 0) {
            return (($precio - $costo) / $precio) * 100;
        }
        return 0;
    }

    public function stockBajo() {
        return $this->stock_minimo > 0 && $this->cantidad <= $this->stock_minimo;
    }

    public function cargarFormulario($request){
        $this->idproducto = isset($request["id"])? $request["id"] : "";
        $this->nombre = isset($request["txtNombre"])? $request["txtNombre"] : "";
        $this->sku = isset($request["txtSku"]) && trim($request["txtSku"]) !== "" ? trim($request["txtSku"]) : null;
        $this->fk_idtipoproducto = isset($request["lstTipoProducto"])? $request["lstTipoProducto"] : "";
        $this->cantidad = isset($request["txtCantidad"])? $request["txtCantidad"]: 0;
        $this->stock_minimo = isset($request["txtStockMinimo"])? $request["txtStockMinimo"]: 0;
        $this->precio = isset($request["txtPrecio"])? $request["txtPrecio"]: 0;
        $this->costo = isset($request["txtCosto"])? $request["txtCosto"]: 0;
        $alicuota = (string)($request["lstAlicuotaIva"] ?? "21");
        $this->alicuota_iva = self::ALICUOTAS_IVA[$alicuota] ?? 21.0;
        $this->descripcion = isset($request["txtDescripcion"])? $request["txtDescripcion"] : "";
    }

    public function insertar(){
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $fkIdTipoProducto = intval($this->fk_idtipoproducto);
        $cantidad = intval($this->cantidad);
        $stockMinimo = intval($this->stock_minimo);
        $precio = floatval($this->precio);
        $costo = floatval($this->costo);
        $stmt = $mysqli->prepare(
            "INSERT INTO productos (fk_idempresa, nombre, sku, fk_idtipoproducto, cantidad, stock_minimo, precio, costo, alicuota_iva, descripcion, imagen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $alicuotaIva = floatval($this->alicuota_iva ?? 21);
        $stmt->bind_param("issiiidddss", $fkIdEmpresa, $this->nombre, $this->sku, $fkIdTipoProducto, $cantidad, $stockMinimo, $precio, $costo, $alicuotaIva, $this->descripcion, $this->imagen);
        if (!$stmt->execute()) {
            error_log("Error al insertar producto: " . $stmt->error);
        }
        $this->idproducto = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    // $conexionExterna: ver el comentario equivalente en Venta::insertar(). Se usa para que el
    // descuento de stock de una venta participe de la misma transacción que el insert de la venta.
    public function actualizar($conexionExterna = null){
        $mysqli = $conexionExterna ?? obtenerConexion();
        $fkIdTipoProducto = intval($this->fk_idtipoproducto);
        $cantidad = intval($this->cantidad);
        $stockMinimo = intval($this->stock_minimo);
        $precio = floatval($this->precio);
        $costo = floatval($this->costo);
        $idproducto = intval($this->idproducto);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "UPDATE productos SET nombre = ?, sku = ?, fk_idtipoproducto = ?, cantidad = ?, stock_minimo = ?, precio = ?, costo = ?, alicuota_iva = ?, descripcion = ?, imagen = ? WHERE idproducto = ? AND fk_idempresa = ?"
        );
        $alicuotaIva = floatval($this->alicuota_iva ?? 21);
        $stmt->bind_param("ssiiidddssii", $this->nombre, $this->sku, $fkIdTipoProducto, $cantidad, $stockMinimo, $precio, $costo, $alicuotaIva, $this->descripcion, $this->imagen, $idproducto, $fkIdEmpresa);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al actualizar producto: " . $stmt->error);
        }
        $stmt->close();
        if (!$conexionExterna) {
            $mysqli->close();
        }
        return $exito;
    }

    // Descuenta stock de forma atómica a nivel de base de datos (UPDATE ... SET cantidad =
    // cantidad - ? WHERE cantidad >= ?), en vez del patrón anterior de leer, restar en PHP y
    // pisar el valor: eso podía perder decrementos si dos ventas del mismo producto se procesaban
    // en simultáneo. Devuelve false si no hay stock suficiente (ya sea porque nunca lo hubo, o
    // porque otra venta concurrente lo consumió primero) sin lanzar excepción.
    // $permitirNegativo: para pedidos ya confirmados/pagados en un canal externo (WooCommerce),
    // que no se pueden rechazar por falta de stock local — el pago ya ocurrió afuera. En ese caso
    // se descuenta igual (aunque quede negativo) y el llamador es responsable de dejar constancia
    // para que el admin revise la diferencia, en vez de silenciarla.
    public function descontarStock($cantidad, $conexionExterna = null, $permitirNegativo = false){
        $mysqli = $conexionExterna ?? obtenerConexion();
        $idproducto = intval($this->idproducto);
        $cantidad = intval($cantidad);
        $fkIdEmpresa = empresaActual();
        if ($permitirNegativo) {
            $stmt = $mysqli->prepare(
                "UPDATE productos SET cantidad = cantidad - ? WHERE idproducto = ? AND fk_idempresa = ?"
            );
            $stmt->bind_param("iii", $cantidad, $idproducto, $fkIdEmpresa);
        } else {
            $stmt = $mysqli->prepare(
                "UPDATE productos SET cantidad = cantidad - ? WHERE idproducto = ? AND fk_idempresa = ? AND cantidad >= ?"
            );
            $stmt->bind_param("iiii", $cantidad, $idproducto, $fkIdEmpresa, $cantidad);
        }
        $exito = $stmt->execute();
        $descontado = $exito && $stmt->affected_rows === 1;
        if (!$exito) {
            error_log("Error al descontar stock: " . $stmt->error);
        }
        $stmt->close();
        if ($descontado) {
            $this->cantidad -= $cantidad;
        }
        if (!$conexionExterna) {
            $mysqli->close();
        }
        return $descontado;
    }

    // Contraparte de descontarStock(), para anulaciones/devoluciones. Siempre suma, sin tope.
    public function reponerStock($cantidad, $conexionExterna = null){
        $mysqli = $conexionExterna ?? obtenerConexion();
        $idproducto = intval($this->idproducto);
        $cantidad = intval($cantidad);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("UPDATE productos SET cantidad = cantidad + ? WHERE idproducto = ? AND fk_idempresa = ?");
        $stmt->bind_param("iii", $cantidad, $idproducto, $fkIdEmpresa);
        $exito = $stmt->execute();
        if (!$exito) {
            error_log("Error al reponer stock: " . $stmt->error);
        } else {
            $this->cantidad += $cantidad;
        }
        $stmt->close();
        if (!$conexionExterna) {
            $mysqli->close();
        }
        return $exito;
    }

    // Devuelve "eliminado", "con_ventas" (no se borra: las ventas tienen que seguir apuntando a su
    // producto) o "error". Un producto sin ventas se borra junto con su historial de movimientos
    // de stock — casi todo producto tiene al menos el movimiento de "Alta de producto", y la FK
    // (RESTRICT) impedía borrar cualquiera, incluso uno recién creado por error.
    public function eliminar(){
        $mysqli = obtenerConexion();
        $idproducto = intval($this->idproducto);
        $fkIdEmpresa = empresaActual();

        $stmt = $mysqli->prepare(
            "SELECT COUNT(*) AS ventas FROM detalle_venta D
             INNER JOIN productos P ON P.idproducto = D.fk_idproducto
             WHERE D.fk_idproducto = ? AND P.fk_idempresa = ?"
        );
        $stmt->bind_param("ii", $idproducto, $fkIdEmpresa);
        $stmt->execute();
        $tieneVentas = intval($stmt->get_result()->fetch_assoc()["ventas"]) > 0;
        $stmt->close();
        if ($tieneVentas) {
            $mysqli->close();
            return "con_ventas";
        }

        $mysqli->begin_transaction();
        $stmt = $mysqli->prepare("DELETE FROM movimientos_stock WHERE fk_idproducto = ? AND fk_idempresa = ?");
        $stmt->bind_param("ii", $idproducto, $fkIdEmpresa);
        $exito = $stmt->execute();
        $stmt->close();
        if ($exito) {
            $stmt = $mysqli->prepare("DELETE FROM productos WHERE idproducto = ? AND fk_idempresa = ?");
            $stmt->bind_param("ii", $idproducto, $fkIdEmpresa);
            $exito = $stmt->execute() && $stmt->affected_rows === 1;
            if (!$exito) {
                error_log("Error al eliminar producto $idproducto: " . $stmt->error);
            }
            $stmt->close();
        }
        if ($exito) {
            $mysqli->commit();
        } else {
            $mysqli->rollback();
        }
        $mysqli->close();
        return $exito ? "eliminado" : "error";
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $idproducto = intval($this->idproducto);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT idproducto, fk_idempresa, nombre, sku, fk_idtipoproducto, cantidad, stock_minimo, precio, costo, alicuota_iva, descripcion, imagen FROM productos WHERE idproducto = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("ii", $idproducto, $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if($fila = $resultado->fetch_assoc()){
            $this->idproducto = $fila["idproducto"];
            $this->fk_idempresa = $fila["fk_idempresa"];
            $this->nombre = $fila["nombre"];
            $this->sku = $fila["sku"];
            $this->fk_idtipoproducto = $fila["fk_idtipoproducto"];
            $this->cantidad = $fila["cantidad"];
            $this->stock_minimo = $fila["stock_minimo"];
            $this->precio = $fila["precio"];
            $this->costo = $fila["costo"];
            $this->alicuota_iva = $fila["alicuota_iva"];
            $this->descripcion = $fila["descripcion"];
            $this->imagen = $fila["imagen"];
        }
        $stmt->close();
        $mysqli->close();
        return $this;
    }

    public function obtenerTodos(){
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT
                    idproducto,
                    fk_idempresa,
                    nombre,
                    sku,
                    fk_idtipoproducto,
                    cantidad,
                    stock_minimo,
                    precio,
                    costo,
                    descripcion,
                    imagen
                FROM productos WHERE fk_idempresa = ? ORDER BY idproducto DESC"
        );
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();

        $aResultado = array();
        while($fila = $resultado->fetch_assoc()){
            $entidadAux = new Producto();
            $entidadAux->idproducto = $fila["idproducto"];
            $entidadAux->fk_idempresa = $fila["fk_idempresa"];
            $entidadAux->nombre = $fila["nombre"];
            $entidadAux->sku = $fila["sku"];
            $entidadAux->fk_idtipoproducto = $fila["fk_idtipoproducto"];
            $entidadAux->cantidad = $fila["cantidad"];
            $entidadAux->stock_minimo = $fila["stock_minimo"];
            $entidadAux->precio = $fila["precio"];
            $entidadAux->costo = $fila["costo"];
            $entidadAux->descripcion = $fila["descripcion"];
            $entidadAux->imagen = $fila["imagen"];
            $aResultado[] = $entidadAux;
        }
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }

    // Para vincular pedidos de canales externos (WooCommerce) a productos propios por SKU.
    // Devuelve null si no hay match — el llamador decide qué hacer (no crear la línea, avisar, etc.).
    public function obtenerPorSku($sku){
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT idproducto, fk_idempresa, nombre, sku, fk_idtipoproducto, cantidad, stock_minimo, precio, costo, descripcion, imagen
             FROM productos WHERE sku = ? AND fk_idempresa = ? LIMIT 1"
        );
        $stmt->bind_param("si", $sku, $fkIdEmpresa);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        if (!$fila) {
            return null;
        }
        $this->idproducto = $fila["idproducto"];
        $this->fk_idempresa = $fila["fk_idempresa"];
        $this->nombre = $fila["nombre"];
        $this->sku = $fila["sku"];
        $this->fk_idtipoproducto = $fila["fk_idtipoproducto"];
        $this->cantidad = $fila["cantidad"];
        $this->stock_minimo = $fila["stock_minimo"];
        $this->precio = $fila["precio"];
        $this->costo = $fila["costo"];
        $this->descripcion = $fila["descripcion"];
        $this->imagen = $fila["imagen"];
        return $this;
    }

    public function obtenerConStockBajo(){
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT idproducto, nombre, cantidad, stock_minimo
                FROM productos
                WHERE fk_idempresa = ? AND stock_minimo > 0 AND cantidad <= stock_minimo
                ORDER BY (cantidad - stock_minimo) ASC"
        );
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $aResultado = array();
        while ($fila = $resultado->fetch_assoc()) {
            $aResultado[] = $fila;
        }
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }

}


?>
