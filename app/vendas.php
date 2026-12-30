<?php
declare(strict_types=1);

/**
 * Vendas do TouchPay.
 *
 * Mesmo desenho do espelho da loja: o n8n loga, pagina o GET /api/Transactions
 * e devolve lotes em /api/vendas/callback. Aqui a gente so grava.
 *
 * Duas coisas da API que ditam o formato (medidas contra a conta real):
 *  - cada transacao ja vem com os itens dentro, entao um lote traz venda e
 *    item de uma vez;
 *  - `price`/`paymentAmount` do item sao o TOTAL DA LINHA, nao o unitario.
 *    Um item com quantidade 4 veio com price 15,56 (unitario 3,89). Somar as
 *    linhas bate com o total da transacao; multiplicar por quantidade nao.
 *    O n8n ja manda separado (valor_total e quantidade) e o unitario e conta
 *    nossa, aqui.
 */

/** Janela de datas do proximo sync, olhando o que ja esta gravado. */
function vendas_janela(int $dias_primeira_carga = 365, int $sobreposicao = 3): array
{
    $ultima = qv('SELECT MAX(v.data_hora) FROM vendas v WHERE ' . conta_venda_sql('v.pdv_id'));
    $ate    = date('Y-m-d');

    if (!$ultima) {
        return [date('Y-m-d', strtotime('-' . $dias_primeira_carga . ' days')), $ate];
    }
    // Volta alguns dias: transacao recem-feita ainda pode ser reconciliada
    // pelo TouchPay, e reimportar a mesma venda nao duplica nada.
    return [date('Y-m-d', strtotime($ultima . ' -' . $sobreposicao . ' days')), $ate];
}

// ---------------------------------------------------------------------
// Coleta local — o que antes era o workflow do n8n
// ---------------------------------------------------------------------

/**
 * Uma linha de item, a partir do item da transacao. Funcao pura.
 *
 * ATENCAO ao valor: `price` e `paymentAmount` do item sao o TOTAL da linha e
 * nao o unitario — item com quantidade 4 veio com price 15,56 (3,89 cada).
 * Somar paymentAmount das linhas bate com o total da transacao em 1000 de
 * 1000 casos; multiplicar por quantidade erra em 213. Medido na conta real.
 */
function vendas_item_da_transacao(array $item): array
{
    $codigo = pg_codigo_limpo($item['productCode'] ?? '');

    return [
        'produto_id_externo' => $item['productId'] ?? null,
        'ean'                => eh_codigo_barras($codigo) ? $codigo : '',
        'codigo'             => $codigo,
        'descricao'          => trim((string) ($item['productDescription'] ?? '')),
        'categoria'          => trim((string) ($item['productCategoryName'] ?? '')),
        'quantidade'         => $item['quantity'] ?? 1,
        'valor_total'        => $item['paymentAmount'] ?? ($item['price'] ?? 0),
    ];
}

/**
 * Uma venda, a partir da transacao. Funcao pura.
 *
 * `subtractedItems` fica de fora de proposito: sao os produtos que o cliente
 * pegou e devolveu a gondola. Nao entram em `items` nem no total pago, e
 * soma-los faria a venda fechar por um valor que ninguem cobrou.
 */
function vendas_venda_da_transacao(array $t): array
{
    $itens = [];
    foreach (($t['items'] ?? []) as $item) {
        if (is_array($item)) {
            $itens[] = vendas_item_da_transacao($item);
        }
    }

    return [
        'id'              => $t['id'] ?? null,
        'uuid'            => $t['uuid'] ?? null,
        'data'            => $t['date'] ?? null,
        'pdv_id'          => $t['pointOfSaleId'] ?? null,
        'pdv_nome'        => $t['pointOfSaleLocalName']
                             ?? $t['pointOfSaleLocalCustomerName']
                             ?? ('PDV ' . ($t['pointOfSaleId'] ?? '?')),
        'resultado'       => $t['result'] ?? null,
        'forma_pagamento' => $t['paymentMethod'] ?? null,
        'bandeira'        => $t['cardBrand'] ?? null,
        'valor_total'     => $t['totalPrice'] ?? 0,
        'valor_pago'      => $t['paymentAmount'] ?? ($t['totalPrice'] ?? 0),
        'codigo'          => $t['friendlyTransactionCode'] ?? null,
        'itens'           => $itens,
    ];
}

/** Quantas transacoes cabem num POST de gravacao. */
const VENDAS_POR_LOTE = 500;

/**
 * Colhe as vendas da janela e grava, sem passar pelo n8n.
 *
 * Grava em lotes CONFORME COLHE, e nao tudo no fim. Sao duas razoes: a carga
 * inicial de um ano sao ~12,5 mil transacoes e guardar todas na memoria antes
 * de escrever seria carregar o ano inteiro de uma vez; e se a coleta morrer
 * no meio, o que ja entrou fica — a proxima janela nasce do MAX(data_hora)
 * gravado e retoma dali sozinha, porque a coleta vem do mais velho para o
 * mais novo.
 *
 * Janela sem venda nenhuma ainda chama o callback uma vez, com lista vazia:
 * e o que faz a tela dizer "nada novo" em vez de o sync morrer calado.
 */
function vendas_sincronizar_local(?string $desde = null, ?string $ate = null,
                                 ?int $teto_segundos = null): array
{
    if (!conta_pode_touchpay()) {
        return ['ok' => false, 'erro' => conta_aviso_sem_touchpay()];
    }

    // No cron nao ha pressa: CLI nao tem teto de execucao e a carga de um ano
    // pode levar o tempo que precisar. Na web ha — a hospedagem corta em 30s,
    // e a tela deixa pedir uma janela de qualquer tamanho. Entao o caminho web
    // trabalha ate perto do limite e para LIMPO, dizendo que continua.
    //
    // Parar no meio nao perde nada: o que ja entrou fica, e a janela seguinte
    // nasce do MAX(data_hora) gravado. Isso so e verdade porque a coleta vem
    // do mais velho para o mais novo.
    $teto = $teto_segundos ?? (PHP_SAPI === 'cli' ? 0 : 20);
    $comecou = microtime(true);
    $parcial = false;

    [$de, $ata] = vendas_janela();
    $de  = $desde ?? $de;
    $ata = $ate ?? $ata;

    sync_iniciar('vendas');

    $por_pagina = 1000;
    $pagina     = 1;
    $total      = null;
    $colhidas   = 0;
    $gravadas   = 0;
    $itens      = 0;
    $lote       = 0;
    $lotes      = 1;
    $pendentes  = [];

    /** Manda o que estiver acumulado e zera o balde. */
    $descarregar = static function (array &$pendentes, int &$lote, int $lotes,
                                   int &$gravadas, int &$itens): void {
        if (!$pendentes) {
            return;
        }
        $lote++;
        $r = vendas_processar_callback([
            'status' => 'ok',
            'fonte'  => 'touchpay',
            'lote'   => $lote,
            'lotes'  => max($lotes, $lote),
            'vendas' => $pendentes,
        ]);
        $gravadas += (int) ($r['vendas'] ?? 0);
        $itens    += (int) ($r['itens'] ?? 0);
        $pendentes = [];
    };

    try {
        // Teto de seguranca: 200 paginas cheias sao 200 mil transacoes, muito
        // acima de qualquer janela que este app peca.
        while ($pagina <= 200) {
            $pag = tp_transacoes_pagina($de, $ata, $pagina, $por_pagina);
            $lista = $pag['itens'];
            $total = $pag['total'] ?? $total;

            if ($total !== null) {
                $lotes = max(1, (int) ceil($total / VENDAS_POR_LOTE));
            }

            foreach ($lista as $t) {
                if (!is_array($t)) {
                    continue;
                }
                $pendentes[] = vendas_venda_da_transacao($t);
                $colhidas++;
                if (count($pendentes) >= VENDAS_POR_LOTE) {
                    $descarregar($pendentes, $lote, $lotes, $gravadas, $itens);
                }
            }

            // Quem manda na parada e o totalItems. Contar pelo tamanho da
            // pagina pararia cedo demais justamente no caso que importa: o
            // servidor devolver menos do que o pageSize pedido.
            if (!$lista) {
                break;
            }
            if ($teto > 0 && (microtime(true) - $comecou) >= $teto) {
                $parcial = true;
                break;
            }
            if ($total !== null ? $colhidas >= $total : count($lista) < $por_pagina) {
                break;
            }
            $pagina++;
        }

        $descarregar($pendentes, $lote, $lotes, $gravadas, $itens);

        if ($lote === 0) {
            // Nenhuma venda na janela: uma passada vazia fecha o estado.
            vendas_processar_callback([
                'status' => 'ok', 'fonte' => 'touchpay',
                'lote' => 1, 'lotes' => 1, 'vendas' => [],
            ]);
        }
    } catch (Throwable $e) {
        sync_avancar('vendas', $lote, max($lotes, $lote), $itens, mb_substr($e->getMessage(), 0, 200));
        return ['ok' => false, 'erro' => $e->getMessage(), 'desde' => $de, 'ate' => $ata];
    }

    return [
        'ok'      => true,
        'vendas'  => $gravadas,
        'itens'   => $itens,
        'desde'   => $de,
        'ate'     => $ata,
        // Parou no teto de tempo: o que veio esta gravado e o resto sai na
        // proxima passada. Quem chama decide se avisa a pessoa ou se deixa o
        // cron terminar sozinho.
        'parcial' => $parcial,
    ];
}

