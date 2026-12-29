<?php
declare(strict_types=1);

/**
 * Pix da lojinha com confirmacao automatica, pelo Checkout Integrado da
 * InfinitePay (https://www.infinitepay.io/checkout-documentacao).
 *
 * O app cria um link por cobranca, a pessoa paga na pagina da InfinitePay e
 * volta. O aviso (webhook) e a volta chamam a mesma lojinha_ip_liquidar().
 *
 * O aviso nao tem assinatura e a InfiniteTag e publica: qualquer um cria um
 * link de R$ 1,00 com ela e com o numero de uma cobranca daqui. Por isso so
 * vale o que o /payment_check confirma E com o valor original igual ao nosso.
 *
 * A chave de API e opcional: com ela o link nao pede endereco e aceita um
 * pagamento so. Sem ela aceita mais de um: o que sobrar vira "revisar" e
 * aparece para o dono, nunca some calado.
 *
 * Estados da cobranca: aberta | paga | revisar
 */

const LOJINHA_IP_API = 'https://api.checkout.infinitepay.io';

// ---------------------------------------------------------------------
// Puras (testes/lojinha.php)
// ---------------------------------------------------------------------

/** "$minha-tag" => "minha-tag". Null se nao parece uma InfiniteTag. */
function lojinha_ip_tag(string $s): ?string
{
    $s = ltrim(trim($s), '$');
    return preg_match('/^[A-Za-z0-9._-]{2,60}$/', $s) ? $s : null;
}

/** O endereco do link na resposta: a documentacao nao diz o nome do campo, entao vale o que for https da InfinitePay. */
function lojinha_ip_link(array $resposta): ?string
{
    foreach ($resposta as $v) {
        if (is_string($v) && preg_match('#^https://([a-z0-9-]+\.)*infinitepay\.(io|com\.br)/\S+$#i', $v)) {
            return $v;
        }
    }
    return null;
}

/** O /payment_check confirma esta cobranca? paid_amount pode ser maior (parcelado); amount nao. */
function lojinha_ip_confere(array $r, int $centavos): bool
{
    return ($r['success'] ?? null) === true && ($r['paid'] ?? null) === true
        && is_numeric($r['amount'] ?? null) && (int) $r['amount'] === $centavos && $centavos > 0;
}

/**
 * Os itens como a InfinitePay quer, em centavos.
 *
 * @return array{itens: list<array>, centavos: int}
 */
function lojinha_ip_itens(array $itens): array
{
    $r = [];
    $soma = 0;
    foreach ($itens as $i) {
        $c = (int) round((float) $i['preco'] * 100);
        $r[] = ['quantity' => (int) $i['qtd'], 'price' => $c, 'description' => $i['descricao']];
        $soma += $c * (int) $i['qtd'];
    }
    return ['itens' => $r, 'centavos' => $soma];
}

/** E-mail digitado, ou null se nao parece um. */
function lojinha_email(mixed $v): ?string
{
    $v = is_string($v) ? mb_strtolower(trim($v)) : '';
    return strlen($v) <= 120 && filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : null;
}

// ---------------------------------------------------------------------
// Cobrar
// ---------------------------------------------------------------------

/** Guarda o e-mail que veio junto do "Pagar", para o checkout nao pedir de novo. */
function lojinha_guardar_email(array $cliente): array
{
    if ($email = lojinha_email($_POST['email'] ?? '')) {
        exec_sql('UPDATE lojinha_clientes SET email = ? WHERE id = ?', [$email, $cliente['id']]);
        $cliente['email'] = $email;
    }
    return $cliente;
}

function lojinha_ip_ok(): bool
{
    return (lojinha_config()['infinite_tag'] ?? '') !== '';
}

function lojinha_ip_post(string $caminho, array $corpo, string $chave = ''): array
{
    $ch = curl_init(LOJINHA_IP_API . $caminho);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json', 'Accept: application/json'],
            $chave !== '' ? ['X-Api-Key: ' . $chave] : []),
    ]);
    $txt = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $r = json_decode((string) $txt, true);
    if ($http < 200 || $http > 299 || !is_array($r)) {
        error_log('lojinha infinitepay ' . $caminho . ' HTTP ' . $http . ': ' . substr((string) $txt, 0, 300));
        return [];
    }
    return $r;
}

/**
 * Cria a cobranca e devolve o link de pagamento; null se nao deu (quem chama cai no Pix comum).
 *
 * @param string      $tipo    compra | conta | teste
 * @param array       $itens   [{descricao, qtd, preco}]
 * @param array       $guardar o que a liquidacao vai precisar: itens da compra ou ids dos pedidos da conta
 */
