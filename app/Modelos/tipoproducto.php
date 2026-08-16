<?php
require_once __DIR__ . '/../Core/conexion.php';
class TipoProducto {
    private $idtipoproducto;
    private $nombre;

    public function __construct(){

    }

    public function __get($atributo) {
        return $this->$atributo;
    }

    public function __set($atributo, $valor) {
        $this->$atributo = $valor;
        return $this;
    }

    public function cargarFormulario($request){
        $this->idtipoproducto = isset($request["id"])? $request["id"] : "";
        $this->nombre = isset($request["txtNombre"])? $request["txtNombre"] : "";
    }

    public function insertar(){
        $mysqli = obtenerConexion();
        $stmt = $mysqli->prepare("INSERT INTO tipo_productos (nombre) VALUES (?)");
        $stmt->bind_param("s", $this->nombre);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $this->idtipoproducto = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar(){
        $mysqli = obtenerConexion();
        $idtipoproducto = intval($this->idtipoproducto);
        $stmt = $mysqli->prepare("UPDATE tipo_productos SET nombre = ? WHERE idtipoproducto = ?");
        $stmt->bind_param("si", $this->nombre, $idtipoproducto);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar(){
        $mysqli = obtenerConexion();
        $idtipoproducto = intval($this->idtipoproducto);
        $stmt = $mysqli->prepare("DELETE FROM tipo_productos WHERE idtipoproducto = ?");
        $stmt->bind_param("i", $idtipoproducto);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $idtipoproducto = intval($this->idtipoproducto);
        $stmt = $mysqli->prepare("SELECT idtipoproducto, nombre FROM tipo_productos WHERE idtipoproducto = ?");
        $stmt->bind_param("i", $idtipoproducto);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if($fila = $resultado->fetch_assoc()){
            $this->idtipoproducto = $fila["idtipoproducto"];
            $this->nombre = $fila["nombre"];
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerTodos(){
        $mysqli = obtenerConexion();
        $sql = "SELECT
                    idtipoproducto,
                    nombre
                FROM tipo_productos";
        if (!$resultado = $mysqli->query($sql)) {
            printf("Error en query: %s\n", $mysqli->error . " " . $sql);
        }

        $aResultado = array();
        if($resultado){
            while($fila = $resultado->fetch_assoc()){
                $entidadAux = new TipoProducto();
                $entidadAux->idtipoproducto = $fila["idtipoproducto"];
                $entidadAux->nombre = $fila["nombre"];
                $aResultado[] = $entidadAux;
            }
        }
        $mysqli->close();
        return $aResultado;
    }

}


?>
