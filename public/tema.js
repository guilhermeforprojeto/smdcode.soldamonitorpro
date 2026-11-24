// Tema claro/escuro escolhido pela pessoa (localStorage "smd_tema" = "claro" | "escuro"; sem valor = automático).
// Carregado no <head> (bloqueante e minúsculo) para aplicar o tema antes da pintura, inclusive nas páginas do servidor.
(function () {
  var d = document.documentElement;
  function ler() { try { return localStorage.getItem("smd_tema") || ""; } catch (e) { return ""; } }
  function aplicar(t) {
    if (t === "claro") d.setAttribute("data-theme", "light");
    else if (t === "escuro") d.setAttribute("data-theme", "dark");
    else d.removeAttribute("data-theme");
    var escuro = t === "escuro" || (t !== "claro" && window.matchMedia && matchMedia("(prefers-color-scheme: dark)").matches);
    d.setAttribute("data-tema-atual", escuro ? "escuro" : "claro");
    var bs = document.querySelectorAll("[data-tema]");
    for (var i = 0; i < bs.length; i++) bs[i].setAttribute("aria-pressed", String(bs[i].getAttribute("data-tema") === (t || "auto")));
  }
  aplicar(ler());
  document.addEventListener("click", function (e) {
    var b = e.target && e.target.closest ? e.target.closest("[data-tema], [data-tema-alternar]") : null;
    if (!b) return;
    var t = b.hasAttribute("data-tema-alternar")
      ? (d.getAttribute("data-tema-atual") === "escuro" ? "claro" : "escuro")
      : b.getAttribute("data-tema");
    if (t === "auto") t = "";
    try { t ? localStorage.setItem("smd_tema", t) : localStorage.removeItem("smd_tema"); } catch (err) {}
    aplicar(t);
  });
  document.addEventListener("DOMContentLoaded", function () { aplicar(ler()); });
  if (window.matchMedia) {
    var mq = matchMedia("(prefers-color-scheme: dark)");
    var f = function () { aplicar(ler()); };
    mq.addEventListener ? mq.addEventListener("change", f) : mq.addListener(f);
  }
})();
