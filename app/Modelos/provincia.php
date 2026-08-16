<?php
require_once __DIR__ . '/../Core/conexion.php';
class Provincia {
    public $idprovincia;
    public $nombre;

    public function obtenerTodos() {
        $mysqli = obtenerConexion();
        $sql = "SELECT idprovincia, nombre FROM provincias ORDER BY nombre ASC";
        $aResultado = array();
        if ($resultado = $mysqli->query($sql)) {
            while ($fila = $resultado->fetch_assoc()) {
                $provincia = new Provincia();
                $provincia->idprovincia = $fila["idprovincia"];
                $provincia->nombre = $fila["nombre"];
                $aResultado[] = $provincia;
            }
        }
        $mysqli->close();
        return $aResultado;
    }
}
?>