/** Dispara a coleta no n8n. Fire-and-forget, igual aos outros fluxos. */
function vendas_disparar_sync(?string $desde = null, ?string $ate = null): array
{
    $webhook = (string) cfg('n8n_webhook_vendas');
    $email   = (string) cfg('touchpay_email');
    $senha   = (string) cfg('touchpay_senha');

    if ($webhook === '') {
        return ['ok' => false, 'erro' => 'n8n_webhook_vendas nao configurado'];
    }
    if ($email === '' || $senha === '') {
        return ['ok' => false, 'erro' => 'touchpay_email/touchpay_senha nao configurados'];
    }

    if ($desde === null || $ate === null) {
        [$desde, $ate] = vendas_janela();
    }

    $payload = json_encode([
        'callback_url' => url('/api/vendas/callback'),
        'token'        => (string) cfg('n8n_token'),
        'email'        => $email,
        'senha'        => $senha,
        'min_date'     => $desde,
        'max_date'     => $ate,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // Marca antes de disparar: o primeiro lote pode voltar antes desta
    // funcao terminar, e ai o iniciar apagaria o progresso dele.
    sync_iniciar('vendas');

    $ch = curl_init($webhook);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $resp  = curl_exec($ch);
    $errno = curl_errno($ch);
    $http  = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    // Timeout nao e falha: o n8n ja recebeu e segue coletando sozinho.
    if ($errno === CURLE_OPERATION_TIMEDOUT) {
        return ['ok' => true, 'erro' => null, 'desde' => $desde, 'ate' => $ate];
    }
    if ($errno !== 0) {
        return ['ok' => false, 'erro' => 'Falha ao chamar o n8n: ' . curl_strerror($errno)];
    }
    if ($http >= 400) {
        return ['ok' => false, 'erro' => 'n8n respondeu HTTP ' . $http . ' ' . mb_substr((string) $resp, 0, 200)];
    }
    return ['ok' => true, 'erro' => null, 'desde' => $desde, 'ate' => $ate];
}

/**
 * Normaliza o corpo do callback. Aceita o corpo embrulhado em "body" pelo
 * mesmo motivo dos outros fluxos.
 *
 * @return array{token:string, status:string, erro:string, lote:int, lotes:int, vendas:array}
 */
function vendas_callback_normalizar(array $p): array
{
    if (isset($p['body']) && is_array($p['body'])) {
        $p = $p['body'];
    }

    $vendas = [];
    foreach (['vendas', 'transacoes', 'itens', 'items'] as $chave) {
        if (!empty($p[$chave]) && is_array($p[$chave])) {
            $vendas = array_values(array_filter($p[$chave], 'is_array'));
            break;
        }
    }

    $janela = is_array($p['janela'] ?? null) ? $p['janela'] : [];

    return [
        'token'  => (string) ($p['token'] ?? ''),
        'status' => (string) ($p['status'] ?? 'ok'),
        'erro'   => (string) ($p['erro'] ?? ''),
        'lote'   => (int) ($p['lote'] ?? 1),
        'lotes'  => (int) ($p['lotes'] ?? 1),
        // Quantas transacoes a API prometeu na janela inteira. E com isso que
        // o ultimo lote confere se chegou tudo.
        'total'  => (int) ($p['total_transacoes'] ?? 0),
        'de'     => (string) ($janela['de'] ?? ''),
        'ate'    => (string) ($janela['ate'] ?? ''),
        'vendas' => $vendas,
    ];
}

/**
 * Data do TouchPay ("2026-09-06T11:43:16-03:00") no horario de Sao Paulo.
 * Devolve null quando nao da para entender — venda sem data nao entra.
 */
function venda_data_hora($v): ?string
{
    $texto = trim((string) $v);
    if ($texto === '') {
        return null;
    }
    try {
        $d = new DateTimeImmutable($texto);
    } catch (Throwable $e) {
        return null;
    }
    return $d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
}

/**
 * Uma venda do payload virando as linhas que vao para o banco.
 * Funcao pura, sem banco: e o que os testes cobrem.
 *
 * @return array{venda:array, itens:array}|null
 */
function venda_normalizar(array $v): ?array
{
    $externo = (int) ($v['id'] ?? 0);
    $quando  = venda_data_hora($v['data'] ?? null);
    if ($externo <= 0 || $quando === null) {
        return null;
    }

    $itens = [];
    foreach (is_array($v['itens'] ?? null) ? $v['itens'] : [] as $it) {
        if (!is_array($it)) {
            continue;
        }
        // Quantidade sempre float, e nunca zero: alem de nao existir venda
        // de zero unidade, ela e divisor do unitario logo abaixo.
        $qtd = num_br($it['quantidade'] ?? 1);
        if ($qtd <= 0) {
            $qtd = 1.0;
        }
        $total = num_br($it['valor_total'] ?? 0);

        $itens[] = [
            'externo_produto_id' => (int) ($it['produto_id_externo'] ?? 0) ?: null,
            'ean'                => ean_normalizado($it['ean'] ?? null),
            'codigo'             => mb_substr(trim((string) ($it['codigo'] ?? '')), 0, 60) ?: null,
            'descricao'          => mb_substr(decodificar_html((string) ($it['descricao'] ?? '')), 0, 255),
            'categoria'          => mb_substr(trim((string) ($it['categoria'] ?? '')), 0, 120) ?: null,
            'quantidade'         => $qtd,
            'valor_total'        => $total,
            // O unitario nao vem da API: e o total da linha dividido pela
            // quantidade. Guardar pronto poupa a divisao em todo relatorio.
            'valor_unitario'     => round($total / $qtd, 4),
        ];
    }

    return [
        'venda' => [
            'externo_id'      => $externo,
            'uuid'            => mb_substr(trim((string) ($v['uuid'] ?? '')), 0, 60) ?: null,
            'pdv_externo_id'  => (int) ($v['pdv_id'] ?? 0) ?: null,
            'pdv_nome'        => trim((string) ($v['pdv_nome'] ?? '')),
            'data_hora'       => $quando,
            'resultado'       => mb_substr(trim((string) ($v['resultado'] ?? '')), 0, 30) ?: null,
            'forma_pagamento' => mb_substr(trim((string) ($v['forma_pagamento'] ?? '')), 0, 30) ?: null,
            'bandeira'        => mb_substr(trim((string) ($v['bandeira'] ?? '')), 0, 30) ?: null,
            'valor_total'     => num_br($v['valor_total'] ?? 0),
            'valor_pago'      => num_br($v['valor_pago'] ?? 0),
            'codigo'          => mb_substr(trim((string) ($v['codigo'] ?? '')), 0, 60) ?: null,
        ],
        'itens' => $itens,
    ];
}

/**
 * Normaliza o lote inteiro, jogando fora o que nao da para gravar.
 *
 * A mesma venda pode chegar duas vezes se o TouchPay ganhar transacoes novas
 * no meio da paginacao. Guardar por externo_id resolve antes de o banco
 * reclamar da chave unica e derrubar o lote todo.
 *
 * @return array[] uma entrada {venda, itens} por transacao
 */
function vendas_normalizar_lote(array $vendas): array
{
    $porExterno = [];
    foreach ($vendas as $bruta) {
        if (!is_array($bruta)) {
            continue;
        }
        $v = venda_normalizar($bruta);
        if ($v !== null) {
            $porExterno[$v['venda']['externo_id']] = $v;
        }
    }
    return array_values($porExterno);
}

/**
 * Grava um lote de vendas.
 *
 * Idempotente por (fonte, externo_id): as vendas do lote sao apagadas antes
 * de entrar de novo, entao reimportar a mesma janela corrige em vez de
 * duplicar. Os itens vao junto pelo ON DELETE CASCADE.
 *
 * @return array{ok:bool, vendas:int, itens:int, vinculados:int, mensagem:string}
 */
function vendas_processar_callback(array $p): array
{
    if (($p['status'] ?? 'ok') === 'erro') {
        sync_avancar('vendas', $p['lote'], $p['lotes'], 0, mb_substr((string) $p['erro'], 0, 200));
        return [
            'ok' => true, 'vendas' => 0, 'itens' => 0, 'vinculados' => 0,
            'mensagem' => 'erro do n8n: ' . mb_substr((string) $p['erro'], 0, 300),
        ];
    }

    // Janela sem venda nenhuma e resposta valida, nao falha: acontece toda
    // vez que o sync roda duas vezes seguidas.
    if (!$p['vendas']) {
        sync_avancar('vendas', $p['lote'], $p['lotes'], 0);
        return ['ok' => true, 'vendas' => 0, 'itens' => 0, 'vinculados' => 0, 'mensagem' => 'nada novo'];
    }

    $normalizadas = vendas_normalizar_lote($p['vendas']);
    if (!$normalizadas) {
        return ['ok' => false, 'vendas' => 0, 'itens' => 0, 'vinculados' => 0, 'mensagem' => 'lote sem venda utilizavel'];
    }

    // O lote inteiro dentro do retry: deadlock desfaz a transacao toda, entao
    // repetir do comeco e o unico jeito seguro.
    return tentar_de_novo_em_deadlock(static function () use ($p, $normalizadas) {
        return vendas_gravar_lote($p, $normalizadas);
    });
}

/** A gravacao em si. Separada para caber inteira dentro do retry. */
function vendas_gravar_lote(array $p, array $normalizadas): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // ---- PDVs do lote, resolvidos uma vez so ----
        $pdvs = [];
        foreach ($normalizadas as $n) {
            $ext = $n['venda']['pdv_externo_id'];
            if ($ext !== null && !isset($pdvs[$ext])) {
                // Mesmo cadastro do espelho da loja: se o PDV ainda nao foi
                // sincronizado, o resolver cria com o nome que veio na venda.
                // false: quem sincroniza preco e estoque e o outro fluxo; a
                // venda so nao pode ficar sem PDV.
                $pdvs[$ext] = loja_pdv_resolver(['id' => $ext, 'nome' => $n['venda']['pdv_nome']], false);
            }
        }

        // ---- produtos do lote, num SELECT so ----
        $eans = [];
        foreach ($normalizadas as $n) {
            foreach ($n['itens'] as $it) {
                if ($it['ean'] !== null) {
                    $eans[$it['ean']] = true;
                }
            }
        }
        $porEan = [];
        if ($eans) {
            $lista  = array_keys($eans);
            $marcas = implode(',', array_fill(0, count($lista), '?'));
            foreach (q('SELECT id, ean FROM produtos WHERE ean IN (' . $marcas . ')', $lista) as $linha) {
                $porEan[(string) $linha['ean']] = (int) $linha['id'];
            }
        }

        // ---- fora as versoes antigas destas mesmas vendas ----
        $externos = array_map(static fn (array $n): int => $n['venda']['externo_id'], $normalizadas);
        foreach (array_chunk($externos, 500) as $parte) {
            $marcas = implode(',', array_fill(0, count($parte), '?'));
            // So as desta conta: a venda de outra loja com o mesmo numero (dois
            // logins da mesma empresa) nao pode ser apagada por este sync —
            // o INSERT abaixo esbarra na chave e o lote para, sem estrago.
            exec_sql(
                'DELETE FROM vendas WHERE fonte = ? AND externo_id IN (' . $marcas . ')
                    AND ' . conta_venda_sql('pdv_id'),
                array_merge(['touchpay'], $parte)
            );
        }

        $agora = date('Y-m-d H:i:s');

        // ---- as vendas, em bloco ----
        // Uma venda por INSERT dava mil idas ao banco por lote e nao caberia
        // nos 30s da hospedagem; assim sao poucas viagens.
        $linhas_venda = [];
        foreach ($normalizadas as $n) {
            $v = $n['venda'];
            $linhas_venda[] = [
                'touchpay',
                $v['externo_id'],
                $v['uuid'],
                $v['pdv_externo_id'] !== null ? ($pdvs[$v['pdv_externo_id']] ?? null) : null,
                $v['data_hora'],
                $v['resultado'],
                $v['forma_pagamento'],
                $v['bandeira'],
                $v['valor_total'],
                $v['valor_pago'],
                $v['codigo'],
                $agora,
            ];
        }
        inserir_em_blocos('vendas', [
            'fonte', 'externo_id', 'uuid', 'pdv_id', 'data_hora', 'resultado',
            'forma_pagamento', 'bandeira', 'valor_total', 'valor_pago', 'codigo', 'atualizado_em',
        ], $linhas_venda);

        // ---- de volta os ids gerados, para amarrar os itens ----
        $ids = [];
        foreach (array_chunk($externos, 500) as $parte) {
            $marcas = implode(',', array_fill(0, count($parte), '?'));
            foreach (q(
                'SELECT id, externo_id FROM vendas WHERE fonte = ? AND externo_id IN (' . $marcas . ')
                    AND ' . conta_venda_sql('pdv_id'),
                array_merge(['touchpay'], $parte)
            ) as $linha) {
                $ids[(int) $linha['externo_id']] = (int) $linha['id'];
            }
        }

        // ---- os itens, tambem em bloco ----
        $vinculados = 0;
        $linhas_item = [];
        foreach ($normalizadas as $n) {
            $venda_id = $ids[$n['venda']['externo_id']] ?? null;
            if ($venda_id === null) {
                continue;
            }
            foreach ($n['itens'] as $it) {
                $produto_id = $it['ean'] !== null && isset($porEan[$it['ean']]) ? $porEan[$it['ean']] : null;
                if ($produto_id !== null) {
                    $vinculados++;
                }
                $linhas_item[] = [
                    $venda_id,
                    $produto_id,
                    $it['externo_produto_id'],
                    $it['ean'],
                    $it['codigo'],
                    $it['descricao'],
                    $it['categoria'],
                    $it['quantidade'],
                    $it['valor_total'],
                    $it['valor_unitario'],
                ];
            }
        }
        $itens_gravados = inserir_em_blocos('venda_itens', [
            'venda_id', 'produto_id', 'externo_produto_id', 'ean', 'codigo',
            'descricao', 'categoria', 'quantidade', 'valor_total', 'valor_unitario',
        ], $linhas_item);

        $pdo->commit();
        sync_avancar('vendas', $p['lote'], $p['lotes'], count($normalizadas));

        $r = [
            'ok'         => true,
            'vendas'     => count($normalizadas),
            'itens'      => $itens_gravados,
            'vinculados' => $vinculados,
            'mensagem'   => 'gravado',
        ];

        // No ultimo lote da janela, conferir o total. Um lote que se perde no
        // caminho (401, timeout) some calado: o n8n considera o POST entregue.
        // Aqui a conta fecha ou nao fecha, e quem grita e o fluxo.
        // A coleta local (vendas_sincronizar_local) nao manda total nem janela:
        // ali nao ha n8n no meio para perder lote, e a conferencia nao se aplica.
        if ($p['lote'] >= $p['lotes'] && ($p['total'] ?? 0) > 0
            && ($p['de'] ?? '') !== '' && ($p['ate'] ?? '') !== '') {
            $r['esperado'] = $p['total'];
            $r['gravado']  = (int) qv(
                'SELECT COUNT(*) FROM vendas WHERE fonte = ? AND data_hora BETWEEN ? AND ?',
                ['touchpay', $p['de'] . ' 00:00:00', $p['ate'] . ' 23:59:59']
            );
            $r['completo'] = $r['gravado'] >= $r['esperado'];
        }

        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        sync_avancar('vendas', $p['lote'], $p['lotes'], 0, $e->getMessage());
        return ['ok' => false, 'vendas' => 0, 'itens' => 0, 'vinculados' => 0, 'mensagem' => $e->getMessage()];
    }
}

