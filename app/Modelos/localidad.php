<?php
require_once __DIR__ . '/../Core/conexion.php';

// Localidades = datos de referencia compartidos por todas las empresas (la tabla no tiene
// fk_idempresa). Por eso son de SOLO LECTURA desde la app: si cualquier usuario pudiera
// editarlas, una empresa estaría modificando datos que ven todas las demás. Se cargan y
// actualizan con database/seeds/localidades.sql.
class Localidad {

    // [['idlocalidad', 'nombre', 'cod_postal'], ...] de una provincia, ordenadas por nombre.
    // Siempre devuelve un array (vacío si la provincia no tiene localidades).
    public function obtenerPorProvincia($idProvincia){
        $aLocalidades = array();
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
