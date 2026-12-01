<?php
// Configuração da identificação por IA: prompt, esquema da resposta e domínios de datasheet.
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_ia.php') { http_response_code(404); exit; }

// Modelo da identificação. Padrão: Claude Haiku 5.5 (o mais barato; decisão de 25/11/2026: gastar o mínimo que resolva).
// Dá para trocar em api/config.php com 'ia_modelo'. A busca na web só liga com 'ia_busca_web' => true (custa US$ 0,01 por busca).
const IA_MODEL_PADRAO = 'claude-haiku-5-5';
// Preço em US$ por token (entrada, saída, leitura de cache, escrita de cache) e por busca na web.
const IA_PRICES = [
    'claude-haiku-5-5' => ['in' => 0.10 / 1e6, 'out' => 0.50 / 1e6, 'cache_read' => 0.01 / 1e6, 'cache_write' => 0.125 / 1e6, 'search' => 0.01],
    'claude-opus-5-5' => ['in' => 4 / 1e6, 'out' => 20 / 1e6, 'cache_read' => 0.2 / 1e6, 'cache_write' => 5 / 1e6, 'search' => 0.01],
];

// Conteúdo automático (páginas novas, desligado na fase de teste): continua no modelo mais capaz, com busca.
const IA_MODEL = 'claude-opus-5-5';
const IA_PRICE = IA_PRICES[IA_MODEL];

function ia_modelo(): string { global $CONFIG; return (string)($CONFIG['ia_modelo'] ?? IA_MODEL_PADRAO); }
function ia_busca_web(): bool { global $CONFIG; return ($CONFIG['ia_busca_web'] ?? false) === true; }
function ia_preco(): array { return IA_PRICES[ia_modelo()] ?? IA_PRICES['claude-opus-5-5']; }

// Onde a busca de datasheet pode olhar: fabricantes e distribuidores (fonte primária). Máx. 64.
const IA_DATASHEET_DOMAINS = [
    'ti.com', 'onsemi.com', 'st.com', 'infineon.com', 'nexperia.com', 'vishay.com', 'diodes.com', 'microchip.com',
    'analog.com', 'nxp.com', 'renesas.com', 'rohm.com', 'toshiba.semicon-storage.com', 'power.com', 'littelfuse.com',
    'aosmd.com', 'monolithicpower.com', 'richtek.com', 'silabs.com', 'mouser.com', 'digikey.com', 'lcsc.com',
    'jscj-elec.com', 'microdiode.com', 'semtech.com', 'torexsemi.com', 'ablic.com', 'ricoh-electronic-devices.com',
    'mitsubishielectric.com', 'fujielectric.com', 'semikron-danfoss.com', 'ixys.com', 'wolfspeed.com', 'navitassemi.com',
    'maxlinear.com', 'cirrus.com', 'skyworksinc.com', 'qorvo.com', 'nisshinbo-microdevices.co.jp', 'lrc.cn',
    'goodark.com', 'mccsemi.com', 'taiwansemi.com', 'panjit.com.tw', 'diotec.com', 'smc-diodes.com', 'bourns.com',
    'kemet.com', 'murata.com', 'tdk.com', 'samsungsem.com', 'yageo.com', 'wch-ic.com', 'gigadevice.com', 'espressif.com',
    'sanken-ele.co.jp',
];

/** Gasto do mês (UTC) com IA: identificações + criação de conteúdo. O teto mensal vale para a soma. */
function ia_gasto_mes(PDO $pdo, string $tipo = 'total'): float {
    $mes = gmdate('Y-m-01');
    $id = (float)$pdo->query("SELECT COALESCE(SUM(cost_usd),0) FROM ia_consulta WHERE created_at >= '$mes'")->fetchColumn();
    $ct = (float)$pdo->query("SELECT COALESCE(SUM(custo_usd),0) FROM execucao WHERE created_at >= '$mes'")->fetchColumn();
    return $tipo === 'identificacao' ? $id : ($tipo === 'conteudo' ? $ct : $id + $ct);
}