/** Quanto ja entrou, para a tela de inicio mostrar sem abrir relatorio. */
function vendas_resumo(): array
{
    // Mesmo corte do relatorio: PDV desligado nao infla o faturamento.
    [$onde, $args] = vendas_filtro_sql([]);
    $r = q1(
        'SELECT COUNT(*) AS vendas, MIN(v.data_hora) AS primeira, MAX(v.data_hora) AS ultima,
                COALESCE(SUM(v.valor_pago), 0) AS total
           FROM vendas v WHERE ' . $onde,
        $args
    );
    return $r ?: ['vendas' => 0, 'primeira' => null, 'ultima' => null, 'total' => 0];
}

/**
 * O domingo e o sabado da semana de uma data. Funcao pura.
 *
 * Semana comecando no domingo porque e assim que o calendario brasileiro (e o
 * do iPhone) desenha, e o grafico da tela de inicio rotula Dom..Sab.
 *
 * @return array{0:string,1:string} 'Y-m-d' do domingo e do sabado
 */
function vendas_semana(string $dia): array
{
    $d = new DateTimeImmutable($dia);
    $domingo = $d->modify('-' . (int) $d->format('w') . ' days');
    return [$domingo->format('Y-m-d'), $domingo->modify('+6 days')->format('Y-m-d')];
}

/**
 * Os numeros da tela de inicio: hoje, o mes corrente e a semana dia a dia.
 *
 * Duas consultas, nao quatro: hoje sempre cai dentro da semana corrente,
 * entao sai do mesmo agrupamento por dia. O corte e o mesmo do relatorio
 * (vendas_filtro_sql), senao a capa do app somaria transacao negada e PDV
 * desligado e brigaria com o resto das telas.
 *
 * @param string|null $hoje injetavel para teste; padrao e a data de hoje
 * @param int $pdv_id so aquele ponto de venda; 0 e todos
 */
function vendas_painel(?string $hoje = null, int $pdv_id = 0): array
{
    $hoje = $hoje ?: date('Y-m-d');
    [$sem_de, $sem_ate] = vendas_semana($hoje);
    // Mes ate hoje, nao o mes inteiro: comparar o que ja acumulou com o que
    // ainda nem aconteceu nao diz nada.
    $mes_de = substr($hoje, 0, 7) . '-01';

    // Uma consulta so, por dia, da ponta mais antiga (o domingo da semana pode
    // cair no mes passado) ate o fim da semana. Dela saem os tres numeros do
    // cartao: hoje e uma linha, a semana e uma fatia e o mes e outra.
    $de = min($mes_de, $sem_de);
    [$onde, $args] = vendas_filtro_sql(['de' => $de, 'ate' => $sem_ate, 'pdv_id' => $pdv_id]);
    $linhas = q(
        'SELECT DATE(v.data_hora) AS dia, COUNT(*) AS n,
                COALESCE(SUM(v.valor_pago), 0) AS total
           FROM vendas v WHERE ' . $onde . '
       GROUP BY DATE(v.data_hora)',
        $args
    );

    $por_dia = $por_dia_n = [];
    foreach ($linhas as $l) {
        $por_dia[(string) $l['dia']]   = (float) $l['total'];
        $por_dia_n[(string) $l['dia']] = (int) $l['n'];
    }

    /** Soma de uma fatia de dias. Dia fora da janela nao entra. */
    $fatia = static function (array $mapa, string $de, string $ate) {
        $soma = 0;
        foreach ($mapa as $dia => $v) {
            if ($dia >= $de && $dia <= $ate) {
                $soma += $v;
            }
        }
        return $soma;
    };

    $mes_total  = (float) $fatia($por_dia, $mes_de, $hoje);
    $mes_vendas = (int) $fatia($por_dia_n, $mes_de, $hoje);
    $mes_serie  = grafico_serie_diaria($por_dia, $mes_de, $hoje);

    return [
        'hoje' => [
            'data'   => $hoje,
            'total'  => $por_dia[$hoje] ?? 0.0,
            'vendas' => $por_dia_n[$hoje] ?? 0,
        ],
        'mes' => [
            'de'     => $mes_de,
            'ate'    => $hoje,
            'total'  => $mes_total,
            'vendas' => $mes_vendas,
            // Ticket medio e receita / transacoes. Sem transacao nao ha ticket:
            // zero e mais honesto do que dividir por zero.
            'ticket' => $mes_vendas > 0 ? $mes_total / $mes_vendas : 0.0,
            // Mesmo grafico de barras do dashboard: o mes tem dias demais para
            // as sete colunas gordas da semana.
            'barras' => grafico_alturas_diarias($mes_serie),
        ],
        'semana' => [
            'de'     => $sem_de,
            'ate'    => $sem_ate,
            'total'  => (float) $fatia($por_dia, $sem_de, $sem_ate),
            'vendas' => (int) $fatia($por_dia_n, $sem_de, $sem_ate),
            'barras' => grafico_barras_semana($por_dia, $sem_de, $hoje),
        ],
    ];
}

/**
 * Os trechos do passado contra os quais a capa compara: ontem, a semana
 * passada e o mes passado, cada um cortado no MESMO ponto em que o atual esta.
 * Meia quarta-feira contra uma semana inteira daria queda toda semana.
 * Funcao pura.
 *
 * Dia 31 contra um mes de 30: vale o mes passado inteiro.
 *
 * @param string $corte 'Y-m-d H:i:s' ate onde vao os dados de agora
 * @return array<string,array{0:string,1:string}> periodo => [de, ate]
 */
