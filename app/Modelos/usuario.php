<?php
require_once __DIR__ . '/../Core/conexion.php';

class Usuario {
    private $idusuario;
    private $usuario;
    private $clave;
    private $nombre;
    private $apellido;
    private $correo;
    private $rol;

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
        $this->idusuario = isset($request["id"])? $request["id"] : "";
        $this->usuario = isset($request["txtUsuario"])? $request["txtUsuario"] : "";
        $this->clave = isset($request["txtClave"]) && $request["txtClave"] != "" ? $this->encriptarClave($request["txtClave"]) : "";
        $this->nombre = isset($request["txtNombre"])? $request["txtNombre"] : "";
        $this->apellido = isset($request["txtApellido"])? $request["txtApellido"]: "";
        $this->correo = isset($request["txtCorreo"])? $request["txtCorreo"]: "";
        $this->rol = isset($request["lstRol"]) && in_array($request["lstRol"], array("administrador", "vendedor")) ? $request["lstRol"] : "vendedor";
    }

    public function insertar(){
        $mysqli = obtenerConexion();
        $stmt = $mysqli->prepare(
            "INSERT INTO usuarios (usuario, clave, nombre, apellido, correo, rol) VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("ssssss", $this->usuario, $this->clave, $this->nombre, $this->apellido, $this->correo, $this->rol);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $this->idusuario = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar(){
        $mysqli = obtenerConexion();
        $this->idusuario = (int)$this->idusuario;

        if($this->clave != ""){
            $stmt = $mysqli->prepare(
                "UPDATE usuarios SET usuario = ?, nombre = ?, apellido = ?, clave = ?, correo = ?, rol = ? WHERE idusuario = ?"
            );
            $stmt->bind_param("ssssssi", $this->usuario, $this->nombre, $this->apellido, $this->clave, $this->correo, $this->rol, $this->idusuario);
        } else {
            $stmt = $mysqli->prepare(
                "UPDATE usuarios SET usuario = ?, nombre = ?, apellido = ?, correo = ?, rol = ? WHERE idusuario = ?"
            );
            $stmt->bind_param("sssssi", $this->usuario, $this->nombre, $this->apellido, $this->correo, $this->rol, $this->idusuario);
        }
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar(){
        $mysqli = obtenerConexion();
        $this->idusuario = (int)$this->idusuario;
        $stmt = $mysqli->prepare("DELETE FROM usuarios WHERE idusuario = ?");
        $stmt->bind_param("i", $this->idusuario);
        if (!$stmt->execute()) {
            printf("Error en query: %s\n", $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $this->idusuario = (int)$this->idusuario;
        $stmt = $mysqli->prepare(
            "SELECT idusuario, usuario, clave, nombre, apellido, correo, rol FROM usuarios WHERE idusuario = ?"
        );
        $stmt->bind_param("i", $this->idusuario);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idusuario = $fila["idusuario"];
            $this->usuario = $fila["usuario"];
            $this->clave = $fila["clave"];
            $this->nombre = $fila["nombre"];
            $this->apellido = $fila["apellido"];
            $this->correo = $fila["correo"];
            $this->rol = $fila["rol"];
        }
        $stmt->close();
        $mysqli->close();
    }

    public function obtenerPorUsuario($usuario, $idusuario=0){
        $mysqli = obtenerConexion();
        $idusuario = (int)$idusuario;
        $stmt = $mysqli->prepare(
            "SELECT idusuario, usuario, clave, nombre, apellido, correo, rol FROM usuarios WHERE usuario = ? AND idusuario <> ?"
        );
        $stmt->bind_param("si", $usuario, $idusuario);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idusuario = $fila["idusuario"];
            $this->usuario = $fila["usuario"];
            $this->clave = $fila["clave"];
            $this->nombre = $fila["nombre"];
            $this->apellido = $fila["apellido"];
            $this->correo = $fila["correo"];
            $this->rol = $fila["rol"];
            $stmt->close();
            $mysqli->close();
            return true;
        } else {
            $stmt->close();
            $mysqli->close();
            return false;
        }
    }

    public function obtenerPorCorreo($correo, $idusuario=0){
        $mysqli = obtenerConexion();
        $idusuario = (int)$idusuario;
        $stmt = $mysqli->prepare(
            "SELECT idusuario, usuario, clave, nombre, apellido, correo, rol FROM usuarios WHERE correo = ? AND idusuario <> ?"
        );
        $stmt->bind_param("si", $correo, $idusuario);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idusuario = $fila["idusuario"];
            $this->usuario = $fila["usuario"];
            $this->clave = $fila["clave"];
            $this->nombre = $fila["nombre"];
            $this->apellido = $fila["apellido"];
            $this->correo = $fila["correo"];
            $this->rol = $fila["rol"];
            $stmt->close();
            $mysqli->close();
            return true;
        } else {
            $stmt->close();
            $mysqli->close();
            return false;
        }
    }

    public function obtenerTodos(){
        $mysqli = obtenerConexion();
        $sql = "SELECT idusuario, usuario, clave, nombre, apellido, correo, rol FROM usuarios";
        if (!$resultado = $mysqli->query($sql)) {
            printf("Error en query: %s\n", $mysqli->error . " " . $sql);
        }
        $aResultado = array();
        if($resultado){
            while($fila = $resultado->fetch_assoc()){
                $entidadAux = new Usuario();
                $entidadAux->idusuario = $fila["idusuario"];
                $entidadAux->usuario = $fila["usuario"];
                $entidadAux->clave = $fila["clave"];
                $entidadAux->nombre = $fila["nombre"];
                $entidadAux->apellido = $fila["apellido"];
                $entidadAux->correo = $fila["correo"];
                $entidadAux->rol = $fila["rol"];
                $aResultado[] = $entidadAux;
            }
        }
        $mysqli->close();
        return $aResultado;
    }

    public function encriptarClave($clave){
        return password_hash($clave, PASSWORD_DEFAULT);
    }

    public function verificarClave($claveIngresada, $claveEnBBDD){
        return password_verify($claveIngresada, $claveEnBBDD);
    }
}

