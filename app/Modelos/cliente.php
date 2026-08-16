<?php

require_once __DIR__ . '/../Core/conexion.php';

class Cliente
{
    public $idcliente;
    public $nombre;
    public $cuit;
    public $correo;
    public $telefono;
    public $fecha_nac;
    public $provincia;
    public $fk_idprovincia;
    public $fk_idlocalidad;
    public $localidad;
    public $domicilio;

    public function cargarFormulario($request)
    {
        $this->idcliente = isset($request["id"]) ? intval($request["id"]) : 0;
        $this->nombre = isset($request["txtNombre"]) ? trim($request["txtNombre"]) : "";
        $this->cuit = isset($request["txtCuit"]) ? trim($request["txtCuit"]) : "";
        $this->correo = isset($request["txtCorreo"]) ? trim($request["txtCorreo"]) : "";
        $this->telefono = isset($request["txtTelefono"]) ? trim($request["txtTelefono"]) : "";
        if (isset($request["txtFechaNac"]) && $request["txtFechaNac"] !== "") {
            $this->fecha_nac = $request["txtFechaNac"];
        } elseif (isset($request["txtAnioNac"], $request["txtMesNac"], $request["txtDiaNac"]) && $request["txtAnioNac"] !== "" && $request["txtMesNac"] !== "" && $request["txtDiaNac"] !== "") {
            $this->fecha_nac = sprintf("%04d-%02d-%02d", intval($request["txtAnioNac"]), intval($request["txtMesNac"]), intval($request["txtDiaNac"]));
        } else {
            $this->fecha_nac = "";
        }
        $this->fk_idprovincia = isset($request["lstProvincia"]) ? intval($request["lstProvincia"]) : 0;
        $this->fk_idlocalidad = isset($request["lstLocalidad"]) && $request["lstLocalidad"] !== "" ? intval($request["lstLocalidad"]) : null;
        $this->domicilio = isset($request["txtDomicilio"]) ? trim($request["txtDomicilio"]) : "";
    }

    public function insertar()
    {
        $mysqli = obtenerConexion();
        $sql = "INSERT INTO clientes (nombre, cuit, correo, telefono, fecha_nac, fk_idprovincia, fk_idlocalidad) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            die("Error en query: " . $mysqli->error);
        }
        $fkIdProvincia = intval($this->fk_idprovincia);
        $fkIdLocalidad = $this->fk_idlocalidad !== null && $this->fk_idlocalidad !== "" ? intval($this->fk_idlocalidad) : null;
        $stmt->bind_param("sssssii", $this->nombre, $this->cuit, $this->correo, $this->telefono, $this->fecha_nac, $fkIdProvincia, $fkIdLocalidad);
        if (!$stmt->execute()) {
            die("Error en query: " . $stmt->error);
        }
        $this->idcliente = $stmt->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar()
    {
        $mysqli = obtenerConexion();
        $sql = "UPDATE clientes SET nombre = ?, cuit = ?, correo = ?, telefono = ?, fecha_nac = ?, fk_idprovincia = ?, fk_idlocalidad = ? WHERE idcliente = ?";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            die("Error en query: " . $mysqli->error);
        }
        $fkIdProvincia = intval($this->fk_idprovincia);
        $fkIdLocalidad = $this->fk_idlocalidad !== null && $this->fk_idlocalidad !== "" ? intval($this->fk_idlocalidad) : null;
        $idcliente = intval($this->idcliente);
        $stmt->bind_param("sssssiii", $this->nombre, $this->cuit, $this->correo, $this->telefono, $this->fecha_nac, $fkIdProvincia, $fkIdLocalidad, $idcliente);
        if (!$stmt->execute()) {
            die("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar()
    {
        $mysqli = obtenerConexion();
        $sql = "DELETE FROM clientes WHERE idcliente = ?";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            die("Error en query: " . $mysqli->error);
        }
        $idcliente = intval($this->idcliente);
        $stmt->bind_param("i", $idcliente);
        if (!$stmt->execute()) {
            die("Error en query: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorId()
    {
        $mysqli = obtenerConexion();
        $sql = "SELECT idcliente, nombre, cuit, correo, telefono, fecha_nac, fk_idprovincia, fk_idlocalidad FROM clientes WHERE idcliente = ?";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            die("Error en query: " . $mysqli->error);
        }
        $idcliente = intval($this->idcliente);
        $stmt->bind_param("i", $idcliente);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if ($fila = $resultado->fetch_assoc()) {
            $this->idcliente = $fila["idcliente"];
            $this->nombre = $fila["nombre"];
            $this->cuit = $fila["cuit"];
            $this->correo = $fila["correo"];
            $this->telefono = $fila["telefono"];
            $this->fecha_nac = $fila["fecha_nac"];
            $this->fk_idprovincia = $fila["fk_idprovincia"];
            $this->fk_idlocalidad = $fila["fk_idlocalidad"];
        }
        $stmt->close();
        $mysqli->close();
        return $this;
    }

    public function obtenerTodos()
    {
        $mysqli = obtenerConexion();
        $sql = "SELECT
                    c.idcliente,
                    c.nombre,
                    c.cuit,
                    c.correo,
                    c.telefono,
                    c.fecha_nac,
                    c.fk_idprovincia,
                    c.fk_idlocalidad,
                    p.nombre AS provincia,
                    l.nombre AS localidad
                FROM clientes c
                LEFT JOIN provincias p ON c.fk_idprovincia = p.idprovincia
                LEFT JOIN localidades l ON c.fk_idlocalidad = l.idlocalidad
                ORDER BY c.nombre ASC";
        $resultado = $mysqli->query($sql);
        if (!$resultado) {
            die("Error en query: " . $mysqli->error);
        }
        $aResultado = array();
        while ($fila = $resultado->fetch_assoc()) {
            $cliente = new Cliente();
            $cliente->idcliente = $fila["idcliente"];
            $cliente->nombre = $fila["nombre"];
            $cliente->cuit = $fila["cuit"];
            $cliente->correo = $fila["correo"];
            $cliente->telefono = $fila["telefono"];
            $cliente->fecha_nac = $fila["fecha_nac"];
            $cliente->fk_idprovincia = $fila["fk_idprovincia"];
            $cliente->fk_idlocalidad = $fila["fk_idlocalidad"];
            $cliente->provincia = $fila["provincia"];
            $cliente->localidad = $fila["localidad"];
            $aResultado[] = $cliente;
        }
        $mysqli->close();
        return $aResultado;
    }
}