function vendas_trechos_anteriores(string $corte): array
{
    $d    = new DateTimeImmutable($corte);
    $hora = $d->format('H:i:s');
    [$domingo] = vendas_semana($d->format('Y-m-d'));

    $mes_de = $d->modify('first day of last month');
    $ultimo = (int) $mes_de->format('t');
    $dia    = (int) $d->format('j');
    $mes_ate = $dia > $ultimo
        ? $mes_de->format('Y-m-') . $ultimo . ' 23:59:59'
        : $mes_de->format('Y-m-') . sprintf('%02d', $dia) . ' ' . $hora;

    return [
        'hoje'   => [$d->modify('-1 day')->format('Y-m-d') . ' 00:00:00', $d->modify('-1 day')->format('Y-m-d') . ' ' . $hora],
        'semana' => [(new DateTimeImmutable($domingo))->modify('-7 days')->format('Y-m-d') . ' 00:00:00',
                     $d->modify('-7 days')->format('Y-m-d') . ' ' . $hora],
        'mes'    => [$mes_de->format('Y-m-d') . ' 00:00:00', $mes_ate],
    ];
}

/**
 * Quanto vendeu em cada um desses trechos, com o mesmo corte das outras telas
 * (vendas_filtro_sql).
 *
 * @return array{hoje:float,semana:float,mes:float}
 */
function vendas_totais_anteriores(string $corte, int $pdv_id = 0): array
{
    $trechos = vendas_trechos_anteriores($corte);
    [$onde, $args] = vendas_filtro_sql([
        'de'     => substr(min(array_column($trechos, 0)), 0, 10),
        'ate'    => substr(max(array_column($trechos, 1)), 0, 10),
        'pdv_id' => $pdv_id,
    ]);
    $colunas = [];
    $args_colunas = [];
    foreach ($trechos as $nome => [$de, $ate]) {
        $colunas[] = "COALESCE(SUM(CASE WHEN v.data_hora BETWEEN ? AND ? THEN v.valor_pago ELSE 0 END), 0) AS $nome";
        array_push($args_colunas, $de, $ate);
    }
    $r = q1('SELECT ' . implode(', ', $colunas) . ' FROM vendas v WHERE ' . $onde, array_merge($args_colunas, $args));
    return array_map('floatval', $r ?: ['hoje' => 0, 'semana' => 0, 'mes' => 0]);
}

/**
 * Variacao em % inteiro, ou null quando nao ha base para comparar.
 * Funcao pura.
 */
function vendas_variacao(float $atual, float $anterior): ?int
{
    return $anterior > 0 ? (int) round(($atual - $anterior) / $anterior * 100) : null;
}

/**
 * Ate que instante os dados de hoje valem, para comparar com o passado na
 * mesma hora. Funcao pura.
 *
 * E a hora da ultima coleta que deu certo, e nao a do relogio: com a coleta
 * parada desde as 9h, comparar com ontem ate as 15h mostraria uma queda que
 * nao houve. Coleta que falhou, ou que e de outro dia, nao da base: null.
 *
 * @param array|null $sync status e atualizado_em da fonte "vendas"
 */
function vendas_corte(?array $sync, string $agora): ?string
{
    $status = $sync['status'] ?? 'rodando';
    if ($status === 'rodando') {
        return $agora;
    }
    $quando = (string) ($sync['atualizado_em'] ?? '');
    return $status === 'ok' && substr($quando, 0, 10) === substr($agora, 0, 10) ? $quando : null;
}

/** Os ultimos sete dias, hoje no fim, com a altura de cada barra. */
function vendas_sete_dias(string $hoje, int $pdv_id = 0): array
{
    $de = date('Y-m-d', strtotime($hoje . ' -6 days'));
    [$onde, $args] = vendas_filtro_sql(['de' => $de, 'ate' => $hoje, 'pdv_id' => $pdv_id]);
    $por_dia = array_column(q(
        'SELECT DATE(v.data_hora) AS dia, COALESCE(SUM(v.valor_pago), 0) AS total
           FROM vendas v WHERE ' . $onde . ' GROUP BY DATE(v.data_hora)',
        $args
    ), 'total', 'dia');
    return grafico_alturas_diarias(grafico_serie_diaria(array_map('floatval', $por_dia), $de, $hoje));
}

/**
 * O que saiu no periodo, por dia e por produto — a materia-prima da lista
 * embaixo do cartao da capa.
 *
 * Uma consulta so para a semana inteira: a capa deixa escolher qualquer dia do
 * grafico, e sete consultas (uma por toque) seriam sete idas ao banco para
 * responder algo que ja estava na mesa.
 *
 * Agrupa pela mesma chave do relatorio (EAN, senao codigo interno, senao a
 * descricao): o mesmo refrigerante vendido em tres compras e uma linha so.
 */
function vendas_produtos_por_dia(string $de, string $ate, int $pdv_id = 0): array
{
    [$onde, $args] = vendas_filtro_sql(['de' => $de, 'ate' => $ate, 'pdv_id' => $pdv_id]);

    // Custeado venda a venda, como o relatorio (vendas_sql_custo_na_data).
    return q(
        'SELECT x.dia,
                x.grupo,
                MIN(x.produto_id) AS produto_id,
                MIN(x.descricao) AS descricao,
                SUM(x.quantidade) AS quantidade,
                SUM(x.valor_total) AS total,
                COUNT(DISTINCT x.venda_id) AS vendas,
                SUM(x.quantidade * x.custo_un) AS custo_nota,
                SUM(CASE WHEN x.custo_un IS NULL THEN x.valor_total ELSE 0 END) AS receita_sem_nota
           FROM (SELECT DATE(v.data_hora) AS dia,
                        COALESCE(vi.ean, vi.codigo, vi.descricao) AS grupo,
                        vi.produto_id, vi.descricao, vi.quantidade, vi.valor_total,
                        v.id AS venda_id,
                        ' . vendas_sql_custo_na_data() . ' AS custo_un
                   FROM venda_itens vi
                   JOIN vendas v ON v.id = vi.venda_id
                  WHERE ' . $onde . ') x
       GROUP BY x.dia, x.grupo
       ORDER BY x.dia, total DESC
          LIMIT 20000',
        $args
    );
}

/**
 * Ordena uma lista de produtos do que mais faturou para o que menos, e corta
 * no limite. Funcao pura, usada pelas duas de baixo.
 */
function vendas_produtos_ordenar(array $lista, int $limite = 60): array
{
    usort($lista, static function (array $a, array $b): int {
        return (float) $b['total'] <=> (float) $a['total']
            ?: (float) $b['quantidade'] <=> (float) $a['quantidade'];
    });
    return array_slice($lista, 0, max(1, $limite));
}

/**
 * Dobra as linhas por dia. Funcao pura — e por isso que a consulta acima
 * devolve linha crua.
 *
 * @param array $linhas de vendas_produtos_por_dia()
 * @return array<string,array> 'Y-m-d' => produtos daquele dia
 */
function vendas_produtos_dobrar(array $linhas, int $limite = 60): array
{
    $por_dia = [];
    foreach ($linhas as $l) {
        $por_dia[(string) $l['dia']][] = $l;
    }
    foreach ($por_dia as $dia => $lista) {
        $por_dia[$dia] = vendas_produtos_ordenar($lista, $limite);
    }
    return $por_dia;
}

/**
 * A lista de um periodo inteiro (a semana, o mes), a partir das mesmas linhas
 * cruas. Funcao pura.
 *
 * O periodo NAO e a soma das listas ja cortadas: o produto e reagrupado dia a
 * dia antes de ordenar, senao um item que vende pouco todo dia ficaria atras
 * de um que vendeu uma vez so num dia forte.
 *
 * @param array $linhas de vendas_produtos_por_dia()
 */
function vendas_produtos_juntar(array $linhas, string $de, string $ate, int $limite = 60): array
{
    $juntos = [];
    foreach ($linhas as $l) {
        $dia = (string) $l['dia'];
        if ($dia < $de || $dia > $ate) {
            continue;
        }
        $grupo = (string) $l['grupo'];

        if (!isset($juntos[$grupo])) {
            $juntos[$grupo] = [
                'grupo'      => $grupo,
                'produto_id' => (int) $l['produto_id'],
                'descricao'  => (string) $l['descricao'],
                'quantidade' => 0.0,
                'total'      => 0.0,
                'vendas'     => 0,
            ];
        }
        // Produto que nasceu sem vinculo num dia e ganhou EAN depois: vale o
        // id que existe, nao o zero do primeiro dia em que apareceu.
        if ((int) $l['produto_id'] > 0) {
            $juntos[$grupo]['produto_id'] = (int) $l['produto_id'];
        }
        $juntos[$grupo]['quantidade'] += (float) $l['quantidade'];
        $juntos[$grupo]['total']      += (float) $l['total'];
        $juntos[$grupo]['vendas']     += (int) $l['vendas'];
        // O custo de cada dia ja veio do banco: o periodo so soma.
        if (array_key_exists('custo_nota', $l)) {
            if ($l['custo_nota'] !== null) {
                $juntos[$grupo]['custo_nota'] = ($juntos[$grupo]['custo_nota'] ?? 0.0) + (float) $l['custo_nota'];
            } else {
                $juntos[$grupo]['custo_nota'] ??= null;
            }
            $juntos[$grupo]['receita_sem_nota'] = ($juntos[$grupo]['receita_sem_nota'] ?? 0.0)
                + (float) ($l['receita_sem_nota'] ?? 0);
        }
    }
    return vendas_produtos_ordenar(array_values($juntos), $limite);
}

/**
 * Poe custo, contribuicao e fator numa lista de produtos vendidos.
 * Funcao pura.
 *
 * A conta nao e feita aqui: a lista e traduzida para o formato de
 * vendas_agrupar() e volta de la enriquecida. E de proposito. A regra do
 * custo (nota quando o produto tem, percentual padrao quando nao tem) e a da
 * contribuicao moram num lugar so; escritas de novo aqui, o dia em que uma
 * das duas mudasse a capa e a tela de vendas passariam a discordar sobre o
 * mesmo produto no mesmo dia — e nao ha nada pior do que dois numeros certos
 * que nao batem.
 *
 * A lista volta na ORDEM EM QUE CHEGOU: quem manda na capa e o faturamento,
 * e vendas_agrupar() ordena por margem. Trocar a ordem aqui faria a lista
 * deixar de acompanhar o grafico logo acima dela.
 *
 * Produto que o agrupamento nao conhecer volta com os campos em null, e a
 * tela simplesmente nao os mostra — melhor faltar do que inventar custo.
 *
 * @param array            $lista   produtos com grupo, total e quantidade
 * @param array<int,float> $custos  produto_id => custo unitario da NFC-e
 */
