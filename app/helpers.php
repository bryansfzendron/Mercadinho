<?php
declare(strict_types=1);

/** Escapa para HTML. */
function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A SEFAZ devolve descricoes com entidade HTML dupla: "D&amp;#39;ORO".
 * Decodifica ate estabilizar (no maximo 3 passadas, para nao entrar em loop).
 */
function decodificar_html(?string $s): string
{
    $s = (string) $s;
    for ($i = 0; $i < 3; $i++) {
        $novo = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($novo === $s) {
            break;
        }
        $s = $novo;
    }
    return trim($s);
}

/** Converte "1.234,56", "1234.56", 1234.56 ou "" em float. */
function num_br($v): float
{
    if ($v === null || $v === '') {
        return 0.0;
    }
    if (is_int($v) || is_float($v)) {
        return (float) $v;
    }
    $s = trim((string) $v);
    $s = str_replace(["\xc2\xa0", ' ', 'R$'], '', $s);
    if ($s === '') {
        return 0.0;
    }
    // Formato brasileiro: a virgula e o separador decimal.
    if (strpos($s, ',') !== false) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    return is_numeric($s) ? (float) $s : 0.0;
}

/** Data AAAA-MM-DD que existe de verdade, ou null. Nada mais entra em filtro. */
function data_iso($v): ?string
{
    $texto = trim((string) $v);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m)) {
        return null;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $texto : null;
}

/** Tenta interpretar uma data em varios formatos e devolve 'Y-m-d H:i:s' ou null. */
function data_mysql($v): ?string
{
    if ($v === null || $v === '') {
        return null;
    }
    $s = trim((string) $v);
    // Remove o fuso descritivo entre parenteses, tipo "(Horario de Brasilia)".
    $s = preg_replace('/\s*\(.*\)$/', '', $s);

    // A emissao da NFC-e vem com o deslocamento colado no fim:
    // "04/09/2026 22:26:38-03:00". O horario ja e o local, entao o
    // deslocamento e cortado antes de tentar os formatos — sem isso o
    // createFromFormat acusa "trailing data" e a data cai no strtotime, que
    // le 04/09 no formato americano e grava 9 de abril.
    $candidatos = [$s];
    $sem_fuso = preg_replace('/(\d:\d{2}(?::\d{2})?)\s*(?:Z|[+-]\d{2}:?\d{2})$/i', '$1', $s);
    if ($sem_fuso !== null && $sem_fuso !== $s && $sem_fuso !== '') {
        $candidatos[] = $sem_fuso;
    }

    // O "!" zera os campos nao informados. Sem ele, uma data sem hora
    // herda a hora atual do servidor.
    $formatos = [
        '!d/m/Y H:i:s',
        '!d/m/Y H:i',
        '!d/m/Y',
        '!Y-m-d H:i:s',
        '!Y-m-d\TH:i:sP',
        '!Y-m-d\TH:i:s',
        '!Y-m-d\TH:i',
        '!Y-m-d',
    ];
    foreach ($candidatos as $texto) {
        foreach ($formatos as $f) {
            $dt = DateTime::createFromFormat($f, $texto);
            if ($dt instanceof DateTime) {
                $erros = DateTime::getLastErrors();
                if (!$erros || (empty($erros['warning_count']) && empty($erros['error_count']))) {
                    return $dt->format('Y-m-d H:i:s');
                }
            }
        }
    }
    $ts = strtotime($s);
    return $ts ? date('Y-m-d H:i:s', $ts) : null;
}

