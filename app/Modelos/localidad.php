<?php
require_once __DIR__ . '/../Core/conexion.php';
class Localidad{
    private $idlocalidad;
    private $nombre;
    private $fk_idprovincia;
    private $cod_postal;
    private $provincia;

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
        $this->idlocalidad = isset($request["id"]) ? intval($request["id"]) : 0;
        $this->nombre = isset($request["txtNombre"]) ? trim($request["txtNombre"]) : "";
        $this->cod_postal = isset($request["txtCodPostal"]) ? trim($request["txtCodPostal"]) : "";
        $this->fk_idprovincia = isset($request["lstProvincia"]) ? intval($request["lstProvincia"]) : 0;
    }

    public function insertar(){
        $mysqli = obtenerConexion();
        $fkIdProvincia = intval($this->fk_idprovincia);
        $stmt = $mysqli->prepare(
            "INSERT INTO localidades (nombre, cod_postal, fk_idprovincia) VALUES (?, ?, ?)"
        );
        $stmt->bind_param("ssi", $this->nombre, $this->cod_postal, $fkIdProvincia);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $this->idlocalidad = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar(){
        $mysqli = obtenerConexion();
        $fkIdProvincia = intval($this->fk_idprovincia);
        $idlocalidad = intval($this->idlocalidad);
        $stmt = $mysqli->prepare(
            "UPDATE localidades SET nombre = ?, cod_postal = ?, fk_idprovincia = ? WHERE idlocalidad = ?"
        );
        $stmt->bind_param("ssii", $this->nombre, $this->cod_postal, $fkIdProvincia, $idlocalidad);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar(){
        $mysqli = obtenerConexion();
        $idlocalidad = intval($this->idlocalidad);
        $stmt = $mysqli->prepare("DELETE FROM localidades WHERE idlocalidad = ?");
        $stmt->bind_param("i", $idlocalidad);
        if (!$stmt->execute()) {
            error_log("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $idlocalidad = intval($this->idlocalidad);
        $stmt = $mysqli->prepare(
            "SELECT idlocalidad, nombre, cod_postal, fk_idprovincia FROM localidades WHERE idlocalidad = ?"
        );
        $stmt->bind_param("i", $idlocalidad);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idlocalidad = $fila["idlocalidad"];
            $this->nombre = $fila["nombre"];
            $this->cod_postal = $fila["cod_postal"];
            $this->fk_idprovincia = $fila["fk_idprovincia"];
        }
        $stmt->close();
        $mysqli->close();
        return $this;
    }

    public function obtenerTodos(){
        $mysqli = obtenerConexion();
        $sql = "SELECT
                    l.idlocalidad,
                    l.nombre,
                    l.cod_postal,
                    l.fk_idprovincia,
                    p.nombre AS provincia
                FROM localidades l
                LEFT JOIN provincias p ON l.fk_idprovincia = p.idprovincia
                ORDER BY p.nombre ASC, l.nombre ASC";
        if (!$resultado = $mysqli->query($sql)) {
            error_log("Error en query: " . $mysqli->error . " " . $sql);
        }
        $aResultado = array();
        if($resultado){
            while($fila = $resultado->fetch_assoc()){
                $entidadAux = new Localidad();
                $entidadAux->idlocalidad = $fila["idlocalidad"];
                $entidadAux->nombre = $fila["nombre"];
                $entidadAux->cod_postal = $fila["cod_postal"];
                $entidadAux->fk_idprovincia = $fila["fk_idprovincia"];
                $entidadAux->provincia = $fila["provincia"];
                $aResultado[] = $entidadAux;
            }
        }
        $mysqli->close();
        return $aResultado;
    }

    public function obtenerPorProvincia($idProvincia){
        $aLocalidades = null;
        $mysqli = obtenerConexion();
        $idProvincia = intval($idProvincia);
        $stmt = $mysqli->prepare(
            "SELECT idlocalidad, nombre, cod_postal FROM localidades WHERE fk_idprovincia = ? ORDER BY nombre ASC"
        );
        $stmt->bind_param("i", $idProvincia);
        $stmt->execute();
        $resultado = $stmt->get_result();

        while ($fila = $resultado->fetch_assoc()) {
            $aLocalidades[] = array(
                "idlocalidad" => $fila["idlocalidad"],
                "nombre" => $fila["nombre"],
                "cod_postal" => $fila["cod_postal"]);

        }
        $stmt->close();
        $mysqli->close();
        return $aLocalidades;
    }

}


?>