function vendas_produtos_custear(array $lista, array $custos,
                                 float $cmv_padrao_pct, float $pct_variavel): array
{
    if (!$lista) {
        return [];
    }

    $linhas = [];
    foreach ($lista as $p) {
        $linhas[] = [
            'grupo'      => (string) ($p['grupo'] ?? ''),
            'descricao'  => (string) ($p['descricao'] ?? ''),
            'produto_id' => (int) ($p['produto_id'] ?? 0),
            'quantidade' => num_br($p['quantidade'] ?? 0),
            // A capa chama de "total" o que o relatorio chama de "receita".
            'receita'    => num_br($p['total'] ?? 0),
            'vendas'     => (int) ($p['vendas'] ?? 0),
        ] + array_intersect_key($p, ['custo_nota' => 0, 'receita_sem_nota' => 0]);
    }

    $por_grupo = [];
    foreach (vendas_agrupar($linhas, $custos, $cmv_padrao_pct, $pct_variavel)['linhas'] as $g) {
        $por_grupo[(string) $g['grupo']] = $g;
    }

    foreach ($lista as &$p) {
        $g = $por_grupo[(string) ($p['grupo'] ?? '')] ?? null;
        $p['custo']        = $g !== null ? (float) $g['custo'] : null;
        $p['contribuicao'] = $g !== null ? (float) $g['contribuicao'] : null;
        $p['fator']        = $g !== null ? $g['fator'] : null;
        $p['com_nota']     = $g !== null ? (bool) $g['com_nota'] : false;
    }
    unset($p);

    return $lista;
}

/**
 * Onde e quando um produto saiu: uma linha por (dia, PDV) do periodo.
 *
 * E o que abre ao tocar num produto da capa ou da tela de vendas. O produto e
 * o mesmo grupo das duas listas (EAN, senao codigo, senao descricao), e os
 * filtros sao os mesmos da tela de onde veio — o detalhe tem que somar
 * exatamente o numero da linha que a pessoa tocou.
 */
function vendas_produto_onde(string $grupo, array $f): array
{
    [$onde, $args] = vendas_filtro_sql($f);
    $args[] = $grupo;

    return q(
        "SELECT DATE(v.data_hora) AS dia,
                COALESCE(v.pdv_id, 0) AS pdv_id,
                COALESCE(MIN(p.nome), 'sem PDV') AS pdv,
                MAX(vi.produto_id) AS produto_id,
                MIN(vi.descricao) AS descricao,
                SUM(vi.quantidade) AS quantidade,
                SUM(vi.valor_total) AS total,
                COUNT(DISTINCT v.id) AS vendas
           FROM venda_itens vi
           JOIN vendas v ON v.id = vi.venda_id
      LEFT JOIN loja_pdvs p ON p.id = v.pdv_id
          WHERE " . $onde . ' AND COALESCE(vi.ean, vi.codigo, vi.descricao) = ?
       GROUP BY dia, v.pdv_id
       ORDER BY dia DESC, total DESC
          LIMIT 5000',
        $args
    );
}

/**
 * Dobra as linhas de vendas_produto_onde() no que a tela mostra: o total por
 * PDV (quem vendeu mais primeiro) e os dias, do mais novo para o mais antigo.
 * Funcao pura.
 */
function vendas_produto_onde_dobrar(array $linhas): array
{
    $pdvs = [];
    $produto_id = 0;
    $descricao = '';
    foreach ($linhas as $l) {
        $id = (int) $l['pdv_id'];
        if (!isset($pdvs[$id])) {
            $pdvs[$id] = ['pdv_id' => $id, 'pdv' => (string) $l['pdv'],
                          'quantidade' => 0.0, 'total' => 0.0, 'vendas' => 0, 'dias' => 0];
        }
        $pdvs[$id]['quantidade'] += (float) $l['quantidade'];
        $pdvs[$id]['total']      += (float) $l['total'];
        $pdvs[$id]['vendas']     += (int) $l['vendas'];
        $pdvs[$id]['dias']++;
        if ((int) $l['produto_id'] > 0) {
            $produto_id = (int) $l['produto_id'];
        }
        if ($descricao === '') {
            $descricao = (string) $l['descricao'];
        }
    }
    usort($pdvs, static fn (array $a, array $b): int =>
        $b['quantidade'] <=> $a['quantidade'] ?: $b['total'] <=> $a['total']);

    $dias = array_values($linhas);
    usort($dias, static fn (array $a, array $b): int =>
        strcmp((string) $b['dia'], (string) $a['dia']) ?: (float) $b['total'] <=> (float) $a['total']);

    return [
        'pdvs'       => $pdvs,
        'dias'       => $dias,
        'quantidade' => array_sum(array_column($pdvs, 'quantidade')),
        'total'      => array_sum(array_column($pdvs, 'total')),
        'produto_id' => $produto_id,
        'descricao'  => $descricao,
    ];
}

// ---------------------------------------------------------------------
// Relatorio
// ---------------------------------------------------------------------

/** Os agrupamentos que a tela oferece: rotulo e a coluna que os define. */
function vendas_agrupamentos(): array
{
    return [
        'produto'   => ['Produto',            'COALESCE(vi.ean, vi.codigo, vi.descricao)'],
        'categoria' => ['Categoria',          "COALESCE(vi.categoria, 'sem categoria')"],
        'dia'       => ['Dia',                'DATE(v.data_hora)'],
        'mes'       => ['Mês',                "DATE_FORMAT(v.data_hora, '%Y-%m')"],
        'pdv'       => ['Ponto de venda',     "COALESCE(p.nome, 'sem PDV')"],
        'forma'     => ['Forma de pagamento', "COALESCE(v.forma_pagamento, 'desconhecida')"],
        'hora'      => ['Hora do dia',        'HOUR(v.data_hora)'],
        'semana'    => ['Dia da semana',      'DAYOFWEEK(v.data_hora)'],
    ];
}

/**
 * Monta o WHERE das vendas a partir dos filtros da tela.
 *
 * @return array{0:string, 1:array} trecho SQL e os parametros
 */
function vendas_filtro_sql(array $f): array
{
    // So venda que valeu. O resultado fica gravado para poder filtrar, mas o
    // relatorio de faturamento nao pode somar transacao negada.
    // PDV desligado sai do relatorio junto com o resto do app. O IS NULL
    // segura venda orfa: melhor aparecer sem PDV do que sumir com o dinheiro.
    $onde = [
        '(v.resultado = ? OR v.resultado IS NULL)',
        '(v.pdv_id IS NULL OR EXISTS (SELECT 1 FROM loja_pdvs lp WHERE lp.id = v.pdv_id AND lp.ativo = 1))',
        // So a loja da conta de quem pede (app/conta.php).
        conta_venda_sql('v.pdv_id'),
    ];
    $args = ['Ok'];

    if (!empty($f['de'])) {
        $onde[] = 'v.data_hora >= ?';
        $args[] = $f['de'] . ' 00:00:00';
    }
    if (!empty($f['ate'])) {
        $onde[] = 'v.data_hora <= ?';
        $args[] = $f['ate'] . ' 23:59:59';
    }
    if (!empty($f['pdv_id'])) {
        $onde[] = 'v.pdv_id = ?';
        $args[] = (int) $f['pdv_id'];
    }
    if (!empty($f['forma'])) {
        $onde[] = 'v.forma_pagamento = ?';
        $args[] = (string) $f['forma'];
    }
    return [implode(' AND ', $onde), $args];
}

/**
 * Faturamento por ponto de venda E forma de pagamento.
 *
 * Cada container tem as suas taxas, o seu condominio e os seus fixos. Somar a
 * receita toda antes e aplicar uma media so daria o mesmo numero se todos os
 * PDVs fossem iguais — e nao sao.
 *
 * E cada taxa tem data (custos_vigencias): o periodo sai cortado nos dias em
 * que alguma mudou, e cada linha diz em 'trecho' o dia a partir do qual a
 * taxa dela vale. Venda de antes da troca de maquininha paga a taxa velha.
 */
function vendas_por_pdv_forma(array $f): array
{
    [$onde, $args] = vendas_filtro_sql($f);

    $de = data_iso($f['de'] ?? null);
    // Sem inicio, o primeiro trecho e "antes de qualquer mudanca".
    $trecho = '?';
    $args_trecho = [$de ?? '0001-01-01'];
    // Do corte mais antigo para o mais novo, cada um embrulhando o anterior:
    // o mais novo fica por fora e e testado primeiro.
    foreach (custos_cortes(custos_vigencias(), $de, data_iso($f['ate'] ?? null)) as $corte) {
        $trecho = 'CASE WHEN v.data_hora >= ? THEN ? ELSE ' . $trecho . ' END';
        array_unshift($args_trecho, $corte . ' 00:00:00', $corte);
    }

    return q(
        'SELECT COALESCE(v.pdv_id, 0) AS pdv_id,
                COALESCE(v.forma_pagamento, ?) AS forma,
                ' . $trecho . ' AS trecho,
                COUNT(*) AS n, COALESCE(SUM(v.valor_pago), 0) AS total
           FROM vendas v WHERE ' . $onde . '
       GROUP BY v.pdv_id, v.forma_pagamento, trecho
       ORDER BY total DESC',
        array_merge(['desconhecida'], $args_trecho, $args)
    );
}

/**
 * Junta as linhas de (PDV, forma) por forma de pagamento, que e como a tela
 * mostra. Funcao pura.
 *
 * Com os parametros de cada linha (custos_params_dos_pdvs), cada forma leva
 * tambem a taxa que DE FATO pagou no periodo: a de cada venda, pela data dela
 * e pelo PDV. 'taxa_pct' e a media pesada pelo valor; 'taxa_min'/'taxa_max'
 * mostram quando o periodo atravessou uma troca de taxa. Antes a tela
 * escrevia a taxa padrao de hoje para qualquer periodo — a conta do lucro ja
 * usava a certa, so o rotulo mentia.
 */
