<?php
declare(strict_types=1);

/**
 * Espelho do TouchPay: preco de venda e estoque atual de cada ponto de venda.
 *
 * O n8n faz o trabalho (login, planograma, inventario paginado) e devolve um
 * POST por PDV em /api/loja/callback. Aqui a gente so troca as linhas daquele
 * PDV numa transacao e amarra cada item ao produto do Mercadinho pelo EAN.
 *
 * As credenciais do TouchPay ficam no config.php, que nao vai para o git —
 * o workflow do n8n as recebe no corpo, igual ao token do fluxo da NFC-e.
 */

/**
 * A validade do jeito que o TouchPay manda, virada em DATE. Funcao pura.
 *
 * De la vem "2027-02-14T00:00:00Z"; aqui interessa so o dia. Hora e fuso
 * nao existem em validade — o produto nao vence as 21h de ontem porque o
 * servidor deles fala UTC.
 *
 * Qualquer coisa que nao seja uma data reconhecivel vira null, inclusive
 * string vazia: no espelho, null quer dizer "nao tem validade cadastrada",
 * que e o caso da maioria dos itens da loja.
 */
function loja_validade($v): ?string
{
    $texto = trim((string) ($v ?? ''));
    if ($texto === '') {
        return null;
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $m)) {
        return null;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[1] . '-' . $m[2] . '-' . $m[3] : null;
}

/**
 * Como a validade se apresenta numa lista. Funcao pura.
 *
 * Data crua nao diz nada de pe no corredor: "12/10/2026" obriga a fazer a
 * conta de cabeca. O que interessa e quanto falta, e so quando falta pouco.
 *
 * O estado "suspeita" existe por causa de um achado real no inventario
 * deles: um item com validade em 5027, de alguem que digitou 5 no lugar de
 * 2. Mostrar isso como "vence em 3001 anos" seria esconder um erro de
 * digitacao atras de uma conta correta.
 *
 * @return array{texto:string, classe:string, dias:?int}
 */
function validade_estado(?string $data, ?string $hoje = null): array
{
    if (!$data) {
        return ['texto' => '', 'classe' => '', 'dias' => null];
    }
    $ts = strtotime($data);
    $ref = strtotime($hoje ?? date('Y-m-d'));
    if ($ts === false || $ref === false) {
        return ['texto' => '', 'classe' => '', 'dias' => null];
    }

    $dias = (int) floor(($ts - $ref) / 86400);
    $br   = date('d/m/Y', $ts);

    if ($dias > 3650) {
        return ['texto' => 'validade ' . $br . '?', 'classe' => 'suspeita', 'dias' => $dias];
    }
    if ($dias < 0) {
        return ['texto' => 'venceu ' . $br, 'classe' => 'vencido', 'dias' => $dias];
    }
    if ($dias === 0) {
        return ['texto' => 'vence hoje', 'classe' => 'vencendo', 'dias' => 0];
    }
    if ($dias <= 30) {
        return ['texto' => 'vence em ' . $dias . ($dias === 1 ? ' dia' : ' dias'), 'classe' => 'vencendo', 'dias' => $dias];
    }
    return ['texto' => 'validade ' . $br, 'classe' => '', 'dias' => $dias];
}

/**
 * A lista ordenada por vencimento, cortada em faixas. Funcao pura.
 *
 * A pergunta de quem abre esta ordem nao e "qual a proxima data", e "o que
 * eu tiro da prateleira esta semana, o que fica de olho no mes, e o que da
 * para esquecer por ora". Uma lista corrida de datas obriga a achar sozinho
 * onde uma coisa vira a outra; as faixas ja dizem.
 *
 * Os cortes seguem o jeito que se fala — dias, semanas, meses — e o de 7
 * dias e o mesmo de uma reposicao semanal: o que vence antes da proxima
 * visita ao container tem de sair nesta.
 *
 * A data absurda (o 5027 do inventario deles) vai para uma faixa propria no
 * fim. Misturada em "mais adiante", sumiria; e ela nao e prazo, e erro de
 * digitacao esperando alguem corrigir.
 *
 * @param array $itens linhas de loja_listar(), ja em ordem de validade
 * @return array<int, array{chave:string, rotulo:string, classe:string, itens:array}>
 */
function loja_faixas_validade(array $itens, ?string $hoje = null): array
{
    $faixas = [
        'vencido'   => ['Já venceram', 'vencido'],
        'semana'    => ['Vencem em até 7 dias', 'vencendo'],
        'mes'       => ['Vencem em até 30 dias', 'vencendo'],
        'trimestre' => ['Vencem em até 3 meses', ''],
        'depois'    => ['Vencem depois de 3 meses', ''],
        'suspeita'  => ['Data suspeita — confira o ano', 'suspeita'],
    ];
    $grupos = [];
    foreach ($itens as $l) {
        $dias = validade_estado($l['validade'] ?? null, $hoje)['dias'];
        if ($dias === null) {
            continue;
        }
        if ($dias < 0) {
            $chave = 'vencido';
        } elseif ($dias <= 7) {
            $chave = 'semana';
        } elseif ($dias <= 30) {
            $chave = 'mes';
        } elseif ($dias <= 90) {
            $chave = 'trimestre';
        } elseif ($dias <= 3650) {
            $chave = 'depois';
        } else {
            $chave = 'suspeita';
        }
        $grupos[$chave][] = $l;
    }

    $saida = [];
    foreach ($faixas as $chave => [$rotulo, $classe]) {
        if (!empty($grupos[$chave])) {
            $saida[] = ['chave' => $chave, 'rotulo' => $rotulo, 'classe' => $classe, 'itens' => $grupos[$chave]];
        }
    }
    return $saida;
}

// ---------------------------------------------------------------------
// Coleta local — o que antes era o workflow do n8n
// ---------------------------------------------------------------------
//
// O espelho nasceu passando pelo n8n porque parecia raspagem pesada. Depois
// ficou claro que nao e: sao duas requisicoes por ponto de venda, e o
// TouchPay entrega o inventario inteiro (1211 itens no PDV maior) numa so.
// Fazendo aqui, some a viagem de ida e volta, some o webhook, some a
// credencial viajando no corpo, e o codigo passa a ter UMA versao — o JSON
// do workflow ja tinha ficado atrasado em relacao ao JS que o gera, e foi
// dessa defasagem que nasceu o bug da data do inventario.
//
// O contrato do callback fica igual. Estas funcoes montam o MESMO payload
// que o n8n postava, e quem grava continua sendo loja_processar_callback():
// a parte testada nao muda de forma.

/**
 * Os precos do planograma, indexados de duas formas. Funcao pura.
 *
 * Por productId e a via boa. Por codigo sem o "OM" e a segunda via: o
 * planograma nao traz EAN, entao quando o id nao casa o codigo limpo salva.
 *
 * @return array{por_id:array<int,array>, por_codigo:array<string,array>}
 */
function loja_precos_do_planograma(array $entradas): array
{
    $por_id = [];
    $por_codigo = [];

    foreach ($entradas as $linha) {
        $dados = [
            'preco'      => $linha['price'] ?? null,
            'minimo'     => $linha['minimumQuantity'] ?? null,
            'capacidade' => $linha['capacity'] ?? null,
            'necessaria' => $linha['quantityToSupply'] ?? null,
            'imagem'     => $linha['productImageUrl'] ?? null,
        ];
        $id = (int) ($linha['productId'] ?? 0);
        if ($id > 0) {
            $por_id[$id] = $dados;
        }
        $codigo = pg_codigo_limpo($linha['productCode'] ?? '');
        if ($codigo !== '') {
            $por_codigo[$codigo] = $dados;
        }
    }

    return ['por_id' => $por_id, 'por_codigo' => $por_codigo];
}

/**
 * Uma linha do espelho, a partir do item de inventario. Funcao pura.
 *
 * O EAN bom e o productBarCode; faltando ele, o proprio codigo sem "OM"
 * costuma SER o codigo de barras — mas so quando tem cara de um, senao o
 * codigo interno da balanca entraria no lugar do EAN e casaria produto
 * errado com o catalogo.
 *
 * Sem planograma nao ha preco de venda, e `preco` fica null: gravar zero
 * diria que o produto sai de graca.
 */
function loja_linha_do_inventario(array $item, ?array $dados): array
{
    $codigo = pg_codigo_limpo($item['productCode'] ?? '');
    $bruto  = trim((string) ($item['productBarCode'] ?? ''));
    $ean    = $bruto !== '' ? $bruto : (eh_codigo_barras($codigo) ? $codigo : '');

    return [
        'produto_id_externo' => $item['productId'] ?? null,
        'ean'                => $ean,
        'codigo'             => $codigo,
        'descricao'          => trim((string) ($item['productDescription'] ?? '')),
        'categoria'          => trim((string) ($item['productCategoryName'] ?? '')),
        'preco'              => $dados !== null ? ($dados['preco'] ?? null) : null,
        'estoque'            => $item['quantity'] ?? 0,
        'reservado'          => $item['reservedQuantity'] ?? 0,
        'custo_medio'        => $item['averageCost'] ?? 0,
        'unidade'            => $item['productConversionUnitName'] ?? null,
        'minimo'             => $dados !== null ? ($dados['minimo'] ?? null) : null,
        'capacidade'         => $dados !== null ? ($dados['capacidade'] ?? null) : null,
        'necessaria'         => $dados !== null ? ($dados['necessaria'] ?? null) : null,
        'imagem'             => $dados !== null ? ($dados['imagem'] ?? null) : null,
        'validade'           => $item['productExpirationDate'] ?? null,
    ];
}

/**
 * O payload de um ponto de venda — o mesmo que o n8n postava. Funcao pura.
 *
 * `lote`/`lotes` continuam existindo porque a tela desenha a barra de
 * progresso com eles: aqui um lote e um PDV, igual a antes.
 */
