<?php
// Renderiza uma página de código gerada pelo conteúdo automático com a mesma marcação e o mesmo CSS
// da página estática (app/codigo-smd/[codigo]/page.tsx). Sem React: busca por formulário e
// analytics/cliques por um script pequeno.
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_render.php') { http_response_code(404); exit; }

require_once __DIR__ . '/_conteudo.php';

if (!function_exists("h")) { function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); } }

function rd_jsonld(array $d): string {
    return '<script type="application/ld+json">' . str_replace('</', '<\/', json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</script>';
}

/** HTML completo da página. $previa = true marca noindex e mostra a faixa de rascunho. */
function rd_pagina(array $c, bool $previa = false, string $faixa = ''): string {
    $casca = ct_casca();
    $site = rtrim((string)($casca['site'] ?? ''), '/');
    $path = '/codigo-smd/' . $c['slug'] . '/';
    $url = $site . $path;
    $top = $c['candidates'][0] ?? ['part_number' => '', 'package' => ''];
    $tipos = ['transistor' => 'Transistor', 'diodo' => 'Diodo', 'regulador' => 'Regulador', 'ci' => 'CI', 'outro' => 'Componente'];
    $label = mb_strtolower($tipos[$c['type_hint']] ?? 'Componente');
    $title = ($c['seo_title'] ?? '') ?: "Código SMD {$c['code']}: $label {$top['part_number']} (" . preg_replace('/\s*\(.*\)$/', '', (string)$top['package']) . ')';
    $title .= ' | Código SMD BR';
    $desc = mb_strlen($c['summary_pt']) > 158 ? preg_replace('/\s+\S*$/u', '', mb_substr($c['summary_pt'], 0, 155)) . '…' : $c['summary_pt'];
    $hub = $c['type_hint'] === 'diodo' ? ['Diodos SMD', '/diodo-smd/'] : ($c['type_hint'] === 'transistor' ? ['Transistores SMD', '/transistor-smd/'] : ['Códigos', '/codigo-smd/']);
    $conf = ['alta' => 'Confiança alta', 'media' => 'Confiança média', 'baixa' => 'Confiança baixa'];
    $publicados = ct_slugs_publicados();
    $related = array_values(array_filter($c['related'] ?? [], fn($r) => isset($publicados[$r]) && $r !== $c['slug']));
    $parts = [];
    foreach (array_merge(array_column($c['candidates'], 'part_number'), array_column($c['substitutes'] ?? [], 'part_number')) as $p) {
        $p = trim(preg_replace('/\s*\(.*?\)/', '', $p) ?? '');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9-]+$/', $p)) $parts[$p] = true;
    }
    $aff = $casca['afiliado'] ?? ['mercadolivre' => '', 'shopee' => ''];
    $ml = fn($p) => 'https://lista.mercadolivre.com.br/' . rawurlencode(strtolower($p)) . '-smd' . ($aff['mercadolivre'] ? '?' . $aff['mercadolivre'] : '');
    $sh = fn($p) => 'https://shopee.com.br/search?keyword=' . rawurlencode($p . ' smd') . ($aff['shopee'] ? '&' . $aff['shopee'] : '');
    $isAff = ($aff['mercadolivre'] ?? '') !== '' || ($aff['shopee'] ?? '') !== '';
    $data = date('d/m/Y', strtotime($c['verified_at'] . ' 12:00:00'));

    ob_start(); ?>
<article>
<?php if ($previa): ?><p class="warn"><b>Prévia (só você vê).</b> <?= h($faixa) ?></p><?php endif; ?>
<nav class="crumbs" aria-label="Trilha"><span><a href="/">Início</a></span><span> › <a href="<?= $hub[1] ?>"><?= $hub[0] ?></a></span><span> › <span><?= h($c['code']) ?></span></span></nav>
<h1>Código SMD <span class="mono"><?= h($c['code']) ?></span>: qual <?= $c['type_hint'] === 'diodo' ? 'diodo' : 'componente' ?> é?</h1>
<p class="answer lead" data-speakable><?= h($c['summary_pt']) ?></p>
<?php if (count($c['variants']) > 1): ?><p class="small muted">Também aparece escrito como: <?php foreach ($c['variants'] as $v): ?><code><?= h($v) ?> </code><?php endforeach; ?></p><?php endif; ?>

<h2>Quais componentes usam a marcação <?= h($c['code']) ?>?</h2>
<div class="table-wrap"><table class="stack">
<thead><tr><th>Peça</th><th>Fabricante</th><th>Tipo</th><th>Encapsulamento</th><th>Especificações</th><th>Confiança</th></tr></thead>
<tbody>
<?php foreach ($c['candidates'] as $k): ?>
<tr>
<td data-label="Peça" class="mono"><div><b><?= h($k['part_number']) ?></b></div></td>
<td data-label="Fabricante"><?= h($k['manufacturer']) ?></td>
<td data-label="Tipo"><?= h($k['type']) ?></td>
<td data-label="Encapsulamento"><div><?= h($k['package']) ?> · <?= (int)$k['pins'] ?> pinos<?php if (!empty($k['pinout'])): ?><br><span class="small muted"><?= h($k['pinout']) ?></span><?php endif; ?></div></td>
<td data-label="Especificações" class="small"><div><?php foreach ($k['specs'] as $s => $v): ?><div><?= h($s) ?>: <?= h($v) ?></div><?php endforeach; ?></div></td>
<td data-label="Confiança"><div><span class="badge <?= h($k['confidence']) ?>"><?= $conf[$k['confidence']] ?? '' ?></span></div></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php $notas = array_filter($c['candidates'], fn($k) => !empty($k['notes_pt'])); if ($notas): ?>
<ul class="small"><?php foreach ($notas as $k): ?><li><b><?= h($k['part_number']) ?>:</b> <?= h($k['notes_pt']) ?></li><?php endforeach; ?></ul>
<?php endif; ?>

<h2>Como saber qual é o <?= h($c['code']) ?> da sua placa?</h2>
<p><?= h($c['disambiguation_pt']) ?></p>

<?php if (!empty($c['substitutes'])): ?>
<h2>Qual o substituto do <?= h($c['code']) ?>?</h2>
<div class="table-wrap"><table class="stack">
<thead><tr><th>Substituto</th><th>Compatibilidade</th><th>O que conferir</th></tr></thead>
<tbody><?php foreach ($c['substitutes'] as $s): ?>
<tr><td data-label="Substituto" class="mono"><div><b><?= h($s['part_number']) ?></b></div></td>
<td data-label="Compatibilidade"><div><?= $s['compatibility'] === 'direta' ? 'Direta' : 'Com ressalva' ?></div></td>
<td data-label="O que conferir"><div><?= h($s['notes_pt']) ?></div></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>

<h2>Onde comprar o <?= h($c['code']) ?> no Brasil?</h2>
<div class="table-wrap"><table>
<thead><tr><th>Peça</th><th>Mercado Livre</th><th>Shopee</th></tr></thead>
<tbody><?php foreach (array_keys($parts) as $p): ?>
<tr><td class="mono"><?= h($p) ?></td>
<td><a href="<?= h($ml($p)) ?>" rel="sponsored nofollow noopener" target="_blank" data-loja="mercadolivre" data-peca="<?= h($p) ?>">Ver ofertas</a></td>
<td><a href="<?= h($sh($p)) ?>" rel="sponsored nofollow noopener" target="_blank" data-loja="shopee" data-peca="<?= h($p) ?>">Ver ofertas</a></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="small muted"><?= $isAff ? 'Links de afiliado: se você comprar por eles, o site pode receber uma comissão, sem custo extra para você.' : 'Links para a busca de cada loja. Ainda não há loja parceira nem link de afiliado.' ?> Confira código, encapsulamento e vendedor antes de comprar.</p>

<h2>Datasheets e fontes</h2>
<ul><?php foreach ($c['candidates'] as $k): ?>
<li><a href="<?= h($k['datasheet_url'] ?? $k['source_ref']) ?>" rel="noopener" target="_blank"><?= h($k['part_number']) ?> (<?= h($k['manufacturer']) ?>)</a> <span class="small muted"><?= $k['source'] === 'datasheet' ? 'datasheet do fabricante' : 'página do distribuidor' ?><?= !empty($k['source_note']) ? ' · ' . h($k['source_note']) : '' ?></span></li>
<?php endforeach; ?></ul>
<p class="warn">Confirme a marcação, o encapsulamento e a pinagem no datasheet antes de trocar a peça. Marcações iguais podem ser de componentes diferentes conforme o fabricante. Última revisão: <?= $data ?>.</p>

<h2>Perguntas frequentes sobre o <?= h($c['code']) ?></h2>
<?php foreach ($c['faq'] as $f): ?><details><summary><?= h($f['q']) ?></summary><p><?= h($f['a']) ?></p></details><?php endforeach; ?>

<?php if ($related): ?>
<h2>Códigos relacionados</h2>
<div class="grid"><?php foreach ($related as $r): ?><a class="chip" href="/codigo-smd/<?= h($r) ?>/"><b><?= h(strtoupper($r)) ?></b></a><?php endforeach; ?></div>
<?php endif; ?>

<h2>Buscar outro código</h2>
<form class="search" role="search" action="/buscar/" method="get">
<input name="q" aria-label="Marcação do componente" placeholder="Ex.: J3Y, M7, 1AM" autocapitalize="characters" autocomplete="off" spellcheck="false" enterkeyhint="search" maxlength="24">
<button class="btn" type="submit">Buscar</button>
</form>
<p class="small muted" style="margin-top:10px">A marcação não bate ou está apagada? <a href="/identificar/">Identifique pela foto</a>.</p>
<?= rd_jsonld(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Início', 'item' => "$site/"],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $hub[0], 'item' => $site . $hub[1]],
    ['@type' => 'ListItem', 'position' => 3, 'name' => $c['code'], 'item' => $url]]]) ?>