function vendas_juntar_formas(array $por_pdv_forma, ?array $params_por_pdv = null): array
{
    $por_forma = [];
    foreach ($por_pdv_forma as $l) {
        $forma = (string) ($l['forma'] ?? 'desconhecida');
        if (!isset($por_forma[$forma])) {
            $por_forma[$forma] = ['forma' => $forma, 'n' => 0, 'total' => 0.0];
        }
        $total = (float) ($l['total'] ?? 0);
        $por_forma[$forma]['n']     += (int) ($l['n'] ?? 0);
        $por_forma[$forma]['total'] += $total;

        if ($params_por_pdv !== null) {
            $pct = custo_taxa_da_forma($forma, custos_params_da_linha($l, $params_por_pdv));
            $f = &$por_forma[$forma];
            $f['taxa_valor'] = ($f['taxa_valor'] ?? 0.0) + $total * $pct / 100;
            $f['taxa_min']   = isset($f['taxa_min']) ? min($f['taxa_min'], $pct) : $pct;
            $f['taxa_max']   = isset($f['taxa_max']) ? max($f['taxa_max'], $pct) : $pct;
            unset($f);
        }
    }
    if ($params_por_pdv !== null) {
        foreach ($por_forma as &$f) {
            $f['taxa_pct'] = $f['total'] > 0 ? $f['taxa_valor'] / $f['total'] * 100 : (float) $f['taxa_min'];
        }
        unset($f);
    }
    usort($por_forma, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
    return $por_forma;
}

/**
 * Ultimo valor unitario liquido pago em cada produto, da NFC-e.
 * E o custo real que o TouchPay nao tem — la o costOfSale vem sempre zero.
 *
 * @param int[] $ids
 * @return array<int,float> produto_id => custo unitario
 */
function vendas_custo_por_produto(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return [];
    }
    $custos = [];
    foreach (array_chunk($ids, 500) as $parte) {
        $marcas = implode(',', array_fill(0, count($parte), '?'));
        // A nota mais recente de cada produto manda. Duas notas no mesmo
        // instante empatam; a primeira que vier resolve, e a diferenca entre
        // elas nao muda o relatorio.
        $linhas = q(
            'SELECT i.produto_id, i.valor_unitario_liquido
               FROM itens i
               JOIN notas n ON n.id = i.nota_id
              WHERE n.status = ? AND i.produto_id IN (' . $marcas . ')
                AND i.valor_unitario_liquido > 0 AND ' . conta_notas_sql('n.usuario_id') . '
           ORDER BY n.emissao DESC, n.id DESC',
            array_merge(['ok'], $parte)
        );
        foreach ($linhas as $l) {
            $pid = (int) $l['produto_id'];
            if (!isset($custos[$pid])) {
                $custos[$pid] = (float) $l['valor_unitario_liquido'];
            }
        }
    }
    return $custos;
}

/**
 * O custo unitario de um item vendido (alias `vi`, venda `v`): o da ultima
 * compra daquele produto ate o instante da venda. NULL quando nao houve
 * compra antes dela — essa venda fica no percentual padrao.
 *
 * vendas_custo_por_produto() responde "quanto custa hoje", que e a pergunta
 * de quem vai precificar. Para o CMV de um periodo a pergunta e outra: uma
 * compra lancada no dia 31 nao pode mudar o custo do que saiu no dia 1. Foi
 * o que aconteceu com uma caixa de lamen lancada como se fosse um pacote: o
 * R$ 114,50 dela virou o custo de todo pacote vendido no mes.
 */
function vendas_sql_custo_na_data(): string
{
    return "(SELECT i.valor_unitario_liquido
               FROM itens i
               JOIN notas n ON n.id = i.nota_id
              WHERE i.produto_id = vi.produto_id AND n.status = 'ok'
                AND i.valor_unitario_liquido > 0 AND n.emissao <= v.data_hora
                AND " . conta_notas_sql('n.usuario_id') . "
           ORDER BY n.emissao DESC, n.id DESC
              LIMIT 1)";
}

/** Dias do periodo filtrado, para ratear os custos fixos do mes. */
function vendas_dias_do_periodo(array $f): int
{
    $de  = !empty($f['de'])  ? strtotime((string) $f['de'])  : null;
    $ate = !empty($f['ate']) ? strtotime((string) $f['ate']) : null;
    if (!$de || !$ate || $ate < $de) {
        return 30;
    }
    return (int) max(1, round(($ate - $de) / 86400) + 1);
}

/**
 * Junta as linhas do banco em grupos, aplicando o custo de cada produto.
 * Funcao pura — e onde mora a conta que os testes cobrem.
 *
 * Linha que ja traz `custo_nota` veio custeada venda a venda pelo banco
 * (vendas_sql_custo_na_data): `custo_nota` e o custo do que tinha compra
 * antes, `receita_sem_nota` o que saiu antes da primeira compra e vai no
 * percentual padrao. Sem essas chaves vale o mapa `$custos`.
 *
 * @param array            $linhas  uma linha por (grupo, produto)
 * @param array<int,float> $custos  produto_id => custo unitario da NFC-e
 */
function vendas_agrupar(array $linhas, array $custos, float $cmv_padrao_pct, float $pct_variavel): array
{
    $grupos = [];
    $cmv_total = 0.0;
    $receita_total = 0.0;
    $receita_com_nota = 0.0;

    foreach ($linhas as $l) {
        $g       = (string) ($l['grupo'] ?? '');
        $receita = num_br($l['receita'] ?? 0);
        $qtd     = num_br($l['quantidade'] ?? 0);
        $pid     = (int) ($l['produto_id'] ?? 0);

        if (array_key_exists('custo_nota', $l)) {
            // Custeado venda a venda: o que nao tinha compra antes vai no padrao.
            $sem_nota = num_br($l['receita_sem_nota'] ?? 0);
            $de_nota  = $l['custo_nota'] !== null;
            $custo    = num_br($l['custo_nota']) + $sem_nota * $cmv_padrao_pct / 100;
            $com_nota = $receita - $sem_nota;
        } else {
            // Custo de nota quando existe; senao o percentual padrao.
            $de_nota  = $pid > 0 && isset($custos[$pid]);
            $custo    = $de_nota ? $custos[$pid] * $qtd : $receita * $cmv_padrao_pct / 100;
            $com_nota = $de_nota ? $receita : 0.0;
        }

        $receita_total    += $receita;
        $cmv_total        += $custo;
        $receita_com_nota += $com_nota;

        if (!isset($grupos[$g])) {
            $grupos[$g] = [
                'grupo' => $g, 'descricao' => (string) ($l['descricao'] ?? $g),
                'ean' => $l['ean'] ?? null, 'quantidade' => 0.0, 'receita' => 0.0,
                'custo' => 0.0, 'vendas' => 0, 'com_nota' => false, 'produtos' => 0,
            ];
        }
        $grupos[$g]['quantidade'] += $qtd;
        $grupos[$g]['receita']    += $receita;
        $grupos[$g]['custo']      += $custo;
        $grupos[$g]['vendas']     += (int) ($l['vendas'] ?? 0);
        $grupos[$g]['produtos']++;
        $grupos[$g]['com_nota'] = $grupos[$g]['com_nota'] || $de_nota;
    }

    foreach ($grupos as &$g) {
        // Margem de contribuicao: tira o custo da mercadoria e os percentuais
        // que acompanham o faturamento. Custo fixo nao entra aqui — ratear
        // energia por produto seria invencao.
        $g['bruto'] = $g['receita'] - $g['custo'];
        $g['contribuicao'] = $g['bruto'] - $g['receita'] * $pct_variavel / 100;
        $g['fator'] = $g['custo'] > 0 ? $g['receita'] / $g['custo'] : null;
    }
    unset($g);

    usort($grupos, static fn (array $a, array $b): int => $b['receita'] <=> $a['receita']);

    return [
        'linhas'    => $grupos,
        'cmv'       => $cmv_total,
        // Diagnostico: quanto do faturamento tem custo de nota de verdade, e
        // nao o percentual chutado.
        'cobertura' => $receita_total > 0 ? $receita_com_nota / $receita_total * 100 : 0.0,
    ];
}

