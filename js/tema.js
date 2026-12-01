// Tema claro/oscuro y menú lateral en celulares. Se carga en el <head> (antes de pintar) para
// que la página no "parpadee" en blanco cuando el tema elegido es el oscuro.
(function () {
  var CLAVE = "sv-tema";
  var raiz = document.documentElement;

  function guardado() {
    try { return localStorage.getItem(CLAVE); } catch (e) { return null; }
  }
  function delSistema() {
    return window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches ? "oscuro" : "claro";
  }
  function aplicar(tema) {
    if (tema === "oscuro") { raiz.setAttribute("data-tema", "oscuro"); } else { raiz.removeAttribute("data-tema"); }
    var botones = document.querySelectorAll("[data-sv-tema]");
    for (var i = 0; i < botones.length; i++) {
      botones[i].setAttribute("aria-pressed", tema === "oscuro" ? "true" : "false");
      botones[i].setAttribute("title", tema === "oscuro" ? "Cambiar a modo claro" : "Cambiar a modo oscuro");
    }
  }
  aplicar(guardado() || delSistema());

  window.svTemaActual = function () { return raiz.getAttribute("data-tema") === "oscuro" ? "oscuro" : "claro"; };

  if (window.matchMedia) {
    var consulta = window.matchMedia("(prefers-color-scheme: dark)");
    var alCambiar = function () { if (!guardado()) { aplicar(delSistema()); } };
    if (consulta.addEventListener) { consulta.addEventListener("change", alCambiar); } else if (consulta.addListener) { consulta.addListener(alCambiar); }
  }

  document.addEventListener("DOMContentLoaded", function () {
    aplicar(window.svTemaActual());

    document.addEventListener("click", function (e) {
      var boton = e.target.closest ? e.target.closest("[data-sv-tema]") : null;
      if (boton) {
        var nuevo = window.svTemaActual() === "oscuro" ? "claro" : "oscuro";
        try { localStorage.setItem(CLAVE, nuevo); } catch (err) { /* modo privado: solo para esta página */ }
        aplicar(nuevo);
        return;
      }
      if (e.target.closest && e.target.closest("[data-sv-menu]")) {
        abrirMenu(!document.body.classList.contains("sv-menu-abierto"));
      } else if (e.target.closest && (e.target.closest("[data-sv-cerrar-menu]") || e.target.classList.contains("sv-fondo-menu"))) {
        abrirMenu(false);
      }
    });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && document.body.classList.contains("sv-menu-abierto")) { abrirMenu(false); }
    });
  });

  function abrirMenu(abrir) {
    document.body.classList.toggle("sv-menu-abierto", abrir);
    var boton = document.querySelector("[data-sv-menu]");
    if (boton) { boton.setAttribute("aria-expanded", abrir ? "true" : "false"); }
    if (abrir) {
      var primero = document.querySelector(".sv-sidebar a, .sv-sidebar button");
      if (primero) { primero.focus(); }
    } else if (boton) {
      boton.focus();
    }
  }
})();