/** Normaliza descricao para comparacao: maiuscula, sem acento, sem pontuacao. */
function normalizar_texto(?string $s): string
{
    $s = decodificar_html($s);
    $s = mb_strtoupper($s, 'UTF-8');

    $de = ['Á','À','Â','Ã','Ä','É','È','Ê','Ë','Í','Ì','Î','Ï','Ó','Ò','Ô','Õ','Ö','Ú','Ù','Û','Ü','Ç','Ñ'];
    $para = ['A','A','A','A','A','E','E','E','E','I','I','I','I','O','O','O','O','O','U','U','U','U','C','N'];
    $s = str_replace($de, $para, $s);

    $s = preg_replace('/[^A-Z0-9 ]+/u', ' ', $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    return trim((string) $s);
}

/** So os digitos de uma string. */
function so_digitos(?string $s): string
{
    return preg_replace('/\D+/', '', (string) $s) ?? '';
}

/**
 * O texto E, ele proprio, um codigo de barras? Funcao pura.
 *
 * Oito digitos (EAN-8) ou de doze a quatorze (UPC-A, EAN-13, GTIN-14).
 * Codigo interno de balanca tem outro tamanho e nao vale como EAN — deixar
 * passar casaria produto errado com o catalogo.
 *
 * Diferente de ean_normalizado(), que LIMPA um campo de EAN vindo da nota
 * (tira pontuacao, entende "SEM GTIN"). Aqui a pergunta e outra: o que veio
 * ja e um codigo de barras ou e so um codigo interno da loja? Por isso a
 * regra e estrita, e e a mesma do coletor do TouchPay.
 */
function eh_codigo_barras(string $valor): bool
{
    return (bool) preg_match('/^\d{8}$|^\d{12,14}$/', $valor);
}

/**
 * Devolve o EAN normalizado, ou null quando o emitente nao informou GTIN.
 * No NFC-e isso vem como "SEM GTIN" com muita frequencia.
 */
function ean_normalizado($v): ?string
{
    $s = strtoupper(trim((string) $v));
    if ($s === '' || strpos($s, 'SEM GTIN') !== false || strpos($s, 'SEMGTIN') !== false) {
        return null;
    }
    $d = so_digitos($s);
    if ($d === '' || (int) $d === 0) {
        return null;
    }
    if (!in_array(strlen($d), [8, 12, 13, 14], true)) {
        return null;
    }
    return $d;
}

/**
 * Confere o digito verificador de um GTIN-8/12/13/14 (modulo 10, pesos 3 e 1).
 */
function gtin_valido(string $d): bool
{
    $n = strlen($d);
    if (!in_array($n, [8, 12, 13, 14], true) || !ctype_digit($d)) {
        return false;
    }
    $soma = 0;
    $peso = 3;
    for ($i = $n - 2; $i >= 0; $i--) {
        $soma += (int) $d[$i] * $peso;
        $peso  = $peso === 3 ? 1 : 3;
    }
    return ((10 - $soma % 10) % 10) === (int) $d[$n - 1];
}

/**
 * Tabelas de modulos do EAN/UPC: L (esquerda impar), G (esquerda par) e R
 * (direita), onde '1' e barra e '0' e espaco. P e o truque do EAN-13: o
 * primeiro digito nao vira barra nenhuma, ele escolhe o padrao L/G dos seis
 * digitos da esquerda.
 */
function barras_tabelas(): array
{
    static $t = null;
    if ($t === null) {
        $l = ['0001101','0011001','0010011','0111101','0100011',
              '0110001','0101111','0111011','0110111','0001011'];
        $t = [
            'L' => $l,
            'G' => ['0100111','0110011','0011011','0100001','0011101',
                    '0111001','0000101','0010001','0001001','0010111'],
            'R' => array_map(static fn(string $c): string => strtr($c, '01', '10'), $l),
            'P' => ['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG',
                    'LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'],
        ];
    }
    return $t;
}

/**
 * Desenha o GTIN como codigo de barras de verdade, em SVG inline.
 *
 * Preto no branco nos dois temas: leitor de codigo vive desse contraste, entao
 * o simbolo nao acompanha o modo escuro do resto da tela. Sai com viewBox e sem
 * largura fixa — quem chama escolhe o tamanho pelo CSS e a proporcao segue.
 *
 * Entende EAN-13, UPC-A (12 digitos: e um EAN-13 com zero na frente), EAN-8 e
 * GTIN-14 (ITF-14). Devolve null quando o numero nao vira simbolo.
 */
function codigo_barras_svg($valor): ?string
{
    $d = ean_normalizado($valor);
    if ($d === null) {
        return null;
    }
    if (strlen($d) === 12) {
        $d = '0' . $d;
    }
    // GTIN-14 comecando em zero e um EAN-13 embalado em caixa. Vale desenhar o
    // EAN-13, que e o que esta impresso na unidade que vai pra prateleira.
    if (strlen($d) === 14 && $d[0] === '0') {
        $d = substr($d, 1);
    }

    $n = strlen($d);
    if ($n === 13 || $n === 8) {
        return barras_ean_svg($d);
    }
    if ($n === 14) {
        return barras_itf_svg($d);
    }
    return null;
}

/** Fita de modulos -> retangulos pretos. $guia marca as barras que descem mais. */
function barras_retangulos(string $fita, string $guia, float $x0, float $y, float $h, float $hg): string
{
    $svg = '';
    $n   = strlen($fita);
    for ($i = 0; $i < $n; $i++) {
        if ($fita[$i] === '0') {
            continue;
        }
        $j = $i;
        while ($j < $n && $fita[$j] === '1') {
            $j++;
        }
        $altura = $guia[$i] === '1' ? $hg : $h;
        $svg .= '<rect x="' . ($x0 + $i) . '" y="' . $y . '" width="' . ($j - $i)
              . '" height="' . $altura . '"/>';
        $i = $j - 1;
    }
    return $svg;
}

/**
 * Casca comum dos simbolos: fundo branco, tinta preta e rotulo pra leitor de tela.
 *
 * $escala e quantos pixels vale um modulo (a barra mais fina). E o que decide se
 * o simbolo e legivel: abaixo de ~0,3mm por modulo nenhum leitor acerta. O CSS
 * so encolhe isso quando a tela e estreita demais pra largura pedida.
 */
function barras_moldura(float $largura, float $altura, float $escala, string $numero, string $conteudo): string
{
    $rotulo = 'Código de barras ' . $numero
            . (gtin_valido($numero) ? '' : ' (dígito verificador não confere)');

    return '<svg class="codigo-barras" viewBox="0 0 ' . $largura . ' ' . $altura . '"'
         . ' width="' . round($largura * $escala) . '" height="' . round($altura * $escala) . '"'
         . ' role="img" aria-label="' . e($rotulo) . '">'
         . '<title>' . e($rotulo) . '</title>'
         . '<rect width="' . $largura . '" height="' . $altura . '" rx="2" fill="#fff"/>'
         . '<g fill="#000">' . $conteudo . '</g></svg>';
}

/** EAN-13 / EAN-8 (o UPC-A ja chegou aqui virado em EAN-13). */
function barras_ean_svg(string $d): string
{
    $t     = barras_tabelas();
    $treze = strlen($d) === 13;
    $meio  = $treze ? 6 : 4;

    $fita = '';
    $guia = '';
    $por  = static function (string $bits, bool $eh_guia) use (&$fita, &$guia): void {
        $fita .= $bits;
        $guia .= str_repeat($eh_guia ? '1' : '0', strlen($bits));
    };

    $esq = $treze ? substr($d, 1, 6) : substr($d, 0, 4);
    $dir = substr($d, -$meio);
    $par = $treze ? $t['P'][(int) $d[0]] : 'LLLL';

    $por('101', true);                                  // guia de inicio
    for ($k = 0; $k < $meio; $k++) {
        $por($t[$par[$k]][(int) $esq[$k]], false);
    }
    $por('01010', true);                                // guia do meio
    for ($k = 0; $k < $meio; $k++) {
        $por($t['R'][(int) $dir[$k]], false);
    }
    $por('101', true);                                  // guia de fim

    // Zona de silencio: sem essa margem branca o leitor nao acha o comeco do
    // simbolo. No EAN-13 a da esquerda e maior porque abriga o primeiro digito.
    $margem  = $treze ? 11 : 7;
    $largura = $margem + strlen($fita) + 7;

    $topo = 2;
    $h    = 38;
    $hg   = 42;                                         // a guia desce e separa os numeros
    $base = 52;
    $alt  = 55;

    $fonte = ' font-family="ui-monospace,Menlo,monospace" font-size="9" text-anchor="middle"';
    $txt   = $treze ? '<text x="5" y="' . $base . '"' . $fonte . '>' . $d[0] . '</text>' : '';

    $x_esq = $margem + 3;
    $x_dir = $margem + 3 + $meio * 7 + 5;
    for ($k = 0; $k < $meio; $k++) {
        $txt .= '<text x="' . ($x_esq + $k * 7 + 3.5) . '" y="' . $base . '"' . $fonte . '>'
              . $esq[$k] . '</text>'
              . '<text x="' . ($x_dir + $k * 7 + 3.5) . '" y="' . $base . '"' . $fonte . '>'
              . $dir[$k] . '</text>';
    }

    // 1,25px por modulo poe o simbolo perto do tamanho impresso de verdade
    // (um EAN-13 tem 37mm de largura, e 1 modulo e 0,33mm).
    return barras_moldura(
        $largura,
        $alt,
        1.25,
        $d,
        barras_retangulos($fita, $guia, $margem, $topo, $h, $hg) . $txt
    );
}

/**
 * ITF-14: o codigo da caixa fechada. Sao pares de digitos intercalados — o
 * primeiro do par vira barra, o segundo vira o espaco logo depois dela — e a
 * moldura preta em volta e exigida pelo padrao, nao e enfeite.
 */
function barras_itf_svg(string $d): string
{
    static $p = ['nnwwn','wnnnw','nwnnw','wwnnn','nnwnw',
                 'wnwnn','nwwnn','nnnww','wnnwn','nwnwn'];

    $fita = '1010';                                     // inicio, tudo estreito
    for ($i = 0; $i < 14; $i += 2) {
        $barra  = $p[(int) $d[$i]];
        $espaco = $p[(int) $d[$i + 1]];
        for ($k = 0; $k < 5; $k++) {
            $fita .= str_repeat('1', $barra[$k]  === 'w' ? 3 : 1);
            $fita .= str_repeat('0', $espaco[$k] === 'w' ? 3 : 1);
        }
    }
    $fita .= '11101';                                   // fim: larga, estreito, estreita

    $borda   = 4;
    $margem  = 10;
    $x0      = $borda + $margem;
    $largura = $x0 + strlen($fita) + $margem + $borda;
    $h       = 24;
    $base    = $borda * 2 + $h + 9;
    $alt     = $base + 3;

    $moldura = '<rect x="2" y="2" width="' . ($largura - 4) . '" height="' . ($borda + $h)
             . '" fill="none" stroke="#000" stroke-width="' . $borda . '"/>';

    $txt = '<text x="' . ($largura / 2) . '" y="' . $base . '"'
         . ' font-family="ui-monospace,Menlo,monospace" font-size="9"'
         . ' letter-spacing="1.5" text-anchor="middle">' . $d . '</text>';

    // O ITF-14 pede modulo mais gordo que o EAN pra ser lido, e ele ja tem quase
    // 50% mais modulos: por isso sai bem mais largo na tela.
    return barras_moldura(
        $largura,
        $alt,
        2.0,
        $d,
        $moldura . barras_retangulos($fita, str_repeat('0', strlen($fita)), $x0, $borda, $h, $h) . $txt
    );
}

/** Extrai a chave de acesso (44 digitos) de uma URL de QR Code de NFC-e. */
function chave_do_qrcode(string $qr): ?string
{
    if (preg_match('/[?&]p=([^&]+)/i', $qr, $m)) {
        $partes = explode('|', urldecode($m[1]));
        $chave  = so_digitos($partes[0] ?? '');
        if (strlen($chave) === 44) {
            return $chave;
        }
    }
    $d = so_digitos($qr);
    return strlen($d) === 44 ? $d : null;
}

function moeda($v): string
{
    return 'R$ ' . number_format((float) $v, 2, ',', '.');
}

/** Rotulo direto de grafico: 1234,56 -> "R$ 1,2 mil". Abaixo de mil, o valor cheio. */
function moeda_compacta(float $v): string
{
    if (abs($v) >= 1000) {
        return 'R$ ' . number_format($v / 1000, 1, ',', '.') . ' mil';
    }
    return moeda($v);
}

/**
 * Quantas vezes o preco de venda cobre o custo: 1,94 (a tela escreve o "x"
 * em letra menor). Quem chama garante custo > 0 — sem custo nao ha fator.
 */
function fator_fmt(float $venda, float $custo): string
{
    return number_format($venda / $custo, 2, ',', '.');
}

/**
 * O nome de produto ou PDV para ler na tela: "FILE DE PEITO SADIA 1KG" vira
 * "Filé de Peito Sadia 1kg". So muda a exibicao, nunca o que esta gravado.
 * Funcao pura.
 *
 * Mexe apenas nas palavras inteiras em maiuscula: o que ja veio escrito com
 * minuscula alguem escreveu assim de proposito.
 */
function nome_exibir(string $nome): string
{
    static $ligacao = ['A', 'AO', 'AS', 'C', 'COM', 'DA', 'DAS', 'DE', 'DO', 'DOS', 'E', 'EM', 'NA', 'NO', 'O', 'P', 'PARA', 'POR', 'S', 'SEM'];
    static $siglas  = ['AA', 'AAA', 'BBQ', 'IPA', 'LED', 'PET', 'TV', 'UHT'];
    // ponytail: so as palavras comuns no catalogo; faltou um acento, entra aqui.
    static $acentos = [
        'ACAI' => 'açaí', 'ACUCAR' => 'açúcar', 'AGUA' => 'água', 'ALCOOL' => 'álcool', 'AVELA' => 'avelã', 'AVELAS' => 'avelãs',
        'CAES' => 'cães', 'CAFE' => 'café', 'CHA' => 'chá', 'CITRICAS' => 'cítricas', 'ENERGETICO' => 'energético',
        'FEIJAO' => 'feijão', 'FILE' => 'filé', 'FRANCES' => 'francês', 'GUARANA' => 'guaraná', 'HAMBURGUER' => 'hambúrguer',
        'INSTANTANEO' => 'instantâneo', 'LACTEA' => 'láctea', 'LIMAO' => 'limão', 'LINGUICA' => 'linguiça', 'MACARRAO' => 'macarrão',
        'MARACUJA' => 'maracujá', 'OLEO' => 'óleo', 'PACOCA' => 'paçoca', 'PAO' => 'pão', 'PESSEGO' => 'pêssego', 'PICOLE' => 'picolé',
        'REQUEIJAO' => 'requeijão', 'SABAO' => 'sabão', 'SACHE' => 'sachê', 'TUBAINA' => 'tubaína', 'UNICORNIO' => 'unicórnio',
    ];

    $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
    // Todo em minusculas ("molho kisabor 200g") passa pela mesma regra.
    $nome = preg_match('/\p{Lu}/u', $nome) ? $nome : mb_strtoupper($nome);
    // Peso e volume colados ou nao no numero: 1KG, 41,5G, 350ML. Litro fica "L".
    $nome = (string) preg_replace_callback('/(\d\s?)(KG|G|ML|MG|CM|MM|UN|UNID)(?![\p{L}\p{N}])/u',
        static fn (array $m): string => $m[1] . mb_strtolower($m[2]), $nome);

    $nome = (string) preg_replace('/(\d)\s?LTS?(?![\p{L}\p{N}])/u', '$1L', $nome);

    $fim = strlen($nome);
    return (string) preg_replace_callback("/(?<![\\p{L}\\p{N}'’])\\p{Lu}[\\p{Lu}'’]*(?![\\p{L}\\p{N}'’])/u",
        static function (array $m) use ($ligacao, $siglas, $acentos, $fim): string {
            [$p, $onde] = $m[0];
            if (in_array($p, $siglas, true)) {
                return $p;
            }
            // Na ponta nao e ligacao: "Vitamina A", "A Granel".
            if (in_array($p, $ligacao, true) && $onde > 0 && $onde + strlen($p) < $fim) {
                return mb_strtolower($p);
            }
            $p = $acentos[$p] ?? mb_strtolower($p);
            return mb_strtoupper(mb_substr($p, 0, 1)) . mb_substr($p, 1);
        }, $nome, -1, $n, PREG_OFFSET_CAPTURE);
}

function qtd_fmt($v): string
{
    $f = (float) $v;
    $s = number_format($f, 3, ',', '.');
    // Tira zeros decimais inuteis: 2,000 -> 2 ; 1,500 -> 1,5
    if (strpos($s, ',') !== false) {
        $s = rtrim(rtrim($s, '0'), ',');
    }
    return $s;
}

function data_fmt(?string $v, bool $com_hora = false): string
{
    if (!$v) {
        return '-';
    }
    $ts = strtotime($v);
    if (!$ts) {
        return '-';
    }
    return date($com_hora ? 'd/m/Y H:i' : 'd/m/Y', $ts);
}

/**
 * So a hora: 14:07. Serve a lista que ja diz de que dia e — repetir a data em
 * cada linha e ruido, e a data cheia continua dentro do detalhe.
 */
function hora_fmt(?string $v): string
{
    $ts = $v ? strtotime($v) : false;
    return $ts ? date('H:i', $ts) : '-';
}

function cnpj_fmt(?string $c): string
{
    $d = so_digitos($c);
    if (strlen($d) !== 14) {
        return $c ?: '-';
    }
    return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d);
}

