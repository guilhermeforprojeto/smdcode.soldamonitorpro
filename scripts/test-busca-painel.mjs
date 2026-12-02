// Integração local. Executar com node scripts/test-busca-painel.mjs (PHP com pdo_sqlite no PATH).
import assert from "node:assert/strict";
import { execFile, spawn } from "node:child_process";
import { promisify } from "node:util";
import { mkdtemp, realpath, mkdir, readFile, writeFile, copyFile, readdir, rm } from "node:fs/promises";
import { tmpdir } from "node:os";
import { dirname, join, resolve } from "node:path";
import { createServer } from "node:net";
import { once } from "node:events";
import { setTimeout as delay } from "node:timers/promises";
import { randomBytes } from "node:crypto";

const source = new URL("../public/", import.meta.url);
const temp = await mkdtemp(join(tmpdir(), "consultcibr-busca-"));
const api = join(temp, "public", "api");
const token = randomBytes(24).toString("hex");
const senha = randomBytes(16).toString("hex");
const run = promisify(execFile);
let server;
try {
  for (const dir of [api, join(temp, "public/admin"), join(temp, "public/m"), join(api, "vendor"), join(temp, "data")]) await mkdir(dir, { recursive: true });
  // Somente código público. Nenhum arquivo de configuração do checkout é copiado.
  for (const name of await readdir(new URL("api/", source))) {
    if (/^_.*\.php$/.test(name) || ["evento.php","avisar.php","relatorio.php","reporte.php","descadastrar.php"].includes(name))
      await copyFile(new URL("api/" + name, source), join(api, name));
  }
  await copyFile(new URL("admin/index.php", source), join(temp, "public/admin/index.php"));
  const config = "<?php return ['data_dir'=>dirname(__DIR__,2).'/data','admin_token'=>'" + token + "','admin_password_hash'=>password_hash('" + senha + "',PASSWORD_DEFAULT),'mail_log'=>dirname(__DIR__,2).'/mail.log','anthropic_api_key'=>'somente-fixture'];";
  await writeFile(join(api, "config.php"), config);
  await writeFile(join(temp, "config.php"), config.replaceAll("dirname(__DIR__,2)", "__DIR__"));
  await writeFile(join(api, "vendor/autoload.php"), "<?php throw new RuntimeException('O teste não pode chamar IA');");
  const shard = join(temp, "public/m");
  const registros = {
    AA_: {m:"AA", p:"7WBD3125", f:"onsemi", u:"https://www.onsemi.com/download/data-sheet/pdf/7wbd3125-d.pdf", g:1},
    AAM_: {m:"AAM", p:"TPS3305-18DGN", f:"Texas Instruments", k:"HVSSOP-8 (DGN)", u:"https://www.ti.com/lit/ds/symlink/tps3305.pdf", g:8},
  };
  await writeFile(join(shard, "_partes.json"), JSON.stringify(Object.keys(registros)));
  for (const [nome, registro] of Object.entries(registros)) {
    await writeFile(join(shard, nome + ".json"), JSON.stringify([registro]));
  }

  const portFinder = createServer();
  portFinder.listen(0, "127.0.0.1");
  await once(portFinder, "listening");
  const port = portFinder.address().port;
  await new Promise(ok => portFinder.close(ok));
  const base = "http://127.0.0.1:" + port;
  server = spawn("php", ["-d",'session.save_path="' + (await realpath(temp)).replaceAll('\\','/') + '"',"-d","display_errors=0","-S","127.0.0.1:" + port,"-t",join(temp,"public")],{cwd:temp,stdio:"ignore"});
  const cookies = new Map();
  async function http(url, {json, form, auth, ua="Consulta manual de teste", method}={}) {
    const headers = {"User-Agent":ua, Cookie:[...cookies].map(([k,v])=>k+"="+v).join("; ")};
    if(auth) headers["X-Admin-Token"] = token;
    if(json) headers["Content-Type"] = "application/json";
    const r = await fetch(base + url, {method:method ?? (json || form ? "POST" : "GET"),headers,
      body:json ? JSON.stringify(json) : form ? new URLSearchParams(form) : undefined, redirect:"manual"});
    for(const item of r.headers.getSetCookie()) {
      const pair = item.split(";")[0], i = pair.indexOf("=");
      cookies.set(pair.slice(0,i),pair.slice(i+1));
    }
    const body = await r.text();
    assert.ok(r.status < 500, url + " " + r.status);
    return {status:r.status,body};
  }
  let login;
  for(let i=0;i<50;i++) {
    try { login = await http("/admin/"); break; } catch(e) { if(i===49) throw e; await delay(100); }
  }
  const csrf = html => { const m=html.match(/name="csrf" value="([^"]+)"/); assert.ok(m,"CSRF ausente"); return m[1]; };
  assert.equal((await http("/admin/",{form:{csrf:csrf(login.body),email:"",senha}})).status,303);
  const edit = await http("/admin/?v=conteudo");
  assert.ok(edit.body.includes('name="por_dia"'));
  assert.equal((await http("/admin/?v=conteudo",{form:{csrf:csrf(edit.body),acao:"ct_ajustes",por_dia:48,modo:"revisao"}})).status,303);
  assert.match((await http("/admin/?v=conteudo")).body,/name="por_dia"[^>]*value="48"/);

  const png = "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aZAkAAAAASUVORK5CYII=";
  const enviarReporte = (imagem, autorizado) => http("/api/reporte.php", {
    json: { mensagem:"Print de teste", print:imagem, autoriza_print:autorizado },
  });
  const comAnexo = JSON.parse((await enviarReporte(png,true)).body);
  const semAnexo = JSON.parse((await enviarReporte(png,false)).body);
  assert.ok(comAnexo.ok && semAnexo.ok);
  assert.equal((await enviarReporte("   ",true)).status,422);
  assert.equal((await enviarReporte("IA==",true)).status,422);
  assert.equal((await http("/admin/?api=print&id="+comAnexo.id)).status,404);
  assert.equal((await http("/admin/?api=print&id="+semAnexo.id,{auth:true})).status,404);
  const anexo = await fetch(base+"/admin/?api=print&id="+comAnexo.id,{headers:{"X-Admin-Token":token}});
  assert.equal(anexo.status,200);
  assert.equal(anexo.headers.get("Content-Type"),"image/png");
  assert.deepEqual(Buffer.from(await anexo.arrayBuffer()),Buffer.from(png,"base64"));

  const batch = Array.from({length:201},(_,i)=>"B"+String(i).padStart(4,"0"));
  const submitted = JSON.parse((await http("/admin/?api=pauta_adicionar",{auth:true,json:{codes:batch,por_dia:99}})).body);
  assert.deepEqual(submitted,{resultado:{ok:200},por_dia:"48"});
  const php = async code => (await run("php",["-r","require 'public/api/_conteudo.php'; "+code],{cwd:temp})).stdout.trim();
  assert.equal(await php('echo db()->query("SELECT COUNT(*) FROM pauta")->fetchColumn();'),"200");
  assert.equal(await php("echo db()->query(\"SELECT COUNT(*) FROM pauta WHERE code='B0200'\")->fetchColumn();"), "0");
  const evt = (q,n,state,ua) => http("/api/evento.php",{json:{tipo:"busca",q,resultados:n,desfecho:state},ua});
  for (const q of ["AA","AAM","OLA","Q8K","RS1M"]) {
    await evt(q,0,"ausente"); await evt(q,0,"ausente");
  }
  await evt("ACHEI",3,"base"); await evt("PDF1",1,"fabricante"); await evt("ERRO1",0,"temporario");
  await evt("LEGADO",0); await evt("ROBO",0,"ausente","crawler");
  const stats = JSON.parse((await http("/admin/?api=buscas",{auth:true})).body);
  assert.equal(stats.find(r=>r.q==="PDF1").fabricante,1);
  assert.equal(stats.find(r=>r.q==="ACHEI").base,1);
  assert.equal(stats.find(r=>r.q==="ERRO1").zero,0);
  assert.equal(stats.find(r=>r.q==="ERRO1").temporario,1);
  assert.equal(stats.find(r=>r.q==="LEGADO").historico,1);
  assert.equal(stats.find(r=>r.q==="LEGADO").zero,0);
  assert.ok(!stats.some(r=>r.q==="ROBO"));
  assert.equal(await php('echo ct_alimentar_fila();'),"3");
  await php("db()->exec(\"UPDATE pauta SET status='publicada' WHERE origem='lote'\"); ct_enfileirar('QR88','painel',1); db()->exec(\"UPDATE pauta SET origem='busca', prioridade=999 WHERE code='QR88'\");");
  assert.ok(["AA","AAM","RS1M"].includes(await php("echo ct_proxima_pauta()['code'];")));
  const aviso = q=>http("/api/avisar.php",{json:{q,email:"teste@example.test",consentimento:true}});
  await php("ct_ajustar(['ativo'=>'1']);");
  assert.equal((await aviso("OLA")).status,422);
  assert.equal(JSON.parse((await aviso("AA")).body).estado,"registrado");
  assert.equal(JSON.parse((await aviso("AA")).body).estado,"repetido");
  assert.equal((await aviso("LONGO123456")).status,422);
  const segundo = await http("/api/avisar.php",{json:{q:"AA",email:"outro@example.test",consentimento:true}});
  assert.equal(JSON.parse(segundo.body).estado,"registrado");
  const id = Number(await php("echo db()->query(\"SELECT id FROM aviso_busca WHERE email='teste@example.test' AND q='AA'\")->fetchColumn();"));
  assert.ok(id > 0);
  assert.equal(await php("echo ct_avisar_interessados('AA','aa'," + id + ");"), "1");
  assert.equal(await php("echo ct_avisar_interessados('AA','aa'," + id + ");"), "0");
  const correio = await readFile(join(temp, "mail.log"), "utf8");
  assert.ok(correio.includes("PARA: teste@example.test"));
  assert.ok(!correio.includes("PARA: outro@example.test"));
  assert.equal(await php("echo ct_avisar_interessados('AA','aa');"), "1");
  await php("db()->prepare('INSERT INTO aviso_busca (email,q,consent_at,created_at) VALUES (?,?,?,?)')->execute(['antigo@example.test','LONGO123456',now(),now()]);");
  assert.equal((await http("/admin/?api=avisos_legados")).status,404);
  const inventario = await http("/admin/?api=avisos_legados",{auth:true});
  assert.deepEqual(JSON.parse(inventario.body),[{codigo:"LONGO123456",pedidos:1,pendentes:1}]);
  assert.ok(!inventario.body.includes("@"));
  assert.equal(await php("echo ct_avisar_interessados('LONGO123456','longo123456');"), "0");
  assert.deepEqual(JSON.parse((await http("/admin/?api=avisos_legados",{auth:true})).body),JSON.parse(inventario.body));
  assert.equal(await php("for($i=0;$i<48;$i++)ct_log('gerar','ok'); echo ct_deve_rodar(array_merge(ct_ajustes(),['gerar_agora'=>'1']))[1];"),"limite diário de 48 atingido");
  console.log("OK: login e CSRF, consentimento e download do anexo, 48 persistido, lote 200/201, quatro desfechos e legado, robôs, evidência externa, fila histórica, avisos e limite diário.");
} finally {
  if (server && server.exitCode === null && !server.killed) {
    const closed = once(server,"close");
    server.kill();
    await closed;
  }
  if(dirname(resolve(temp))===resolve(tmpdir())) await rm(temp,{recursive:true,force:true});
}