function lojinha_ip_cobrar(string $tipo, ?array $cliente, array $itens, array $guardar): ?string
{
    ['itens' => $lista, 'centavos' => $centavos] = lojinha_ip_itens($itens);
    if (!lojinha_ip_ok() || $centavos < 100) {   // o minimo deles e R$ 1,00
        return null;
    }
    $tag = lojinha_config()['infinite_tag'];
    $nsu = lojinha_txid('LJ');
    $id = inserir('lojinha_cobrancas', ['nsu' => $nsu, 'tag' => $tag, 'cliente_id' => $cliente['id'] ?? null,
        'tipo' => $tipo, 'centavos' => $centavos, 'dados' => json_encode($guardar, JSON_UNESCAPED_UNICODE),
        'criado_em' => date('Y-m-d H:i:s')]);
    $corpo = ['handle' => $tag, 'items' => $lista, 'order_nsu' => $nsu,
        'redirect_url' => lojinha_url('/empresa/retorno'),
        'webhook_url'  => lojinha_url('/api/lojinha/infinitepay')];
    if ($cliente) {
        $corpo['customer'] = array_filter(['name' => $cliente['nome'], 'phone_number' => '+' . $cliente['whatsapp'],
            'email' => $cliente['email'] ?? null]);
    }
    $chave = (string) (lojinha_config()['infinite_chave'] ?? '');
    $r = $chave === '' ? [] : lojinha_ip_post('/links',
        $corpo + ['options' => ['require_delivery_address' => false, 'single_payment' => true]], $chave);
    // Chave apagada ou de outra conta: melhor o link que pede endereco do que nenhum.
    if (lojinha_ip_link($r) === null) {
        $r = lojinha_ip_post('/links', $corpo);
    }
    $url = lojinha_ip_link($r);
    if ($url === null) {
        error_log('lojinha infinitepay: /links sem link, campos: ' . implode(',', array_keys($r)));
        return null;
    }
    exec_sql('UPDATE lojinha_cobrancas SET url = ? WHERE id = ?', [$url, $id]);
    return $url;
}

// ---------------------------------------------------------------------
// Receber
// ---------------------------------------------------------------------

/**
 * Confere na InfinitePay e da baixa, uma vez so. Devolve a cobranca (com o
 * status novo) ou null se nao da para confirmar.
 *
 * @param callable|null $checar troca o /payment_check nos testes
 */