// ---------------------------------------------------------------------
// HTTP
// ---------------------------------------------------------------------

function redirecionar(string $caminho): never
{
    header('Location: ' . $caminho, true, 302);
    exit;
}

function json_resposta(array $dados, int $codigo = 200): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Le o corpo JSON da requisicao. */
function corpo_json(): array
{
    $bruto = file_get_contents('php://input') ?: '';
    $d = json_decode($bruto, true);
    return is_array($d) ? $d : [];
}

function metodo(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

/** Caminho da rota atual, sem query string e sem barra final. */
function rota_atual(): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $uri = parse_url($uri, PHP_URL_PATH) ?: '/';
    $uri = rtrim($uri, '/');
    return $uri === '' ? '/' : $uri;
}

// ---------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------

function csrf_token(): string
{
    iniciar_sessao();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function exigir_csrf(): void
{
    iniciar_sessao();
    $enviado = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($enviado) || !hash_equals($_SESSION['csrf'] ?? '', $enviado)) {
        http_response_code(419);
        exit('Sessao expirada. Recarregue a pagina e tente de novo.');
    }
}

// ---------------------------------------------------------------------
// Mensagens flash
// ---------------------------------------------------------------------

function flash(string $tipo, string $msg): void
{
    iniciar_sessao();
    $_SESSION['flash'][] = ['tipo' => $tipo, 'msg' => $msg];
}

