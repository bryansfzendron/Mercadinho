<?php
declare(strict_types=1);

/**
 * Lojinha da empresa: os produtos que voce leva para o trabalho, fora do
 * TouchPay. Quem compra abre /empresa no celular, escolhe, e paga com Pix
 * (codigo copia e cola ja com o valor) ou anota na conta. Voce confere e
 * cobra em /lojinha.
 *
 * ponytail: uma lojinha por instalacao — o dono vem do config.php
 * (lojinha_dono_id) e a chave Pix da tabela lojinha_config (aba Pix). Se um
 * socio quiser a dele, as tabelas ganham conta_id e o /empresa um codigo na URL.
 *
 * Com a InfiniteTag salva, o Pix sai pela InfinitePay e a baixa e automatica
 * (app/lojinha_infinitepay.php). Sem ela, ou se a InfinitePay falhar, vale o
 * Pix estatico: o codigo sai daqui, de graca, mas ninguem avisa que caiu, e o
 * pedido pago fica "a confirmar" ate voce ver no extrato.
 *
 * Estados do pedido:
 *   aberto      anotado na conta da pessoa
 *   a_confirmar ela disse que pagou o Pix; falta voce ver no extrato
 *   pago        voce confirmou
 *   cancelado   desfeito, o estoque voltou
 */

const LOJINHA_COOKIE = 'lojinha';
const LOJINHA_QTD_MAX = 50;
/** Os codigos de barras de lojinha_itens l: vem do catalogo do TouchPay, pelo mesmo produto ou pelo mesmo nome. */
const LOJINHA_EANS = '(SELECT GROUP_CONCAT(DISTINCT t.ean) FROM loja_itens t WHERE t.descricao = l.descricao OR t.produto_id = l.produto_id) eans';

// ---------------------------------------------------------------------
// Puras (testes/lojinha.php)
// ---------------------------------------------------------------------

/** CRC16-CCITT-FALSE, o que o Pix usa no campo 63. */
function pix_crc16(string $s): string
{
    $crc = 0xFFFF;
    $n = strlen($s);
    for ($i = 0; $i < $n; $i++) {
        $crc ^= ord($s[$i]) << 8;
        for ($b = 0; $b < 8; $b++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
            $crc &= 0xFFFF;
        }
    }
    return sprintf('%04X', $crc);
}

/** Nome e cidade do recebedor: o tamanho do campo conta bytes, acento quebra o codigo. */
function pix_ascii(string $s, int $max): string
{
    $de   = ['Á','À','Â','Ã','Ä','É','È','Ê','Ë','Í','Ì','Î','Ï','Ó','Ò','Ô','Õ','Ö','Ú','Ù','Û','Ü','Ç','Ñ',
             'á','à','â','ã','ä','é','è','ê','ë','í','ì','î','ï','ó','ò','ô','õ','ö','ú','ù','û','ü','ç','ñ'];
    $para = ['A','A','A','A','A','E','E','E','E','I','I','I','I','O','O','O','O','O','U','U','U','U','C','N',
             'a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','c','n'];
    $s = preg_replace('/[^A-Za-z0-9 ]+/', '', str_replace($de, $para, $s)) ?? '';
    return substr(trim(preg_replace('/\s+/', ' ', $s) ?? ''), 0, $max);
}

/**
 * O "Pix copia e cola" (BR Code estatico).
 *
 * @param string $chave como o Pix espera: CPF/CNPJ so digitos, e-mail,
 *                      telefone em +55DDDNUMERO ou a chave aleatoria
 * @param float  $valor 0 deixa a pessoa digitar o valor
 * @param string $txid  ate 25 letras/digitos; vazio vira "***"
 */
function pix_codigo(string $chave, string $nome, string $cidade, float $valor, string $txid = ''): string
{
    $campo = static fn (string $id, string $v): string => $id . sprintf('%02d', strlen($v)) . $v;
    $txid = substr(preg_replace('/[^A-Za-z0-9]/', '', $txid) ?? '', 0, 25);

    $p = $campo('00', '01')
       . $campo('26', $campo('00', 'br.gov.bcb.pix') . $campo('01', trim($chave)))
       . $campo('52', '0000')
       . $campo('53', '986')
       . ($valor > 0 ? $campo('54', number_format($valor, 2, '.', '')) : '')
       . $campo('58', 'BR')
       . $campo('59', pix_ascii($nome, 25))
       . $campo('60', pix_ascii($cidade, 15))
       . $campo('62', $campo('05', $txid !== '' ? $txid : '***'))
       . '6304';
    return $p . pix_crc16($p);
}

/**
 * A chave como o Pix espera, a partir do que a pessoa digitou. Null se nao
 * bate com o tipo. CPF e celular tem os dois 11 digitos: por isso o tipo.
 */
function pix_chave_normalizada(string $tipo, string $v): ?string
{
    $v = trim($v);
    $d = so_digitos($v);
    switch ($tipo) {
        case 'cpf':
            return strlen($d) === 11 || strlen($d) === 14 ? $d : null;
        case 'celular':
            if ((strlen($d) === 12 || strlen($d) === 13) && str_starts_with($d, '55')) {
                $d = substr($d, 2);
            }
            return strlen($d) === 10 || strlen($d) === 11 ? '+55' . $d : null;
        case 'email':
            $v = mb_strtolower($v);
            return filter_var($v, FILTER_VALIDATE_EMAIL) && strlen($v) <= 77 ? $v : null;
        case 'aleatoria':
            $v = strtolower($v);
            return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $v) ? $v : null;
    }
    return null;
}

/** WhatsApp como o wa.me quer: 55 + DDD + numero. Null se nao parece telefone. */
function lojinha_whatsapp(string $s): ?string
{
    $d = so_digitos($s);
    if (strlen($d) === 10 || strlen($d) === 11) {
        $d = '55' . $d;
    }
    return preg_match('/^55\d{10,11}$/', $d) ? $d : null;
}

/**
 * As quantidades que vieram do formulario (item_id => qtd), so as validas.
 *
 * @return array<int,int>
 */
function lojinha_qtds(mixed $bruto): array
{
    $ok = [];
    foreach (is_array($bruto) ? $bruto : [] as $id => $q) {
        $id = (int) $id;
        $q = filter_var($q, FILTER_VALIDATE_INT);
        if ($id > 0 && is_int($q) && $q >= 1 && $q <= LOJINHA_QTD_MAX) {
            $ok[$id] = $q;
        }
    }
    return $ok;
}

/** 5511999990000 => "(11) 99999-0000"; mascarado, so os 4 ultimos aparecem. */
function lojinha_fone(string $zap, bool $mascarado = true): string
{
    $d = substr(so_digitos($zap), 2);
    $meio = substr($d, 2, -4);
    return '(' . substr($d, 0, 2) . ') ' . ($mascarado ? str_repeat('•', strlen($meio)) : $meio) . '-' . substr($d, -4);
}

/** Chave Pix ou InfiniteTag para reconhecer sem expor: e-mail guarda o dominio, o resto so o fim. */
function lojinha_mascarar(string $v): string
{
    if ($v === '') {
        return '';
    }
    $arroba = strpos($v, '@');
    return $arroba ? $v[0] . '•••' . substr($v, $arroba) : '••••' . substr($v, -min(4, intdiv(strlen($v), 3)));
}

/**
 * Produtos que parecem o mesmo: algum codigo de barras igual (com ou sem zero
 * na frente) ou o mesmo nome. Funcao pura.
 *
 * @param list<array> $itens id, descricao, eans
 * @return array<int,int> id => id do primeiro igual
 */
function lojinha_repetidos(array $itens): array
{
    $visto = $r = [];
    foreach ($itens as $i) {
        $chaves = ['n:' . normalizar_texto((string) $i['descricao'])];
        foreach (array_filter(explode(',', (string) $i['eans'])) as $ean) {
            $chaves[] = 'e:' . ltrim($ean, '0');
        }
        foreach ($chaves as $k) {
            if (isset($visto[$k]) && $visto[$k] !== (int) $i['id']) {
                $r[(int) $i['id']] = $visto[$k];
            }
            $visto[$k] ??= (int) $i['id'];
        }
    }
    return $r;
}