function loja_montar_payload(array $pdv, array $entradas, array $inventario,
                             int $lote, int $lotes): array
{
    $precos = loja_precos_do_planograma($entradas);

    $linhas = [];
    $sem_preco = 0;
    $sem_ean = 0;

    foreach ($inventario as $item) {
        $id     = (int) ($item['productId'] ?? 0);
        $codigo = pg_codigo_limpo($item['productCode'] ?? '');

        $dados = $precos['por_id'][$id] ?? $precos['por_codigo'][$codigo] ?? null;
        if ($dados === null) {
            $sem_preco++;
        }

        $linha = loja_linha_do_inventario($item, $dados);
        if ($linha['ean'] === '') {
            $sem_ean++;
        }
        $linhas[] = $linha;
    }

    return [
        'status' => 'ok',
        'fonte'  => 'touchpay',
        'lote'   => $lote,
        'lotes'  => $lotes,
        'pos'    => [
            'id'            => (int) ($pdv['id'] ?? 0),
            'nome'          => $pdv['localName'] ?? $pdv['localCustomerName'] ?? ('PDV ' . ($pdv['id'] ?? '?')),
            'tipo'          => $pdv['posType'] ?? null,
            'inventario_id' => (int) ($pdv['inventoryId'] ?? $pdv['id'] ?? 0),
            'planograma_id' => ((int) ($pdv['currentPlanogramId'] ?? 0)) ?: null,
        ],
        'consultado_em' => gmdate('Y-m-d\TH:i:s') . '.000Z',
        'sem_preco'     => $sem_preco,
        'sem_ean'       => $sem_ean,
        'itens'         => $linhas,
    ];
}

/**
 * Colhe preco e estoque de cada PDV e grava, sem passar pelo n8n.
 *
 * Roda do comeco ao fim na mesma execucao — nada de disparar e esperar
 * callback. Quem chama e o cron (CLI, sem teto de tempo) ou o botao da tela,
 * e a barra de progresso continua sendo alimentada por sync_avancar() de
 * dentro de loja_processar_callback(), um PDV por vez.
 *
 * Um PDV que falhe nao derruba os outros: o espelho de cada ponto de venda e
 * independente, e meia loja atualizada e melhor do que nenhuma.
 */
function loja_sincronizar_local(array $pos_ids = [], ?int $teto_segundos = null): array
{
    if (!conta_pode_touchpay()) {
        return ['ok' => false, 'erro' => conta_aviso_sem_touchpay()];
    }

    sync_iniciar('loja');

    try {
        $pdvs = tp_pdvs();
    } catch (TouchPayErro $e) {
        sync_avancar('loja', 0, 0, 0, $e->getMessage());
        return ['ok' => false, 'erro' => $e->getMessage()];
    }

    $filtro = array_values(array_filter(array_map('intval', $pos_ids)));
    if ($filtro) {
        $pdvs = array_values(array_filter(
            $pdvs,
            static fn (array $p): bool => in_array((int) ($p['id'] ?? 0), $filtro, true)
        ));
    }
    if (!$pdvs) {
        $erro = 'O TouchPay nao devolveu nenhum ponto de venda.';
        sync_avancar('loja', 0, 0, 0, $erro);
        return ['ok' => false, 'erro' => $erro];
    }

    $lotes  = count($pdvs);
    $itens  = 0;
    $falhas = [];

    // Mesmo cuidado do fluxo de vendas: no cron nao ha teto, na web ha 30s.
    // Cada PDV e uma transacao fechada em si, entao parar entre um e outro
    // deixa o espelho consistente — o PDV que faltou sai na proxima passada.
    $teto = $teto_segundos ?? (PHP_SAPI === 'cli' ? 0 : 20);
    $comecou = microtime(true);
    $parcial = false;

    foreach ($pdvs as $i => $pdv) {
        $lote = $i + 1;
        if ($teto > 0 && $i > 0 && (microtime(true) - $comecou) >= $teto) {
            $parcial = true;
            break;
        }
        try {
            $plano = (int) ($pdv['currentPlanogramId'] ?? 0);
            $entradas = $plano > 0 ? tp_planograma_tudo($plano) : [];
            $inventario = tp_inventario_tudo((int) ($pdv['inventoryId'] ?? $pdv['id'] ?? 0));

            $r = loja_processar_callback(loja_montar_payload($pdv, $entradas, $inventario, $lote, $lotes));
            if (!($r['ok'] ?? false)) {
                $falhas[] = ($pdv['localName'] ?? $pdv['id']) . ': ' . ($r['mensagem'] ?? 'sem detalhe');
                continue;
            }
            $itens += (int) ($r['itens'] ?? 0);
        } catch (Throwable $e) {
            // O PDV que caiu vira uma linha de erro no estado do sync, e o
            // laco segue: espelho e por ponto de venda, e um container fora
            // do ar nao pode levar os outros junto.
            $falhas[] = ($pdv['localName'] ?? $pdv['id']) . ': ' . $e->getMessage();
            sync_avancar('loja', $lote, $lotes, $itens, mb_substr($e->getMessage(), 0, 200));
        }
    }

    if ($falhas && $itens === 0) {
        return ['ok' => false, 'erro' => implode(' · ', $falhas)];
    }
    return [
        'ok'      => true,
        'itens'   => $itens,
        'pdvs'    => $lotes,
        'erro'    => $falhas ? implode(' · ', $falhas) : null,
        'desde'   => null,
        'ate'     => null,
        // Faltou ponto de venda: quem chamou volta e termina.
        'parcial' => $parcial,
    ];
}