function flash_pegar(): array
{
    iniciar_sessao();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------------
// Views
// ---------------------------------------------------------------------

function ver(string $view, array $dados = [], ?string $titulo = null): never
{
    extract($dados, EXTR_SKIP);
    $titulo = $titulo ?? 'Alpha Market';
    $view_arquivo = APP . '/views/' . $view . '.php';
    if (!is_file($view_arquivo)) {
        http_response_code(500);
        exit('View nao encontrada: ' . e($view));
    }
    ob_start();
    require $view_arquivo;
    $conteudo = ob_get_clean();
    require APP . '/views/layout.php';
    exit;
}

function url(string $caminho = '/'): string
{
    return rtrim((string) cfg('base_url', ''), '/') . $caminho;
}

/**
 * Submenu de uma secao: varias telas dentro do mesmo lugar do menu principal.
 *
 * @param array<string,string> $abas    href => rotulo
 * @param array<string,string> $extras  href => atributos a mais no <a> (ja escapados)
 * @param array<string,string> $icones  href => SVG (confiavel, do proprio app): vira a
 *                                      grade de blocos com icone em cima do rotulo
 */
function abas(array $abas, string $atual, array $extras = [], array $icones = []): string
{
    // A pilula da aba ativa ganha nome de transicao de view: trocando de aba,
    // o navegador ve a mesma pilula nas duas paginas e a faz *deslizar* ate a
    // nova posicao, em vez de apagar aqui e acender la.
    //
    // O nome precisa ser unico na pagina, e ha telas com dois grupos de abas
    // (loja + vendas, em /vendas). Numerar por grupo faz o grupo de cima casar
    // com o grupo de cima da proxima tela, e o de baixo com o de baixo — que e
    // o unico pareamento que descreve o que de fato se move.
    static $grupo = 0;
    $grupo++;

    $html = '<nav class="abas' . ($icones ? ' abas-icones' : '') . '"'
          . ($icones ? ' style="--abas-n:' . count($abas) . '"' : '') . '>';
    foreach ($abas as $href => $rotulo) {
        $eAtual = $href === $atual;
        $miolo = isset($icones[$href])
            ? '<span class="aba-icone" aria-hidden="true">' . $icones[$href] . '</span><span class="aba-rotulo">' . e($rotulo) . '</span>'
            : e($rotulo);
        $html .= '<a class="aba' . ($eAtual ? ' ativo' : '') . '"'
               . ($eAtual ? ' style="--nome-aba:aba-ativa-' . $grupo . '"' : '')
               . ' href="' . e($href) . '"' . ($extras[$href] ?? '') . '>' . $miolo . '</a>';
    }
    return $html . '</nav>';
}

/** Loja: catalogo, o que vendeu e para onde ele quer chegar. */
function abas_loja(string $atual): string
{
    // Sete abas (oito com a Lojinha) em duas linhas de quatro (classe abas-4), em vez de uma linha espremida.
    $nav = abas([
        '/catalogo'   => 'Catálogo',
        '/planograma' => 'Repor',
        '/sem-planograma' => 'Sem planograma',
        '/promocoes'  => 'Promoções',
        '/margens'    => 'Margens',
        '/vendas'     => 'Vendas',
        '/metas'      => 'Metas',
    ] + (function_exists('lojinha_menu') && lojinha_menu() ? ['/lojinha' => 'Lojinha'] : []), $atual, [], icones_loja());
    $nav = str_replace('<nav class="abas abas-icones"', '<nav class="abas abas-icones abas-4"', $nav);
    return $nav . conta_aviso_loja();
}

/** Os icones das abas da Loja (app/ui.php). */
function icones_loja(): array
{
    return [
        '/catalogo'   => icone('caixa'),
        '/planograma' => icone('repor'),
        '/sem-planograma' => icone('alerta'),
        '/promocoes'  => icone('etiqueta'),
        '/margens'    => icone('barras'),
        '/vendas'     => icone('carrinho'),
        '/metas'      => icone('alvo'),
        '/lojinha'    => icone('dinheiro'),
    ];
}

/**
 * O aviso no topo da Loja para quem nao ve loja nenhuma: sem conta TouchPay
 * conectada, sem a senha neste aparelho, ou com a primeira carga por vir.
 */
function conta_aviso_loja(): string
{
    if (!function_exists('conta_separada') || !conta_separada()) {
        return '';
    }
    // Conta nova: os primeiros passos ja dizem tudo, inclusive conectar.
    $passos = function_exists('primeiros_passos') ? primeiros_passos() : null;
    if ($passos) {
        return primeiros_passos_html($passos);
    }
    if (conta_atual() === null) {
        return '<div class="aviso aviso-info">Conecte sua conta TouchPay para ver a sua loja. '
             . '<a href="/config/touchpay">Conectar</a></div>';
    }
    if (!conta_pode_touchpay()) {
        return '<div class="aviso aviso-info">A senha do TouchPay não está neste aparelho: sem ela a '
             . 'loja não se atualiza. <a href="/config/touchpay">Entrar de novo</a></div>';
    }
    if (!q1('SELECT 1 FROM loja_pdvs WHERE ' . conta_sql() . ' LIMIT 1')) {
        return '<div class="aviso aviso-info">Sua loja ainda não foi puxada do TouchPay. '
             . '<strong>Arraste a tela para baixo</strong> para buscar agora — a primeira vez traz '
             . 'o último ano de vendas e pode levar alguns puxões.</div>';
    }
    return '';
}

/**
 * O cartao dos primeiros passos. O proximo a fazer fica em destaque; os
 * feitos ganham o tique e saem do caminho.
 *
 * @param array $passos de primeiros_passos()
 */
function primeiros_passos_html(array $passos): string
{
    $feitos = count(array_filter($passos, static fn (array $p): bool => $p['feito']));
    $proximo = null;
    $itens = '';
    $n = 0;
    foreach ($passos as $chave => $p) {
        $n++;
        $agora = !$p['feito'] && $proximo === null;
        if ($agora) {
            $proximo = $chave;
        }
        $classe = $p['feito'] ? 'passo feito' : ($agora ? 'passo agora' : 'passo');
        $titulo = $p['feito'] ? e($p['titulo']) : '<a href="' . e($p['link']) . '">' . e($p['titulo']) . '</a>';
        $itens .= '<li class="' . $classe . '"><span class="passo-marca">' . ($p['feito'] ? '✓' : $n) . '</span>'
                . '<div><strong>' . $titulo . '</strong>'
                . ($p['feito'] ? '' : '<p class="ajuda">' . e($p['ajuda']) . '</p>') . '</div></li>';
    }
    return '<div class="cartao primeiros-passos">'
         . '<h2 class="sem-topo">Primeiros passos <span class="ajuda">' . $feitos . ' de ' . count($passos) . '</span></h2>'
         . '<ol>' . $itens . '</ol>'
         . '<p class="ajuda">Até terminar, lucro e margens aparecem sem os seus custos — o app não usa '
         . 'taxas de exemplo na sua conta.</p></div>';
}

/** O alto de cada area de Configuracoes: voltar, titulo e uma linha do que ela faz. */
function config_topo(string $titulo, string $sub, string $volta = '/config', string $para = 'Configurações'): string
{
    return '<a class="voltar" href="' . e($volta) . '">← ' . e($para) . '</a>'
         . '<div class="gs-ola"><h1>' . e($titulo) . '</h1><p>' . e($sub) . '</p></div>';
}

/** O nome e a unidade de cada ajuste de Configuracoes, para o formulario e para os resumos. */
function config_campos(): array
{
    return [
        'condominio_pct' => ['Condomínio', '%'], 'franquia_pct' => ['Franquia', '%'],
        'taxa_debito' => ['Débito', '%'], 'taxa_credito' => ['Crédito', '%'],
        'taxa_pix' => ['Pix', '%'], 'taxa_voucher' => ['Voucher', '%'],
        'fixo_energia' => ['Energia', 'R$'], 'fixo_sistema' => ['Sistema', 'R$'], 'fixo_internet' => ['Internet', 'R$'],
        'cmv_padrao_pct' => ['Custo da mercadoria sem nota', '%'],
        'meta_faturamento' => ['Meta de faturamento', 'R$'], 'meta_lucro' => ['Meta de lucro', 'R$'],
    ];
}

/** "8,00%" ou "R$ 300,00", conforme a unidade do ajuste. Funcao pura. */
function config_valor(string $chave, float $v): string
{
    return config_campos()[$chave][1] === '%' ? number_format($v, 2, ',', '.') . '%' : moeda($v);
}

/**
 * A situacao da sincronizacao numa frase so: a mesma no menu e na tela, para
 * nunca dizer "em dia" ao lado de um alerta. Funcao pura.
 *
 * @param array  $cron       cron_formatar()
 * @param array  $fontes     sync_estado() de 'loja' e 'vendas'
 * @param bool   $alcancavel o agendamento consegue entrar nesta conta agora
 * @return array{nivel:string, titulo:string, texto:string, passos:bool}
 */
function config_situacao_sync(array $cron, array $fontes, bool $alcancavel): array
{
    $sem = 'Sem o agendamento, vendas e preços só atualizam com o app aberto.';
    foreach (['vendas' => 'vendas', 'loja' => 'preços e estoque'] as $f => $nome) {
        if (in_array($fontes[$f]['status'], ['erro', 'perdido'], true)) {
            return ['nivel' => 'erro', 'titulo' => 'A última busca de ' . $nome . ' falhou',
                    'texto' => $fontes[$f]['mensagem'] ?: 'O TouchPay parou de responder no meio. Tente de novo: repetir não duplica nada.',
                    'passos' => false];
        }
    }
    if ($cron['nunca']) {
        return ['nivel' => 'atencao', 'titulo' => 'Automática não configurada', 'texto' => $sem, 'passos' => true];
    }
    if ($cron['atrasado']) {
        return ['nivel' => 'atencao', 'titulo' => 'Automática parada desde ' . data_fmt($cron['quando'], true), 'texto' => $sem, 'passos' => true];
    }
    if (!$alcancavel) {
        return ['nivel' => 'atencao', 'titulo' => 'Automática em pausa para a sua conta',
                'texto' => 'Ela volta quando você abrir o app com o TouchPay conectado.', 'passos' => false];
    }
    if ($cron['erro']) {
        return ['nivel' => 'erro', 'titulo' => 'A última passagem automática teve erro', 'texto' => (string) $cron['mensagem'], 'passos' => false];
    }
    return ['nivel' => 'ok', 'titulo' => 'Automática funcionando',
            'texto' => 'Passou ' . ($cron['minutos'] < 1 ? 'agora há pouco' : 'há ' . $cron['minutos'] . ' min') . ', sem erro.', 'passos' => false];
}

/**
 * Em que pe esta cada mudanca de taxa com data: valendo, ja substituida ou
 * ainda por vir. Funcao pura.
 *
 * @param array $mudancas custos_vigencias_do(), a mais nova primeiro
 */
function config_mudancas(array $mudancas, string $hoje): array
{
    $depois = [];
    foreach ($mudancas as &$m) {
        $prox = $depois[$m['chave']] ?? null;
        $m['estado'] = $m['desde'] > $hoje ? 'programada' : ($prox !== null && $prox <= $hoje ? 'encerrada' : 'valendo');
        $m['ate'] = $prox !== null ? date('Y-m-d', strtotime($prox . ' -1 day')) : null;
        $depois[$m['chave']] = $m['desde'];
    }
    return $mudancas;
}


/**
 * A cor da moldura de um KPI do dashboard.
 *
 * Sem periodo anterior a variacao vem nula, e ai nao ha veredito: pintar de
 * verde por padrao fazia um prejuizo aparecer emoldurado de bom.
 *
 * @param bool $menor_melhor para custo, subir e ruim
 */
function kpi_moldura(?float $variacao, bool $menor_melhor = false): string
{
    if ($variacao === null) {
        return 'kpi-neutro';
    }
    $bom = $menor_melhor ? $variacao <= 0 : $variacao >= 0;
    return $bom ? 'kpi-up' : 'kpi-down';
}

/**
 * O estado da coleta numa linha de texto, com o #puxar do puxar-atualizar.js
 * dentro dela em vez do balao do layout (Inicio e Loja).
 */
function puxar_linha(?array $sync, bool $botao = false): string
{
    $ultimo   = sync_ultimo();
    $situacao = sync_ultimo_texto($ultimo) ?? 'ainda não sincronizado';
    $atrasado = $ultimo !== null && time() - strtotime($ultimo) > 3600;
    if (($sync['status'] ?? '') === 'erro') {
        $situacao = 'falha ao sincronizar, ' . $situacao;
        $atrasado = true;
    } elseif ($atrasado) {
        $situacao .= $botao ? '' : ', puxe para sincronizar';
    }
    return '<span id="puxar" class="' . ($atrasado ? 'gs-atrasado' : '') . '" aria-live="polite" data-repouso="' . e($situacao) . '">'
         . icone('sync') . '<span>' . e($situacao) . '</span></span>'
         . ($botao ? '<button type="button" class="gs-atualizar" data-sincronizar>Atualizar</button>' : '');
}

/** O selo da meta do mes: batida, no ritmo ou pedindo atencao. Null sem meta. Funcao pura. */
function meta_selo(array $progresso): ?array
{
    if (!$progresso['tem_meta']) {
        return null;
    }
    if ($progresso['batida']) {
        return ['ok', '✓ Batida'];
    }
    return $progresso['projecao'] >= $progresso['meta'] ? ['ok', '✓ No ritmo'] : ['atencao', 'Atenção'];
}

/** O titulo das telas da Loja, com o icone da loja na frente. */
function titulo_loja(): string
{
    return titulo_icone('Loja', 'loja');
}

/** "2026-12-30" -> "30 de dezembro". Funcao pura. */
function dia_mes_extenso(string $iso): string
{
    $t = strtotime($iso);
    $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    return date('j', $t) . ' de ' . $meses[(int) date('n', $t) - 1];
}

/** "dezembro", do mes de uma data. Funcao pura. */
function mes_nome(string $iso): string
{
    return substr(strstr(dia_mes_extenso($iso), ' de '), 4);
}

/**
 * "WMS SUPERMERCADOS DO BRASIL LTDA" -> "WMS Supermercados do Brasil Ltda".
 * Funcao pura. Palavra curta so de consoantes e sigla.
 */
function fornecedor_exibir(string $nome): string
{
    $sai = (string) preg_replace_callback('/(?<![\p{L}\/])[BCDFGHJKLMNPQRSTVWXZ]{2,4}(?![\p{L}\/])/ui',
        static fn (array $m): string => in_array(mb_strtoupper($m[0]), ['LTDA', 'DR', 'SR'], true) ? $m[0] : mb_strtoupper($m[0]),
        nome_exibir($nome));
    return (string) preg_replace(['~\bs/a\b~i', '~\bs\.a\b~i'], ['S/A', 'S.A'], $sai);
}

/** A unidade que a nota abreviou, por extenso ou no curto que se le: "UND9" -> "un". Funcao pura. */
function unidade_exibir(?string $un): string
{
    static $nomes = [
        '' => 'un', 'UND' => 'un', 'UNID' => 'un', 'PC' => 'pct', 'PCT' => 'pct', 'PT' => 'emb', 'AM' => 'emb',
        'CX' => 'cx', 'CXA' => 'cx', 'CXT' => 'cx', 'GF' => 'garrafa', 'GFA' => 'garrafa', 'LA' => 'lata', 'LT' => 'lata',
        'FR' => 'frasco', 'FRA' => 'frasco', 'PTE' => 'pote', 'CRT' => 'cartela', 'JGO' => 'jogo', 'FD' => 'fardo', 'FDO' => 'fardo',
        'DZ' => 'dúzia', 'BDJ' => 'bandeja', 'BJ' => 'bandeja', 'SC' => 'saco', 'GL' => 'galão',
    ];
    // O WMS cola um digito no fim: "PCT9", "CXT8". So um numero nao diz nada.
    $u = rtrim(mb_strtoupper(trim((string) $un)), '0123456789');
    return $nomes[$u] ?? mb_strtolower($u);
}

/** "2026-10-03" -> "3 de out. de 2026". Funcao pura. */
function data_curta_extenso(string $iso): string
{
    $t = strtotime($iso);
    if ($t === false) {
        return $iso;
    }
    $meses = ['jan.', 'fev.', 'mar.', 'abr.', 'mai.', 'jun.', 'jul.', 'ago.', 'set.', 'out.', 'nov.', 'dez.'];
    return (int) date('j', $t) . ' de ' . $meses[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
}

/** "1 a 30 de dezembro de 2026": o recorte escrito inteiro, sem abreviar. Funcao pura. */
function periodo_extenso(string $de, string $ate): string
{
    $ano = static fn (string $d): string => ' de ' . substr($d, 0, 4);
    if ($de === $ate) {
        return dia_mes_extenso($de) . $ano($de);
    }
    if (substr($de, 0, 4) !== substr($ate, 0, 4)) {
        return dia_mes_extenso($de) . $ano($de) . ' a ' . dia_mes_extenso($ate) . $ano($ate);
    }
    return (substr($de, 0, 7) === substr($ate, 0, 7) ? date('j', strtotime($de)) : dia_mes_extenso($de)) . ' a ' . dia_mes_extenso($ate) . $ano($ate);
}

/** O periodo escrito por extenso, para o campo de datas das telas de vendas. Funcao pura. */
function periodo_texto(?string $de, ?string $ate): string
{
    $de = $de ?: null;
    $ate = $ate ?: null;
    if ($de === null && $ate === null) {
        return 'Todo o período';
    }
    if ($de !== null && $de === $ate) {
        return data_curta_extenso($de);
    }
    if ($de === null) {
        return 'até ' . data_curta_extenso((string) $ate);
    }
    if ($ate === null) {
        return 'desde ' . data_curta_extenso($de);
    }
    // Mesmo ano: ele aparece uma vez so, no fim — e, sendo o ano de agora, nem
    // isso. Senao o campo nao cabe no celular ao lado do botao de filtros.
    if (substr($de, 0, 4) === substr((string) $ate, 0, 4)) {
        $sem_ano = static fn (string $d): string => (string) preg_replace('/ de \d{4}$/', '', data_curta_extenso($d));
        return $sem_ano($de) . ' – ' . (substr($de, 0, 4) === date('Y') ? $sem_ano((string) $ate) : data_curta_extenso((string) $ate));
    }
    return data_curta_extenso($de) . ' – ' . data_curta_extenso($ate);
}
