<?php
require_once __DIR__ . '/../Core/conexion.php';

class Usuario {
    private $idusuario;
    private $fk_idempresa;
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

    // El llamador tiene que setear fk_idempresa antes de insertar (registrar.php lo setea a la
    // empresa recién creada; usuario-formulario.php lo setea a empresaActual() del admin logueado).
    public function insertar(){
        $mysqli = obtenerConexion();
        $fkIdEmpresa = intval($this->fk_idempresa);
        $stmt = $mysqli->prepare(
            "INSERT INTO usuarios (fk_idempresa, usuario, clave, nombre, apellido, correo, rol) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("issssss", $fkIdEmpresa, $this->usuario, $this->clave, $this->nombre, $this->apellido, $this->correo, $this->rol);
        if (!$stmt->execute()) {
            error_log("Error al insertar usuario: " . $stmt->error);
        }
        $this->idusuario = $mysqli->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    // Scopeado a empresaActual(): un admin no puede editar un usuario de otra empresa
    // adivinando el id en la URL.
    public function actualizar(){
        $mysqli = obtenerConexion();
        $this->idusuario = (int)$this->idusuario;
        $fkIdEmpresa = empresaActual();

        if($this->clave != ""){
            $stmt = $mysqli->prepare(
                "UPDATE usuarios SET usuario = ?, nombre = ?, apellido = ?, clave = ?, correo = ?, rol = ? WHERE idusuario = ? AND fk_idempresa = ?"
            );
            $stmt->bind_param("ssssssii", $this->usuario, $this->nombre, $this->apellido, $this->clave, $this->correo, $this->rol, $this->idusuario, $fkIdEmpresa);
        } else {
            $stmt = $mysqli->prepare(
                "UPDATE usuarios SET usuario = ?, nombre = ?, apellido = ?, correo = ?, rol = ? WHERE idusuario = ? AND fk_idempresa = ?"
            );
            $stmt->bind_param("sssssii", $this->usuario, $this->nombre, $this->apellido, $this->correo, $this->rol, $this->idusuario, $fkIdEmpresa);
        }
        if (!$stmt->execute()) {
            error_log("Error al actualizar usuario: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    // Scopeado a empresaActual(): un admin no puede borrar un usuario de otra empresa
    // adivinando el id en la URL, aunque usuario/correo sean únicos a nivel global.
    public function eliminar(){
        $mysqli = obtenerConexion();
        $this->idusuario = (int)$this->idusuario;
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("DELETE FROM usuarios WHERE idusuario = ? AND fk_idempresa = ?");
        $stmt->bind_param("ii", $this->idusuario, $fkIdEmpresa);
        if (!$stmt->execute()) {
            error_log("Error al eliminar usuario: " . $stmt->error);
        }
        $stmt->close();
        $mysqli->close();
    }

    // Scopeado a empresaActual() por la misma razón que eliminar().
    public function obtenerPorId(){
        $mysqli = obtenerConexion();
        $this->idusuario = (int)$this->idusuario;
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare(
            "SELECT idusuario, fk_idempresa, usuario, clave, nombre, apellido, correo, rol FROM usuarios WHERE idusuario = ? AND fk_idempresa = ?"
        );
        $stmt->bind_param("ii", $this->idusuario, $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idusuario = $fila["idusuario"];
            $this->fk_idempresa = $fila["fk_idempresa"];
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
        // usuario/correo son únicos a nivel global (no por empresa) — ver obtenerTodos() para el
        // filtro por empresa que sí corresponde. Esto se usa tanto en el login (todavía sin
        // empresa en sesión) como para chequear duplicados al crear/editar un usuario.
        $stmt = $mysqli->prepare(
            "SELECT idusuario, fk_idempresa, usuario, clave, nombre, apellido, correo, rol FROM usuarios WHERE usuario = ? AND idusuario <> ?"
        );
        $stmt->bind_param("si", $usuario, $idusuario);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idusuario = $fila["idusuario"];
            $this->fk_idempresa = $fila["fk_idempresa"];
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
            "SELECT idusuario, fk_idempresa, usuario, clave, nombre, apellido, correo, rol FROM usuarios WHERE correo = ? AND idusuario <> ?"
        );
        $stmt->bind_param("si", $correo, $idusuario);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if($fila = $resultado->fetch_assoc()){
            $this->idusuario = $fila["idusuario"];
            $this->fk_idempresa = $fila["fk_idempresa"];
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

    // A diferencia de obtenerPorUsuario/obtenerPorCorreo, esta SÍ filtra por empresa: es la
    // que alimenta usuario-listado.php, y un admin solo puede ver/gestionar su propio equipo.
    public function obtenerTodos(){
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT idusuario, fk_idempresa, usuario, clave, nombre, apellido, correo, rol FROM usuarios WHERE fk_idempresa = ?");
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $aResultado = array();
        while($fila = $resultado->fetch_assoc()){
            $entidadAux = new Usuario();
            $entidadAux->idusuario = $fila["idusuario"];
            $entidadAux->fk_idempresa = $fila["fk_idempresa"];
            $entidadAux->usuario = $fila["usuario"];
            $entidadAux->clave = $fila["clave"];
            $entidadAux->nombre = $fila["nombre"];
            $entidadAux->apellido = $fila["apellido"];
            $entidadAux->correo = $fila["correo"];
            $entidadAux->rol = $fila["rol"];
            $aResultado[] = $entidadAux;
        }
        $stmt->close();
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