/** Dispara a sincronizacao no n8n. Fire-and-forget, como o fluxo da nota. */
function loja_disparar_sync(array $pos_ids = []): array
{
    $webhook = (string) cfg('n8n_webhook_touchpay');
    $email   = (string) cfg('touchpay_email');
    $senha   = (string) cfg('touchpay_senha');

    if ($webhook === '') {
        return ['ok' => false, 'erro' => 'n8n_webhook_touchpay nao configurado'];
    }
    if ($email === '' || $senha === '') {
        return ['ok' => false, 'erro' => 'touchpay_email/touchpay_senha nao configurados'];
    }

    $payload = json_encode([
        'callback_url' => url('/api/loja/callback'),
        'token'        => (string) cfg('n8n_token'),
        'email'        => $email,
        'senha'        => $senha,
        'pos_ids'      => array_values(array_map('intval', $pos_ids)),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    sync_iniciar('loja');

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

    // Timeout nao e falha: o n8n ja recebeu e segue raspando sozinho.
    if ($errno === CURLE_OPERATION_TIMEDOUT) {
        return ['ok' => true, 'erro' => null];
    }
    if ($errno !== 0) {
        return ['ok' => false, 'erro' => 'Falha ao chamar o n8n: ' . curl_strerror($errno)];
    }
    if ($http >= 400) {
        return ['ok' => false, 'erro' => 'n8n respondeu HTTP ' . $http . ' ' . mb_substr((string) $resp, 0, 200)];
    }
    return ['ok' => true, 'erro' => null];
}

/**
 * Normaliza o corpo do callback. Aceita o payload aninhado que o n8n manda e
 * tambem um corpo embrulhado em "body", pelo mesmo motivo do fluxo da NFC-e.
 *
 * @return array{token:string, status:string, erro:string, pos:array, itens:array}
 */
function loja_callback_normalizar(array $p): array
{
    if (isset($p['body']) && is_array($p['body'])) {
        $p = $p['body'];
    }

    $itens = [];
    foreach (['itens', 'items', 'dados'] as $chave) {
        if (!empty($p[$chave]) && is_array($p[$chave])) {
            $itens = array_values(array_filter($p[$chave], 'is_array'));
            break;
        }
    }

    return [
        'token'  => (string) ($p['token'] ?? ''),
        'status' => (string) ($p['status'] ?? 'ok'),
        'erro'   => (string) ($p['erro'] ?? ''),
        'pos'    => is_array($p['pos'] ?? null) ? $p['pos'] : [],
        // Um POST por ponto de venda; o fluxo diz qual e de quantos.
        'lote'   => (int) ($p['lote'] ?? 0),
        'lotes'  => (int) ($p['lotes'] ?? 0),
        'itens'  => $itens,
    ];
}

/**
 * Acha (ou cria) o PDV espelhado.
 *
 * $marcar_sync so vale para quem acabou de trazer preco e estoque: o fluxo de
 * vendas tambem passa por aqui e nao pode dizer que o espelho foi atualizado.
 * Pelo mesmo motivo nome e tipo so sobrescrevem quando vem preenchidos — a
 * venda manda o nome do PDV mas nao manda o tipo, e nao manda planograma nem
 * inventario. COALESCE em todos: quem nao sabe nao apaga o que outro soube.
 */
function loja_pdv_resolver(array $pos, bool $marcar_sync = true): ?int
{
    $externo = (int) ($pos['id'] ?? 0);
    if ($externo <= 0) {
        return null;
    }
    $nome = trim((string) ($pos['nome'] ?? '')) ?: ('PDV ' . $externo);
    $tipo = mb_substr((string) ($pos['tipo'] ?? ''), 0, 40) ?: null;
    // A tela de repor escreve no planograma que estiver valendo; sem guardar
    // qual e, ela teria de perguntar ao TouchPay a cada bipe.
    $plano = ((int) ($pos['planograma_id'] ?? 0)) ?: null;
    $inv   = ((int) ($pos['inventario_id'] ?? 0)) ?: null;

    $linha = q1(
        'SELECT id, unificado_para' . (conta_separada() ? ', conta_id' : '') . '
           FROM loja_pdvs WHERE fonte = ? AND externo_id = ?',
        ['touchpay', $externo]
    );
    // O mesmo PDV do TouchPay em duas contas do app (dois logins da mesma
    // empresa) nao cabe: a loja e de uma conta so. Para em vez de passar o
    // PDV, e as vendas dele, de uma loja para a outra.
    if ($linha && conta_separada() && (int) ($linha['conta_id'] ?? 0) !== (int) conta_atual()) {
        if ($linha['conta_id'] !== null) {
            throw new RuntimeException('O ponto de venda "' . $nome . '" já pertence a outra conta do app. '
                . 'Quem usa a mesma empresa no TouchPay deve conectar com o mesmo login.');
        }
        exec_sql('UPDATE loja_pdvs SET conta_id = ? WHERE id = ?', [conta_atual(), $linha['id']]);
    }
    if ($linha) {
        $unificado = (int) ($linha['unificado_para'] ?? 0);
        if ($unificado > 0) {
            // Lapide: o que o TouchPay manda neste id pertence ao PDV que
            // ficou. O NOME nao vem junto — seria o nome antigo desfazendo a
            // unificacao a cada sync.
            if ($marcar_sync) {
                exec_sql('UPDATE loja_pdvs SET atualizado_em = NOW() WHERE id = ?', [$unificado]);
            }
            return $unificado;
        }
        exec_sql(
            'UPDATE loja_pdvs SET nome = ?, tipo = COALESCE(?, tipo),'
            . ' planograma_id = COALESCE(?, planograma_id),'
            . ' inventario_id = COALESCE(?, inventario_id)'
            . ($marcar_sync ? ', atualizado_em = NOW()' : '') . ' WHERE id = ?',
            [mb_substr($nome, 0, 120), $tipo, $plano, $inv, $linha['id']]
        );
        return (int) $linha['id'];
    }

    return (int) inserir('loja_pdvs', [
        'fonte'         => 'touchpay',
        'externo_id'    => $externo,
        'nome'          => mb_substr($nome, 0, 120),
        'tipo'          => $tipo,
        'planograma_id' => $plano,
        'inventario_id' => $inv,
        // PDV que aparece primeiro numa venda entra sem data de espelho: ele
        // ainda nao tem preco nem estoque nossos.
        'atualizado_em' => $marcar_sync ? date('Y-m-d H:i:s') : null,
    // A conta que esta sincronizando agora.
    ] + conta_colunas(conta_atual()));
}

/**
 * Grava o lote de um ponto de venda.
 *
 * As linhas do PDV sao trocadas por inteiro: o TouchPay manda o inventario
 * completo, entao apagar e regravar deixa o espelho igual a origem sem
 * precisar adivinhar o que saiu do planograma.
 *
 * @return array{ok:bool, itens:int, mensagem:string}
 */
function loja_processar_callback(array $p): array
{
    if (($p['status'] ?? 'ok') === 'erro') {
        sync_avancar('loja', (int) $p['lote'], (int) $p['lotes'], 0, mb_substr((string) $p['erro'], 0, 200));
        return ['ok' => true, 'itens' => 0, 'mensagem' => 'erro do n8n: ' . mb_substr((string) $p['erro'], 0, 300)];
    }

    $pos = $p['pos'];
    if (!$pos || (int) ($pos['id'] ?? 0) <= 0) {
        return ['ok' => false, 'itens' => 0, 'mensagem' => 'payload sem o ponto de venda'];
    }
    if (!$p['itens']) {
        return ['ok' => false, 'itens' => 0, 'mensagem' => 'payload sem itens'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdv_id = loja_pdv_resolver($pos);
        if ($pdv_id === null) {
            throw new RuntimeException('nao consegui resolver o ponto de venda');
        }

        exec_sql('DELETE FROM loja_itens WHERE pdv_id = ?', [$pdv_id]);

        // Um SELECT so para amarrar tudo por EAN, em vez de uma consulta por
        // item: sao mais de mil linhas por PDV e o servidor corta em 30s.
        $eans = [];
        foreach ($p['itens'] as $it) {
            $ean = ean_normalizado($it['ean'] ?? null);
            if ($ean !== null) {
                $eans[$ean] = true;
            }
        }
        $porEan = [];
        if ($eans) {
            $lista = array_keys($eans);
            $marcas = implode(',', array_fill(0, count($lista), '?'));
            foreach (q('SELECT id, ean FROM produtos WHERE ean IN (' . $marcas . ')', $lista) as $linha) {
                $porEan[(string) $linha['ean']] = (int) $linha['id'];
            }
        }

        $agora = date('Y-m-d H:i:s');
        $vinculados = 0;

        // Sao mais de mil linhas por PDV e a hospedagem corta em 30s: inserir
        // uma a uma nao cabe. Vai em blocos, um INSERT com varias linhas.
        $colunas = [
            'pdv_id', 'produto_id', 'externo_produto_id', 'ean', 'codigo', 'descricao',
            'categoria', 'preco_venda', 'estoque', 'reservado', 'custo_medio',
            'minimo', 'capacidade', 'necessaria', 'unidade', 'imagem', 'validade', 'atualizado_em',
        ];
        $linhas = [];

        foreach ($p['itens'] as $it) {
            if (!is_array($it)) {
                continue;
            }
            $ean = ean_normalizado($it['ean'] ?? null);
            $produto_id = $ean !== null && isset($porEan[$ean]) ? $porEan[$ean] : null;
            if ($produto_id !== null) {
                $vinculados++;
            }

            $preco = $it['preco'] ?? null;

            $linhas[] = [
                $pdv_id,
                $produto_id,
                (int) ($it['produto_id_externo'] ?? 0) ?: null,
                $ean,
                mb_substr(trim((string) ($it['codigo'] ?? '')), 0, 60) ?: null,
                mb_substr(decodificar_html((string) ($it['descricao'] ?? '')), 0, 255),
                mb_substr(trim((string) ($it['categoria'] ?? '')), 0, 120) ?: null,
                // Sem planograma o produto fica sem preco de venda; guardar
                // NULL e mais honesto do que gravar zero.
                $preco === null || $preco === '' ? null : num_br($preco),
                num_br($it['estoque'] ?? 0),
                num_br($it['reservado'] ?? 0),
                num_br($it['custo_medio'] ?? 0),
                isset($it['minimo']) && $it['minimo'] !== null ? num_br($it['minimo']) : null,
                isset($it['capacidade']) && $it['capacidade'] !== null ? num_br($it['capacidade']) : null,
                isset($it['necessaria']) ? num_br($it['necessaria']) : null,
                mb_substr(trim((string) ($it['unidade'] ?? '')), 0, 10) ?: null,
                mb_substr(trim((string) ($it['imagem'] ?? '')), 0, 500) ?: null,
                loja_validade($it['validade'] ?? null),
                $agora,
            ];
        }

        $gravados = inserir_em_blocos('loja_itens', $colunas, $linhas);

        exec_sql('UPDATE loja_pdvs SET atualizado_em = ? WHERE id = ?', [$agora, $pdv_id]);

        $pdo->commit();
        sync_avancar('loja', (int) $p['lote'], (int) $p['lotes'], $gravados);
        return [
            'ok'         => true,
            'itens'      => $gravados,
            'vinculados' => $vinculados,
            'mensagem'   => 'gravado',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        sync_avancar('loja', (int) $p['lote'], (int) $p['lotes'], 0, $e->getMessage());
        return ['ok' => false, 'itens' => 0, 'mensagem' => $e->getMessage()];
    }
}

/**
 * O que a loja cobra e quanto tem em estoque, por PDV.
 * Busca pelo EAN e, como reserva, pelo produto ja vinculado.
 */
function loja_por_ean(?string $ean_bruto, ?int $produto_id = null): array
{
    $ean = ean_normalizado($ean_bruto);
    if ($ean === null && $produto_id === null) {
        return [];
    }

    $onde = [];
    $args = [];
    if ($ean !== null) {
        $onde[] = 'li.ean = ?';
        $args[] = $ean;
    }
    if ($produto_id !== null) {
        $onde[] = 'li.produto_id = ?';
        $args[] = $produto_id;
    }

    return q(
        'SELECT li.preco_venda, li.estoque, li.reservado, li.custo_medio, li.descricao,
                li.unidade, li.atualizado_em, li.pdv_id, li.externo_produto_id, li.ean, li.codigo,
                li.minimo, li.categoria, li.imagem, li.validade,
                p.nome AS pdv, p.externo_id AS pdv_externo
           FROM loja_itens li
           JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE p.ativo = 1 AND ' . conta_sql('p.conta_id') . ' AND (' . implode(' OR ', $onde) . ')
       ORDER BY p.nome',
        $args
    );
}

/**
 * Preco e estoque de varios produtos de uma vez, somando os pontos de venda.
 *
 * Uma consulta so para a lista inteira: uma por produto derrubaria a pagina
 * de produtos, que mostra ate 300 linhas.
 *
 * @param int[] $produto_ids
 * @return array<int, array{estoque:float, preco:?float, pdvs:int}>
 */
function loja_por_produtos(array $produto_ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $produto_ids))));
    if (!$ids) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));

    $linhas = q(
        'SELECT li.produto_id,
                SUM(li.estoque)     AS estoque,
                MAX(li.preco_venda) AS preco,
                COUNT(*)            AS pdvs
           FROM loja_itens li
           JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE p.ativo = 1 AND ' . conta_sql('p.conta_id') . ' AND li.produto_id IN (' . $marcas . ')
       GROUP BY produto_id',
        $ids
    );

    $mapa = [];
    foreach ($linhas as $l) {
        $mapa[(int) $l['produto_id']] = [
            'estoque' => (float) $l['estoque'],
            'preco'   => $l['preco'] === null ? null : (float) $l['preco'],
            'pdvs'    => (int) $l['pdvs'],
        ];
    }
    return $mapa;
}

/**
 * Catalogo da loja: tudo que o TouchPay mandou, com filtro e ordem.
 *
 * @param string $ordem  nome | preco | preco_desc | estoque | estoque_desc | categoria | validade
 */