function lojinha_ip_liquidar(string $nsu, string $transacao, string $slug, ?callable $checar = null): ?array
{
    foreach ([$nsu, $transacao, $slug] as $v) {
        if (!preg_match('/^[A-Za-z0-9._-]{1,100}$/', $v)) {
            return null;
        }
    }
    $c = q1('SELECT * FROM lojinha_cobrancas WHERE nsu = ?', [$nsu]);
    if (!$c) {
        return null;
    }
    if ($transacao === $c['transacao'] || $transacao === $c['transacao_extra']) {
        return $c;   // o aviso e a volta chegam os dois: ja foi
    }
    $r = ($checar ?? static fn (array $p): array => lojinha_ip_post('/payment_check', $p))(
        ['handle' => $c['tag'], 'order_nsu' => $nsu, 'transaction_nsu' => $transacao, 'slug' => $slug]);
    if (!lojinha_ip_confere($r, (int) $c['centavos'])) {
        error_log('lojinha infinitepay: ' . $nsu . ' nao confirmado: ' . substr((string) json_encode($r), 0, 300));
        return null;
    }

    $pdo = db();
    $meu = !$pdo->inTransaction();
    if ($meu) {
        $pdo->beginTransaction();
    }
    try {
        // Trava a linha: o aviso e a volta podem chegar juntos.
        $c = q1('SELECT * FROM lojinha_cobrancas WHERE id = ? FOR UPDATE', [$c['id']]);
        if ($transacao !== $c['transacao'] && $transacao !== $c['transacao_extra']) {
            if ($c['transacao'] === null) {
                $nota = lojinha_ip_baixar($c);
                exec_sql('UPDATE lojinha_cobrancas SET status = ?, nota = ?, transacao = ?, slug = ?, meio = ?, pago_em = ? WHERE id = ?',
                    [$nota === null ? 'paga' : 'revisar', $nota, $transacao, $slug,
                     substr((string) ($r['capture_method'] ?? ''), 0, 20), date('Y-m-d H:i:s'), $c['id']]);
            } else {
                exec_sql("UPDATE lojinha_cobrancas SET status = 'revisar', nota = ?, transacao_extra = ? WHERE id = ?",
                    ['Pagou a mesma cobrança mais de uma vez.', $transacao, $c['id']]);
            }
        }
        $c = q1('SELECT * FROM lojinha_cobrancas WHERE id = ?', [$c['id']]);
        if ($meu) {
            $pdo->commit();
        }
        return $c;
    } catch (Throwable $e) {
        if ($meu) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Da baixa no que a cobranca paga. Devolve o motivo quando o dono precisa olhar. */
function lojinha_ip_baixar(array $c): ?string
{
    $dados = json_decode((string) $c['dados'], true) ?: [];
    if ($c['tipo'] === 'teste') {
        return null;
    }
    if ($c['cliente_id'] === null) {
        return 'O cadastro de quem pagou foi removido.';
    }
    if ($c['tipo'] === 'compra') {
        // Produto excluido entre o link e o pagamento: o pedido fica, sem o vinculo.
        foreach ($dados as &$i) {
            $i['id'] = q1('SELECT id FROM lojinha_itens WHERE id = ?', [(int) $i['id']]) ? (int) $i['id'] : null;
        }
        unset($i);
        lojinha_criar_pedido((int) $c['cliente_id'], 'pix', 'pago',
            ['itens' => $dados, 'total' => $c['centavos'] / 100], $c['nsu']);
        return null;
    }
    $ids = array_map('intval', $dados);
    $n = $ids ? exec_sql("UPDATE lojinha_pedidos SET status = 'pago', txid = ?, avisou_em = COALESCE(avisou_em, ?), pago_em = ?
        WHERE cliente_id = ? AND status IN ('aberto','a_confirmar') AND id IN (" . implode(',', $ids) . ')',
        [$c['nsu'], date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), (int) $c['cliente_id']]) : 0;
    return $n === count($ids) ? null : 'Parte dessa conta já estava paga ou cancelada.';
}

/** O que a cobranca pagou: "2x Monster, 1x Cookie". A conta quitada soma os itens de todas as compras dela. */
function lojinha_ip_resumo(array $c): string
{
    $itens = json_decode((string) $c['dados'], true) ?: [];
    if ($c['tipo'] === 'conta') {
        $itens = $itens ? q('SELECT descricao, qtd FROM lojinha_pedido_itens WHERE pedido_id IN ('
            . implode(',', array_map('intval', $itens)) . ') ORDER BY id') : [];
    }
    $n = [];
    foreach ($itens as $i) {
        $n[$i['descricao']] = ($n[$i['descricao']] ?? 0) + (int) $i['qtd'];
    }
    return implode(', ', array_map(static fn ($d, int $q): string => $q . 'x ' . $d, array_keys($n), $n));
}

/** O aviso da InfinitePay. 200 so depois de gravado: qualquer outra coisa eles mandam de novo. */
function rota_lojinha_infinitepay(): void
{
    $p = corpo_json();
    $t = static fn (string $k): string => is_scalar($p[$k] ?? null) ? (string) $p[$k] : '';
    try {
        $c = lojinha_ip_liquidar($t('order_nsu'), $t('transaction_nsu'), $t('invoice_slug'));
    } catch (Throwable $e) {
        error_log('lojinha infinitepay: ' . $e->getMessage());
        $c = null;
    }
    json_resposta(['success' => $c !== null], $c ? 200 : 400);
}

/** A pessoa voltou da pagina de pagamento (pode ser noutro navegador, sem o cookie). */
function rota_lojinha_retorno(): never
{
    $t = static fn (string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
    try {
        $c = lojinha_ip_liquidar($t('order_nsu'), $t('transaction_nsu'), $t('slug'));
    } catch (Throwable $e) {
        error_log('lojinha infinitepay: ' . $e->getMessage());
        $c = null;
    }
    // Sem confirmacao ainda: a propria pagina tenta de novo, ate 10 vezes.
    $n = (int) $t('n');
    $de_novo = !$c && $t('order_nsu') !== '' && $n < 10
        ? '/empresa/retorno?' . http_build_query(['order_nsu' => $t('order_nsu'), 'transaction_nsu' => $t('transaction_nsu'),
            'slug' => $t('slug'), 'n' => $n + 1]) : null;
    ver('lojinha', ['tela' => 'retorno', 'cobranca' => $c, 'de_novo' => $de_novo], $c ? 'Pagamento confirmado' : 'Confirmando');
}
