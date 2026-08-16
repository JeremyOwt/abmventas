<?php
require_once __DIR__ . '/../Core/conexion.php';
class Producto {
    private $idproducto;
    private $nombre;
    private $fk_idtipoproducto;
    private $cantidad;
    private $stock_minimo;
    private $precio;
    private $costo;
    private $descripcion;
    private $imagen;

    public function __construct(){
        $this->cantidad = 0;
        $this->stock_minimo = 0;
        $this->precio = 0.0;
        $this->costo = 0.0;
    }

    public function __get($atributo) {
        return $this->$atributo;
    }

    public function __set($atributo, $valor) {
        $this->$atributo = $valor;
        return $this;
    }

    public function margen() {
        if ($this->precio > 0) {
            return (($this->precio - $this->costo) / $this->precio) * 100;
        }
        return 0;
    }

    public function stockBajo() {
        return $this->stock_minimo > 0 && $this->cantidad <= $this->stock_minimo;
    }

    public function cargarFormulario($request){
        $this->idproducto = isset($request["id"])? $request["id"] : "";
        $this->nombre = isset($request["txtNombre"])? $request["txtNombre"] : "";
        $this->fk_idtipoproducto = isset($request["lstTipoProducto"])? $request["lstTipoProducto"] : "";
        $this->cantidad = isset($request["txtCantidad"])? $request["txtCantidad"]: 0;
        $this->stock_minimo = isset($request["txtStockMinimo"])? $request["txtStockMinimo"]: 0;
        $this->precio = isset($request["txtPrecio"])? $request["txtPrecio"]: 0;
        $this->costo = isset($request["txtCosto"])? $request["txtCosto"]: 0;
        $this->descripcion = isset($request["txtDescripcion"])? $request["txtDescripcion"] : "";
    }

    public function insertar(){
        $mysqli = obtenerConexion();
        $fkIdTipoProducto = intval($this->fk_idtipoproducto);
        $cantidad = intval($this->cantidad);
        $stockMinimo = intval($this->stock_minimo);
        $precio = floatval($this->precio);
        $costo = floatval($this->costo);
        $stmt = $mysqli->prepare(
            "INSERT INTO productos (nombre, fk_idtipoproducto, cantidad, stock_minimo, precio, costo, descripcion, imagen) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("siiiddss", $this->nombre, $fkIdTipoProducto, $cantidad, $stockMinimo, $precio, $costo, $this->descripcion, $this->imagen);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $this->idproducto = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar(){
        $mysqli = obtenerConexion();
        $fkIdTipoProducto = intval($this->fk_idtipoproducto);
        $cantidad = intval($this->cantidad);
        $stockMinimo = intval($this->stock_minimo);
        $precio = floatval($this->precio);
        $costo = floatval($this->costo);
        $idproducto = intval($this->idproducto);
        $stmt = $mysqli->prepare(
            "UPDATE productos SET nombre = ?, fk_idtipoproducto = ?, cantidad = ?, stock_minimo = ?, precio = ?, costo = ?, descripcion = ?, imagen = ? WHERE idproducto = ?"
        );
        $stmt->bind_param("siiiddssi", $this->nombre, $fkIdTipoProducto, $cantidad, $stockMinimo, $precio, $costo, $this->descripcion, $this->imagen, $idproducto);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar(){
        $mysqli = obtenerConexion();
        $idproducto = intval($this->idproducto);
        $stmt = $mysqli->prepare("DELETE FROM productos WHERE idproducto = ?");
        $stmt->bind_param("i", $idproducto);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $idproducto = intval($this->idproducto);
        $stmt = $mysqli->prepare(
            "SELECT idproducto, nombre, fk_idtipoproducto, cantidad, stock_minimo, precio, costo, descripcion, imagen FROM productos WHERE idproducto = ?"
        );
        $stmt->bind_param("i", $idproducto);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if($fila = $resultado->fetch_assoc()){
            $this->idproducto = $fila["idproducto"];
            $this->nombre = $fila["nombre"];
            $this->fk_idtipoproducto = $fila["fk_idtipoproducto"];
            $this->cantidad = $fila["cantidad"];
            $this->stock_minimo = $fila["stock_minimo"];
            $this->precio = $fila["precio"];
            $this->costo = $fila["costo"];
            $this->descripcion = $fila["descripcion"];
            $this->imagen = $fila["imagen"];
        }
        $stmt->close();
        $mysqli->close();
        return $this;
    }

    public function obtenerTodos(){
        $mysqli = obtenerConexion();
        $sql = "SELECT
                    idproducto,
                    nombre,
                    fk_idtipoproducto,
                    cantidad,
                    stock_minimo,
                    precio,
                    costo,
                    descripcion,
                    imagen
                FROM productos ORDER BY idproducto DESC";
        if (!$resultado = $mysqli->query($sql)) {
            printf("Error en query: %s\n", $mysqli->error . " " . $sql);
        }

        $aResultado = array();
        if($resultado){
            while($fila = $resultado->fetch_assoc()){
                $entidadAux = new Producto();
                $entidadAux->idproducto = $fila["idproducto"];
                $entidadAux->nombre = $fila["nombre"];
                $entidadAux->fk_idtipoproducto = $fila["fk_idtipoproducto"];
                $entidadAux->cantidad = $fila["cantidad"];
                $entidadAux->stock_minimo = $fila["stock_minimo"];
                $entidadAux->precio = $fila["precio"];
                $entidadAux->costo = $fila["costo"];
                $entidadAux->descripcion = $fila["descripcion"];
                $entidadAux->imagen = $fila["imagen"];
                $aResultado[] = $entidadAux;
            }
        }
        $mysqli->close();
        return $aResultado;
    }

    public function obtenerConStockBajo(){
        $mysqli = obtenerConexion();
        $sql = "SELECT idproducto, nombre, cantidad, stock_minimo
                FROM productos
                WHERE stock_minimo > 0 AND cantidad <= stock_minimo
                ORDER BY (cantidad - stock_minimo) ASC";
        $resultado = $mysqli->query($sql);
        $aResultado = array();
        if ($resultado) {
            while ($fila = $resultado->fetch_assoc()) {
                $aResultado[] = $fila;
            }
        }
        $mysqli->close();
        return $aResultado;
    }

}


?>
