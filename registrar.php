<?php

require_once __DIR__ . '/app/Modelos/usuario.php';

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $usuario = new Usuario();

    $clave = $_POST["clave"] ?? "";
    $claveConfirmar = $_POST["clave_confirmar"] ?? "";

    $usuario->usuario = trim($_POST["usuario"] ?? "");
    $usuario->clave = $usuario->encriptarClave($clave);
    $usuario->nombre = trim($_POST["nombre"] ?? "");
    $usuario->apellido = trim($_POST["apellido"] ?? "");
    $usuario->correo = trim($_POST["correo"] ?? "");
    $usuario->rol = "vendedor"; // El alta pública siempre crea vendedores; el rol admin solo lo asigna otro admin desde usuario-formulario.php

    if (
        $usuario->usuario === "" ||
        $clave === "" ||
        $usuario->nombre === "" ||
        $usuario->apellido === "" ||
        $usuario->correo === ""
    ) {
        die("Todos los campos son obligatorios.");
    }

    if ($clave !== $claveConfirmar) {
        die("Las contraseñas no coinciden.");
    }

    if ($usuario->obtenerPorUsuario($usuario->usuario) || $usuario->obtenerPorCorreo($usuario->correo)) {
        die("El usuario o el correo ya están registrados.");
    }

    $usuario->insertar();

    header("Location: login.php");
    exit;
}

header("Location: register.html");
exit;