/** O relatorio inteiro: linhas agrupadas e resultado do periodo. */
function vendas_relatorio(array $f): array
{
    $agrupamentos = vendas_agrupamentos();
    $chave = isset($agrupamentos[$f['agrupar'] ?? '']) ? (string) $f['agrupar'] : 'produto';
    [$rotulo, $coluna] = $agrupamentos[$chave];

    [$onde, $args] = vendas_filtro_sql($f);

    $busca = trim((string) ($f['busca'] ?? ''));
    if ($busca !== '') {
        $onde .= ' AND (vi.descricao LIKE ? OR vi.ean LIKE ? OR vi.codigo LIKE ? OR vi.categoria LIKE ?)';
        $curinga = '%' . $busca . '%';
        array_push($args, $curinga, $curinga, $curinga, $curinga);
    }

    // Categoria e um filtro exato (a busca acima ja cobre o texto livre).
    if ($categorias = vendas_categorias_do_filtro($f)) {
        $onde .= ' AND vi.categoria IN (' . implode(',', array_fill(0, count($categorias), '?')) . ')';
        array_push($args, ...$categorias);
    }

    // Uma linha por (grupo, produto): o custo e por produto, entao o CMV so
    // fecha se o produto vier separado dentro do grupo. A dobra em grupo
    // acontece no PHP, em vendas_agrupar(). Cada item sai custeado pela
    // compra que valia na hora da venda, por isso a subconsulta por item.
    $linhas = q(
        'SELECT x.grupo,
                x.produto_id,
                MIN(x.descricao) AS descricao,
                MIN(x.ean) AS ean,
                SUM(x.quantidade) AS quantidade,
                SUM(x.valor_total) AS receita,
                COUNT(DISTINCT x.venda_id) AS vendas,
                SUM(x.quantidade * x.custo_un) AS custo_nota,
                SUM(CASE WHEN x.custo_un IS NULL THEN x.valor_total ELSE 0 END) AS receita_sem_nota
           FROM (SELECT ' . $coluna . ' AS grupo, vi.produto_id, vi.descricao, vi.ean,
                        vi.quantidade, vi.valor_total, v.id AS venda_id,
                        ' . vendas_sql_custo_na_data() . ' AS custo_un
                   FROM venda_itens vi
                   JOIN vendas v ON v.id = vi.venda_id
              LEFT JOIN loja_pdvs p ON p.id = v.pdv_id
                  WHERE ' . $onde . ') x
       GROUP BY x.grupo, x.produto_id
          LIMIT 20000',
        $args
    );

    // O TouchPay renomeou as categorias: as grafias da mesma viram uma linha so.
    if ($chave === 'categoria') {
        $nomes = [];
        foreach (array_keys(vendas_categorias()) as $nome) {
            $nomes[vendas_categoria_chave($nome)] = $nome;   // pela chave: o banco junta "E" e "e", o PHP nao
        }
        foreach ($linhas as &$l) {
            $l['grupo'] = $nomes[vendas_categoria_chave((string) $l['grupo'])] ?? $l['grupo'];
        }
        unset($l);
    }

    $p = custos_parametros();
    $por_pdv_forma = vendas_por_pdv_forma($f);
    $params_por_pdv = custos_params_dos_pdvs($por_pdv_forma);
    // Imposto e por CNPJ (RBT12 da empresa inteira), nao por PDV filtrado —
    // por isso vem fora de custos_params_dos_pdvs.
    $imposto_pct = custos_imposto_pct();
    $pct_variavel = custos_pct_variavel_pdvs($por_pdv_forma, $params_por_pdv, $imposto_pct);

    $agrupado = vendas_agrupar(
        $linhas,
        // O custo ja veio por linha (custo_nota): o "custo de hoje" nao entra.
        [],
        (float) $p['cmv_padrao_pct'],
        $pct_variavel
    );

    // Por padrao o ranking e por valor; 'qtd' poe o mais vendido em unidades
    // no topo (valor desempata).
    if (($f['ordem'] ?? '') === 'qtd') {
        usort($agrupado['linhas'], static fn (array $a, array $b): int
            => [$b['quantidade'], $b['receita']] <=> [$a['quantidade'], $a['receita']]);
    }

    // O fixo e mensal: cada dia paga 1/dias do mes dele, e nao 1/30.
    $de_iso  = data_iso($f['de'] ?? null);
    $ate_iso = data_iso($f['ate'] ?? null);
    $meses_fixo = $de_iso && $ate_iso && $ate_iso >= $de_iso
        ? custos_meses_no_periodo($de_iso, $ate_iso)
        : null;

    return [
        'rotulo'       => $rotulo,
        'agrupar'      => $chave,
        'ordem'        => ($f['ordem'] ?? '') === 'qtd' ? 'qtd' : 'valor',
        'linhas'       => $agrupado['linhas'],
        // A tela mostra por forma de pagamento; a conta e por (PDV, forma).
        'por_forma'    => vendas_juntar_formas($por_pdv_forma, $params_por_pdv),
        'resultado'    => custos_resultado_pdvs(
            $por_pdv_forma,
            $params_por_pdv,
            // Fixo vem dos PDVs no escopo, e nao das vendas: container parado
            // continua pagando energia.
            custos_fixos_no_escopo(
                (int) ($f['pdv_id'] ?? 0),
                data_iso($f['de'] ?? null),
                data_iso($f['ate'] ?? null)
            ),
            $agrupado['cmv'],
            vendas_dias_do_periodo($f),
            $imposto_pct,
            $meses_fixo
        ),
        'pct_variavel' => $pct_variavel,
        'parametros'   => $p,
        'cobertura'    => $agrupado['cobertura'],
    ];
}

// ---------------------------------------------------------------------
// Transacoes, uma a uma
// ---------------------------------------------------------------------

/** Quantas transacoes cabem numa tela antes de virar rolagem infinita. */
const VENDAS_POR_PAGINA = 50;

/**
 * Em quantas paginas cabe o total, e em qual delas estamos.
 *
 * Funcao pura, separada porque e onde mora o erro de um: pagina 0, pagina alem
 * do fim e lista vazia precisam todos devolver algo que a tela saiba desenhar.
 */
function vendas_paginacao(int $total, int $pagina, int $por_pagina = VENDAS_POR_PAGINA): array
{
    $por_pagina = max(1, $por_pagina);
    // Lista vazia ainda tem uma pagina: a que diz "nenhuma venda".
    $paginas = max(1, (int) ceil($total / $por_pagina));
    $pagina  = min($paginas, max(1, $pagina));

    return [
        'pagina'  => $pagina,
        'paginas' => $paginas,
        'total'   => max(0, $total),
        'de'      => $total > 0 ? ($pagina - 1) * $por_pagina + 1 : 0,
        'ate'     => min($total, $pagina * $por_pagina),
        'offset'  => ($pagina - 1) * $por_pagina,
        'limite'  => $por_pagina,
    ];
}

/**
 * O filtro da lista de transacoes.
 *
 * A busca aqui procura DENTRO da compra: digitar "coca" traz as transacoes que
 * levaram Coca, nao os itens soltos. Por isso EXISTS, e nao um JOIN — com JOIN
 * a mesma venda apareceria uma vez por item que casasse.
 */
function vendas_transacoes_filtro(array $f): array
{
    [$onde, $args] = vendas_filtro_sql($f);

    $busca = trim((string) ($f['busca'] ?? ''));
    if ($busca !== '') {
        $curinga = '%' . $busca . '%';
        $onde .= ' AND (v.codigo LIKE ? OR EXISTS (
                        SELECT 1 FROM venda_itens vi WHERE vi.venda_id = v.id
                           AND (vi.descricao LIKE ? OR vi.ean LIKE ? OR vi.codigo LIKE ?)))';
        array_push($args, $curinga, $curinga, $curinga, $curinga);
    }

    // Transacao e no bolo (nao por item), entao a categoria filtra pela compra
    // que LEVOU algo daquela categoria, nao pelos itens dela um a um.
    if ($categorias = vendas_categorias_do_filtro($f)) {
        $onde .= ' AND EXISTS (SELECT 1 FROM venda_itens vi WHERE vi.venda_id = v.id AND vi.categoria IN ('
               . implode(',', array_fill(0, count($categorias), '?')) . '))';
        array_push($args, ...$categorias);
    }
    return [$onde, $args];
}

/**
 * Quantas vendas e quanto somam, por dia, no recorte INTEIRO: o subtotal do dia
 * nao pode depender de onde a pagina cortou.
 *
 * @return array<string,array{n:int,total:float}> 'Y-m-d' => contagem e soma
 */
function vendas_transacoes_dias(array $f): array
{
    [$onde, $args] = vendas_transacoes_filtro($f);
    $r = [];
    foreach (q('SELECT DATE(v.data_hora) AS dia, COUNT(*) AS n, COALESCE(SUM(v.valor_pago), 0) AS total
                  FROM vendas v WHERE ' . $onde . ' GROUP BY DATE(v.data_hora) ORDER BY dia DESC', $args) as $l) {
        $r[(string) $l['dia']] = ['n' => (int) $l['n'], 'total' => (float) $l['total']];
    }
    return $r;
}

/**
 * Uma pagina de transacoes, da mais recente para a mais antiga ($f['por'] = 'valor' poe a maior antes).
 *
 * Ordem cronologica de proposito: esta tela responde "o que saiu agora ha
 * pouco", enquanto o resumo responde "o que vende mais".
 */
function vendas_transacoes(array $f, array $pag): array
{
    [$onde, $args] = vendas_transacoes_filtro($f);

    return q(
        'SELECT v.id, v.data_hora, v.forma_pagamento, v.bandeira, v.valor_pago,
                v.valor_total, v.codigo, COALESCE(p.nome, ?) AS pdv
           FROM vendas v
      LEFT JOIN loja_pdvs p ON p.id = v.pdv_id
          WHERE ' . $onde . '
       ORDER BY ' . (($f['por'] ?? '') === 'valor' ? 'v.valor_pago DESC, ' : '') . 'v.data_hora DESC, v.id DESC
          LIMIT ' . (int) $pag['limite'] . ' OFFSET ' . (int) $pag['offset'],
        array_merge(['sem PDV'], $args)
    );
}

/**
 * Os itens das transacoes da pagina, numa consulta so.
 *
 * @param int[] $ids
 * @return array<int,array> venda_id => itens
 */
function vendas_itens_das(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));

    return vendas_itens_por_venda(q(
        'SELECT vi.venda_id, vi.produto_id, vi.descricao, vi.categoria, vi.ean,
                vi.quantidade, vi.valor_total, vi.valor_unitario
           FROM venda_itens vi
           JOIN vendas v ON v.id = vi.venda_id
          WHERE vi.venda_id IN (' . $marcas . ') AND ' . conta_venda_sql('v.pdv_id') . '
       ORDER BY vi.venda_id, vi.valor_total DESC',
        $ids
    ));
}

/** Dobra a lista de itens por transacao. Funcao pura. */
function vendas_itens_por_venda(array $linhas): array
{
    $mapa = [];
    foreach ($linhas as $l) {
        $mapa[(int) $l['venda_id']][] = $l;
    }
    return $mapa;
}

/** PDVs que tem venda, para o filtro da tela. */
function vendas_pdvs(): array
{
    return q(
        'SELECT p.id, p.nome, COUNT(*) AS vendas
           FROM vendas v JOIN loja_pdvs p ON p.id = v.pdv_id
          WHERE p.ativo = 1 AND ' . conta_sql('p.conta_id') . '
       GROUP BY p.id, p.nome ORDER BY p.nome'
    );
}

/**
 * A mesma categoria escrita de outro jeito da a mesma chave: em 30/10/2026 o
 * TouchPay renomeou todas ("BEBIDAS 1" virou "BEBIDAS") e ha grafias com e sem
 * virgula, "E" e "GOLOSEIMAS". Funcao pura.
 */
function vendas_categoria_chave(string $nome): string
{
    $t = ' ' . str_replace('GOLOSEIMAS', 'GULOSEIMAS', normalizar_texto($nome)) . ' ';
    return trim((string) preg_replace(['/ 1 $/', '/ E (?=.)/', '/\s+/'], ' ', $t));
}