/**
 * O QR do link da vitrine, em modulos (true = preto). Feito aqui para o
 * endereco nao ir a um servico de fora.
 *
 * ponytail: so a versao 4-L (33x33, ate 78 letras) e a mascara 0, que bastam
 * para um endereco; passou disso, null. Texto maior pede uma biblioteca.
 *
 * @return ?list<list<bool>>
 */
function qr_matriz(string $t): ?array
{
    if ($t === '' || strlen($t) > 78) {
        return null;
    }
    $bits = '0100' . sprintf('%08b', strlen($t));
    foreach (str_split($t) as $c) {
        $bits .= sprintf('%08b', ord($c));
    }
    $bits .= '0000';
    $dados = array_map('bindec', str_split(str_pad($bits, (int) ceil(strlen($bits) / 8) * 8, '0'), 8));
    for ($i = 0; count($dados) < 80; $i++) {
        $dados[] = $i % 2 ? 0x11 : 0xEC;
    }
    // Reed-Solomon, 20 palavras de correcao em GF(256) com 0x11D.
    $vezes = static function (int $a, int $b): int {
        for ($r = 0; $b; $b >>= 1) {
            $r ^= $b & 1 ? $a : 0;
            $a = ($a << 1) ^ ($a & 0x80 ? 0x11D : 0);
        }
        return $r;
    };
    $gerador = [1];
    for ($i = 0, $raiz = 1; $i < 20; $i++, $raiz = $vezes($raiz, 2)) {
        $novo = array_fill(0, count($gerador) + 1, 0);
        foreach ($gerador as $k => $g) {
            $novo[$k] ^= $g;
            $novo[$k + 1] ^= $vezes($g, $raiz);
        }
        $gerador = $novo;
    }
    $resto = array_merge($dados, array_fill(0, 20, 0));
    for ($i = 0; $i < 80; $i++) {
        $f = $resto[$i];
        foreach ($gerador as $k => $g) {
            $resto[$i + $k] ^= $vezes($g, $f);
        }
    }
    $fluxo = '';
    foreach (array_merge($dados, array_slice($resto, 80)) as $b) {
        $fluxo .= sprintf('%08b', $b);
    }

    $n = 33;
    $m = array_fill(0, $n, array_fill(0, $n, null));   // [linha][coluna]; null = ainda e dado
    foreach ([[3, 3], [3, $n - 4], [$n - 4, 3]] as [$cl, $cc]) {
        for ($l = -4; $l <= 4; $l++) {
            for ($c = -4; $c <= 4; $c++) {
                $d = max(abs($l), abs($c));
                if (isset($m[$cl + $l]) && $cc + $c >= 0 && $cc + $c < $n) {
                    $m[$cl + $l][$cc + $c] = $d !== 2 && $d !== 4;
                }
            }
        }
    }
    for ($l = -2; $l <= 2; $l++) {
        for ($c = -2; $c <= 2; $c++) {
            $m[26 + $l][26 + $c] = max(abs($l), abs($c)) !== 1;
        }
    }
    for ($i = 8; $i < $n - 8; $i++) {
        $m[6][$i] = $m[$i][6] = $i % 2 === 0;
    }
    // Formato: correcao L (01), mascara 000, com o BCH dele.
    $f = 0b01000;
    for ($i = 0, $r = $f; $i < 10; $i++) {
        $r = ($r << 1) ^ (($r >> 9) * 0x537);
    }
    $f = ($f << 10 | $r) ^ 0x5412;
    $bit = static fn (int $i): bool => (bool) ($f >> $i & 1);
    for ($i = 0; $i < 15; $i++) {
        $m[$i < 6 ? $i : ($i < 8 ? $i + 1 : 8)][$i < 8 ? 8 : ($i === 8 ? 7 : 14 - $i)] = $bit($i);
        $m[$i < 8 ? 8 : $n - 15 + $i][$i < 8 ? $n - 1 - $i : 8] = $bit($i);
    }
    $m[$n - 8][8] = true;

    $k = 0;
    for ($c = $n - 1, $sobe = true; $c > 0; $c -= 2, $sobe = !$sobe) {
        $c -= $c === 6 ? 1 : 0;
        for ($i = 0; $i < $n; $i++) {
            $l = $sobe ? $n - 1 - $i : $i;
            foreach ([$c, $c - 1] as $col) {
                if ($m[$l][$col] === null) {
                    $m[$l][$col] = (($fluxo[$k++] ?? '0') === '1') !== (($l + $col) % 2 === 0);
                }
            }
        }
    }
    return $m;
}

/** O QR em PNG de 984 px (1 bit por ponto), com a margem branca que o leitor pede. */
function qr_png(array $m): string
{
    $ponto = 24;
    $n = count($m) + 8;
    $branco = array_fill(0, $n, false);
    $linhas = [...array_fill(0, 4, $branco), ...array_map(static fn (array $l): array => [...array_fill(0, 4, false), ...$l, ...array_fill(0, 4, false)], $m), ...array_fill(0, 4, $branco)];
    $cru = '';
    foreach ($linhas as $l) {
        $bits = implode('', array_map(static fn (bool $v): string => str_repeat($v ? '0' : '1', $ponto), $l));
        $cru .= str_repeat("\0" . implode('', array_map(static fn (string $b): string => chr((int) bindec($b)), str_split($bits, 8))), $ponto);
    }
    $bloco = static fn (string $tipo, string $d): string => pack('N', strlen($d)) . $tipo . $d . pack('N', crc32($tipo . $d));
    return "\x89PNG\r\n\x1a\n" . $bloco('IHDR', pack('NNCCCCC', $n * $ponto, $n * $ponto, 1, 0, 0, 0, 0)) . $bloco('IDAT', gzcompress($cru, 9)) . $bloco('IEND', '');
}

/** Um txid novo para o codigo Pix: ajuda a achar o pagamento no extrato. */
function lojinha_txid(string $prefixo): string
{
    return substr($prefixo . strtoupper(bin2hex(random_bytes(6))), 0, 25);
}

// ---------------------------------------------------------------------
// Configuracao e acesso
// ---------------------------------------------------------------------

function lojinha_e_dono(array $u): bool
{
    $dono = (int) cfg('lojinha_dono_id', 0);
    return $dono > 0 && (int) $u['id'] === $dono;
}

/** A aba Lojinha so aparece para o dono. */
function lojinha_menu(): bool
{
    $u = usuario_atual();
    return $u !== null && lojinha_e_dono($u);
}

function lojinha_tabelas_ok(): bool
{
    static $ok = null;
    // A ultima tabela que entrou: existindo ela, existem as outras.
    return $ok ??= (bool) q1("SHOW TABLES LIKE 'lojinha_cobrancas'");
}

/** A chave Pix da aba Pix (tabela lojinha_config, linha unica). */
function lojinha_config(): array
{
    static $c = null;
    return $c ??= (q1('SELECT * FROM lojinha_config WHERE id = 1') ?: []);
}

function lojinha_pix_ok(): bool
{
    return ($c = lojinha_config()) && $c['pix_chave'] !== '' && $c['pix_nome'] !== '' && $c['pix_cidade'] !== '';
}

function lojinha_pix(float $valor, string $txid): string
{
    $c = lojinha_config();
    return pix_codigo($c['pix_chave'], $c['pix_nome'], $c['pix_cidade'], $valor, $txid);
}

/** Endereco completo, para o que sai pelo WhatsApp. */
function lojinha_url(string $caminho): string
{
    $base = rtrim((string) cfg('base_url', ''), '/');
    return ($base !== '' ? $base : 'https://' . ($_SERVER['HTTP_HOST'] ?? '')) . $caminho;
}

function lojinha_wa(string $whatsapp, string $texto): string
{
    return 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode($texto);
}