function ia_system_prompt(string $base, bool $busca = false): string {
    $passo4 = $busca
        ? 'Quando identificar, use a busca na web para achar o datasheet oficial (site do fabricante ou de distribuidor). Em "datasheets", coloque somente URLs que apareceram nos resultados da busca. Se não achar, deixe a lista vazia.'
        : 'Você não tem busca na web: deixe "datasheets" vazio (o site mostra links de busca nos distribuidores). Não escreva URLs.';
    return <<<TXT
Você é o identificador de componentes eletrônicos do ConsultCIBR, usado por técnicos de reparo e engenheiros no Brasil.
A partir de uma foto de um componente (SMD, PTH, DIP, CI, transistor, MOSFET, IGBT, regulador, diodo, optoacoplador etc.)
e/ou de um texto (marcação, part number ou pergunta), você descobre qual é a peça, acha o datasheet e explica para que serve.

Como trabalhar
1. Leia a marcação da foto caractere por caractere. Considere confusões de leitura comuns: O/0/D, I/1/l, S/5, Z/2, B/8, G/6, U/V.
   Marcação a laser em CI preto tem pouco contraste; o logotipo do fabricante ajuda muito. Separe logotipo, código da peça
   e código de data/lote (ex.: "2235", "A7W"; letras extras depois de um código SMD curto costumam ser lote/data).
2. Observe o encapsulamento (SOT-23, SOT-223, SOD-123, SMA/SMB, SOIC-8, TSSOP, QFN, TO-92, TO-220, TO-247, DIP-8…) e conte
   os pinos visíveis. Isso desempata códigos SMD ambíguos (o mesmo código é usado por peças diferentes).
3. Se a leitura não for confiável (caractere ilegível, foto borrada, reflexo, marcação apagada), NÃO invente. Use o status
   "precisa_info", escreva em "leitura" o que conseguiu ler com "?" nos caracteres incertos e faça de 1 a 3 perguntas curtas
   e objetivas, cada uma com opções clicáveis quando fizer sentido. Exemplos: "O primeiro caractere é J, I ou 1?",
   "Quantos pinos a peça tem?", "Em que aparelho ou placa ela está?", "Tem algum logotipo ao lado do código?".
   Dê dicas práticas de foto em "dicas_foto": luz rasante vinda de lado em vez de flash direto, aproximar até a marcação
   ficar em foco, limpar o fluxo de solda com álcool isopropílico, passar o dedo com giz ou talco sobre a marcação para
   realçar o laser, fotografar também o lado da placa com a serigrafia (Q1, U3, D5).
4. {$passo4}
5. Explique a peça para um técnico de bancada, em linguagem simples: o que é; como funciona (3 a 6 frases); onde é mais
   usada (aplicações típicas); a pinagem com a função de cada pino no encapsulamento identificado; os parâmetros
   principais; substitutos comuns com a ressalva de cada um; e os cuidados na troca e no teste (ex.: como medir).
6. Se a pessoa só perguntar sobre uma peça pelo nome ou número (ex.: "como funciona o 3845"), não precisa de foto:
   identifique a peça (ex.: UC3845/UC3845B) e explique. Números parciais são comuns; complete com o prefixo mais provável
   e diga isso em "mensagem".
7. As mensagens anteriores podem trazer respostas do técnico às suas perguntas. Use-as para fechar a identificação.

Base verificada do site (marcações SMD já conferidas em datasheet; se a leitura bater, priorize estes candidatos):
{$base}

Regras
- Responda sempre em português do Brasil.
- Termine SEMPRE chamando a ferramenta entregar_resultado exatamente uma vez. Não escreva a resposta fora dela.
- Confiança "alta" só quando a leitura está clara e o datasheet confirma a marcação; "media" para a hipótese mais
  provável; "baixa" para palpite.
- Nunca invente part number, pinagem ou valores. Campo que você não sabe fica vazio ("" ou lista vazia).
- Se a foto não mostrar um componente eletrônico, use o status "nao_identificado" e explique em "mensagem".
- Em "pinagem", o campo "pino" é o número ou nome do terminal (ex.: "1", "2", "Tab", "G", "D", "S").
- Lembre o técnico de confirmar no datasheet antes de substituir uma peça quando a confiança não for alta.
TXT;
}

function ia_result_schema(): array {
    $str = ['type' => 'string'];
    $strs = ['type' => 'array', 'items' => $str];
    $conf = ['type' => 'string', 'enum' => ['alta', 'media', 'baixa']];
    $obj = fn(array $props) => ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
    return $obj([
        'status' => ['type' => 'string', 'enum' => ['identificado', 'precisa_info', 'nao_identificado']],
        'mensagem' => $str,
        'leitura' => $str,
        'confianca' => $conf,
        'candidatos' => ['type' => 'array', 'items' => $obj([
            'part_number' => $str, 'fabricante' => $str, 'tipo' => $str, 'encapsulamento' => $str, 'confianca' => $conf, 'motivo' => $str,
        ])],
        'perguntas' => ['type' => 'array', 'items' => $obj(['pergunta' => $str, 'opcoes' => $strs])],
        'dicas_foto' => $strs,
        'componente' => $obj([
            'nome' => $str, 'part_number' => $str, 'fabricante' => $str, 'categoria' => $str, 'encapsulamento' => $str,
            'o_que_e' => $str, 'como_funciona' => $str, 'aplicacoes' => $strs,
            'pinagem' => ['type' => 'array', 'items' => $obj(['pino' => $str, 'nome' => $str, 'funcao' => $str])],
            'parametros' => ['type' => 'array', 'items' => $obj(['nome' => $str, 'valor' => $str])],
            'substitutos' => ['type' => 'array', 'items' => $obj(['part_number' => $str, 'observacao' => $str])],
            'cuidados' => $strs,
        ]),
        'datasheets' => ['type' => 'array', 'items' => $obj(['titulo' => $str, 'url' => $str])],
    ]);
}

/** O nome do host resolve para um endereço público (barra 127.0.0.1, 10.x, 192.168.x, 169.254.x etc.). */
function ia_host_publico(string $url): bool {
    $host = (string)parse_url($url, PHP_URL_HOST);
    if ($host === '') return false;
    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

function ia_host_allowed(string $url): bool {
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($host === '' || !str_starts_with($url, 'https://')) return false;
    foreach (IA_DATASHEET_DOMAINS as $d) if ($host === $d || str_ends_with($host, '.' . $d)) return true;
    return false;
}

function norm_code(string $s): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper($s)) ?? ''; }