/**
 * Categorias com item vendido, para o filtro da tela: nome legivel => as grafias
 * dela no banco. Produto sem categoria fica fora da lista.
 *
 * @return array<string,string[]>
 */
function vendas_categorias(): array
{
    return vendas_categorias_juntar(array_column(q(
        "SELECT vi.categoria AS categoria, MAX(vi.venda_id) AS ultima
           FROM venda_itens vi
           JOIN vendas v ON v.id = vi.venda_id
          WHERE vi.categoria IS NOT NULL AND vi.categoria <> ''
            AND " . conta_venda_sql('v.pdv_id') . "
       GROUP BY vi.categoria ORDER BY ultima DESC"
    ), 'categoria'));
}

/** Funcao pura. @param string[] $grafias da usada por ultimo para a mais antiga: o nome e o de hoje */
function vendas_categorias_juntar(array $grafias): array
{
    $por_chave = [];
    foreach ($grafias as $g) {
        $por_chave[vendas_categoria_chave((string) $g)][] = (string) $g;
    }
    $r = [];
    foreach ($por_chave as $lista) {
        $r[nome_exibir((string) preg_replace('/ 1$/', '', $lista[0]))] = $lista;
    }
    ksort($r);
    return $r;
}

/** As grafias que o filtro de categoria procura; `categorias` ja vem pronta de vendas_filtros_da_url(). */
function vendas_categorias_do_filtro(array $f): array
{
    $uma = trim((string) ($f['categoria'] ?? ''));
    return $f['categorias'] ?? ($uma !== '' ? [$uma] : []);
}

/**
 * Atalhos de periodo. "Mes corrente" e o que da para comparar direto com o
 * painel do TouchPay, que abre sempre no mes.
 *
 * O quarto item e o rotulo curto, para quando os quatro periodos dividem a
 * largura da tela (o controle segmentado do dashboard): "Mês corrente" em
 * quatro colunas de celular quebra em duas linhas e desalinha a pilula.
 *
 * @return array<string,array{0:string,1:string,2:string,3:string}> rotulo, de, ate, rotulo curto
 */
function vendas_periodos(): array
{
    $hoje = date('Y-m-d');
    return [
        'mes'      => ['Mês corrente', date('Y-m-01'), $hoje, 'Mês'],
        'passado'  => ['Mês passado',  date('Y-m-01', strtotime('first day of last month')),
                                       date('Y-m-t', strtotime('last day of last month')), 'Anterior'],
        'dias30'   => ['30 dias',      date('Y-m-d', strtotime('-29 days')), $hoje, '30 dias'],
        'hoje'     => ['Hoje',         $hoje, $hoje, 'Hoje'],
    ];
}

/**
 * Os periodos das telas de venda, com chave propria: no dia 30, "Mês corrente"
 * e "30 dias" tem as mesmas datas, e comparar datas acendia os dois.
 *
 * @return array<string,array{0:string,1:string,2:string}> chave => rotulo, de, ate
 */
function vendas_periodos_tela(?string $hoje = null): array
{
    $hoje ??= date('Y-m-d');
    $d = new DateTimeImmutable($hoje);
    $ontem = $d->modify('-1 day')->format('Y-m-d');
    return [
        'hoje'    => ['Hoje', $hoje, $hoje],
        'ontem'   => ['Ontem', $ontem, $ontem],
        'semana'  => ['Semana', vendas_semana($hoje)[0], $hoje],
        'mes'     => ['Mês corrente', $d->format('Y-m-01'), $hoje],
        'passado' => ['Mês passado', $d->modify('first day of last month')->format('Y-m-d'), $d->modify('last day of last month')->format('Y-m-d')],
        'dias30'  => ['30 dias', $d->modify('-29 days')->format('Y-m-d'), $hoje],
    ];
}

/**
 * O trecho do passado contra o qual o periodo se compara, cortado no mesmo ponto
 * quando ele ainda corre. Hoje, semana e mes usam os trechos da capa, para os
 * dois lugares darem o mesmo %. Funcao pura.
 *
 * @param ?string $corte vendas_corte(): sem ele, periodo que inclui hoje nao tem base justa
 * @return ?array{0:string,1:string,2:string} de, ate e como se chama
 */
function vendas_comparar_com(string $chave, string $de, string $ate, ?string $corte, string $hoje): ?array
{
    $corre = $ate >= $hoje;
    if ($corre && $corte === null) {
        return null;
    }
    if ($corre && in_array($chave, ['hoje', 'semana', 'mes'], true)) {
        return [...vendas_trechos_anteriores($corte)[$chave],
            ['hoje' => 'ontem até ' . substr($corte, 11, 5), 'semana' => 'semana passada até este ponto', 'mes' => 'mês passado até este ponto'][$chave]];
    }
    $ini = new DateTimeImmutable($de);
    if ($chave === 'passado') {
        $antes = $ini->modify('first day of last month');
        return [$antes->format('Y-m-d 00:00:00'), $antes->format('Y-m-t 23:59:59'), mes_nome($antes->format('Y-m-d')) . ' inteiro'];
    }
    $dias = (int) $ini->diff(new DateTimeImmutable($ate))->days + 1;
    $fim  = (new DateTimeImmutable($ate))->modify("-$dias days")->format('Y-m-d');
    return [$ini->modify("-$dias days")->format('Y-m-d 00:00:00'), $fim . ' ' . ($corre ? substr($corte, 11) : '23:59:59'),
        $dias === 1 ? 'dia anterior' : 'os ' . $dias . ' dias anteriores' . ($corre ? ' até este ponto' : '')];
}

/** Vendas e faturamento entre dois instantes, com o PDV e a forma do filtro. @return array{n:int,total:float} */
function vendas_total_entre(string $de, string $ate, array $f): array
{
    [$onde, $args] = vendas_filtro_sql(['de' => substr($de, 0, 10), 'ate' => substr($ate, 0, 10)] + $f);
    $r = q1('SELECT COUNT(*) AS n, COALESCE(SUM(v.valor_pago), 0) AS total FROM vendas v WHERE ' . $onde . ' AND v.data_hora BETWEEN ? AND ?',
        array_merge($args, [$de, $ate]));
    return ['n' => (int) $r['n'], 'total' => (float) $r['total']];
}

/**
 * As barras da evolucao: por hora num dia so, por dia ate tres meses, por mes acima.
 *
 * @return array{unidade:string, barras:array<int,array{rotulo:string,nome:string,valor:float}>}
 */
function vendas_evolucao(array $f): array
{
    [$onde, $args] = vendas_filtro_sql($f);
    $dias = (int) (new DateTimeImmutable($f['de']))->diff(new DateTimeImmutable($f['ate']))->days + 1;
    $unidade = $dias === 1 ? 'hora' : ($dias <= 92 ? 'dia' : 'mês');
    $coluna = ['hora' => 'HOUR(v.data_hora)', 'dia' => 'DATE(v.data_hora)', 'mês' => "DATE_FORMAT(v.data_hora, '%Y-%m')"][$unidade];
    $por = array_map('floatval', array_column(q("SELECT $coluna AS k, SUM(v.valor_pago) AS total FROM vendas v WHERE $onde GROUP BY k", $args), 'total', 'k'));
    $barras = [];
    if ($unidade === 'hora') {
        $fim = $f['ate'] === date('Y-m-d') ? max((int) date('G'), ...array_keys($por ?: [0 => 0])) : 23;
        for ($h = $por ? min(6, min(array_keys($por))) : 6; $h <= $fim; $h++) {
            $barras[] = ['rotulo' => $h . 'h', 'nome' => 'das ' . $h . 'h às ' . ($h + 1) . 'h', 'valor' => $por[$h] ?? 0.0];
        }
    } elseif ($unidade === 'dia') {
        foreach (grafico_serie_diaria($por, $f['de'], $f['ate']) as $b) {
            $barras[] = ['rotulo' => date($dias > 31 ? 'd/m' : 'j', strtotime($b['data'])), 'nome' => mb_strtolower(dia_semana_longo($b['data'])) . ', ' . date('d/m', strtotime($b['data'])), 'valor' => $b['valor']];
        }
    } else {
        for ($m = new DateTimeImmutable(substr($f['de'], 0, 7) . '-01'); $m->format('Y-m-d') <= $f['ate']; $m = $m->modify('+1 month')) {
            $barras[] = ['rotulo' => $m->format('m/y'), 'nome' => mes_nome($m->format('Y-m-d')) . ' de ' . $m->format('Y'), 'valor' => $por[$m->format('Y-m')] ?? 0.0];
        }
    }
    return ['unidade' => $unidade, 'barras' => $barras];
}

/** Como a linha de um agrupamento se chama na tela. Funcao pura. */
function vendas_grupo_rotulo(string $agrupar, array $l, array $formas): string
{
    $g = (string) $l['grupo'];
    return match ($agrupar) {
        'produto' => nome_exibir((string) $l['descricao'] !== '' ? (string) $l['descricao'] : $g),
        'dia'     => ucfirst(dia_semana_longo($g)) . ', ' . date('d/m/Y', strtotime($g)),
        'mes'     => ucfirst(mes_nome($g . '-01')) . ' de ' . substr($g, 0, 4),
        'hora'    => 'Das ' . $g . 'h às ' . ((int) $g + 1) . 'h',
        'semana'  => ['', 'Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'][(int) $g] ?? $g,
        'forma'   => (string) ($formas[$g] ?? $g),
        default   => nome_exibir($g),
    };
}

/**
 * O rotulo da taxa de uma forma de pagamento no periodo. Funcao pura.
 *
 * Uma taxa so: "taxa 2,92%". Periodo que atravessou uma troca (ou PDVs com
 * taxas diferentes): "taxa 2,92% a 4,99% (media 3,40%)".
 */
function vendas_taxa_texto(array $pf): string
{
    $fmt = static fn (float $v): string => number_format($v, 2, ',', '.') . '%';
    if (!isset($pf['taxa_pct'])) {
        return '';
    }
    $min = (float) $pf['taxa_min'];
    $max = (float) $pf['taxa_max'];
    if (abs($max - $min) < 0.005) {
        return 'taxa ' . $fmt($min);
    }
    return 'taxa ' . $fmt($min) . ' a ' . $fmt($max) . ' (média ' . $fmt((float) $pf['taxa_pct']) . ')';
}