// ---------------------------------------------------------------------
// Quem esta comprando
// ---------------------------------------------------------------------

/**
 * Cada aparelho que entrou tem o seu token (lojinha_acessos), num cookie de
 * um ano; no banco so fica o hash. Entra-se de tres jeitos: cadastro, nome +
 * WhatsApp de quem ja tem cadastro, ou o link que o dono manda. O link nao e
 * de uso unico porque o WhatsApp abre o link para montar a previa.
 */
function lojinha_cliente(): ?array
{
    $t = $_COOKIE[LOJINHA_COOKIE] ?? '';
    if (!is_string($t) || !preg_match('/^[a-f0-9]{32}$/', $t)) {
        return null;
    }
    return q1('SELECT c.* FROM lojinha_acessos a JOIN lojinha_clientes c ON c.id = a.cliente_id
               WHERE a.token_hash = ?', [hash('sha256', $t)]);
}

/** Mesmo primeiro nome, sem caixa nem acento: "joao" entra na conta de "João Silva". */
function lojinha_mesmo_nome(string $digitado, string $cadastrado): bool
{
    $primeiro = static fn (string $s): string => explode(' ', normalizar_texto($s))[0];
    return $primeiro($digitado) !== '' && $primeiro($digitado) === $primeiro($cadastrado);
}

function lojinha_lembrar(string $token): void
{
    setcookie(LOJINHA_COOKIE, $token, [
        'expires'  => time() + 60 * 60 * 24 * 365,
        'path'     => '/empresa',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Mais um aparelho para o cliente (os outros continuam valendo). Devolve o token cru. */
function lojinha_novo_token(int $cliente_id): string
{
    $t = bin2hex(random_bytes(16));
    inserir('lojinha_acessos', ['cliente_id' => $cliente_id, 'token_hash' => hash('sha256', $t),
        'criado_em' => date('Y-m-d H:i:s')]);
    return $t;
}

// ---------------------------------------------------------------------
// Pedidos
// ---------------------------------------------------------------------

/**
 * O carrinho com preco e nome do banco, nunca do formulario.
 *
 * @param array<int,int> $qtds
 * @return array{itens: list<array>, total: float}
 */
function lojinha_carrinho(array $qtds): array
{
    if (!$qtds) {
        return ['itens' => [], 'total' => 0.0];
    }
    $ids = array_keys($qtds);
    $linhas = q('SELECT id, descricao, preco FROM lojinha_itens WHERE ativo = 1 AND id IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY descricao', $ids);
    $itens = [];
    $total = 0.0;
    foreach ($linhas as $l) {
        $q = $qtds[(int) $l['id']];
        $itens[] = ['id' => (int) $l['id'], 'descricao' => $l['descricao'], 'preco' => (float) $l['preco'], 'qtd' => $q];
        $total += $q * (float) $l['preco'];
    }
    return ['itens' => $itens, 'total' => round($total, 2)];
}

/**
 * O nome do TouchPay para ler na vitrine: "BATATA PRINGLES ORIGINAL 104G" vira
 * "Batata Pringles Original 104g". So mexe em nome todo em maiusculas; sigla e
 * o que tem numero no meio (H2O), nao tem vogal (LT) ou esta na lista.
 */
function lojinha_nome(string $n): string
{
    if (mb_strtoupper($n) !== $n) {
        return $n;
    }
    $primeira = true;
    return preg_replace_callback('/[\p{L}\d]+(?:\x27\p{L}+)?/u', static function (array $m) use (&$primeira): string {
        [$p, $inicio, $primeira] = [$m[0], $primeira, false];
        if (preg_match('/^\d+(ML|G|KG|MG|CM|UN)$/', $p)) {
            return mb_strtolower($p);
        }
        if (preg_match('/\d/', $p) || !preg_match('/[AEIOUÀ-Ü]/u', $p) || in_array($p, ['UHT', 'PET', 'UN', 'BBQ', 'IPA'], true)) {
            return $p;
        }
        if (!$inicio && in_array($p, ['E', 'DE', 'DO', 'DA', 'DOS', 'DAS', 'COM', 'SEM', 'EM', 'AO', 'A', 'O'], true)) {
            return mb_strtolower($p);
        }
        return mb_strtoupper(mb_substr($p, 0, 1)) . mb_strtolower(mb_substr($p, 1));
    }, $n) ?? $n;
}

/** A categoria do TouchPay no nome da vitrine; vazio quando o produto nao tem. As contas repetem algumas com " 1" no fim. */
function lojinha_categoria(?string $c): string
{
    $c = mb_strtoupper(trim(preg_replace('/\s+\d+$/', '', trim((string) $c)) ?? ''));
    foreach (['BEBID' => 'Bebidas', 'SALGAD' => 'Snacks', 'SNACK' => 'Snacks', 'CHOCOL' => 'Doces', 'DOCE' => 'Doces'] as $tem => $nome) {
        if (str_contains($c, $tem)) {
            return $nome;
        }
    }
    return $c === '' ? '' : lojinha_nome($c);
}

/**
 * Grava o pedido e tira do estoque. Estoque pode ficar negativo: a pessoa ja
 * esta com o produto na mao, e o negativo avisa que e hora de recontar.
 */
function lojinha_criar_pedido(int $cliente_id, string $forma, string $status, array $carrinho, ?string $txid = null): int
{
    $pdo = db();
    $meu = !$pdo->inTransaction();   // a baixa da InfinitePay ja vem dentro de uma
    if ($meu) {
        $pdo->beginTransaction();
    }
    try {
        $id = inserir('lojinha_pedidos', [
            'cliente_id' => $cliente_id,
            'forma'      => $forma,
            'status'     => $status,
            'total'      => $carrinho['total'],
            'txid'       => $txid,
            'criado_em'  => date('Y-m-d H:i:s'),
            'avisou_em'  => $status === 'a_confirmar' || $status === 'pago' ? date('Y-m-d H:i:s') : null,
            'pago_em'    => $status === 'pago' ? date('Y-m-d H:i:s') : null,
        ]);
        foreach ($carrinho['itens'] as $i) {
            inserir('lojinha_pedido_itens', [
                'pedido_id' => $id, 'item_id' => $i['id'], 'descricao' => $i['descricao'],
                'qtd' => $i['qtd'], 'preco' => $i['preco'],
            ]);
            exec_sql('UPDATE lojinha_itens SET estoque = estoque - ? WHERE id = ?', [$i['qtd'], $i['id']]);
        }
        if ($meu) {
            $pdo->commit();
        }
        return $id;
    } catch (Throwable $e) {
        if ($meu) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function lojinha_cancelar(int $pedido_id): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $n = exec_sql("UPDATE lojinha_pedidos SET status = 'cancelado' WHERE id = ? AND status IN ('aberto','a_confirmar')", [$pedido_id]);
        if ($n) {
            exec_sql('UPDATE lojinha_itens li JOIN lojinha_pedido_itens pi ON pi.item_id = li.id
                      SET li.estoque = li.estoque + pi.qtd WHERE pi.pedido_id = ?', [$pedido_id]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Os itens de varios pedidos, agrupados: pedido_id => "2x Coca, 1x Bis". */
function lojinha_resumo_itens(array $pedido_ids): array
{
    if (!$pedido_ids) {
        return [];
    }
    $r = [];
    foreach (q('SELECT pedido_id, qtd, descricao FROM lojinha_pedido_itens WHERE pedido_id IN ('
        . implode(',', array_map('intval', $pedido_ids)) . ') ORDER BY id') as $l) {
        $r[(int) $l['pedido_id']][] = (int) $l['qtd'] . 'x ' . $l['descricao'];
    }
    return array_map(static fn (array $v): string => implode(', ', $v), $r);
}

// ---------------------------------------------------------------------
// Rotas publicas: /empresa (quem compra)
// ---------------------------------------------------------------------

function rota_lojinha(string $rota, string $m): void
{
    if (!lojinha_tabelas_ok()) {
        ver('lojinha', ['tela' => 'fechada'], 'Lojinha');
    }

    if (preg_match('#^/empresa/entrar/([a-f0-9]{32})$#', $rota, $mm)) {
        if (q1('SELECT id FROM lojinha_acessos WHERE token_hash = ?', [hash('sha256', $mm[1])])) {
            lojinha_lembrar($mm[1]);
        } else {
            flash('erro', 'Esse link não vale mais. Peça um novo ao dono da lojinha.');
        }
        redirecionar('/empresa');
    }

    if ($rota === '/empresa/retorno' && $m === 'GET') {
        rota_lojinha_retorno();
    }

    if ($rota === '/empresa/cadastro' && $m === 'POST') {
        exigir_csrf();
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $zap = lojinha_whatsapp((string) ($_POST['whatsapp'] ?? ''));
        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120 || !$zap) {
            flash('erro', 'Confira o nome e o WhatsApp com DDD.');
            redirecionar('/empresa');
        }
        $existe = q1('SELECT id, nome FROM lojinha_clientes WHERE whatsapp = ?', [$zap]);
        if ($existe) {
            // Celular novo de quem ja tem cadastro: o numero e o primeiro nome
            // bastam. ponytail: entre colegas; quem souber os dois de outra
            // pessoa anota na conta dela — se acontecer, volta a exigir o link do dono.
            if (!lojinha_mesmo_nome($nome, $existe['nome'])) {
                flash('erro', 'Esse WhatsApp já tem cadastro com outro nome. Confira, ou peça o seu link ao dono da lojinha.');
                redirecionar('/empresa');
            }
            lojinha_lembrar(lojinha_novo_token((int) $existe['id']));
            redirecionar('/empresa');
        }
        // ponytail: cadastro aberto e sem limite de tentativas, e ja anota na conta (pedido do dono);
        // se aparecer abuso, volta a aprovacao.
        $id = inserir('lojinha_clientes', ['nome' => $nome, 'whatsapp' => $zap, 'aprovado' => 1,
            'email' => lojinha_email($_POST['email'] ?? ''), 'criado_em' => date('Y-m-d H:i:s')]);
        lojinha_lembrar(lojinha_novo_token($id));
        redirecionar('/empresa');
    }

    $c = lojinha_cliente();
    if (!$c) {
        ver('lojinha', ['tela' => 'cadastro'], 'Lojinha');
    }
    $cid = (int) $c['id'];

    if ($rota === '/empresa' && $m === 'GET') {
        ver('lojinha', [
            'tela'    => 'catalogo',
            'cliente' => $c,
            'itens'   => q('SELECT l.id, l.descricao, l.imagem, l.preco, l.estoque, ' . LOJINHA_EANS . ',
                            (SELECT MAX(t.categoria) FROM loja_itens t WHERE t.descricao = l.descricao OR t.produto_id = l.produto_id) categoria,
                            (SELECT COALESCE(SUM(pi.qtd), 0) FROM lojinha_pedido_itens pi JOIN lojinha_pedidos p ON p.id = pi.pedido_id
                             WHERE pi.item_id = l.id AND p.status <> "cancelado") vendidos
                            FROM lojinha_itens l WHERE l.ativo = 1 ORDER BY l.descricao'),
            'devendo' => (float) qv("SELECT COALESCE(SUM(total),0) FROM lojinha_pedidos WHERE cliente_id = ? AND status = 'aberto'", [$cid]),
            'a_passar' => (float) qv("SELECT COALESCE(SUM(total),0) FROM lojinha_pedidos WHERE cliente_id = ? AND status = 'a_confirmar' AND forma = 'presencial'", [$cid]),
        ], 'Lojinha');
    }

    if ($rota === '/empresa/pedido' && $m === 'POST') {
        exigir_csrf();
        $car = lojinha_carrinho(lojinha_qtds($_POST['qtd'] ?? []));
        if (!$car['itens']) {
            flash('erro', 'Escolha pelo menos um produto.');
            redirecionar('/empresa');
        }
        if (($_POST['acao'] ?? '') === 'conta') {
            lojinha_criar_pedido($cid, 'conta', 'aberto', $car);
            flash('ok', 'Anotado na sua conta: ' . moeda($car['total']) . '.');
            redirecionar('/empresa');
        }
        if (($_POST['acao'] ?? '') === 'presencial') {
            lojinha_criar_pedido($cid, 'presencial', 'a_confirmar', $car);
            flash('ok', 'Pedido registrado: ' . moeda($car['total']) . '. Agora passe o cartão ou voucher com o dono da lojinha.');
            redirecionar('/empresa');
        }
        $c = lojinha_guardar_email($c);
        if ($url = lojinha_ip_cobrar('compra', $c, $car['itens'], $car['itens'])) {
            redirecionar($url);
        }
        if (!lojinha_pix_ok()) {
            flash('erro', lojinha_ip_ok() ? 'O Pix está fora do ar. Tente de novo ou anote na conta.' : 'O Pix ainda não está configurado.');
            redirecionar('/empresa');
        }
        // O pedido so nasce no "Ja paguei": tela de Pix abandonada nao deixa lixo.
        $txid = lojinha_txid('L');
        ver('lojinha', ['tela' => 'pix', 'cliente' => $c, 'carrinho' => $car, 'txid' => $txid,
            'codigo' => lojinha_pix($car['total'], $txid)], 'Pagar com Pix');
    }

    if ($rota === '/empresa/pago' && $m === 'POST') {
        exigir_csrf();
        $car = lojinha_carrinho(lojinha_qtds($_POST['qtd'] ?? []));
        if ($car['itens']) {
            $txid = substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['txid'] ?? '')) ?? '', 0, 25);
            lojinha_criar_pedido($cid, 'pix', 'a_confirmar', $car, $txid ?: null);
            flash('ok', 'Obrigado! Assim que o Pix aparecer no extrato, o pedido é confirmado.');
        }
        redirecionar('/empresa');
    }

    if ($rota === '/empresa/conta' && $m === 'GET') {
        $pedidos = q("SELECT id, total, status, forma, criado_em, avisou_em FROM lojinha_pedidos
                      WHERE cliente_id = ? AND status IN ('aberto','a_confirmar') ORDER BY id DESC", [$cid]);
        $abertos = array_filter($pedidos, static fn (array $p): bool => $p['status'] === 'aberto');
        $total = round(array_sum(array_column($abertos, 'total')), 2);
        $txid = lojinha_txid('C');
        ver('lojinha', [
            'tela'    => 'conta',
            'cliente' => $c,
            'pedidos' => $pedidos,
            'resumo'  => lojinha_resumo_itens(array_column($pedidos, 'id')),
            'total'   => $total,
            'ate'     => $abertos ? max(array_map('intval', array_column($abertos, 'id'))) : 0,
            'txid'    => $txid,
            // Com a InfinitePay, o codigo comum so aparece se ela falhar (?codigo=1).
            'auto'    => $total >= 1 && lojinha_ip_ok() && !isset($_GET['codigo']),
            'codigo'  => $total > 0 && lojinha_pix_ok() ? lojinha_pix($total, $txid) : null,
        ], 'Minha conta');
    }

    if ($rota === '/empresa/conta/pagar' && $m === 'POST') {
        exigir_csrf();
        $abertos = q("SELECT id, total FROM lojinha_pedidos WHERE cliente_id = ? AND status = 'aberto'", [$cid]);
        $total = round(array_sum(array_column($abertos, 'total')), 2);
        $c = lojinha_guardar_email($c);
        $url = lojinha_ip_cobrar('conta', $c, [['descricao' => 'Conta na lojinha', 'qtd' => 1, 'preco' => $total]],
            array_map('intval', array_column($abertos, 'id')));
        if ($url) {
            redirecionar($url);
        }
        flash('erro', lojinha_pix_ok() ? 'O pagamento automático não respondeu. Use o código abaixo.' : 'O Pix está fora do ar. Tente de novo daqui a pouco.');
        redirecionar('/empresa/conta?codigo=1');
    }

    if ($rota === '/empresa/conta/presencial' && $m === 'POST') {
        exigir_csrf();
        $n = exec_sql("UPDATE lojinha_pedidos SET status = 'a_confirmar', forma = 'presencial', avisou_em = ?
                       WHERE cliente_id = ? AND status = 'aberto' AND id <= ?",
            [date('Y-m-d H:i:s'), $cid, (int) ($_POST['ate'] ?? 0)]);
        if ($n) {
            flash('ok', 'Combinado! Agora passe o cartão ou voucher com o dono da lojinha.');
        }
        redirecionar('/empresa/conta');
    }

    if ($rota === '/empresa/conta/pago' && $m === 'POST') {
        exigir_csrf();
        $txid = substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['txid'] ?? '')) ?? '', 0, 25);
        // So ate o pedido que estava na tela: o que entrou depois continua na conta.
        exec_sql("UPDATE lojinha_pedidos SET status = 'a_confirmar', txid = ?, avisou_em = ?
                  WHERE cliente_id = ? AND status = 'aberto' AND id <= ?",
            [$txid ?: null, date('Y-m-d H:i:s'), $cid, (int) ($_POST['ate'] ?? 0)]);
        flash('ok', 'Obrigado! Assim que o Pix aparecer no extrato, sua conta é zerada.');
        redirecionar('/empresa/conta');
    }

    redirecionar('/empresa');
}

// ---------------------------------------------------------------------
// Fotos dos produtos: /fotos-lojinha (fora do git, so existe no servidor)
// ---------------------------------------------------------------------

/** Qualquer JPG, PNG ou WebP vira WebP de ate 600 px, em pe e sem os metadados. Nao e imagem: null. */
function lojinha_foto_webp(string $arquivo): ?string
{
    $t = @getimagesize($arquivo);
    $abrir = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng',
        IMAGETYPE_WEBP => 'imagecreatefromwebp'][$t[2] ?? 0] ?? null;
    if (!$abrir || $t[0] * $t[1] > 60000000) {
        return null;
    }
    $img = @$abrir($arquivo);
    if (!$img) {
        return null;
    }
    [$l, $a] = [imagesx($img), imagesy($img)];
    $f = min(1, 600 / max($l, $a));
    [$nl, $na] = [max(1, (int) round($l * $f)), max(1, (int) round($a * $f))];
    $nova = imagecreatetruecolor($nl, $na);
    imagefill($nova, 0, 0, imagecolorallocate($nova, 255, 255, 255));
    imagecopyresampled($nova, $img, 0, 0, 0, 0, $nl, $na, $l, $a);
    // O celular grava a foto deitada e anota no EXIF como girar.
    $exif = $t[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? @exif_read_data($arquivo) : [];
    $giro = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;
    if ($giro) {
        $nova = imagerotate($nova, $giro, 0);
    }
    ob_start();
    imagewebp($nova, null, 80);
    return ob_get_clean() ?: null;
}

/** Grava a foto enviada para o produto e apaga a anterior. Sem foto escolhida: null. */
function lojinha_foto_salvar(int $item_id, string $tmp, int $erro): ?bool
{
    if ($erro === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $item = q1('SELECT imagem FROM lojinha_itens WHERE id = ?', [$item_id]);
    $webp = $item && $erro === UPLOAD_ERR_OK && is_uploaded_file($tmp) ? lojinha_foto_webp($tmp) : null;
    if ($webp === null) {
        return false;
    }
    $raiz = dirname(APP);
    // Nome novo a cada troca: o navegador nao mostra a foto velha do cache.
    $url = '/fotos-lojinha/' . $item_id . '-' . bin2hex(random_bytes(4)) . '.webp';
    if ((!is_dir($raiz . '/fotos-lojinha') && !mkdir($raiz . '/fotos-lojinha', 0755))
        || file_put_contents($raiz . $url, $webp) === false) {
        return false;
    }
    exec_sql('UPDATE lojinha_itens SET imagem = ? WHERE id = ?', [$url, $item_id]);
    lojinha_foto_apagar((string) $item['imagem']);
    return true;
}

/** So apaga o que o app enviou: a imagem que veio do TouchPay e um link de fora. */
function lojinha_foto_apagar(string $url): void
{
    if (preg_match('#^/fotos-lojinha/[a-z0-9-]+\.webp$#', $url)) {
        @unlink(dirname(APP) . $url);
    }
}

// ---------------------------------------------------------------------
// Rotas do dono: /lojinha
// ---------------------------------------------------------------------

/** O que pede atencao na lojinha, nas mesmas contas da tela dela. */
function lojinha_pendencias(): array
{
    $p = q1("SELECT COUNT(DISTINCT CASE WHEN status = 'a_confirmar' AND forma = 'presencial' THEN cliente_id END) AS cartao,
                    COUNT(CASE WHEN status = 'a_confirmar' AND forma <> 'presencial' THEN 1 END) AS pix,
                    COUNT(DISTINCT CASE WHEN status = 'aberto' THEN cliente_id END) AS contas,
                    COALESCE(SUM(CASE WHEN status = 'aberto' THEN total END), 0) AS devendo
               FROM lojinha_pedidos");
    $i = q1('SELECT COUNT(CASE WHEN estoque > 0 THEN 1 END) AS a_venda, COUNT(CASE WHEN estoque <= 0 THEN 1 END) AS esgotados
               FROM lojinha_itens WHERE ativo = 1');
    return array_map('intval', $i) + ['cartao' => (int) $p['cartao'], 'pix' => (int) $p['pix'],
                                      'contas' => (int) $p['contas'], 'devendo' => (float) $p['devendo']];
}

function rota_lojinha_admin(array $u, string $rota, string $m): void
{
    if (!lojinha_e_dono($u)) {
        flash('erro', 'A lojinha da empresa é só do dono (lojinha_dono_id no config.php).');
        redirecionar('/');
    }
    if (!lojinha_tabelas_ok()) {
        flash('erro', 'Falta criar as tabelas da lojinha: rode o setup.php.');
        redirecionar('/');
    }
    if ($m === 'POST') {
        exigir_csrf();
        lojinha_admin_acao((string) ($_POST['acao'] ?? ''));
        $volta = (string) ($_POST['volta'] ?? '/lojinha');
        redirecionar(preg_match('#^/lojinha(/[a-z]+)?$#', $volta) ? $volta : '/lojinha');
    }

    $link = lojinha_url('/empresa');
    if ($rota === '/lojinha/qr') {
        $qr = qr_matriz($link);
        if (!$qr) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/png');
        header('Content-Disposition: ' . (isset($_GET['baixar']) ? 'attachment' : 'inline') . '; filename="qr-lojinha.png"');
        echo qr_png($qr);
        exit;
    }
    if ($rota === '/lojinha/pix') {   // endereco antigo da aba
        redirecionar('/lojinha/pagamentos');
    }

    $pend = lojinha_pendencias();
    $texto = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $busca = $texto('q');
    $acha  = static function (string $onde) use ($busca): bool {
        foreach (array_filter(explode(' ', normalizar_texto($busca)), 'strlen') as $w) {
            if (!str_contains($onde, $w)) {
                return false;
            }
        }
        return true;
    };
    $base = ['link' => $link, 'pix_ok' => lojinha_pix_ok() || lojinha_ip_ok(), 'busca' => $busca, 'conta' => [
        '/lojinha' => $pend['pix'] + $pend['cartao'],
        '/lojinha/clientes' => (int) qv('SELECT COUNT(*) FROM lojinha_clientes'),
        '/lojinha/produtos' => (int) qv('SELECT COUNT(*) FROM lojinha_itens WHERE ativo = 1'),
    ]];

    if ($rota === '/lojinha/pagamentos') {
        ver('lojinha_admin', $base + ['aba' => $rota, 'cfg' => lojinha_config()], 'Lojinha');
    }

    if ($rota === '/lojinha/clientes') {
        $ordem = in_array($texto('ordem'), ['saldo', 'recente'], true) ? $texto('ordem') : 'nome';
        $clientes = q("SELECT c.id, c.nome, c.whatsapp, c.criado_em, COUNT(p.id) pedidos,
                              COUNT(CASE WHEN p.status <> 'cancelado' THEN 1 END) compras,
                              MAX(CASE WHEN p.status <> 'cancelado' THEN p.criado_em END) ultima,
                              COALESCE(SUM(CASE WHEN p.status = 'aberto' THEN p.total END), 0) saldo,
                              COALESCE(SUM(CASE WHEN p.status = 'a_confirmar' THEN p.total END), 0) conferir
                       FROM lojinha_clientes c LEFT JOIN lojinha_pedidos p ON p.cliente_id = c.id
                       GROUP BY c.id, c.nome, c.whatsapp, c.criado_em
                       ORDER BY " . ['nome' => 'c.nome', 'saldo' => 'saldo DESC, c.nome', 'recente' => 'ultima DESC, c.nome'][$ordem]);
        ver('lojinha_admin', $base + ['aba' => $rota, 'ordem' => $ordem,
            'clientes' => array_values(array_filter($clientes, static fn (array $c): bool => $acha(normalizar_texto($c['nome']) . ' ' . $c['whatsapp'])))], 'Lojinha');
    }

    if ($rota === '/lojinha/produtos') {
        $itens = q('SELECT l.*, ' . LOJINHA_EANS . ' FROM lojinha_itens l ORDER BY l.ativo DESC, l.descricao');
        ver('lojinha_admin', $base + ['aba' => $rota, 'itens' => $itens, 'repetidos' => lojinha_repetidos($itens),
            // O catalogo do TouchPay inteiro (~1.300), menos o que ja esta na
            // lojinha: marca varios, ajusta preco e quantidade, adiciona de uma vez.
            // Tambem pelo produto_id: quem foi renomeado aqui nao volta a aparecer.
            'catalogo' => q('SELECT MIN(id) id, descricao, MAX(preco_venda) preco_venda, MAX(imagem) imagem,
                GROUP_CONCAT(DISTINCT ean) eans
                FROM loja_itens WHERE ' . conta_pdv_sql() . ' AND descricao NOT IN (SELECT descricao FROM lojinha_itens)
                AND (produto_id IS NULL OR produto_id NOT IN (SELECT produto_id FROM lojinha_itens WHERE produto_id IS NOT NULL))
                GROUP BY descricao ORDER BY descricao'),
        ], 'Lojinha');
    }

    $confirmar = q("SELECT p.*, c.nome FROM lojinha_pedidos p JOIN lojinha_clientes c ON c.id = p.cliente_id
                    WHERE p.status = 'a_confirmar' AND p.forma <> 'presencial' ORDER BY p.id");
    // Cartao ou voucher: junto por pessoa, porque na maquininha passa um valor so.
    $presenciais = q("SELECT c.id, c.nome, SUM(p.total) total, MAX(p.id) ate, MAX(p.avisou_em) avisou_em, GROUP_CONCAT(p.id ORDER BY p.id) ids
                      FROM lojinha_pedidos p JOIN lojinha_clientes c ON c.id = p.cliente_id
                      WHERE p.status = 'a_confirmar' AND p.forma = 'presencial' GROUP BY c.id, c.nome ORDER BY MAX(p.id)");
    $ids_presenciais = $presenciais ? explode(',', implode(',', array_column($presenciais, 'ids'))) : [];
    $ordem = $texto('contas') === 'idade' ? 'idade' : 'valor';
    $contas = q("SELECT c.id, c.nome, COUNT(*) n, SUM(p.total) total, MAX(p.id) ate, MIN(p.criado_em) desde
                 FROM lojinha_pedidos p JOIN lojinha_clientes c ON c.id = p.cliente_id
                 WHERE p.status = 'aberto' GROUP BY c.id, c.nome ORDER BY " . ($ordem === 'idade' ? 'desde, total DESC' : 'total DESC, desde'));
    $abertos = q("SELECT id, cliente_id, total, criado_em FROM lojinha_pedidos WHERE status = 'aberto' ORDER BY criado_em DESC, id DESC");
    $compras = [];
    foreach ($abertos as $p) {
        $compras[(int) $p['cliente_id']][] = $p;
    }

    // Historico: so o que ja foi pago. O total e do recorte, nao do que coube na tela.
    $dias  = in_array($texto('dias'), ['7', '90', 'tudo'], true) ? $texto('dias') : '30';
    $desde = $dias === 'tudo' ? '2000-01-01' : date('Y-m-d', strtotime('-' . ((int) $dias - 1) . ' days'));
    $pagos = q("SELECT p.id, p.forma, p.total, p.criado_em, p.pago_em, c.nome, b.id AS automatico
                FROM lojinha_pedidos p JOIN lojinha_clientes c ON c.id = p.cliente_id
                LEFT JOIN lojinha_cobrancas b ON b.nsu = p.txid AND b.transacao IS NOT NULL
                WHERE p.status = 'pago' AND p.pago_em >= ? ORDER BY p.pago_em DESC, p.id DESC", [$desde]);
    $resumo = lojinha_resumo_itens(array_merge($ids_presenciais, array_column($confirmar, 'id'), array_column($abertos, 'id'), array_column($pagos, 'id')));
    $achados = array_values(array_filter($pagos, static fn (array $p): bool => $acha(normalizar_texto($p['nome'] . ' ' . ($resumo[(int) $p['id']] ?? '')))));

    ver('lojinha_admin', $base + ['aba' => '/lojinha', 'confirmar' => $confirmar, 'presenciais' => $presenciais, 'compras' => $compras,
        'resumo' => $resumo, 'contas' => $contas, 'ordem' => $ordem, 'dias' => $dias,
        'recebido' => array_sum(array_column($pagos, 'total')), 'achou' => count($achados), 'achou_total' => array_sum(array_column($achados, 'total')),
        'pagos' => array_slice($achados, 0, max(15, min(3000, (int) ($_GET['n'] ?? 0)))),
        'revisar' => q("SELECT b.*, c.nome FROM lojinha_cobrancas b LEFT JOIN lojinha_clientes c ON c.id = b.cliente_id
            WHERE b.status = 'revisar' ORDER BY b.pago_em DESC")], 'Lojinha');
}

/**
 * O produto acha o codigo de barras pelo produto_id ou pelo nome igual ao do
 * TouchPay (LOJINHA_EANS). Quem so tem o nome perderia o codigo ao mudar.
 */
function lojinha_pode_renomear(array $item, string $nome): bool
{
    return (string) $item['eans'] === ''
        || (bool) q1('SELECT 1 FROM loja_itens WHERE descricao = ? OR produto_id = ? LIMIT 1', [$nome, $item['produto_id']]);
}

/** Dois cadastros do mesmo produto viram um: soma o estoque e leva o historico. */
function lojinha_juntar(int $de, int $para): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $itens = $de !== $para ? array_column(q('SELECT id, estoque, imagem FROM lojinha_itens WHERE id IN (?, ?) FOR UPDATE', [$de, $para]), null, 'id') : [];
        if (count($itens) !== 2) {
            $pdo->rollBack();
            return false;
        }
        $herda = (string) $itens[$para]['imagem'] === '';
        exec_sql('UPDATE lojinha_pedido_itens SET item_id = ? WHERE item_id = ?', [$para, $de]);
        exec_sql('UPDATE lojinha_itens SET estoque = estoque + ?, imagem = ? WHERE id = ?',
            [(int) $itens[$de]['estoque'], $herda ? $itens[$de]['imagem'] : $itens[$para]['imagem'], $para]);
        exec_sql('DELETE FROM lojinha_itens WHERE id = ?', [$de]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    if (!$herda) {
        lojinha_foto_apagar((string) $itens[$de]['imagem']);
    }
    return true;
}

function lojinha_admin_acao(string $acao): void
{
    $id = (int) ($_POST['id'] ?? 0);
    switch ($acao) {
        case 'pix_salvar':
        case 'pix_testar':
            $tipo = (string) ($_POST['pix_tipo'] ?? '');
            // A tela nao mostra a chave salva: campo vazio mantem a que esta, se o tipo e o mesmo.
            $atual = lojinha_config();
            $chave = trim((string) ($_POST['pix_chave'] ?? '')) === '' && ($atual['pix_chave'] ?? '') !== '' && $atual['pix_tipo'] === $tipo
                ? $atual['pix_chave'] : pix_chave_normalizada($tipo, (string) ($_POST['pix_chave'] ?? ''));
            $nome = pix_ascii((string) ($_POST['pix_nome'] ?? ''), 25);
            $cidade = pix_ascii((string) ($_POST['pix_cidade'] ?? ''), 15);
            if ($acao === 'pix_testar') {
                $falta = !$chave ? 'Essa chave não parece do tipo escolhido.' : ($nome === '' || $cidade === '' ? 'Preencha o nome e a cidade.' : null);
                json_resposta($falta ? ['erro' => $falta] : ['codigo' => pix_codigo($chave, $nome, $cidade, 1.00, 'TESTE')], $falta ? 422 : 200);
            }
            if (!$chave) {
                flash('erro', 'Essa chave não parece do tipo escolhido. Confira e tente de novo.');
                return;
            }
            if ($nome === '' || $cidade === '') {
                flash('erro', 'Preencha o nome e a cidade.');
                return;
            }
            exec_sql('INSERT INTO lojinha_config (id, pix_tipo, pix_chave, pix_nome, pix_cidade) VALUES (1, ?, ?, ?, ?)
                      ON DUPLICATE KEY UPDATE pix_tipo = VALUES(pix_tipo), pix_chave = VALUES(pix_chave),
                      pix_nome = VALUES(pix_nome), pix_cidade = VALUES(pix_cidade)', [$tipo, $chave, $nome, $cidade]);
            flash('ok', 'Pix salvo.');
            return;
        case 'ip_salvar':
            $bruta = trim((string) ($_POST['infinite_tag'] ?? ''));
            // Campo vazio nao desliga: a tela nao mostra a tag salva, e apagar sem querer tiraria a baixa automatica.
            if ($bruta === '' && empty($_POST['desligar'])) {
                flash('ok', 'Nada mudou.');
                return;
            }
            $tag = empty($_POST['desligar']) ? lojinha_ip_tag($bruta) : '';
            if ($tag === null) {
                flash('erro', 'Essa InfiniteTag não parece certa: é o nome de usuário da conta, sem espaços.');
                return;
            }
            exec_sql("INSERT INTO lojinha_config (id, pix_tipo, pix_chave, pix_nome, pix_cidade, infinite_tag) VALUES (1, 'cpf', '', '', '', ?)
                      ON DUPLICATE KEY UPDATE infinite_tag = VALUES(infinite_tag)", [$tag]);
            flash('ok', $tag === '' ? 'Confirmação automática desligada.' : 'Confirmação automática ligada. Faça agora o teste de R$ 1,00.');
            return;
        case 'ip_chave':
            $chave = trim((string) ($_POST['infinite_chave'] ?? ''));
            if (!empty($_POST['apagar'])) {
                $chave = '';
            } elseif (!preg_match('/^inchk_[A-Za-z0-9_-]{10,90}$/', $chave)) {
                flash('erro', 'Essa chave não parece certa: ela começa com inchk_.');
                return;
            }
            exec_sql('UPDATE lojinha_config SET infinite_chave = ? WHERE id = 1', [$chave]);
            flash('ok', $chave === '' ? 'Chave apagada: o checkout volta a pedir o endereço.' : 'Chave salva: o checkout não pede mais o endereço.');
            return;
        case 'ip_testar':
            $url = lojinha_ip_cobrar('teste', null, [['descricao' => 'Teste da lojinha', 'qtd' => 1, 'preco' => 1]], []);
            if ($url) {
                redirecionar($url);
            }
            flash('erro', 'A InfinitePay não criou o link. Confira a InfiniteTag e se "Habilitar checkout integrado" está ligado na conta.');
            return;
        case 'ip_visto':
            exec_sql("UPDATE lojinha_cobrancas SET status = 'paga' WHERE id = ? AND status = 'revisar'", [$id]);
            flash('ok', 'Marcado como resolvido.');
            return;
        case 'confirmar':
            exec_sql("UPDATE lojinha_pedidos SET status = 'pago', pago_em = ? WHERE id = ? AND status = 'a_confirmar'", [date('Y-m-d H:i:s'), $id]);
            flash('ok', 'Pagamento confirmado.');
            return;
        case 'nao_caiu':
            exec_sql("UPDATE lojinha_pedidos SET status = 'aberto', avisou_em = NULL WHERE id = ? AND status = 'a_confirmar'", [$id]);
            flash('ok', 'Voltou para a conta da pessoa.');
            return;
        case 'presencial_recebi':
        case 'presencial_conta':
            $recebeu = $acao === 'presencial_recebi';
            exec_sql("UPDATE lojinha_pedidos SET " . ($recebeu ? "status = 'pago', pago_em = ?" : "status = 'aberto', forma = 'conta', avisou_em = ?")
                . " WHERE cliente_id = ? AND status = 'a_confirmar' AND forma = 'presencial' AND id <= ?",
                [$recebeu ? date('Y-m-d H:i:s') : null, $id, (int) ($_POST['ate'] ?? 0)]);
            flash('ok', $recebeu ? 'Pagamento confirmado.' : 'Foi para a conta da pessoa.');
            return;
        case 'cancelar':
            lojinha_cancelar($id);
            flash('ok', 'Pedido cancelado e estoque devolvido.');
            return;
        case 'recebi':
            $n = exec_sql("UPDATE lojinha_pedidos SET status = 'pago', pago_em = ?
                           WHERE cliente_id = ? AND status = 'aberto' AND id <= ?", [date('Y-m-d H:i:s'), $id, (int) ($_POST['ate'] ?? 0)]);
            flash('ok', $n . ($n == 1 ? ' compra marcada como paga.' : ' compras marcadas como pagas.'));
            return;
        case 'cobrar':
            // Montado aqui, e nao num link da pagina: o telefone e o codigo Pix nao ficam a vista.
            $c = q1("SELECT c.id, c.nome, c.whatsapp, COUNT(*) n, SUM(p.total) total, MAX(p.id) ate
                     FROM lojinha_pedidos p JOIN lojinha_clientes c ON c.id = p.cliente_id
                     WHERE p.status = 'aberto' AND c.id = ? GROUP BY c.id, c.nome, c.whatsapp", [$id]);
            if (!$c) {
                flash('erro', 'Essa pessoa não tem mais conta em aberto.');
                return;
            }
            $txt = 'Oi, ' . $c['nome'] . '! Sua conta na lojinha deu ' . moeda($c['total'])
                 . ' (' . $c['n'] . ($c['n'] == 1 ? ' compra' : ' compras') . ').';
            // Com a InfinitePay, quem paga pelo link tem baixa sozinha; o codigo comum nao teria.
            if (lojinha_pix_ok() && !lojinha_ip_ok()) {
                $txt .= "\n\nPix copia e cola:\n" . lojinha_pix((float) $c['total'], 'C' . $c['id'] . 'A' . $c['ate']);
            }
            redirecionar(lojinha_wa($c['whatsapp'], $txt . (lojinha_ip_ok() ? "\n\nVeja e pague aqui: " : "\n\nDetalhes: ") . lojinha_url('/empresa/conta')));
        case 'novo_cliente':
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $zap = lojinha_whatsapp((string) ($_POST['whatsapp'] ?? ''));
            if ($nome === '' || !$zap) {
                flash('erro', 'Confira o nome e o WhatsApp com DDD.');
                return;
            }
            $existe = q1('SELECT id FROM lojinha_clientes WHERE whatsapp = ?', [$zap]);
            $id = $existe ? (int) $existe['id'] : inserir('lojinha_clientes', ['nome' => $nome, 'whatsapp' => $zap,
                'aprovado' => 1, 'criado_em' => date('Y-m-d H:i:s')]);
            // segue para o "link": cadastrar ja manda o acesso
        case 'link':
            $c = q1('SELECT nome, whatsapp FROM lojinha_clientes WHERE id = ?', [$id]);
            if (!$c) {
                return;
            }
            $t = lojinha_novo_token($id);
            redirecionar(lojinha_wa($c['whatsapp'], 'Oi, ' . $c['nome'] . '! Seu acesso à lojinha: '
                . lojinha_url('/empresa/entrar/' . $t) . "\n\nAbra uma vez e o celular fica lembrado."));
        case 'remover_cliente':
            if (qv("SELECT COUNT(*) FROM lojinha_pedidos WHERE cliente_id = ? AND status IN ('aberto','a_confirmar')", [$id])) {
                flash('erro', 'Essa pessoa ainda tem conta em aberto.');
                return;
            }
            exec_sql('DELETE FROM lojinha_clientes WHERE id = ? AND NOT EXISTS (SELECT 1 FROM lojinha_pedidos WHERE cliente_id = ?)', [$id, $id])
                ? flash('ok', 'Cadastro removido.')
                : flash('erro', 'Tem compras no histórico: não dá para remover.');
            return;
        case 'itens_adicionar':
            // So chegam as linhas marcadas: as outras vao com os campos desligados.
            $cat = is_array($_POST['cat'] ?? null) ? $_POST['cat'] : [];
            $n = 0;
            foreach (array_unique(array_map('intval', (array) ($_POST['add'] ?? []))) as $lid) {
                $li = q1('SELECT produto_id, descricao, imagem, preco_venda FROM loja_itens WHERE id = ? AND ' . conta_pdv_sql(), [$lid]);
                if (!$li || q1('SELECT 1 FROM lojinha_itens WHERE descricao = ? OR produto_id = ?', [$li['descricao'], $li['produto_id']])) {
                    continue;
                }
                $f = is_array($cat[$lid] ?? null) ? $cat[$lid] : [];
                $preco = trim((string) ($f['preco'] ?? '')) !== '' ? num_br($f['preco']) : (float) ($li['preco_venda'] ?? 0);
                inserir('lojinha_itens', ['produto_id' => $li['produto_id'], 'descricao' => $li['descricao'],
                    'imagem' => $li['imagem'], 'preco' => max(0, $preco), 'estoque' => (int) ($f['qtd'] ?? 0)]);
                $n++;
            }
            flash($n ? 'ok' : 'erro', $n ? $n . ($n === 1 ? ' produto adicionado.' : ' produtos adicionados.') : 'Marque pelo menos um produto.');
            return;
        case 'item_novo':
            $desc = trim((string) ($_POST['descricao'] ?? ''));
            if ($desc !== '') {
                $id = inserir('lojinha_itens', ['descricao' => $desc, 'preco' => max(0, num_br($_POST['preco'] ?? 0)), 'estoque' => 0]);
                $foto = lojinha_foto_salvar($id, (string) ($_FILES['foto']['tmp_name'] ?? ''), (int) ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE));
                $foto === false
                    ? flash('erro', 'Produto adicionado, mas a foto não deu certo: use JPG, PNG ou WebP.')
                    : flash('ok', 'Adicionado. Lance o estoque.');
            }
            return;
        case 'itens_excluir':
            // O pedido guarda nome e preco proprios (item_id vira NULL): conta e historico nao mudam.
            $n = 0;
            foreach (array_unique(array_map('intval', (array) ($_POST['excluir'] ?? []))) as $iid) {
                $item = q1('SELECT imagem FROM lojinha_itens WHERE id = ?', [$iid]);
                if ($item && exec_sql('DELETE FROM lojinha_itens WHERE id = ?', [$iid])) {
                    lojinha_foto_apagar((string) $item['imagem']);
                    $n++;
                }
            }
            flash($n ? 'ok' : 'erro', $n ? $n . ($n === 1 ? ' produto excluído.' : ' produtos excluídos.') : 'Marque pelo menos um produto.');
            return;
        case 'juntar':
            $para = (int) ($_POST['para'] ?? 0);
            flash(...(lojinha_juntar($id, $para) ? ['ok', 'Produtos juntados: estoque somado e histórico mantido.'] : ['erro', 'Escolha dois produtos diferentes.']));
            return;
        case 'itens_salvar':
            $mudou = $recusados = [];
            foreach (is_array($_POST['item'] ?? null) ? $_POST['item'] : [] as $iid => $f) {
                $a = is_array($f) ? q1('SELECT l.*, ' . LOJINHA_EANS . ' FROM lojinha_itens l WHERE l.id = ?', [(int) $iid]) : null;
                if (!$a) {
                    continue;
                }
                $nome = trim((string) ($f['nome'] ?? ''));
                if ($nome === '' || $nome === $a['descricao']) {
                    $nome = $a['descricao'];
                } elseif (mb_strlen($nome) > 255 || !lojinha_pode_renomear($a, $nome)) {
                    $recusados[] = lojinha_nome($a['descricao']);
                    $nome = $a['descricao'];
                }
                // So a diferenca do que estava na tela: venda feita enquanto ela estava aberta nao se perde.
                $novo = trim((string) ($f['estoque'] ?? ''));
                $muda = is_numeric($novo) && isset($f['era']) ? (int) $novo - (int) $f['era'] : 0;
                $preco = trim((string) ($f['preco'] ?? '')) === '' ? (float) $a['preco'] : max(0, round(num_br($f['preco']), 2));
                $ativo = empty($f['ativo']) ? 0 : 1;
                exec_sql('UPDATE lojinha_itens SET descricao = ?, preco = ?, estoque = estoque + ?, ativo = ? WHERE id = ?', [$nome, $preco, $muda, $ativo, (int) $iid]);
                $o_que = array_filter([
                    $nome !== $a['descricao'] ? 'nome novo' : '',
                    abs($preco - (float) $a['preco']) >= 0.005 ? moeda($a['preco']) . ' → ' . moeda($preco) : '',
                    $muda ? 'estoque ' . (int) $a['estoque'] . ' → ' . ((int) $a['estoque'] + $muda) : '',
                    $ativo !== (int) $a['ativo'] ? ($ativo ? 'voltou à venda' : 'saiu de venda') : '',
                ]);
                if ($o_que) {
                    $mudou[] = lojinha_nome($nome) . ' (' . implode(', ', $o_que) . ')';
                }
            }
            $fotos = 0;
            $ruins = 0;
            foreach (is_array($_FILES['foto']['error'] ?? null) ? $_FILES['foto']['error'] : [] as $iid => $erro) {
                $r = lojinha_foto_salvar((int) $iid, (string) $_FILES['foto']['tmp_name'][$iid], (int) $erro);
                $fotos += $r === true ? 1 : 0;
                $ruins += $r === false ? 1 : 0;
            }
            if ($ruins) {
                flash('erro', ($ruins === 1 ? 'Uma foto não deu certo' : $ruins . ' fotos não deram certo') . ': use JPG, PNG ou WebP. O resto foi salvo.');
                return;
            }
            if ($recusados) {
                flash('erro', 'Nome mantido em ' . implode(', ', $recusados) . ': é por ele que o produto acha o código de barras no TouchPay.');
            }
            $resto = count($mudou) - 4;
            $txt = array_filter([$mudou ? implode('; ', array_slice($mudou, 0, 4)) . ($resto > 0 ? ' e mais ' . $resto : '') : '',
                $fotos ? $fotos . ($fotos === 1 ? ' foto nova' : ' fotos novas') : '']);
            flash('ok', $txt ? 'Salvo: ' . implode('; ', $txt) . '.' : 'Nada mudou.');
            return;
    }
}
