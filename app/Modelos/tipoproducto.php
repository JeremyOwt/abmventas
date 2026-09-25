<?php
require_once __DIR__ . '/../Core/conexion.php';
// true si el tipo de producto existe y es de la empresa actual. Para validar el id que llega del
// formulario de producto: sin esto se podía asociar un producto a un tipo de otra empresa.
function tipoProductoValido($idTipoProducto) {
    $idTipoProducto = intval($idTipoProducto);
    if ($idTipoProducto <= 0) {
        return false;
    }
    $mysqli = obtenerConexion();
    $fkIdEmpresa = empresaActual();
    $stmt = $mysqli->prepare("SELECT 1 FROM tipo_productos WHERE idtipoproducto = ? AND fk_idempresa = ?");
    $stmt->bind_param("ii", $idTipoProducto, $fkIdEmpresa);
    $stmt->execute();
    $existe = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();
    $mysqli->close();
    return $existe;
}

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
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("INSERT INTO tipo_productos (fk_idempresa, nombre) VALUES (?, ?)");
        $stmt->bind_param("is", $fkIdEmpresa, $this->nombre);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $this->idtipoproducto = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar(){
        $mysqli = obtenerConexion();
        $idtipoproducto = intval($this->idtipoproducto);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("UPDATE tipo_productos SET nombre = ? WHERE idtipoproducto = ? AND fk_idempresa = ?");
        $stmt->bind_param("sii", $this->nombre, $idtipoproducto, $fkIdEmpresa);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar(){
        $mysqli = obtenerConexion();
        $idtipoproducto = intval($this->idtipoproducto);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("DELETE FROM tipo_productos WHERE idtipoproducto = ? AND fk_idempresa = ?");
        $stmt->bind_param("ii", $idtipoproducto, $fkIdEmpresa);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $idtipoproducto = intval($this->idtipoproducto);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT idtipoproducto, nombre FROM tipo_productos WHERE idtipoproducto = ? AND fk_idempresa = ?");
        $stmt->bind_param("ii", $idtipoproducto, $fkIdEmpresa);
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
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT
                    idtipoproducto,
                    nombre
                FROM tipo_productos WHERE fk_idempresa = ?"
        );
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();

        $aResultado = array();
        while($fila = $resultado->fetch_assoc()){
            $entidadAux = new TipoProducto();
            $entidadAux->idtipoproducto = $fila["idtipoproducto"];
            $entidadAux->nombre = $fila["nombre"];
            $aResultado[] = $entidadAux;
        }
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }

}


?>