function loja_listar(
    string $busca = '',
    int $pdv_id = 0,
    string $ordem = 'nome',
    string $estoque = '',
    int $limite = 400
): array {
    // PDV desligado sai do app inteiro; o sync continua trazendo os dados.
    $onde = ['p.ativo = 1', conta_sql('p.conta_id')];
    $args = [];

    if ($busca !== '') {
        // O codigo de barras vale por um pedaco: "3155" acha 7891000315507.
        $onde[] = '(li.descricao LIKE ? OR li.ean LIKE ? OR li.codigo LIKE ? OR li.categoria LIKE ?)';
        $args[] = '%' . $busca . '%';
        $args[] = '%' . $busca . '%';
        $args[] = '%' . $busca . '%';
        $args[] = '%' . $busca . '%';
    }
    if ($pdv_id > 0) {
        $onde[] = 'li.pdv_id = ?';
        $args[] = $pdv_id;
    }
    // Tres estados: tudo, so o que tem estoque, so o que zerou. O "sem
    // estoque" e a lista de reposicao — por isso ele existe.
    if ($estoque === 'com') {
        $onde[] = 'li.estoque > 0';
    } elseif ($estoque === 'sem') {
        $onde[] = 'li.estoque <= 0';
    } elseif ($estoque === 'baixo') {
        // No minimo do TouchPay ou abaixo dele, e com venda na ultima semana:
        // sem o giro, a lista encheria de item parado. O zerado fica de fora
        // porque zero aqui nao quer dizer que acabou (vende-se item com zero).
        $onde[] = 'li.estoque > 0 AND li.estoque <= li.minimo
                   AND (li.pdv_id, li.externo_produto_id) IN (
                       SELECT v.pdv_id, vi.externo_produto_id
                         FROM venda_itens vi JOIN vendas v ON v.id = vi.venda_id
                        WHERE v.data_hora >= ? AND (v.resultado = ? OR v.resultado IS NULL))';
        $args[] = date('Y-m-d 00:00:00', strtotime('-7 days'));
        $args[] = 'Ok';
    }
    // Ordenar por vencimento so tem sentido entre quem tem vencimento. A
    // maioria da loja nao tem validade cadastrada, e mil linhas sem data no
    // fim da lista empurrariam o limite de 400 para cima do que interessa.
    if ($ordem === 'validade') {
        $onde[] = 'li.validade IS NOT NULL';
    }

    // Lista fixa: nada aqui pode vir do usuario direto para dentro do SQL.
    $ordens = [
        'nome'         => 'li.descricao ASC',
        'preco'        => 'li.preco_venda IS NULL, li.preco_venda ASC',
        'preco_desc'   => 'li.preco_venda IS NULL, li.preco_venda DESC',
        'estoque'      => 'li.estoque ASC, li.descricao ASC',
        'estoque_desc' => 'li.estoque DESC, li.descricao ASC',
        'categoria'    => 'li.categoria ASC, li.descricao ASC',
        'validade'     => 'li.validade ASC, li.descricao ASC',
    ];
    $por = $ordens[$ordem] ?? $ordens['nome'];

    return q(
        'SELECT li.id, li.produto_id, li.externo_produto_id, li.ean, li.codigo, li.descricao, li.categoria,
                li.preco_venda, li.estoque, li.reservado, li.custo_medio, li.unidade,
                li.imagem, li.validade, li.atualizado_em,
                p.id AS pdv_id, p.nome AS pdv
           FROM loja_itens li
           JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE ' . implode(' AND ', $onde) . '
       ORDER BY ' . $por . '
          LIMIT ' . (int) $limite,
        $args
    );
}

/**
 * Totais do catalogo da loja, com os mesmos filtros da listagem.
 *
 * A ordem entra so pelo filtro que ela carrega: por validade, a lista mostra
 * so quem tem validade, e os numeros de cima tem de contar a mesma coisa.
 */
function loja_totais(string $busca = '', int $pdv_id = 0, string $estoque = '', string $ordem = 'nome'): array
{
    $todos = loja_listar($busca, $pdv_id, $ordem === 'validade' ? 'validade' : 'nome', $estoque, 100000);
    $valor = 0.0;
    $comEstoque = 0;
    foreach ($todos as $l) {
        if ((float) $l['estoque'] > 0) {
            $comEstoque++;
            $valor += (float) $l['estoque'] * (float) ($l['preco_venda'] ?? 0);
        }
    }
    return [
        'itens'        => count($todos),
        'com_estoque'  => $comEstoque,
        'sem_estoque'  => count($todos) - $comEstoque,
        'valor_venda'  => $valor,
    ];
}

/** Resumo para a tela inicial: quantos PDVs, itens e quando foi a ultima carga. */
function loja_resumo(): array
{
    $pdvs = q(
        'SELECT p.id, p.nome, p.atualizado_em, COUNT(li.id) AS itens,
                SUM(CASE WHEN li.produto_id IS NOT NULL THEN 1 ELSE 0 END) AS vinculados
           FROM loja_pdvs p
      LEFT JOIN loja_itens li ON li.pdv_id = p.id
          WHERE p.ativo = 1 AND p.unificado_para IS NULL AND ' . conta_sql('p.conta_id') . '
       GROUP BY p.id, p.nome, p.atualizado_em
       ORDER BY p.nome'
    );
    return $pdvs;
}

/**
 * Todos os PDVs de verdade, ligados ou nao. So a tela de configuracao usa
 * isto. PDV ja unificado nao entra: ele virou outro.
 *
 * Traz tambem quantas vendas cada um tem e quando foi o ultimo sync — e com
 * esses dois numeros que se decide qual sobrevive numa unificacao.
 */
function loja_pdvs_todos(): array
{
    return q(
        'SELECT p.id, p.nome, p.ativo, p.externo_id, p.atualizado_em, p.inauguracao,
                (SELECT COUNT(*) FROM loja_itens li WHERE li.pdv_id = p.id) AS itens,
                (SELECT COUNT(*) FROM vendas v WHERE v.pdv_id = p.id) AS vendas
           FROM loja_pdvs p
          WHERE p.unificado_para IS NULL AND ' . conta_sql('p.conta_id') . '
       ORDER BY p.nome'
    );
}

/** As unificacoes ja feitas, para a tela poder contar o que aconteceu. */
function loja_pdvs_unificados(): array
{
    return q(
        'SELECT p.id, p.nome, p.externo_id, d.nome AS destino_nome
           FROM loja_pdvs p
           JOIN loja_pdvs d ON d.id = p.unificado_para
          WHERE p.unificado_para IS NOT NULL AND ' . conta_sql('p.conta_id') . '
       ORDER BY p.nome'
    );
}

/**
 * Junta dois pontos de venda que sempre foram o mesmo container.
 *
 * Acontece quando a maquina troca de dono: o TouchPay cadastra de novo, com
 * id novo e as vezes nome novo, e o historico nasce partido em dois. Daqui
 * para a frente tudo que era do $de passa a ser do $para.
 *
 * O que muda de dono:
 *  - VENDAS, que sao o historico e o motivo de tudo isto;
 *  - CUSTOS por PDV, mas so as chaves que o sobrevivente ainda nao tem: o
 *    valor de quem fica vale mais do que o de quem sai.
 *
 * O ESPELHO (loja_itens) e foto do momento, nao historico: o sync apaga e
 * regrava o PDV inteiro a cada carga. Entao ele so se muda se o sobrevivente
 * estiver vazio (unificacao antes do primeiro sync); tendo espelho proprio, o
 * do antigo e lixo e vai embora — senao o catalogo mostraria cada produto
 * duas vezes ate o proximo sync passar.
 *
 * O PDV antigo nao e apagado: vira lapide apontando para o novo. E o que
 * impede o proximo sync de recria-lo pelo externo_id e partir tudo de novo.
 *
 * @return array{ok:bool, msg:string, vendas:int, itens:int, custos:int}
 */
