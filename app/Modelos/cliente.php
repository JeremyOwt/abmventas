<?php

require_once __DIR__ . '/../Core/conexion.php';

class Cliente
{
    // Condición frente al IVA del cliente, con los códigos de ARCA (FEParamGetCondicionIvaReceptor).
    // La RG 5616 obliga a informarla en cada comprobante electrónico.
    const CONDICIONES_IVA = [
        5 => "Consumidor Final",
        1 => "IVA Responsable Inscripto",
        6 => "Responsable Monotributo",
        13 => "Monotributista Social",
        16 => "Monotributo Trabajador Independiente Promovido",
        4 => "IVA Sujeto Exento",
        7 => "Sujeto No Categorizado",
        15 => "IVA No Alcanzado",
        10 => "IVA Liberado – Ley N° 19.640",
    ];

    public $idcliente;
    public $fk_idempresa;
    public $nombre;
    public $cuit;
    public $condicion_iva_id;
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
        // Solo dígitos: se acepta 20-12345678-9 o 20123456789 y se guarda sin guiones.
        $this->cuit = isset($request["txtCuit"]) ? preg_replace('/[^0-9]/', '', (string)$request["txtCuit"]) : "";
        $condicion = isset($request["lstCondicionIva"]) ? intval($request["lstCondicionIva"]) : 5;
        $this->condicion_iva_id = isset(self::CONDICIONES_IVA[$condicion]) ? $condicion : 5;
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
        $sql = "INSERT INTO clientes (fk_idempresa, nombre, cuit, condicion_iva_id, correo, telefono, fecha_nac, fk_idprovincia, fk_idlocalidad) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            { error_log("Error en query: " . $mysqli->error); die("Error interno al guardar los datos."); }
        }
        $fkIdEmpresa = empresaActual();
        // fk_idprovincia y fecha_nac tienen que viajar como NULL de verdad (no 0 / "") cuando no
        // hay dato — 0 rompe la FK a provincias, y "" en una columna DATE con NO_ZERO_DATE tira
        // el mismo error de "cannot be null" que ya pisamos una vez con ventas.fecha.
        $fkIdProvincia = !empty($this->fk_idprovincia) ? intval($this->fk_idprovincia) : null;
        $fkIdLocalidad = $this->fk_idlocalidad !== null && $this->fk_idlocalidad !== "" ? intval($this->fk_idlocalidad) : null;
        $fechaNac = !empty($this->fecha_nac) ? $this->fecha_nac : null;
        $condicionIva = $this->condicion_iva_id !== null && $this->condicion_iva_id !== "" ? intval($this->condicion_iva_id) : null;
        $stmt->bind_param("ississsii", $fkIdEmpresa, $this->nombre, $this->cuit, $condicionIva, $this->correo, $this->telefono, $fechaNac, $fkIdProvincia, $fkIdLocalidad);
        if (!$stmt->execute()) {
            { error_log("Error en query: " . $stmt->error); die("Error interno al guardar los datos."); }
        }
        $this->idcliente = $stmt->insert_id;
        $stmt->close();
        $mysqli->close();
    }

    public function actualizar()
    {
        $mysqli = obtenerConexion();
        $sql = "UPDATE clientes SET nombre = ?, cuit = ?, condicion_iva_id = ?, correo = ?, telefono = ?, fecha_nac = ?, fk_idprovincia = ?, fk_idlocalidad = ? WHERE idcliente = ? AND fk_idempresa = ?";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            { error_log("Error en query: " . $mysqli->error); die("Error interno al guardar los datos."); }
        }
        $fkIdProvincia = intval($this->fk_idprovincia);
        $fkIdLocalidad = $this->fk_idlocalidad !== null && $this->fk_idlocalidad !== "" ? intval($this->fk_idlocalidad) : null;
        $idcliente = intval($this->idcliente);
        $fkIdEmpresa = empresaActual();
        $condicionIva = $this->condicion_iva_id !== null && $this->condicion_iva_id !== "" ? intval($this->condicion_iva_id) : null;
        $stmt->bind_param("ssisssiiii", $this->nombre, $this->cuit, $condicionIva, $this->correo, $this->telefono, $this->fecha_nac, $fkIdProvincia, $fkIdLocalidad, $idcliente, $fkIdEmpresa);
        if (!$stmt->execute()) {
            { error_log("Error en query: " . $stmt->error); die("Error interno al guardar los datos."); }
        }
        $stmt->close();
        $mysqli->close();
    }

    public function eliminar()
    {
        $mysqli = obtenerConexion();
        $sql = "DELETE FROM clientes WHERE idcliente = ? AND fk_idempresa = ?";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            { error_log("Error en query: " . $mysqli->error); die("Error interno al guardar los datos."); }
        }
        $idcliente = intval($this->idcliente);
        $fkIdEmpresa = empresaActual();
        $stmt->bind_param("ii", $idcliente, $fkIdEmpresa);
        if (!$stmt->execute()) {
            { error_log("Error en query: " . $stmt->error); die("Error interno al guardar los datos."); }
        }
        $stmt->close();
        $mysqli->close();
    }

    // Para el alta automática de clientes desde pedidos de canales externos (WooCommerce):
    // busca por correo dentro de la empresa actual antes de crear uno nuevo, para no duplicar
    // al mismo comprador en cada pedido.
    public function obtenerPorCorreo($correo)
    {
        $mysqli = obtenerConexion();
        $sql = "SELECT idcliente, nombre, cuit, correo, telefono, fecha_nac, fk_idprovincia, fk_idlocalidad FROM clientes WHERE correo = ? AND fk_idempresa = ? LIMIT 1";
        $stmt = $mysqli->prepare($sql);
        $fkIdEmpresa = empresaActual();
        $stmt->bind_param("si", $correo, $fkIdEmpresa);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $mysqli->close();
        if (!$fila) {
            return null;
        }
        $this->idcliente = $fila["idcliente"];
        $this->fk_idempresa = $fkIdEmpresa;
        $this->nombre = $fila["nombre"];
        $this->cuit = $fila["cuit"];
        $this->correo = $fila["correo"];
        $this->telefono = $fila["telefono"];
        $this->fecha_nac = $fila["fecha_nac"];
        $this->fk_idprovincia = $fila["fk_idprovincia"];
        $this->fk_idlocalidad = $fila["fk_idlocalidad"];
        return $this;
    }

    public function obtenerPorId()
    {
        $mysqli = obtenerConexion();
        $sql = "SELECT idcliente, nombre, cuit, condicion_iva_id, correo, telefono, fecha_nac, fk_idprovincia, fk_idlocalidad FROM clientes WHERE idcliente = ? AND fk_idempresa = ?";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            { error_log("Error en query: " . $mysqli->error); die("Error interno al guardar los datos."); }
        }
        $idcliente = intval($this->idcliente);
        $fkIdEmpresa = empresaActual();
        $stmt->bind_param("ii", $idcliente, $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if ($fila = $resultado->fetch_assoc()) {
            $this->idcliente = $fila["idcliente"];
            $this->fk_idempresa = $fkIdEmpresa;
            $this->nombre = $fila["nombre"];
            $this->cuit = $fila["cuit"];
            $this->condicion_iva_id = $fila["condicion_iva_id"];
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

    // true si el cliente existe y es de la empresa actual. Para validar ids de cliente que llegan
    // desde un formulario (ej. la venta) antes de guardarlos.
    public static function perteneceAEmpresaActual($idCliente)
    {
        $mysqli = obtenerConexion();
        $idCliente = intval($idCliente);
        $fkIdEmpresa = empresaActual();
        $stmt = $mysqli->prepare("SELECT 1 FROM clientes WHERE idcliente = ? AND fk_idempresa = ?");
        $stmt->bind_param("ii", $idCliente, $fkIdEmpresa);
        $stmt->execute();
        $existe = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        $mysqli->close();
        return $existe;
    }

    public function obtenerTodos()
    {
        $mysqli = obtenerConexion();
        $fkIdEmpresa = empresaActual();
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
                WHERE c.fk_idempresa = ?
                ORDER BY c.nombre ASC";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            { error_log("Error en query: " . $mysqli->error); die("Error interno al guardar los datos."); }
        }
        $stmt->bind_param("i", $fkIdEmpresa);
        $stmt->execute();
        $resultado = $stmt->get_result();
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
        $stmt->close();
        $mysqli->close();
        return $aResultado;
    }
}