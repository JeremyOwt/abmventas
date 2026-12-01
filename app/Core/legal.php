<?php
// Datos del proveedor del servicio para los textos legales (se cargan en secretos.php / variables
// de entorno: LEGAL_TITULAR, LEGAL_CUIT, LEGAL_DOMICILIO, SOPORTE_EMAIL).
require_once __DIR__ . '/config.php';

// Versión vigente de Términos y Privacidad. Si cambian en algo importante, subir la fecha: queda
// registrado qué versión aceptó cada negocio al registrarse.
const LEGAL_VERSION = "2026-12-01";
const LEGAL_VIGENCIA = "1 de diciembre de 2026";

function legalTitular() {
    return SECRETO_LEGAL_TITULAR !== "" ? SECRETO_LEGAL_TITULAR : "el titular de Sistema de Ventas";
}

// Párrafo "quién presta el servicio" con lo que esté cargado.
function legalIdentificacion() {
    $partes = ["<strong>" . e(legalTitular()) . "</strong>"];
    if (SECRETO_LEGAL_CUIT !== "") {
        $partes[] = "CUIT " . e(SECRETO_LEGAL_CUIT);
    }
    if (SECRETO_LEGAL_DOMICILIO !== "") {
        $partes[] = "con domicilio en " . e(SECRETO_LEGAL_DOMICILIO);
    }
    if (SECRETO_SOPORTE_EMAIL !== "") {
        $partes[] = 'correo <a href="mailto:' . e(SECRETO_SOPORTE_EMAIL) . '">' . e(SECRETO_SOPORTE_EMAIL) . '</a>';
    }
    return implode(", ", $partes);
}