function loja_pdvs_unificar(int $de, int $para): array
{
    $nada = ['ok' => false, 'vendas' => 0, 'itens' => 0, 'custos' => 0];

    if ($de <= 0 || $para <= 0) {
        return $nada + ['msg' => 'Escolha os dois pontos de venda.'];
    }
    if ($de === $para) {
        return $nada + ['msg' => 'Sao o mesmo ponto de venda.'];
    }

    // Os dois tem de ser da conta de quem pede: id de outra loja da em nada.
    $origem  = q1('SELECT id, nome, unificado_para FROM loja_pdvs WHERE id = ? AND ' . conta_sql(), [$de]);
    $destino = q1('SELECT id, nome, unificado_para FROM loja_pdvs WHERE id = ? AND ' . conta_sql(), [$para]);
    if (!$origem || !$destino) {
        return $nada + ['msg' => 'Ponto de venda nao encontrado.'];
    }
    if ((int) ($origem['unificado_para'] ?? 0) > 0) {
        return $nada + ['msg' => 'O ponto de venda "' . $origem['nome'] . '" ja foi unificado.'];
    }
    // Destino que ja e lapide: segue a seta em vez de empilhar lapide sobre
    // lapide. Duas unificacoes seguidas acabam todas no mesmo PDV vivo.
    if ((int) ($destino['unificado_para'] ?? 0) > 0) {
        $para = (int) $destino['unificado_para'];
        if ($para === $de) {
            return $nada + ['msg' => 'Esses dois ja estao unificados, ao contrario.'];
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $vendas = exec_sql('UPDATE vendas SET pdv_id = ? WHERE pdv_id = ?', [$para, $de]);

        $custos = exec_sql(
            'INSERT INTO custos_pdv (pdv_id, chave, valor, atualizado_em)
             SELECT ?, c.chave, c.valor, c.atualizado_em
               FROM custos_pdv c
              WHERE c.pdv_id = ?
                AND NOT EXISTS (SELECT 1 FROM custos_pdv d WHERE d.pdv_id = ? AND d.chave = c.chave)',
            [$para, $de, $para]
        );
        exec_sql('DELETE FROM custos_pdv WHERE pdv_id = ?', [$de]);

        $tem_espelho = (int) qv('SELECT COUNT(*) FROM loja_itens WHERE pdv_id = ?', [$para]) > 0;
        $itens = $tem_espelho
            ? -exec_sql('DELETE FROM loja_itens WHERE pdv_id = ?', [$de])
            : exec_sql('UPDATE loja_itens SET pdv_id = ? WHERE pdv_id = ?', [$para, $de]);

        exec_sql('UPDATE loja_pdvs SET unificado_para = ?, ativo = 0 WHERE id = ?', [$para, $de]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return $nada + ['msg' => 'Nao deu para unificar: ' . $e->getMessage()];
    }

    return [
        'ok'     => true,
        'vendas' => $vendas,
        'itens'  => $itens,
        'custos' => $custos,
        'msg'    => '"' . $origem['nome'] . '" virou "' . $destino['nome'] . '": '
                  . $vendas . ' venda(s) mudaram de dono'
                  . ($custos > 0 ? ', ' . $custos . ' custo(s) vieram junto' : '')
                  . ($itens < 0
                      ? ' e o espelho antigo (' . abs($itens) . ' itens) foi descartado.'
                      : ($itens > 0 ? ' e ' . $itens . ' itens do espelho vieram junto.' : '.')),
    ];
}

/**
 * O que loja_pdvs_unificar() faria, em numeros e sem fazer. As regras sao as
 * de la: custo so muda de dono quando o que fica nao tem aquela chave, e o
 * espelho do que some e descartado se o que fica tem o proprio.
 *
 * @return ?array{de:array, para:array, vendas:int, total:float, primeira:?string, ultima:?string,
 *                herda:string[], descarta:string[], datadas:int, itens:int, itens_vao:bool}
 */
function loja_pdvs_unificar_previa(int $de, int $para): ?array
{
    $pdvs = array_column(loja_pdvs_todos(), null, 'id');
    if ($de === $para || !isset($pdvs[$de], $pdvs[$para])) {
        return null;
    }
    $v = q1('SELECT COUNT(*) AS n, COALESCE(SUM(valor_total), 0) AS total, MIN(data_hora) AS primeira, MAX(data_hora) AS ultima
               FROM vendas WHERE pdv_id = ?', [$de]);
    $sai  = array_keys(custos_overrides_pdv($de));
    $fica = array_keys(custos_overrides_pdv($para));
    return [
        'de' => $pdvs[$de], 'para' => $pdvs[$para],
        'vendas' => (int) $v['n'], 'total' => (float) $v['total'], 'primeira' => $v['primeira'], 'ultima' => $v['ultima'],
        'herda'     => array_values(array_diff($sai, $fica)),
        'descarta'  => array_values(array_intersect($sai, $fica)),
        'datadas'   => count(custos_vigencias_do($de)),
        'itens'     => (int) $pdvs[$de]['itens'],
        'itens_vao' => (int) $pdvs[$para]['itens'] === 0,
    ];
}

/** Liga ou desliga um ponto de venda no app. */
function loja_pdv_ativo(int $id, bool $ativo): void
{
    exec_sql('UPDATE loja_pdvs SET ativo = ? WHERE id = ? AND ' . conta_sql(), [$ativo ? 1 : 0, $id]);
}

/**
 * Grava a data de inauguracao de um PDV. Vazio (ou data que nao existe) volta
 * para NULL, que e a data padrao da empresa.
 */
function loja_pdv_inauguracao(int $id, ?string $data): void
{
    exec_sql('UPDATE loja_pdvs SET inauguracao = ? WHERE id = ? AND ' . conta_sql(), [data_iso($data), $id]);
}

/**
 * O catalogo visto pela lente da margem: por quanto vende, quanto custou na
 * ultima nota e se o fator paga a conta.
 *
 * Uma linha por produto em cada PDV, com o maior preco dali. Quem quer um
 * registro por produto passa por margens_agrupar().
 */
function margens_listar(): array
{
    $onde = ['p.ativo = 1', conta_sql('p.conta_id'), 'li.preco_venda IS NOT NULL', 'li.preco_venda > 0'];

    $linhas = q(
        'SELECT COALESCE(li.ean, li.codigo, li.descricao) AS chave,
                li.pdv_id           AS pdv_id,
                MIN(p.nome)         AS pdv_nome,
                MIN(li.descricao)   AS descricao,
                MIN(li.ean)         AS ean,
                MIN(li.codigo)      AS codigo,
                MIN(li.categoria)   AS categoria,
                MAX(li.preco_venda) AS venda,
                SUM(li.estoque)     AS estoque,
                MAX(li.produto_id)  AS produto_id,
                MAX(li.externo_produto_id) AS externo_id,
                MAX(li.imagem)      AS imagem,
                MIN(CASE WHEN li.estoque > 0 THEN li.validade END) AS validade
           FROM loja_itens li
           JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE ' . implode(' AND ', $onde) . '
       GROUP BY li.pdv_id, chave
          LIMIT 5000'
    );

    $custos  = vendas_custo_por_produto(array_column($linhas, 'produto_id'));
    $minimos = margens_minimos();

    $itens = [];
    foreach ($linhas as $l) {
        $pid   = (int) $l['produto_id'];
        $custo = $pid > 0 && isset($custos[$pid]) ? $custos[$pid] : null;
        $d     = custo_diagnostico((float) $l['venda'], $custo, $minimos);

        $itens[] = $l + $d + ['custo' => $custo];
    }

    // Pior primeiro: e uma tela para achar problema, nao para admirar acerto.
    // Quem nao tem custo vai para o fim, porque nao da para ordenar sem fator.
    usort($itens, static function (array $a, array $b): int {
        if ($a['fator'] === null || $b['fator'] === null) {
            return ($a['fator'] === null ? 1 : 0) <=> ($b['fator'] === null ? 1 : 0);
        }
        return $a['fator'] <=> $b['fator'];
    });

    return $itens;
}

/** Os cortes com os numeros de hoje: mix de pagamento e faturamento do mes. */
function margens_minimos(): array
{
    $p        = custos_parametros();
    $variavel = custos_variavel_atual();
    $por_pdv  = vendas_por_pdv_forma(['de' => date('Y-m-01'), 'ate' => date('Y-m-d')]);
    $mes      = custos_resultado_pdvs(
        $por_pdv,
        custos_params_dos_pdvs($por_pdv),
        custos_fixos_no_escopo(0, date('Y-m-01'), date('Y-m-d')),
        0.0,
        (int) date('j'),
        // Mesmo numero que ja saiu em custos_variavel_atual(): imposto e por
        // CNPJ, entao nao muda com o mix de PDV do mes.
        $variavel['imposto']
    );

    // O faturamento do mes ate agora, projetado para o mes inteiro, e o que
    // faz o rateio do fixo ser justo no dia 3 e no dia 28.
    $projetado = (int) date('j') > 0 ? $mes['receita'] / (int) date('j') * (int) date('t') : null;

    return custos_minimos($variavel['pct'], custos_pct_fixo($projetado, $p, custos_fixo_mensal_total()))
        + ['alerta' => avisos_config()['fator_minimo']];
}

/** Quem precifica pelo dobro do custo quer ver quem ficou abaixo disto. */
const MARGEM_FATOR_ALVO = 2.0;

/**
 * As linhas de margens_listar() (produto x mercadinho) viradas em UM registro
 * por produto. A faixa do produto e a do pior mercadinho, e cada produto cai em
 * uma faixa so: as contagens somam o total. Pura.
 *
 * @param array $vendidos  loja_vendidos_30_dias()
 * @param array $min       margens_minimos()
 * @param array $ignorados chave => quando saiu da fila "sem custo"
 */
function margens_agrupar(array $itens, array $vendidos, array $min, array $ignorados = []): array
{
    $corte = max(array_filter([$min['prejuizo'], $min['operacao'], $min['alerta'] ?? null]) ?: [0.0]);
    $r = [];
    foreach ($itens as $i) {
        $k = (string) $i['chave'];
        $r[$k] ??= ['chave' => $k, 'nome' => nome_exibir((string) $i['descricao']), 'ean' => (string) $i['ean'], 'codigo' => (string) $i['codigo'],
            'categoria' => (string) $i['categoria'], 'imagem' => null, 'produto_id' => (int) $i['produto_id'], 'custo' => $i['custo'],
            'fator' => null, 'estoque' => 0.0, 'vendidos' => 0.0, 'impacto' => 0.0, 'validade' => null, 'pdvs' => []];
        $p = &$r[$k];
        $venda = (float) $i['venda'];
        $n     = (float) ($vendidos[$i['pdv_id'] . '-' . $i['externo_id']] ?? 0);
        $p['imagem']   ??= $i['imagem'] ?: null;
        $p['estoque']  += (float) $i['estoque'];
        $p['vendidos'] += $n;
        if ($i['validade'] && ($p['validade'] === null || $i['validade'] < $p['validade'])) {
            $p['validade'] = $i['validade'];
        }
        if ($i['fator'] !== null) {
            $p['fator']    = $p['fator'] === null ? $i['fator'] : min($p['fator'], $i['fator']);
            // Quanto faltou no preco para chegar ao corte de alerta, vezes o que vendeu.
            $p['impacto'] += max(0.0, $i['custo'] * $corte - $venda) * $n;
        }
        $p['pdvs'][] = ['id' => (int) $i['pdv_id'], 'nome' => pdv_curto((string) $i['pdv_nome']), 'venda' => $venda, 'estoque' => (float) $i['estoque'],
            'fator' => $i['fator'], 'sobra' => $i['sobra'], 'sobra_apos_fixo' => $i['sobra_apos_fixo'], 'vendidos' => $n, 'externo_id' => (int) $i['externo_id'],
            'descricao' => (string) $i['descricao'], 'codigo' => (string) ($i['ean'] ?? $i['codigo'] ?? '')];
        unset($p);
    }
    foreach ($r as $k => $p) {
        usort($p['pdvs'], static fn (array $a, array $b): int => $a['nome'] <=> $b['nome']);
        $p['faixa'] = $p['fator'] === null && isset($ignorados[$k]) ? 'ignorado' : margem_faixa($p['fator'], $min);
        $r[$k] = $p;
    }
    return $r;
}

/** Quantos produtos em cada faixa: uma particao, entao soma o total. Pura. */
function margens_contagem(array $produtos): array
{
    return array_count_values(array_column($produtos, 'faixa'))
         + ['prejuizo' => 0, 'aperto' => 0, 'alerta' => 0, 'saudavel' => 0, 'sem_custo' => 0, 'ignorado' => 0];
}

/** As ordens da tela Margens. */
function margens_ordens(): array
{
    return ['fator' => 'Menor fator', 'impacto' => 'Maior impacto', 'giro' => 'Mais vendidos', 'estoque' => 'Maior estoque', 'nome' => 'Nome (A–Z)'];
}

function margens_ordenar(array $produtos, string $ordem): array
{
    $fator = static fn (array $p): float => $p['fator'] ?? INF;
    usort($produtos, static fn (array $a, array $b): int => match ($ordem) {
        'impacto' => [$b['impacto'], $fator($a)] <=> [$a['impacto'], $fator($b)],
        'giro'    => [$b['vendidos'], $a['nome']] <=> [$a['vendidos'], $b['nome']],
        'estoque' => [$b['estoque'], $a['nome']] <=> [$a['estoque'], $b['nome']],
        'nome'    => $a['nome'] <=> $b['nome'],
        default   => [$fator($a), $b['vendidos'], $a['nome']] <=> [$fator($b), $a['vendidos'], $b['nome']],
    });
    return $produtos;
}

/**
 * A saude da prateleira pelo que vendeu em 30 dias, a precos de hoje: margem
 * bruta media (antes das taxas) e quanto da venda tem custo conhecido. Pura.
 */
function margens_saude(array $produtos): array
{
    $r = ['venda' => 0.0, 'bruto' => 0.0, 'sem_custo' => 0.0, 'impacto' => 0.0];
    foreach ($produtos as $p) {
        $r['impacto'] += $p['impacto'];
        foreach ($p['pdvs'] as $l) {
            if ($p['custo'] === null) {
                $r['sem_custo'] += $l['venda'] * $l['vendidos'];
                continue;
            }
            $r['venda'] += $l['venda'] * $l['vendidos'];
            $r['bruto'] += ($l['venda'] - $p['custo']) * $l['vendidos'];
        }
    }
    return $r + ['margem' => $r['venda'] > 0 ? $r['bruto'] / $r['venda'] * 100 : null];
}

/** O que sai de cada venda, por parte, no mix real dos ultimos 90 dias (o mesmo de custos_variavel_atual). */
function margens_taxas(): array
{
    $por = vendas_por_pdv_forma(['de' => date('Y-m-d', strtotime('-90 days')), 'ate' => date('Y-m-d')]);
    $r = custos_resultado_pdvs($por, custos_params_dos_pdvs($por), [], 0.0, 90, custos_imposto_pct());
    return $r['receita'] <= 0 ? [] : array_map(static fn (string $k): float => $r[$k] / $r['receita'] * 100,
        ['Maquininha' => 'taxa', 'Condomínio' => 'condominio', 'Franquia' => 'franquia', 'Imposto' => 'imposto']);
}

/** A nota de onde saiu o custo de cada produto: a mais recente, como em vendas_custo_por_produto(). */
function margens_fontes(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $r = [];
    foreach ($ids ? q('SELECT i.produto_id, n.id, n.emissao FROM itens i JOIN notas n ON n.id = i.nota_id
             WHERE n.status = \'ok\' AND i.valor_unitario_liquido > 0 AND ' . conta_notas_sql('n.usuario_id') . '
               AND i.produto_id IN (' . implode(',', $ids) . ') ORDER BY n.emissao DESC, n.id DESC') : [] as $l) {
        $r[(int) $l['produto_id']] ??= ['nota' => (int) $l['id'], 'data' => (string) $l['emissao']];
    }
    return $r;
}

/** chave => quando saiu da fila "sem custo". Sem a tabela (setup.php por rodar), ninguem saiu. */
function margens_ignorados(): array
{
    try {
        return array_column(q('SELECT chave, criado_em FROM margens_ignorados WHERE conta_id = ?', [(int) conta_atual()]), 'criado_em', 'chave');
    } catch (Throwable $e) {
        return [];
    }
}

/** Produtos que ganharam o primeiro custo nos ultimos 30 dias (a primeira nota deles entrou no app agora). */
function margens_resolvidos(array $produtos): int
{
    $ids = array_filter(array_map(static fn (array $p): int => $p['custo'] !== null ? $p['produto_id'] : 0, $produtos));
    return $ids ? (int) qv('SELECT COUNT(*) FROM (SELECT i.produto_id FROM itens i JOIN notas n ON n.id = i.nota_id
        WHERE n.status = \'ok\' AND i.valor_unitario_liquido > 0 AND ' . conta_notas_sql('n.usuario_id') . '
          AND i.produto_id IN (' . implode(',', $ids) . ') GROUP BY i.produto_id HAVING MIN(n.criado_em) >= ?) t',
        [date('Y-m-d H:i:s', strtotime('-30 days'))]) : 0;
}

/** Itens de nota que tem todas as palavras procuradas: de onde o custo pode vir. */
function margens_procurar_nota(string $busca): array
{
    $palavras = array_slice(array_filter(explode(' ', normalizar_texto($busca)), static fn (string $w): bool => strlen($w) > 1), 0, 6);
    if (!$palavras) {
        return [];
    }
    $r = [];
    foreach (q('SELECT p.id, p.ean, p.descricao, i.valor_unitario_liquido AS custo, n.id AS nota, n.emissao
                  FROM itens i JOIN notas n ON n.id = i.nota_id JOIN produtos p ON p.id = i.produto_id
                 WHERE n.status = \'ok\' AND i.valor_unitario_liquido > 0 AND ' . conta_notas_sql('n.usuario_id')
                 . str_repeat(' AND p.descricao_norm LIKE ?', count($palavras)) . '
              ORDER BY n.emissao DESC, n.id DESC LIMIT 300',
        array_map(static fn (string $w): string => '%' . $w . '%', array_values($palavras))) as $l) {
        $r[(int) $l['id']] ??= ['id' => (int) $l['id'], 'nome' => nome_exibir((string) $l['descricao']), 'ean' => (string) $l['ean'],
            'custo' => (float) $l['custo'], 'nota' => (int) $l['nota'], 'data' => data_fmt($l['emissao'])];
    }
    return array_slice(array_values($r), 0, 12);
}

/**
 * Produtos que ja vieram em nota fiscal e NAO estao no planograma de cada PDV.
 *
 * "No planograma" quer dizer: o espelho do PDV tem a linha COM preco de venda
 * (sem preco o produto so esta no inventario). O casamento e pelo produto
 * (EAN conhecido) ou pelo EAN da linha. Item de nota sem produto cadastrado
 * (sem GTIN) nao da para casar e fica de fora.
 *
 * @return array<int,array{pdv:array, sincronizado:bool, total:int, itens:array}>
 */
function sem_planograma_listar(string $busca = ''): array
{
    $onde = ["n.status = 'ok'", conta_notas_sql('n.usuario_id')];
    $args = [];
    if ($busca !== '') {
        $onde[] = '(pr.descricao LIKE ? OR pr.ean = ?)';
        $args[] = '%' . $busca . '%';
        $args[] = ean_normalizado($busca) ?? '__nada__';
    }
    $produtos = q(
        'SELECT pr.id, pr.ean, pr.descricao,
                COUNT(*)            AS vezes,
                MAX(n.emissao)      AS ultima,
                SUBSTRING_INDEX(GROUP_CONCAT(i.valor_unitario_liquido ORDER BY n.emissao DESC, i.id DESC), \',\', 1) AS custo,
                SUBSTRING_INDEX(GROUP_CONCAT(i.quantidade ORDER BY n.emissao DESC, i.id DESC), \',\', 1) AS qtd,
                SUBSTRING_INDEX(GROUP_CONCAT(n.id ORDER BY n.emissao DESC, i.id DESC), \',\', 1) AS nota_id,
                SUBSTRING_INDEX(GROUP_CONCAT(i.id ORDER BY n.emissao DESC, i.id DESC), \',\', 1) AS item_id
           FROM itens i
           JOIN notas n    ON n.id = i.nota_id
           JOIN produtos pr ON pr.id = i.produto_id
          WHERE ' . implode(' AND ', $onde) . '
       GROUP BY pr.id, pr.ean, pr.descricao
       ORDER BY pr.descricao',
        $args
    );

    $saida = [];
    // Primeiro o que cada mercado tem no planograma, com o preco: quem falta
    // num mercado e ja vende em outro entra pelo preco de la, nao por 2x.
    $pdvs = planograma_pdvs();
    $mapa = [];
    foreach ($pdvs as $pdv) {
        $mapa[$pdv['id']] = ['id' => [], 'ean' => []];
        $linhas = q(
            'SELECT produto_id, ean, preco_venda FROM loja_itens WHERE pdv_id = ? AND preco_venda IS NOT NULL',
            [$pdv['id']]
        );
        foreach ($linhas as $l) {
            if ($l['produto_id'] !== null) {
                $mapa[$pdv['id']]['id'][(int) $l['produto_id']] = (float) $l['preco_venda'];
            }
            if ($l['ean'] !== null && $l['ean'] !== '') {
                $mapa[$pdv['id']]['ean'][(string) $l['ean']] = (float) $l['preco_venda'];
            }
        }
    }
    $preco_em = static function (array $m, array $p): ?float {
        return $m['id'][(int) $p['id']] ?? ($p['ean'] !== null ? ($m['ean'][(string) $p['ean']] ?? null) : null);
    };

    foreach ($pdvs as $pdv) {
        $m = $mapa[$pdv['id']];
        $itens = [];
        // Sem nenhuma linha com preco o espelho deste PDV nao foi lido: listar
        // tudo como "fora" seria mentira.
        if ($m['id'] || $m['ean']) {
            foreach ($produtos as $p) {
                if ($preco_em($m, $p) !== null) {
                    continue;
                }
                // O maior preco entre os mercados que ja vendem: igualar sem perder margem.
                $p['ref_preco'] = null;
                $p['ref_pdv'] = null;
                foreach ($pdvs as $outro) {
                    $v = $outro['id'] === $pdv['id'] ? null : $preco_em($mapa[$outro['id']], $p);
                    if ($v !== null && ($p['ref_preco'] === null || $v > $p['ref_preco'])) {
                        $p['ref_preco'] = $v;
                        $p['ref_pdv'] = $outro['nome'];
                    }
                }
                $itens[] = $p;
            }
        }
        $saida[] = ['pdv' => $pdv, 'sincronizado' => (bool) ($m['id'] || $m['ean']), 'total' => count($itens), 'itens' => $itens];
    }
    return $saida;
}

/**
 * Poe no planograma um produto que veio em nota: preco e estoque inicial.
 * Mesmo caminho do Repor em lote (planograma_procurar -> repor_plano ->
 * planograma_salvar), so que de um produto por vez.
 *
 * @return array{ok:bool, msg:string}
 * @throws TouchPayErro
 */
function sem_planograma_repor(array $u, int $pdv_id, string $codigo, float $preco, float $entrada): array
{
    if ($preco <= 0) {
        return ['ok' => false, 'msg' => 'Informe um preço maior que zero.'];
    }
    $achado = planograma_procurar($pdv_id, $codigo);
    if ($achado['onde'] === 'planograma') {
        return ['ok' => false, 'msg' => 'Este produto já está no planograma. Atualize a página.'];
    }
    if ($achado['onde'] !== 'cadastro') {
        return ['ok' => false, 'msg' => 'O TouchPay não tem este produto no cadastro.'];
    }
    $item = [
        'pdv_id' => $pdv_id, 'codigo' => $achado['codigo'], 'descricao' => (string) ($achado['produto']['descricao'] ?? ''),
        'preco' => round($preco, 2), 'entrada' => max(0.0, round($entrada)),
        'necessaria' => null, 'critico' => null, 'validade' => null,
    ];
    $plano = repor_plano($achado, $item);
    $m = repor_dados_salvar($plano, $item);
    $r = planograma_salvar($u, $pdv_id, $m['dados']);
    return ['ok' => !empty($r['ok']), 'msg' => !empty($r['ok']) ? 'Reposto no planograma.' : 'O TouchPay não confirmou tudo. O produto pode ter entrado sem o estoque.'];
}

// ---------------------------------------------------------------------
// A tela Catalogo: um card por produto, com a prateleira de cada PDV
// ---------------------------------------------------------------------

/** Os filtros de estoque do Catalogo: chave na URL => rotulo. */
function catalogo_estoques(): array
{
    return ['com' => 'Com estoque', 'sem' => 'Sem estoque', 'baixo' => 'Estoque baixo', 'diverge' => 'Divergência'];
}

/** As ordens do Catalogo: chave na URL => rotulo. */
function catalogo_ordens(): array
{
    return [
        'nome'         => 'nome',
        'vendidos'     => 'mais vendidos em 30 dias',
        'preco'        => 'menor preço',
        'preco_desc'   => 'maior preço',
        'estoque'      => 'menor estoque',
        'estoque_desc' => 'maior estoque',
        'categoria'    => 'categoria',
        'validade'     => 'vencimento',
    ];
}

/** O que faz de duas linhas o mesmo produto: o codigo de barras; sem ele, o id do TouchPay. */
function catalogo_chave(array $linha): string
{
    return (string) $linha['ean'] !== '' ? 'e' . $linha['ean'] : 'x' . $linha['externo_produto_id'];
}

/**
 * Junta as linhas produto x PDV num card por produto. Funcao pura.
 *
 * Com um PDV escolhido, estoque, preco e validade sao os dele; so o preco
 * divergente continua olhando todos. O estoque que deveria existir vem das
 * notas e vendas da empresa inteira, entao so se compara com "todos".
 *
 * @param array      $linhas   de loja_listar(), sem limite
 * @param array<int> $baixo    ids das linhas que o filtro "Estoque baixo" pega
 * @param array      $vendidos "pdv-produto externo" => unidades
 * @param array      $saldo    produto_id => quanto deveria haver, de produtos_saldo_notas()
 */
function catalogo_agrupar(array $linhas, array $baixo, array $vendidos, array $saldo, int $pdv_id = 0): array
{
    $baixo  = array_flip(array_map('intval', $baixo));
    $grupos = [];
    foreach ($linhas as $l) {
        $grupos[catalogo_chave($l)][] = $l;
    }

    $saida = [];
    foreach ($grupos as $chave => $todas) {
        $vistas = $pdv_id > 0
            ? array_values(array_filter($todas, static fn (array $l): bool => (int) $l['pdv_id'] === $pdv_id)) : $todas;
        if (!$vistas) {
            continue;
        }
        $precos = static fn (array $ls): array => array_values(array_unique(array_map(static fn ($v): string => number_format((float) $v, 2, '.', ''),
            array_filter(array_column($ls, 'preco_venda'), static fn ($v): bool => (float) $v > 0))));

        // Dois cadastros do mesmo codigo no mesmo PDV somam numa linha so.
        $pdvs = [];
        $vendeu = 0.0;
        $validade = null;
        foreach ($vistas as $l) {
            $p = &$pdvs[(int) $l['pdv_id']];
            $p ??= ['nome' => (string) $l['pdv'], 'estoque' => 0.0, 'reservado' => 0.0, 'baixo' => false];
            $p['estoque']   += (float) $l['estoque'];
            $p['reservado'] += (float) $l['reservado'];
            $p['baixo']      = $p['baixo'] || isset($baixo[(int) $l['id']]);
            unset($p);
            $vendeu += $vendidos[$l['pdv_id'] . '-' . $l['externo_produto_id']] ?? 0;
            // Vencido com estoque zero e lote que ja saiu: perde para o que esta na prateleira.
            if ($l['validade']) {
                $v = ['data' => (string) $l['validade'], 'pdv' => (string) $l['pdv'], 'tem' => (float) $l['estoque'] > 0];
                $ordem = $validade === null ? -1 : [!$v['tem'], $v['data']] <=> [!$validade['tem'], $validade['data']];
                if ($ordem < 0) {
                    $validade = $v;
                } elseif ($ordem === 0 && $validade['pdv'] !== $v['pdv']) {
                    $validade['pdv'] = null; // a mesma data em mais de um PDV
                }
            }
        }
        uasort($pdvs, static fn (array $a, array $b): int => pdv_curto($a['nome']) <=> pdv_curto($b['nome']));
        $produto_id = (int) (current(array_filter(array_column($todas, 'produto_id'))) ?: 0);
        $estoque    = array_sum(array_column($pdvs, 'estoque'));
        $deveria    = $pdv_id === 0 ? ($saldo[$produto_id] ?? null) : null;
        $saida[$chave] = [
            'externo'    => (int) $vistas[0]['externo_produto_id'],
            'nome'       => nome_exibir((string) $vistas[0]['descricao']),
            'categoria'  => (string) (current(array_filter(array_column($todas, 'categoria'))) ?: ''),
            'imagem'     => current(array_filter(array_column($todas, 'imagem'))) ?: null,
            'pdvs'       => array_values($pdvs),
            'estoque'    => $estoque,
            'preco'      => $precos($vistas) ? (float) min($precos($vistas)) : null,
            'divergente' => count($precos($todas)) > 1,
            'validade'   => $validade,
            'vendeu'     => $vendeu,
            'deveria'    => $deveria,
            'com'        => $estoque > 0,
            'sem'        => $estoque <= 0,
            'baixo'      => in_array(true, array_column($pdvs, 'baixo'), true),
            'diverge'    => $deveria !== null && abs($deveria - $estoque) > 0.0009,
        ];
    }
    return $saida;
}

/** Ordena os cards; quem nao tem o valor vai para o fim. Funcao pura. */
function catalogo_ordenar(array $lista, string $ordem): array
{
    $nome  = static fn (array $p): string => normalizar_texto($p['nome']);
    $valor = [
        'vendidos'     => static fn (array $p): array => [-$p['vendeu'], $nome($p)],
        'preco'        => static fn (array $p): array => [$p['preco'] === null, $p['preco'], $nome($p)],
        'preco_desc'   => static fn (array $p): array => [$p['preco'] === null, -$p['preco'], $nome($p)],
        'estoque'      => static fn (array $p): array => [$p['estoque'], $nome($p)],
        'estoque_desc' => static fn (array $p): array => [-$p['estoque'], $nome($p)],
        'categoria'    => static fn (array $p): array => [$p['categoria'] === '', normalizar_texto($p['categoria']), $nome($p)],
        'validade'     => static fn (array $p): array => [!($p['validade']['tem'] ?? false), $p['validade']['data'] ?? '9999', $nome($p)],
    ][$ordem] ?? static fn (array $p): array => [$nome($p)];
    $chaves = array_map($valor, $lista);
    uksort($lista, static fn ($a, $b): int => $chaves[$a] <=> $chaves[$b]);
    return $lista;
}

/** Quanto cada item vendeu em 30 dias: "pdv-externo" => quantidade. */
function loja_vendidos_30_dias(): array
{
    [$onde, $args] = vendas_filtro_sql(['de' => date('Y-m-d', strtotime('-30 days'))]);
    return array_column(q(
        "SELECT CONCAT(v.pdv_id, '-', vi.externo_produto_id) AS chave, SUM(vi.quantidade) AS n
           FROM venda_itens vi JOIN vendas v ON v.id = vi.venda_id
          WHERE " . $onde . ' GROUP BY v.pdv_id, vi.externo_produto_id',
        $args
    ), 'n', 'chave');
}

/** Acima disto a tela pede para olhar o preco de novo: 95% da loja custa menos de R$ 25. */
const SEM_PLANOGRAMA_PRECO_ALTO = 30.0;

/**
 * A fila do Sem planograma: UM registro por produto, com os PDVs onde falta.
 * O criterio de quem falta e o de sem_planograma_listar(); aqui so se agrupa
 * e se junta o que outros cadastros ja sabem (nome, foto, estoque). Pura.
 *
 * @param array $grupos    sem_planograma_listar()
 * @param array $loja      linhas de loja_itens com preco: ean, produto_id, descricao, categoria, imagem, estoque, pdv_id, pdv
 * @param array $nomes     ean => nome legivel guardado
 * @param array $incluidos "pdv-ean" => true: ja incluido depois da ultima leitura do TouchPay
 * @param array $fornecedores nota_id => nome
 */
function sem_planograma_agrupar(array $grupos, array $loja, array $nomes, array $incluidos, array $fornecedores, ?string $hoje = null): array
{
    $por_ean = [];
    $por_id  = [];
    foreach ($loja as $l) {
        if ((string) $l['ean'] !== '') {
            $por_ean[(string) $l['ean']][] = $l;
        }
        if ($l['produto_id'] !== null) {
            $por_id[(int) $l['produto_id']][] = $l;
        }
    }
    $fila = [];
    foreach ($grupos as $g) {
        foreach ($g['itens'] as $p) {
            $ean = (string) $p['ean'];
            if ($ean !== '' && isset($incluidos[$g['pdv']['id'] . '-' . $ean])) {
                continue;
            }
            $id = (int) $p['id'];
            if (!isset($fila[$id])) {
                $onde  = $por_id[$id] ?? ($ean !== '' ? ($por_ean[$ean] ?? []) : []);
                $custo = (float) $p['custo'];
                $ref   = $p['ref_preco'] !== null ? (float) $p['ref_preco'] : null;
                $fila[$id] = [
                    'id'       => $id,
                    'ean'      => $ean,
                    'nome'     => nome_exibir((string) ($onde[0]['descricao'] ?? $nomes[$ean] ?? $p['descricao'])),
                    'original' => (string) $p['descricao'],
                    'imagem'   => current(array_filter(array_column($onde, 'imagem'))) ?: null,
                    'categoria' => (string) (current(array_filter(array_column($onde, 'categoria'))) ?: ''),
                    'vende_em' => array_map(static fn (array $l): array => ['pdv' => pdv_curto((string) $l['pdv']), 'estoque' => (float) $l['estoque']], $onde),
                    'custo'    => $custo,
                    'qtd'      => (int) round((float) $p['qtd']),
                    'vezes'    => (int) $p['vezes'],
                    'ultima'   => (string) $p['ultima'],
                    'dias'     => max(0, (int) floor((strtotime($hoje ?? date('Y-m-d')) - strtotime(substr((string) $p['ultima'], 0, 10))) / 86400)),
                    'nota_id'  => (int) $p['nota_id'],
                    'item_id'  => (int) $p['item_id'],
                    'fornecedor' => (string) ($fornecedores[(int) $p['nota_id']] ?? ''),
                    // A mesma regra de sempre: igual ao outro mercado, senao custo x 2.
                    'preco'    => $ref ?? ($custo > 0 ? round($custo * 2, 2) : null),
                    'ref_pdv'  => $ref !== null ? pdv_curto((string) $p['ref_pdv']) : null,
                    'parado'   => $custo * (float) $p['qtd'],
                    'pdvs'     => [],
                ];
            }
            $fila[$id]['pdvs'][(int) $g['pdv']['id']] = pdv_curto((string) $g['pdv']['nome']);
        }
    }
    return $fila;
}

/** As ordens da fila. */
function sem_planograma_ordens(): array
{
    return ['recentes' => 'Compra mais recente', 'valor' => 'Maior valor parado', 'nome' => 'Nome (A–Z)'];
}

function sem_planograma_ordenar(array $fila, string $ordem): array
{
    usort($fila, static fn (array $a, array $b): int => match ($ordem) {
        'nome'  => $a['nome'] <=> $b['nome'],
        'valor' => [$b['parado'], $a['nome']] <=> [$a['parado'], $b['nome']],
        default => [$b['ultima'], $a['nome']] <=> [$a['ultima'], $b['nome']],
    });
    return $fila;
}

/**
 * Outro cadastro que parece o mesmo produto: tem TODAS as palavras do nome.
 * So acusa com duas palavras de 4 letras ou mais; nome abreviado de nota nao
 * da para comparar, e chutar seria pior do que calar. Pura.
 *
 * @param array $nomes ean => nome, dos produtos que a loja ja vende
 */
function sem_planograma_parecido(string $nome, string $ean, array $nomes): ?array
{
    $palavras = array_filter(explode(' ', normalizar_texto($nome)), static fn (string $w): bool => strlen($w) >= 2);
    if (count(array_filter($palavras, static fn (string $w): bool => strlen($w) >= 4 && !ctype_digit($w[0]))) < 2) {
        return null;
    }
    foreach ($nomes as $outro => $n) {
        if ((string) $outro !== $ean && !array_diff($palavras, explode(' ', normalizar_texto($n)))) {
            return ['ean' => (string) $outro, 'nome' => nome_exibir($n)];
        }
    }
    return null;
}

/**
 * Tudo que a tela e o mapa da Loja usam: a fila, quem saiu dela por nao ser de
 * gondola e quantos foram resolvidos em 30 dias.
 *
 * @return array{fila:array, ignorados:array, por_ler:array, resolvidos:int, lidos:int}
 */
function sem_planograma_fila(): array
{
    $grupos = sem_planograma_listar();
    $loja = q(
        'SELECT li.ean, li.produto_id, li.descricao, li.categoria, li.imagem, li.estoque, p.id AS pdv_id, p.nome AS pdv
           FROM loja_itens li JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE li.preco_venda IS NOT NULL AND p.ativo = 1 AND p.unificado_para IS NULL AND ' . conta_sql('p.conta_id') . '
       ORDER BY p.nome'
    );
    // O espelho so ganha a linha nova na proxima leitura do TouchPay: ate la,
    // quem o proprio app incluiu nao volta para a fila.
    $incluidos = array_fill_keys(array_column(q(
        "SELECT CONCAT(l.pdv_id, '-', l.ean) AS k FROM planograma_log l JOIN loja_pdvs p ON p.id = l.pdv_id
          WHERE l.acao = 'incluir' AND l.campo IS NULL AND l.ok = 1 AND l.ean IS NOT NULL
            AND (p.atualizado_em IS NULL OR l.criado_em >= p.atualizado_em) AND " . conta_pdv_sql('l.pdv_id')
    ), 'k'), true);
    $itens = array_merge([], ...array_column($grupos, 'itens'));
    $lista = static fn (array $v): string => implode(',', array_fill(0, count($v), '?'));
    $eans  = array_values(array_unique(array_filter(array_column($itens, 'ean'))));
    $notas = array_values(array_unique(array_column($itens, 'nota_id')));
    $nomes = $eans ? array_column(q('SELECT ean, nome FROM ean_nomes WHERE ean IN (' . $lista($eans) . ')', $eans), 'nome', 'ean') : [];
    $forn  = $notas ? array_column(q('SELECT n.id, e.nome FROM notas n JOIN estabelecimentos e ON e.id = n.estabelecimento_id
                                       WHERE n.id IN (' . $lista($notas) . ')', $notas), 'nome', 'id') : [];

    $fila = sem_planograma_agrupar($grupos, $loja, $nomes, $incluidos, $forn);
    $vendidos = array_column(array_filter($loja, static fn (array $l): bool => (string) $l['ean'] !== ''), 'descricao', 'ean');
    foreach ($fila as $id => $p) {
        // Quem tem codigo proprio e outro produto (outra marca, outro sabor).
        $fila[$id]['parecido'] = $p['ean'] === '' ? sem_planograma_parecido($p['original'], '', $vendidos) : null;
    }

    $fora = array_column(q('SELECT produto_id, criado_em FROM sem_planograma_ignorados WHERE conta_id = ?', [(int) conta_atual()]), 'criado_em', 'produto_id');
    $ignorados = array_intersect_key($fila, $fora);
    $fila = array_diff_key($fila, $fora);

    $mes = date('Y-m-d H:i:s', strtotime('-30 days'));
    $entraram = array_column(q(
        "SELECT DISTINCT l.ean FROM planograma_log l WHERE l.acao = 'incluir' AND l.campo IS NULL AND l.ok = 1
            AND l.ean IS NOT NULL AND l.criado_em >= ? AND " . conta_pdv_sql('l.pdv_id'),
        [$mes]
    ), 'ean');
    return [
        'fila'       => $fila,
        'ignorados'  => $ignorados,
        'por_ler'    => array_map(static fn (array $g): string => pdv_curto((string) $g['pdv']['nome']),
            array_values(array_filter($grupos, static fn (array $g): bool => !$g['sincronizado']))),
        'lidos'      => count(array_filter(array_column($grupos, 'sincronizado'))),
        // Entrou num PDV e ainda falta em outro nao esta resolvido.
        'resolvidos' => count(array_diff($entraram, array_column($fila, 'ean')))
            + count(array_filter(array_intersect_key($fora, $ignorados), static fn (string $d): bool => $d >= $mes)),
    ];
}

/** "Não é de gôndola" e o caminho de volta. */
function sem_planograma_ignorar(int $produto_id, bool $ignorar, int $usuario_id): void
{
    if ($ignorar) {
        exec_sql('INSERT IGNORE INTO sem_planograma_ignorados (conta_id, produto_id, usuario_id) VALUES (?, ?, ?)',
            [(int) conta_atual(), $produto_id, $usuario_id]);
    } else {
        exec_sql('DELETE FROM sem_planograma_ignorados WHERE conta_id = ? AND produto_id = ?', [(int) conta_atual(), $produto_id]);
    }
}