<?= rd_jsonld(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], $c['faq'])]) ?>
<?= rd_jsonld(['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => "Código SMD {$c['code']}", 'url' => $url, 'dateModified' => $c['verified_at'], 'inLanguage' => 'pt-BR',
    'speakable' => ['@type' => 'SpeakableSpecification', 'cssSelector' => ['[data-speakable]']]]) ?>
</article>
<?php
    $main = (string)ob_get_clean();
    return rd_documento($title, $desc, $url, $main, $previa, "Código SMD {$c['code']}: qual componente é?", $c['summary_pt'], $c['code']);
}

/** Documento HTML com a casca do site. */
function rd_documento(string $title, string $desc, string $url, string $main, bool $noindex, string $ogTitle, string $ogDesc, string $code = ''): string {
    $casca = ct_casca();
    $css = implode('', array_map(fn($href) => '<link rel="stylesheet" href="' . h($href) . '">', $casca['css'] ?? []));
    $icon = ($casca['icon'] ?? '') ? '<link rel="icon" href="' . h($casca['icon']) . '" sizes="any" type="image/svg+xml">' : '';
    // Analytics (mesmas regras do components/Analytics.tsx) e clique no "onde comprar".
    $js = <<<JS
(function(){try{var send=function(d){var b=new Blob([JSON.stringify(d)],{type:"application/json"});navigator.sendBeacon?navigator.sendBeacon("/api/evento.php",b):fetch("/api/evento.php",{method:"POST",body:b,keepalive:true})};
var h=location.hostname;if(h!=="localhost"&&h!=="127.0.0.1"&&localStorage.getItem("smd_ignorar")!=="1"){var nova=sessionStorage.getItem("smd_v")===null;if(nova)sessionStorage.setItem("smd_v","1");var o="";try{var r=document.referrer?new URL(document.referrer).hostname:"";if(r&&r!==h)o=r.replace(/^www\./,"")}catch(e){}
var u=new URLSearchParams(location.search).get("utm_source")||"";var w=innerWidth;send({tipo:"visita",pagina:location.pathname.toLowerCase(),origem:nova?o:"",utm:nova?u:"",aparelho:w<768?"celular":w<1100?"tablet":"desktop",nova:nova})}
document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[data-loja]");if(a)send({tipo:"clique",codigo:"CODE",loja:a.dataset.loja,peca:a.dataset.peca})})}catch(e){}})();
JS;
    $js = str_replace('"CODE"', json_encode($code), $js);
    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<script src="/tema.js"></script>' . $css . '<title>' . h($title) . '</title><meta name="description" content="' . h($desc) . '">'
        . '<meta name="robots" content="' . ($noindex ? 'noindex, nofollow' : 'index, follow') . '">'
        . '<link rel="canonical" href="' . h($url) . '">'
        . '<meta property="og:title" content="' . h($ogTitle) . '"><meta property="og:description" content="' . h($ogDesc) . '"><meta property="og:url" content="' . h($url) . '">'
        . '<meta name="twitter:card" content="summary">' . $icon . '</head><body>'
        . ($casca['header'] ?? '') . '<main class="wrap">' . $main . '</main>' . ($casca['footer'] ?? '')
        . '<script>' . $js . '</script></body></html>';
}
