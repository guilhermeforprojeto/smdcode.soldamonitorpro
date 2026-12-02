import path from "node:path";

// Mesma precedência de public/api/_db.php. Falha de leitura nunca seleciona a configuração antiga.
export async function diretorioConfig(site, host, headers) {
  if (!path.posix.isAbsolute(site) || site === "/") throw new Error("Raiz do site inválida.");
  const privado = site + ".private";
  const url = new URL(`https://${host}:2083/execute/Fileman/list_files`);
  url.searchParams.set("dir", path.posix.dirname(site));
  url.searchParams.set("types", "dir");
  const res = await fetch(url, { headers });
  const lista = await res.json();
  if (!res.ok || !lista.status || !Array.isArray(lista.data)) throw new Error("Não foi possível conferir a pasta da configuração no cPanel.");
  return lista.data.some((f) => f.file === path.posix.basename(privado)) ? privado : site + "/api";
}
