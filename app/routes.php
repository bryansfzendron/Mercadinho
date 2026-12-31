<?php
declare(strict_types=1);

function despachar(string $rota): void
{
    $m = metodo();

    // ---------------- publico ----------------
    if ($rota === '/login')   { rota_login($m); return; }
    if ($rota === '/logout')  { fazer_logout(); redirecionar('/login'); }

    // Callbacks do n8n: autenticados por token, nao por sessao.
    if ($rota === '/api/callback' && $m === 'POST') { rota_callback(); return; }
    if ($rota === '/api/loja/callback' && $m === 'POST') { rota_loja_callback(); return; }
    if ($rota === '/api/vendas/callback' && $m === 'POST') { rota_vendas_callback(); return; }
    // Aviso de pagamento da lojinha: sem assinatura, confirmado na InfinitePay (app/lojinha_infinitepay.php).
    if ($rota === '/api/lojinha/infinitepay' && $m === 'POST') { rota_lojinha_infinitepay(); return; }
    // O service worker busca aqui o texto do aviso; o hash do endpoint e o segredo.
    if ($rota === '/api/push/mensagem' && $m === 'GET') { rota_api_push_mensagem(); return; }
    // Skill da Alexa: autenticada pela assinatura da Amazon (app/alexa.php).
    if ($rota === '/alexa' && $m === 'POST') { rota_alexa(); return; }
    // Lojinha da empresa: quem compra nao tem login no app (app/lojinha.php).
    if ($rota === '/empresa' || str_starts_with($rota, '/empresa/')) { rota_lojinha($rota, $m); return; }

    // ---------------- exige login ----------------
    $u = exigir_login();
    // A loja que este usuario enxerga e a da conta TouchPay que ele conectou
    // (app/conta.php). Sem conta conectada, nenhuma.
    conta_definir(tp_conta_do_usuario((int) $u['id'])['conta_id'] ?? null, (int) $u['id']);
    // Quem esta usando o app mantem o token da conta vivo: e ele que deixa o
    // cron sincronizar uma conta cuja senha so existe neste celular.
    if ($m === 'GET' && !str_starts_with($rota, '/api/')) {
        conta_manter_token();
    }

    if ($rota === '/')          { rota_inicio($u); return; }
    if ($rota === '/dashboard') { rota_dashboard($u); return; }
    if ($rota === '/escanear')  { ver('escanear', [], 'Escanear nota'); }
    if ($rota === '/bipar')     { ver('bipar', [], 'Bipar produto'); }
    // Conferir a conta do supermercado: tela de rascunho, sem banco.
    if ($rota === '/mercado')   { ver('mercado', [], 'Mercado'); }
    if ($rota === '/notas')     { rota_notas($u); return; }
    if ($rota === '/notas/discrepancias') { rota_discrepancias($u, $m); return; }
    if ($rota === '/transacoes') { rota_transacoes(); return; }
    if ($rota === '/produtos')  { rota_produtos($u); return; }
    if ($rota === '/loja') {
        // Endereco antigo do catalogo, com filtro: link salvo continua valendo.
        if (array_intersect_key($_GET, ['q' => 1, 'pdv' => 1, 'ordem' => 1, 'estoque' => 1])) {
            redirecionar('/catalogo?' . http_build_query($_GET));
        }
        rota_loja_mapa($u);
        return;
    }
    if ($rota === '/api/loja/promocoes') { rota_api_loja_promocoes($u); return; }
    if ($rota === '/catalogo')  { rota_loja($u); return; }
    if (preg_match('#^/catalogo/(\d+)$#', $rota, $mm)) { rota_catalogo_ficha($u, (int) $mm[1]); return; }
    if ($rota === '/lojinha' || str_starts_with($rota, '/lojinha/')) { rota_lojinha_admin($u, $rota, $m); return; }
    if ($rota === '/planograma') { rota_planograma($u); return; }
    if ($rota === '/planograma/ficha') { rota_planograma_ficha($u); return; }
    if ($rota === '/planograma/historico') { rota_planograma_historico(); return; }
    if ($rota === '/planograma/importar') { rota_repor_importar($u, $m); return; }
    if ($rota === '/planograma/importar/modelo.xlsx') { rota_repor_modelo('xlsx'); return; }
    if ($rota === '/planograma/importar/modelo.csv')  { rota_repor_modelo('csv'); return; }
    if (preg_match('#^/planograma/lote/(\d+)$#', $rota, $mm)) {
        rota_repor_lote($u, (int) $mm[1]);
        return;
    }
    if (preg_match('#^/planograma/lote/(\d+)/sem-cadastro\.csv$#', $rota, $mm)) {
        rota_repor_sem_cadastro($u, (int) $mm[1]);
        return;
    }
    if (preg_match('#^/api/planograma/lote/(\d+)/(conferir|gravar|corrigir|ignorar)/(\d+)$#', $rota, $mm) && $m === 'POST') {
        rota_api_repor_linha($u, (int) $mm[1], $mm[2], (int) $mm[3]);
        return;
    }
    if ($rota === '/sem-planograma') { rota_sem_planograma(); return; }
    if ($rota === '/api/sem-planograma/produto' && $m === 'POST') { rota_api_sem_planograma_produto($u); return; }
    if ($rota === '/api/margens/notas') { rota_api_margens_notas(); return; }
    if ($rota === '/api/margens/produto' && $m === 'POST') { rota_api_margens_produto($u); return; }
    if ($rota === '/api/sem-planograma/repor' && $m === 'POST') {
        exigir_csrf();
        $c = corpo_json();
        try {
            $r = sem_planograma_repor($u, (int) ($c['pdv'] ?? 0), (string) ($c['codigo'] ?? ''),
                (float) ($c['preco'] ?? 0), (float) ($c['entrada'] ?? 0));
            json_resposta($r, $r['ok'] ? 200 : 422);
        } catch (TouchPayErro $e) {
            json_resposta(['ok' => false, 'msg' => $e->getMessage()], 502);
        }
    }
    if ($rota === '/promocoes') { rota_promocoes($u); return; }
    if ($rota === '/margens')   { rota_margens($u); return; }
    if ($rota === '/vendas')    { rota_vendas($u); return; }
    if ($rota === '/vendas/transacoes') { rota_vendas_transacoes($u); return; }
    if ($rota === '/vendas/produto') { rota_vendas_produto($u); return; }
    if ($rota === '/metas')     { rota_metas($u); return; }
    if ($rota === '/config/avisos') { rota_config_avisos($u, $m); return; }
    if ($rota === '/api/push/inscrever' && $m === 'POST') { rota_api_push_inscrever($u); return; }
    if ($rota === '/api/push/cancelar' && $m === 'POST') { rota_api_push_cancelar(); return; }
    if ($rota === '/config/touchpay') { rota_config_touchpay($u, $m); return; }
    if ($rota === '/config' || str_starts_with($rota, '/config/')) { rota_config($u, $m); return; }
    if ($rota === '/manual')    { rota_manual($u, $m); return; }
    if ($rota === '/importar')  { rota_importar($u, $m); return; }
    if ($rota === '/importar/confirmar' && $m === 'POST') { rota_importar_confirmar($u); return; }
    if ($rota === '/importar/modelo.xlsx') { rota_importar_modelo('xlsx'); return; }
    if ($rota === '/importar/modelo.csv')  { rota_importar_modelo('csv'); return; }

    if ($rota === '/api/notas' && $m === 'POST')   { rota_api_nota_nova($u); return; }
    if ($rota === '/api/produto' && $m === 'GET')  { rota_api_produto($u); return; }
    if ($rota === '/api/ean' && $m === 'GET')     { rota_api_ean($u); return; }
    if ($rota === '/api/produtos/sugerir' && $m === 'GET') {
        // Nome digitado -> produtos da base com codigo de barras (nota manual).
        json_resposta(['itens' => produtos_sugerir((string) ($_GET['q'] ?? ''), (int) $u['id'])]);
    }
    if ($rota === '/api/ean' && $m === 'POST')    { rota_api_ean_gravar($u); return; }
    if ($rota === '/api/sync/estado' && $m === 'GET') { rota_api_sync_estado($u); return; }
    if ($rota === '/api/sincronizar' && $m === 'POST') { rota_api_sincronizar($u); return; }
    if ($rota === '/api/loja/sincronizar' && $m === 'POST') { rota_loja_sincronizar($u); return; }
    if ($rota === '/api/planograma/buscar' && $m === 'GET')  { rota_api_planograma_buscar($u); return; }
    if ($rota === '/api/planograma/salvar' && $m === 'POST') { rota_api_planograma_salvar($u); return; }
    if ($rota === '/api/promocao/criar' && $m === 'POST') { rota_api_promocao_criar($u); return; }
    if ($rota === '/api/promocao/descartar' && $m === 'POST') { rota_api_promocao_descartar($u); return; }
    if ($rota === '/api/vendas/sincronizar' && $m === 'POST') { rota_vendas_sincronizar($u); return; }

    if (preg_match('#^/api/notas/(\d+)/status$#', $rota, $mm)) {
        rota_api_nota_status($u, (int) $mm[1]);
        return;
    }
    if (preg_match('#^/notas/(\d+)$#', $rota, $mm)) {
        rota_nota_detalhe($u, (int) $mm[1]);
        return;
    }
    if (preg_match('#^/notas/(\d+)/confirmar$#', $rota, $mm) && $m === 'POST') { rota_nota_confirmar($u, (int) $mm[1]); return; }
    if (preg_match('#^/notas/(\d+)/excluir$#', $rota, $mm) && $m === 'POST') {
        rota_nota_excluir($u, (int) $mm[1]);
        return;
    }
    if (preg_match('#^/notas/(\d+)/repor$#', $rota, $mm)) {
        rota_repor_nota($u, (int) $mm[1], $m);
        return;
    }
    if (preg_match('#^/notas/(\d+)/itens/(\d+)$#', $rota, $mm) && $m === 'POST') {
        rota_nota_item_editar($u, (int) $mm[1], (int) $mm[2]);
        return;
    }
    if (preg_match('#^/notas/(\d+)/itens/(\d+)/excluir$#', $rota, $mm) && $m === 'POST') {
        rota_nota_item_excluir($u, (int) $mm[1], (int) $mm[2]);
        return;
    }
    if (preg_match('#^/produtos/(\d+)$#', $rota, $mm)) {
        rota_produto_detalhe($u, (int) $mm[1]);
        return;
    }
    if (preg_match('#^/promocao/(\d+)/(\d+)$#', $rota, $mm)) {
        rota_promocao($u, (int) $mm[1], (int) $mm[2]);
        return;
    }
    if (preg_match('#^/produtos/(\d+)/ean$#', $rota, $mm) && $m === 'POST') {
        rota_produto_vincular_ean($u, (int) $mm[1]);
        return;
    }

    http_response_code(404);
    ver('erro', ['codigo' => 404, 'mensagem' => 'Pagina nao encontrada'], 'Nao encontrado');
}

// =====================================================================
// Autenticacao
// =====================================================================

function rota_login(string $m): void
{
    if (usuario_atual()) {
        redirecionar('/');
    }
    if ($m === 'POST') {
        exigir_csrf();
        $email = (string) ($_POST['email'] ?? '');
        $senha = (string) ($_POST['senha'] ?? '');
        $lembrar = !empty($_POST['lembrar']);
        if (tentar_login($email, $senha, $lembrar)) {
            iniciar_sessao();
            $destino = $_SESSION['apos_login'] ?? '/';
            unset($_SESSION['apos_login']);
            redirecionar($destino);
        }
        // Atraso pequeno para desestimular forca bruta
        usleep(400000);
        ver('login', ['erro' => 'E-mail ou senha invalidos.', 'email' => $email], 'Entrar');
    }
    ver('login', ['erro' => null, 'email' => ''], 'Entrar');
}

// =====================================================================
// Telas
// =====================================================================

/**
 * A capa do app: quanto vendeu hoje e como foi a semana.
 *
 * O que morava aqui (notas, espelho da loja, resumo das vendas) mudou para
 * /notas — as duas telas eram quase a mesma lista, e o inicio agora responde
 * a pergunta que se faz abrindo o app: "vendi quanto?".
 */
function rota_inicio(array $u): void
{
    $pdvs   = vendas_pdvs();
    $pdv_id = inicio_pdv_escolhido($pdvs);

    $painel = vendas_painel(null, $pdv_id);
    // O mesmo dia que o cartao mostra (e nao date() de novo), senao a virada
    // de meia-noite entre uma consulta e a outra deixaria a lista sem bater
    // com o numero logo acima dela.
    $hoje = $painel['hoje']['data'];
    $cru  = vendas_produtos_por_dia($hoje, $hoje, $pdv_id);

    // Custo e contribuicao de cada produto, com a MESMA conta da tela de
    // vendas — e por isso vendas_produtos_custear() delega a vendas_agrupar()
    // em vez de refazer a regra.
    //
    // O percentual variavel (maquininha, condominio, franquia e imposto) sai
    // do mix de pagamento da janela inteira, nao de cada dia. A tela de
    // vendas ja trabalha assim dentro do periodo filtrado, e apurar o mix
    // dia a dia custaria uma consulta por dia para mover a contribuicao na
    // terceira casa.
    $janela = [
        'de'     => min($painel['mes']['de'], $painel['semana']['de']),
        'ate'    => $painel['semana']['ate'],
        'pdv_id' => $pdv_id,
    ];
    $params         = custos_parametros();
    $por_pdv_forma  = vendas_por_pdv_forma($janela);
    $params_por_pdv = custos_params_dos_pdvs($por_pdv_forma);
    $pct_variavel   = custos_pct_variavel_pdvs($por_pdv_forma, $params_por_pdv, custos_imposto_pct());
    $custos         = vendas_custo_por_produto(array_column($cru, 'produto_id'));

    $vendidos = vendas_produtos_custear(
        vendas_produtos_ordenar($cru, PHP_INT_MAX), $custos, (float) $params['cmv_padrao_pct'], $pct_variavel
    );

    // Comparacao com o passado na mesma hora da ultima coleta (vendas_corte).
    $sync  = q1('SELECT status, atualizado_em FROM sync_estado WHERE fonte = ?', [sync_chave('vendas')]);
    $corte = vendas_corte($sync, date('Y-m-d H:i:s'));
    $variacao = ['hoje' => null, 'semana' => null, 'mes' => null];
    if ($corte !== null) {
        foreach (vendas_totais_anteriores($corte, $pdv_id) as $periodo => $anterior) {
            $variacao[$periodo] = vendas_variacao((float) $painel[$periodo]['total'], $anterior);
        }
    }

    $sete_dias = vendas_sete_dias($hoje, $pdv_id);
    // A mesma lista que o alerta abre, para os dois numeros baterem.
    $estoque_baixo = count(loja_listar('', $pdv_id, 'nome', 'baixo'));

    ver('inicio', compact('u', 'painel', 'vendidos', 'pdvs', 'pdv_id', 'sync', 'variacao', 'sete_dias', 'estoque_baixo'),
        'Início, ' . dia_mes_extenso($hoje));
}

/**
 * O PDV que a capa esta mostrando: 0 e todos.
 *
 * Fica na sessao, e nao so na URL como no dashboard: quem cuida de um
 * mercadinho so abre o app querendo ver aquele, e voltar ao Inicio pela barra
 * de baixo (que leva para "/", sem parametro) nao pode jogar de volta para a
 * soma de todos. Escolher "todos" no filtro limpa.
 *
 * PDV que saiu da lista (desligado, sem venda) volta para todos: guardado na
 * sessao, ele deixaria a capa zerada sem o filtro mostrar por que.
 */
function inicio_pdv_escolhido(array $pdvs): int
{
    if (isset($_GET['pdv_id'])) {
        $_SESSION['inicio_pdv'] = (int) $_GET['pdv_id'];
    }
    $id = (int) ($_SESSION['inicio_pdv'] ?? 0);
    if ($id > 0 && !in_array($id, array_map('intval', array_column($pdvs, 'id')), true)) {
        $id = $_SESSION['inicio_pdv'] = 0;
    }
    return $id;
}

/**
 * O endereco antigo do "Ver detalhes": hoje, no PDV que a capa mostra. A lista
 * e a de Vendas; ter duas telas "Transações" dava dois jeitos de ler o mesmo.
 */
function rota_transacoes(): void
{
    redirecionar('/vendas/transacoes?' . http_build_query(['periodo' => 'hoje', 'pdv_id' => inicio_pdv_escolhido(vendas_pdvs()) ?: null, 'o' => 'inicio']));
}

function rota_notas(array $u): void
{
    $periodos = notas_periodos(date('Y-m-d'));
    $p        = isset($periodos[$_GET['p'] ?? '']) ? (string) $_GET['p'] : 'mes';
    $periodo  = $periodos[$p];
    $busca    = trim((string) ($_GET['q'] ?? ''));
    $conferir = ($_GET['f'] ?? '') === 'conferir';
    $forn     = (int) ($_GET['forn'] ?? 0);
    $ordem    = isset(notas_ordens()[$_GET['ordem'] ?? '']) ? (string) $_GET['ordem'] : 'data';
    $mostrar  = max(NOTAS_POR_PAGINA, (int) ($_GET['n'] ?? 0));

    $suspeitos = [];
    try {
        $suspeitos = array_count_values(array_column(discrepancias_itens((int) $u['id']), 'nota_id'));
    } catch (PDOException $e) {
        // banco sem a coluna discrepancia_ok ainda: setup.php
    }

    $todas = q(
        'SELECT n.id, n.chave, n.modelo, n.numero, n.emissao, n.valor_total, n.status, n.origem, n.erro_msg,
                COALESCE(n.emissao, n.criado_em) AS quando,
                n.estabelecimento_id, est.nome AS loja,
                (SELECT COUNT(*) FROM itens i WHERE i.nota_id = n.id) AS linhas
           FROM notas n
      LEFT JOIN estabelecimentos est ON est.id = n.estabelecimento_id
          WHERE n.usuario_id = ?
       ORDER BY quando DESC, n.id DESC',
        [$u['id']]
    );
    $entre  = static fn (array $n, ?string $de, ?string $ate): bool =>
        $de === null || (substr($n['quando'], 0, 10) >= $de && substr($n['quando'], 0, 10) <= $ate);
    $gasto  = static fn (array $ns): float => array_sum(array_map('floatval', array_column($ns, 'valor_total')));
    // Nota com erro ou ainda processando nao entra no gasto.
    $boas   = array_filter($todas, static fn (array $n): bool => $n['status'] === 'ok');
    $antes  = $periodo['antes_de'] === null ? 0.0
        : $gasto(array_filter($boas, static fn (array $n): bool => $entre($n, $periodo['antes_de'], $periodo['antes_ate'])));
    $boas   = array_filter($boas, static fn (array $n): bool => $entre($n, $periodo['de'], $periodo['ate']));
    $total  = $gasto($boas);
    $resumo = [
        'total'    => $total,
        'notas'    => count($boas),
        'linhas'   => array_sum(array_column($boas, 'linhas')),
        'variacao' => $antes > 0 && $total > 0 ? ($total - $antes) / $antes * 100 : null,
    ];

    $notas = [];
    $fornecedores = [];
    $paradas_fora = 0; // com erro ou processando, em outro periodo: a virada do mes nao pode esconde-las
    foreach ($todas as $n) {
        if (!$entre($n, $periodo['de'], $periodo['ate'])) {
            $paradas_fora += $n['status'] !== 'ok' ? 1 : 0;
            continue;
        }
        $n['fornecedor'] = $n['loja'] !== null ? fornecedor_exibir($n['loja']) : 'Fornecedor não identificado';
        $n['suspeitos']  = $suspeitos[$n['id']] ?? 0;
        $n['selo']       = nota_selo($n, $n['suspeitos']);
        $notas[] = $n;
        if ($n['estabelecimento_id'] !== null) {
            $fornecedores[(int) $n['estabelecimento_id']] = $n['fornecedor'];
        }
    }
    natcasesort($fornecedores);

    if ($busca !== '') {
        $palavras = array_filter(explode(' ', normalizar_texto($busca)), 'strlen');
        $digitos  = preg_match('/^[\d\s.\-\/]+$/', $busca) ? so_digitos($busca) : '';
        $notas = array_filter($notas, static function (array $n) use ($palavras, $digitos): bool {
            if ($digitos !== '' && (str_contains((string) $n['numero'], $digitos) || str_contains((string) $n['chave'], $digitos))) {
                return true;
            }
            $nome = normalizar_texto((string) $n['loja']);
            foreach ($palavras as $w) {
                if (!str_contains($nome, $w)) {
                    return false;
                }
            }
            return (bool) $palavras;
        });
    }
    if ($forn > 0) {
        $notas = array_filter($notas, static fn (array $n): bool => (int) $n['estabelecimento_id'] === $forn);
        $fornecedores += [$forn => 'Fornecedor sem notas no período'];
    }
    $contagem = ['' => count($notas), 'conferir' => count(array_filter($notas, static fn (array $n): bool => $n['selo']['pendente']))];
    if ($conferir) {
        $notas = array_filter($notas, static fn (array $n): bool => $n['selo']['pendente']);
    }
    $achou  = ['notas' => count($notas), 'valor' => $gasto(array_filter($notas, static fn (array $n): bool => $n['status'] === 'ok'))];
    $notas  = array_slice(notas_ordenar(array_values($notas), $ordem), 0, $mostrar);
    $itens_suspeitos = array_sum($suspeitos);

    ver('notas_lista', compact('notas', 'resumo', 'periodos', 'p', 'periodo', 'busca', 'conferir', 'forn', 'fornecedores',
        'ordem', 'contagem', 'achou', 'itens_suspeitos', 'paradas_fora'), 'Notas');
}

function rota_nota_detalhe(array $u, int $id): void
{
    $nota = nota_carregar($id, (int) $u['id']);
    if (!$nota) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Nota nao encontrada'], 'Nao encontrado');
    }
    $discrepancias = discrepancias_contar((int) $u['id'], $id);
    $fornecedor = $nota['loja'] !== null ? fornecedor_exibir($nota['loja']) : 'Fornecedor não identificado';
    $numero     = nota_numero($nota);
    $selo       = nota_selo($nota, $discrepancias);
    $grupos     = nota_itens_agrupar($nota['itens']);
    ver('nota_detalhe', compact('nota', 'discrepancias', 'fornecedor', 'numero', 'selo', 'grupos'),
        $fornecedor . ($numero !== '' ? ' · ' . $numero : ''));
}

function rota_nota_confirmar(array $u, int $id): void
{
    exigir_csrf();
    if (nota_confirmar($id, (int) $u['id'])) {
        flash('ok', 'Nota confirmada. Os custos já valem no histórico.');
    } else {
        flash('erro', 'Esta nota não está esperando revisão, ou ficou sem itens.');
    }
    redirecionar('/notas/' . $id);
}

function rota_nota_excluir(array $u, int $id): void
{
    exigir_csrf();
    if (nota_excluir($id, (int) $u['id'])) {
        flash('ok', 'Nota removida. Pode escanear o cupom de novo.');
    } else {
        flash('erro', 'Nao encontrei essa nota.');
    }
    redirecionar('/notas');
}

function rota_nota_item_editar(array $u, int $nota_id, int $item_id): void
{
    exigir_csrf();
    $r = nota_item_editar($nota_id, $item_id, (int) $u['id'], $_POST);
    flash($r['ok'] ? 'ok' : 'erro', $r['msg']);

    // Deu certo: a ancora devolve a tela no item mexido — a propria linha ja
    // mostra a quantidade e o unitario novos, e numa nota de 100 itens o
    // vizinho costuma ser o proximo a corrigir. Deu errado: volta ao topo,
    // que e onde o aviso aparece.
    redirecionar('/notas/' . $nota_id . (($_GET['de'] ?? '') === 'sem-planograma' ? '?de=sem-planograma' : '')
        . ($r['ok'] ? '#item-' . $item_id : ''));
}

/**
 * Discrepancias: itens que parecem caixa lancada como unidade. O POST abre a
 * caixa (ou marca o item como certo) e volta para a mesma lista, que e onde
 * esta o proximo a corrigir.
 */
function rota_discrepancias(array $u, string $m): void
{
    $nota_id = (int) ($_GET['nota'] ?? 0) ?: null;
    $volta = '/notas/discrepancias' . ($nota_id ? '?nota=' . $nota_id : '');

    if ($m === 'POST') {
        exigir_csrf();
        $item_id = (int) ($_POST['item'] ?? 0);
        if (($_POST['acao'] ?? '') === 'ok') {
            $ok = discrepancia_dispensar($item_id, (int) $u['id']);
            flash($ok ? 'ok' : 'erro', $ok ? 'Item marcado como certo.' : 'Não encontrei esse item.');
        } elseif (($_POST['acao'] ?? '') === 'conhecidas') {
            $ids = array_values(array_filter(array_map('intval', (array) ($_POST['itens'] ?? []))));
            if (!$ids) {
                flash('erro', 'Nenhuma caixa marcada.');
                redirecionar($volta);
            }
            [$n, $falhas] = discrepancias_abrir_conhecidas((int) $u['id'], $ids, $nota_id);
            flash($falhas ? 'erro' : 'ok', $n . ' caixa(s) aberta(s).'
                . ($falhas ? ' Não deu em ' . count($falhas) . ': ' . implode(' · ', array_slice($falhas, 0, 3)) : ''));
        } else {
            $r = discrepancia_abrir($item_id, (int) $u['id'], (string) ($_POST['ean_unidade'] ?? ''),
                (string) ($_POST['por_caixa'] ?? ''));
            flash($r['ok'] ? 'ok' : 'erro', $r['msg']);
        }
        redirecionar($volta);
    }

    try {
        $itens = discrepancias_itens((int) $u['id'], $nota_id);
    } catch (PDOException $e) {
        ver('erro', ['codigo' => 500, 'mensagem' => 'Falta a coluna nova das notas: rode o setup.php e tente de novo.'], 'Discrepâncias');
    }
    [$por_ean] = discrepancia_precos();
    foreach ($itens as &$i) {
        $i['candidatos'] = discrepancia_candidatos($i, $por_ean);
        $i['palpites'] = discrepancia_por_caixa((float) $i['valor_unitario_liquido'], $i['ref'],
            (string) $i['descricao_original'], $i['conhecida']['por_caixa'] ?? null);
    }
    unset($i);

    ver('discrepancias', compact('itens', 'nota_id'), 'Discrepâncias');
}

function rota_nota_item_excluir(array $u, int $nota_id, int $item_id): void
{
    exigir_csrf();
    $r = nota_item_excluir($nota_id, $item_id, (int) $u['id']);
    flash($r['ok'] ? 'ok' : 'erro', $r['msg']);
    // Sem ancora: o item que a ancora apontaria acabou de deixar de existir.
    redirecionar('/notas/' . $nota_id);
}

function rota_produtos(array $u): void
{
    $busca  = trim((string) ($_GET['q'] ?? ''));
    $filtro = (string) ($_GET['f'] ?? '');
    $filtro = isset(produtos_filtros()[$filtro]) ? $filtro : '';
    $ordem  = (string) ($_GET['ordem'] ?? '');
    $ordem  = isset(produtos_ordens()[$ordem]) ? $ordem : 'compra';
    $mostrar = max(PRODUTOS_POR_PAGINA, (int) ($_GET['n'] ?? 0));

    $pdvs = loja_resumo();
    $pdv_id = (int) ($_GET['pdv'] ?? 0);
    $pdv_id = in_array($pdv_id, array_map('intval', array_column($pdvs, 'id')), true) ? $pdv_id : 0;

    // Todos os comprados, sempre: o resumo do topo e as contagens dos filtros
    // falam do conjunto inteiro, e nao da pagina que esta a vista.
    $comprados = q(
        'SELECT p.id, p.ean, p.descricao,
                COUNT(i.id)    AS compras,
                MAX(n.emissao) AS ultima_compra
           FROM produtos p
           JOIN itens i ON i.produto_id = p.id
           JOIN notas n ON n.id = i.nota_id AND n.status = ?
          WHERE n.usuario_id = ?
       GROUP BY p.id, p.ean, p.descricao
       ORDER BY ultima_compra DESC',
        ['ok', $u['id']]
    );
    $custos = vendas_custo_por_produto(array_column($comprados, 'id'));

    $lojas = [];
    foreach (q(
        'SELECT li.produto_id, li.pdv_id, p.nome AS pdv, li.descricao, li.imagem,
                li.preco_venda, li.estoque, li.minimo
           FROM loja_itens li JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE li.produto_id IS NOT NULL AND p.ativo = 1 AND ' . conta_sql('p.conta_id') . '
       ORDER BY p.nome, li.id'
    ) as $l) {
        $lojas[(int) $l['produto_id']][] = $l;
    }

    [$onde, $args] = vendas_filtro_sql(['de' => date('Y-m-d', strtotime('-' . PRODUTO_DIAS_SEM_GIRO . ' days'))]);
    $vendeu = [];
    // Venda que chegou sem o vinculo ainda traz o codigo de barras, como na ficha.
    foreach (q('SELECT DISTINCT COALESCE(vi.produto_id, pe.id) AS produto_id, v.pdv_id
                  FROM venda_itens vi JOIN vendas v ON v.id = vi.venda_id
             LEFT JOIN produtos pe ON pe.ean = vi.ean AND vi.produto_id IS NULL
                 WHERE ' . $onde, $args) as $l) {
        $vendeu[(int) $l['produto_id']][] = (int) $l['pdv_id'];
    }

    $alerta = avisos_config()['fator_minimo']; // a mesma regua de /margens
    $todos = [];
    foreach ($comprados as $p) {
        $id = (int) $p['id'];
        $p['custo']  = $custos[$id] ?? null;
        // A nota abrevia ("QJO MUSS.IPANEMA FAT"); a loja tem o nome inteiro.
        $p['nome']   = nome_exibir((string) ($lojas[$id][0]['descricao'] ?? $p['descricao']));
        $p['imagem'] = current(array_filter(array_column($lojas[$id] ?? [], 'imagem'))) ?: null;
        $p = produto_resumir($p, $lojas[$id] ?? [], $vendeu[$id] ?? [], $pdv_id, null, $alerta);
        if ($pdv_id === 0 || $p['vistas']) {
            $todos[] = $p;
        }
    }
    $total = ['produtos' => count($todos), 'valor' => array_sum(array_column($todos, 'valor'))];

    if ($busca !== '') {
        $achados = array_flip(produtos_buscar_ids($busca));
        $todos = array_values(array_filter($todos, static fn (array $p): bool => isset($achados[(int) $p['id']])));
    }
    // Quantos cada filtro mostraria com esta busca e este PDV.
    $contagem = ['' => count($todos)];
    foreach (produtos_filtros() as $chave => [, $campo]) {
        $contagem[$chave] = count(array_filter(array_column($todos, $campo)));
    }
    if ($filtro !== '') {
        $campo = produtos_filtros()[$filtro][1];
        $todos = array_values(array_filter($todos, static fn (array $p): bool => $p[$campo]));
    }
    $achou    = count($todos);
    $produtos = array_slice(produtos_ordenar($todos, $ordem), 0, $mostrar);

    ver('produtos_lista', compact('produtos', 'busca', 'filtro', 'ordem', 'pdvs', 'pdv_id', 'total', 'contagem', 'achou'), 'Produtos');
}

/**
 * Os produtos que a busca acha: pelo nome da nota, pelo nome da loja (que e o
 * que a tela mostra) ou por um pedaco do codigo de barras.
 *
 * Nome: cada palavra vale sozinha e em qualquer ordem ("coca 2l" acha "COCA
 * COLA 2L"). Codigo de barras: um pedaco basta ("3155" acha 7891000315507).
 *
 * @return int[]
 */
function produtos_buscar_ids(string $busca): array
{
    $palavras = array_values(array_filter(explode(' ', normalizar_texto($busca)), 'strlen'));
    $termos   = array_map(static fn (string $w): string => '%' . $w . '%', $palavras);
    $nome     = static fn (string $coluna): string => $palavras
        ? '(' . implode(' AND ', array_fill(0, count($palavras), $coluna . ' LIKE ?')) . ')' : '0 = 1';
    // So quando a busca e numero: "coca 350" e nome, nao pedaco de EAN.
    $digitos = preg_match('/^[\d\s.\-]+$/', $busca) ? so_digitos($busca) : '';

    return array_map('intval', array_column(q(
        'SELECT p.id FROM produtos p
          WHERE ' . $nome('p.descricao_norm') . ' OR p.ean LIKE ?
             OR p.id IN (SELECT li.produto_id FROM loja_itens li JOIN loja_pdvs lp ON lp.id = li.pdv_id
                          WHERE li.produto_id IS NOT NULL AND lp.ativo = 1 AND ' . conta_sql('lp.conta_id') . '
                            AND ' . $nome('li.descricao') . ')',
        [...$termos, $digitos !== '' ? '%' . $digitos . '%' : '__nada__', ...$termos]
    ), 'id'));
}

/** Catalogo da loja: tudo que veio do TouchPay, nao so o que voce ja comprou. */
/** Repor: a fila do que esta acabando. So le o espelho; quem grava e a ficha. */
function rota_planograma(array $u): void
{
    // Links antigos (promocoes, favoritos) abriam a ficha por aqui.
    if (trim((string) ($_GET['codigo'] ?? '')) !== '') {
        redirecionar('/planograma/ficha?' . http_build_query($_GET));
    }
    $busca   = trim((string) ($_GET['q'] ?? ''));
    $urg     = isset(reposicao_urgencias()[$_GET['u'] ?? '']) ? (string) $_GET['u'] : '';
    $mostrar = max(PRODUTOS_POR_PAGINA, (int) ($_GET['n'] ?? 0));
    $pdvs    = loja_resumo();
    $pdv_id  = (int) ($_GET['pdv'] ?? 0);
    $pdv_id  = in_array($pdv_id, array_map('intval', array_column($pdvs, 'id')), true) ? $pdv_id : 0;

    $linhas = reposicao_linhas();
    // PDV sem nenhuma quantidade necessaria lida: a fila dele nao esta vazia,
    // esta por ler. Sem isto a tela diria "nada para repor".
    $lidos = array_flip(array_column(array_filter($linhas, static fn (array $l): bool => $l['necessaria'] !== null), 'pdv_id'));
    $por_ler = array_values(array_filter($pdvs, static fn (array $p): bool => !isset($lidos[$p['id']]) && ($pdv_id === 0 || (int) $p['id'] === $pdv_id)));

    $fila = reposicao_fila($linhas, loja_vendidos_30_dias());
    if ($pdv_id > 0) {
        $fila = array_filter($fila, static fn (array $f): bool => $f['pdv_id'] === $pdv_id);
    }
    foreach (array_filter(explode(' ', normalizar_texto($busca)), 'strlen') as $w) {
        $fila = array_filter($fila, static fn (array $f): bool => str_contains(normalizar_texto($f['busca']), $w));
    }
    $contagem = array_count_values(array_column($fila, 'urgencia'));
    $total    = count($fila);
    if ($urg !== '') {
        $fila = array_filter($fila, static fn (array $f): bool => $f['urgencia'] === $urg);
    }
    $achou = count($fila);
    $fila  = array_slice($fila, 0, $mostrar);
    $sync  = q1('SELECT status FROM sync_estado WHERE fonte = ?', [sync_chave('loja')]);
    $log   = array_slice(planograma_log_agrupar(planograma_log_recente(60)), 0, 4);

    ver('planograma', compact('pdvs', 'pdv_id', 'busca', 'urg', 'fila', 'achou', 'total', 'contagem', 'por_ler', 'sync', 'log'), 'Repor');
}

/**
 * Repor a gondola: bipar o produto e mexer no planograma do TouchPay.
 *
 * Abrir a tela pergunta ao painel qual planograma esta valendo em cada PDV.
 * E a unica ida extra da sessao inteira — os bipes seguintes usam o que
 * ficou guardado, senao repor trinta produtos custaria trinta consultas so
 * para descobrir a mesma coisa trinta vezes.
 */
function rota_planograma_ficha(array $u): void
{
    if (!conta_pode_touchpay()) {
        ver('planograma_ficha', ['pdvs' => [], 'erro' => conta_aviso_sem_touchpay()], 'Repor');
    }

    // Painel fora do ar nao pode deixar a tela em branco: os PDVs do espelho
    // ja servem, e o planograma guardado do ultimo sync costuma ser o mesmo.
    $erro = null;
    $vivos = null;
    try {
        $vivos = planograma_sincronizar_pdvs();
    } catch (TouchPayErro $e) {
        $erro = $e->getMessage();
    }

    // "Todos" no fim da ficha marca o que esta nesta lista: PDV que sumiu do
    // painel ficaria marcado e daria 404 na gravacao.
    ver('planograma_ficha', [
        'pdvs' => repor_pdvs_vivos(planograma_pdvs(), $vivos),
        'erro' => $erro,
    ], 'Repor');
}

/** Todas as alteracoes feitas pelo app no TouchPay, da mais nova para a mais velha. */
function rota_planograma_historico(): void
{
    ver('planograma_historico', planograma_log_pagina(max(0, (int) ($_GET['antes'] ?? 0)), 50), 'Alterações no Repor');
}

/** O que foi bipado: planograma, cadastro, ou lugar nenhum. */
function rota_api_planograma_buscar(array $u): void
{
    try {
        $r = planograma_procurar((int) ($_GET['pdv'] ?? 0), (string) ($_GET['codigo'] ?? ''));
        // Por quanto e quando foi comprado: e com esse numero na mao que se
        // faz custo x taxa. Produto que nem existe no TouchPay nao tem ficha,
        // entao nao ha onde mostrar.
        if ($r['onde'] !== 'nenhum') {
            $r['compras'] = planograma_compras($r['codigo'], (int) $u['id']);
        }
        json_resposta(planograma_para_tela($r));
    } catch (TouchPayErro $e) {
        // 502 e nao 500: quem recusou foi o painel deles, e a tela diz isso
        // com todas as letras em vez de "erro inesperado".
        json_resposta(['erro' => $e->getMessage()], 502);
    }
}

/** Grava no TouchPay. Toda alteracao daqui vira linha em planograma_log. */
function rota_api_planograma_salvar(array $u): void
{
    exigir_csrf();
    $corpo = corpo_json();

    try {
        $r = planograma_salvar($u, (int) ($corpo['pdv'] ?? 0), $corpo);
        // 409: alguem mexeu no mesmo campo depois que esta tela leu. A
        // resposta leva o valor de agora, para a pessoa decidir de novo.
        json_resposta(planograma_para_tela($r), ($r['conflito'] ?? false) ? 409 : 200);
    } catch (TouchPayErro $e) {
        json_resposta(['ok' => false, 'erro' => $e->getMessage()], 502);
    }
}

// =====================================================================
// Repor em lote (planilha)
// =====================================================================

/**
 * Repor os itens de uma nota: escolhe o PDV e a taxa, marca o que vai, decide
 * item a item entre manter o preco e trocar pelo sugerido. Nao grava nada no
 * TouchPay: cria um lote e manda para a tela dele, que confere e grava.
 * GET e POST fazem a mesma leitura do PDV, entao um erro de validacao volta a
 * tela inteira com o que a pessoa ja tinha digitado.
 */
function rota_repor_nota(array $u, int $id, string $m): void
{
    $nota = nota_carregar($id, (int) $u['id']);
    if (!$nota) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Nota não encontrada'], 'Não encontrado');
    }
    if ($nota['status'] !== 'ok' || !$nota['itens']) {
        flash('erro', 'Esta nota ainda não tem itens para repor.');
        redirecionar('/notas/' . $id);
    }
    if (!conta_pode_touchpay()) {
        flash('erro', conta_aviso_sem_touchpay());
        redirecionar('/notas/' . $id);
    }

    $erro_tp = null;
    $vivos = null;
    try {
        $vivos = planograma_sincronizar_pdvs();
    } catch (TouchPayErro $e) {
        $erro_tp = $e->getMessage();
    }
    $pdvs = array_values(array_filter(
        repor_pdvs_vivos(planograma_pdvs(), $vivos),
        static fn($p) => (int) ($p['planograma_id'] ?? 0) > 0
    ));

    iniciar_sessao();
    $src = $m === 'POST' ? $_POST : $_GET;

    // Quem chega pelo botao da nota ainda nao disse para onde vai a mercadoria.
    // Abrir no PDV da ultima vez fazia repor no container errado sem perceber:
    // primeiro a pergunta, e so a escolha (o ?pdv= do link) abre os itens.
    if ($m === 'GET' && !isset($_GET['pdv']) && count($pdvs) > 1) {
        ver('repor_escolher_pdv', [
            'pdvs'   => $pdvs,
            'ultimo' => (int) ($_SESSION['repor_pdv'] ?? 0),
            'link'   => '/notas/' . $id . '/repor?pdv=',
            'voltar' => ['/notas/' . $id, 'Nota'],
            'titulo_tela' => 'Repor itens',
            'contexto' => ($nota['loja'] ?? 'Sem loja') . ' · ' . count($nota['itens']) . ' itens',
            'erro_tp' => $erro_tp,
        ], 'Repor itens');
    }

    $pdv_sel = (int) ($src['pdv'] ?? ($_SESSION['repor_pdv'] ?? 0));
    $pdv = null;
    foreach ($pdvs as $p) {
        if ((int) $p['id'] === $pdv_sel) {
            $pdv = $p;
        }
    }
    $pdv ??= $pdvs[0] ?? null;

    $taxa_txt = trim((string) ($src['taxa'] ?? '1,90'));
    $taxa = pg_numero($taxa_txt);
    if ($taxa === null || $taxa <= 0) {
        $taxa = REPOR_TAXA_PADRAO;
        $taxa_txt = '1,90';
    }

    $dados = ['planograma' => [], 'inventario' => []];
    $lido = false;
    if ($pdv !== null) {
        try {
            $dados = repor_nota_ler_pdv($pdv);
            $lido = true;
        } catch (TouchPayErro $e) {
            $erro_tp = $e->getMessage();
        }
    }
    $itens = repor_nota_itens($nota['itens'], $dados['planograma'], $dados['inventario'],
        repor_nota_feitos($id, (int) $u['id']), $taxa, $lido);

    $erros = [];
    $post = [];
    if ($m === 'POST') {
        exigir_csrf();
        $post = is_array($_POST['itens'] ?? null) ? $_POST['itens'] : [];
        if ($pdv === null) {
            $erros[] = ['linha' => 1, 'msg' => 'Escolha um ponto de venda com planograma.'];
        } else {
            $conv = repor_nota_linhas_do_post($post, $itens);
            $erros = $conv['erros'];
            if (!$erros) {
                $res = repor_ler_linhas($conv['linhas'], (int) $pdv['id'], $taxa, $pdvs);
                $erros = $res['erros'];
                if (!$erros) {
                    // A quantidade da nota vai junto: se o item for corrigido
                    // depois, a entrada sugerida acompanha (repor_nota_linha_seguir).
                    $qtd_do_item = array_column($itens, 'qtd', 'id');
                    foreach ($res['itens'] as &$it) {
                        $it['nota_item_id'] = $conv['mapa'][$it['linha']] ?? null;
                        $it['nota_qtd'] = $it['nota_item_id'] !== null
                            ? ($qtd_do_item[$it['nota_item_id']] ?? null) : null;
                    }
                    unset($it);
                    $lote = repor_lote_criar((int) $u['id'], (int) $pdv['id'],
                        'Nota ' . ($nota['numero'] ?: '#' . $id) . ' · ' . ($nota['loja'] ?? ''),
                        $res['itens'], $id);
                    $_SESSION['repor_pdv'] = (int) $pdv['id'];
                    redirecionar('/planograma/lote/' . $lote);
                }
            }
        }
    }
    if ($pdv !== null) {
        $_SESSION['repor_pdv'] = (int) $pdv['id'];
    }

    ver('repor_nota', [
        'nota' => $nota, 'itens' => $itens, 'pdvs' => $pdvs, 'pdv' => $pdv,
        'taxa' => $taxa_txt, 'erro_tp' => $erro_tp, 'erros' => $erros, 'post' => $post,
    ], 'Repor itens');
}

function rota_repor_modelo(string $formato): never
{
    try {
        $corpo = $formato === 'xlsx' ? planilha_modelo_xlsx(repor_spec()) : planilha_modelo_csv(repor_spec());
    } catch (Throwable $ex) {
        flash('erro', $ex->getMessage());
        redirecionar('/planograma/importar');
    }
    header('Content-Type: ' . ($formato === 'xlsx'
        ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        : 'text/csv; charset=utf-8'));
    header('Content-Disposition: attachment; filename="modelo-repor.' . $formato . '"');
    header('Content-Length: ' . strlen($corpo));
    header('Cache-Control: no-store');
    echo $corpo;
    exit;
}

/** GET: tela de envio. POST: le a planilha e, sem erro, cria o lote. */
function rota_repor_importar(array $u, string $m): void
{
    // So os PDVs que o TouchPay ainda tem: um que sumiu de la guarda um
    // planograma morto e repor nele da 404 (era o "MIRANTE" duplicado).
    $vivos = null;
    if (conta_pode_touchpay()) {
        try {
            $vivos = planograma_sincronizar_pdvs();
        } catch (TouchPayErro $e) {
            // painel fora do ar: segue com o que esta guardado
        }
    }
    $pdvs = repor_pdvs_vivos(planograma_pdvs(), $vivos);
    if ($m !== 'POST') {
        ver('repor_importar', ['pdvs' => $pdvs, 'erros' => [], 'taxa' => '1,90', 'pdv_sel' => 0,
            'lotes' => repor_lotes_recentes((int) $u['id'])], 'Repor em lote');
    }

    exigir_csrf();
    $pdv_sel = (int) ($_POST['pdv'] ?? 0);
    $taxa_txt = trim((string) ($_POST['taxa'] ?? '1,90'));
    $taxa = pg_numero($taxa_txt);
    $arq = $_FILES['arquivo'] ?? null;

    $falha = null;
    if (!is_array($arq) || ($arq['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $falha = 'Escolha um arquivo .xlsx ou .csv.';
    } elseif ($arq['error'] !== UPLOAD_ERR_OK) {
        $falha = 'O envio falhou (código ' . (int) $arq['error'] . '). Tente de novo.';
    } elseif ($arq['size'] > PLANILHA_MAX_BYTES) {
        $falha = 'Arquivo grande demais (máximo 2 MB).';
    } elseif ($taxa === null || $taxa <= 0) {
        $falha = 'A taxa padrão precisa ser um número maior que zero (ex.: 1,90).';
    }
    if ($falha !== null) {
        flash('erro', $falha);
        redirecionar('/planograma/importar');
    }

    try {
        $lido = planilha_linhas_assoc(
            planilha_ler($arq['tmp_name'], (string) $arq['name']),
            REPOR_COLUNAS, REPOR_SINONIMOS, ['codigo']
        );
    } catch (Throwable $ex) {
        flash('erro', $ex->getMessage());
        redirecionar('/planograma/importar');
    }
    $res = $lido['erros']
        ? ['itens' => [], 'erros' => $lido['erros']]
        : repor_ler_linhas($lido['linhas'], $pdv_sel > 0 ? $pdv_sel : null, $taxa, $pdvs);

    if ($res['erros']) {
        ver('repor_importar', ['pdvs' => $pdvs, 'erros' => $res['erros'], 'taxa' => $taxa_txt,
            'pdv_sel' => $pdv_sel, 'lotes' => repor_lotes_recentes((int) $u['id']),
            'arquivo' => (string) $arq['name']], 'Repor em lote');
    }

    $lote = repor_lote_criar((int) $u['id'], $pdv_sel > 0 ? $pdv_sel : null, (string) $arq['name'], $res['itens']);
    redirecionar('/planograma/lote/' . $lote);
}

function rota_repor_lote(array $u, int $id): void
{
    $dados = repor_lote_carregar($id, (int) $u['id']);
    if (!$dados) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Lote não encontrado'], 'Não encontrado');
    }
    // Uma vez por abertura, como o Repor: planograma nao troca no meio do lote.
    $erro = null;
    if (conta_pode_touchpay()) {
        try {
            planograma_sincronizar_pdvs();
        } catch (TouchPayErro $e) {
            $erro = $e->getMessage();
        }
    } else {
        $erro = conta_aviso_sem_touchpay();
    }
    ver('repor_lote', [
        'lote'   => $dados['lote'],
        'linhas' => array_map('repor_linha_tela', $dados['linhas']),
        'erro'   => $erro,
        // Lote que ja terminou nao vai somar mais nada.
        'parecidos' => array_filter($dados['linhas'], static fn (array $l): bool => in_array($l['status'], ['pendente', 'planograma', 'cadastro', 'erro'], true))
            ? repor_lotes_parecidos($dados['lote'], (int) $u['id']) : [],
    ], 'Repor em lote');
}

function rota_repor_sem_cadastro(array $u, int $id): void
{
    $dados = repor_lote_carregar($id, (int) $u['id']);
    if (!$dados) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Lote não encontrado'], 'Não encontrado');
    }
    $sem = array_values(array_filter($dados['linhas'], static fn($l) => $l['status'] === 'sem_cadastro'));
    $corpo = repor_sem_cadastro_csv($sem);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sem-cadastro-lote-' . $id . '.csv"');
    header('Content-Length: ' . strlen($corpo));
    echo $corpo;
    exit;
}

/** Uma linha por chamada: o servidor corta em ~30s e o TouchPay so aceita uma por item. */
function rota_api_repor_linha(array $u, int $lote, string $acao, int $linha): void
{
    exigir_csrf();
    try {
        $r = match ($acao) {
            'gravar'   => repor_gravar_linha($u, $lote, $linha),
            'corrigir' => repor_linha_corrigir($lote, $linha, (int) $u['id'],
                (string) (json_decode((string) file_get_contents('php://input'), true)['codigo'] ?? '')),
            'ignorar'  => repor_linha_ignorar($lote, $linha, (int) $u['id']),
            default    => repor_conferir_linha($lote, $linha, (int) $u['id']),
        };
    } catch (TouchPayErro $e) {
        json_resposta(['erro' => $e->getMessage()], 502);
    }
    if ($r === null) {
        json_resposta(['erro' => 'Linha não encontrada.'], 404);
    }
    json_resposta($r);
}

/** O que foi comprado e nao tem preco no planograma: um card por produto. */
function rota_sem_planograma(): void
{
    $dados  = sem_planograma_fila();
    $pdvs   = array_column(planograma_pdvs(), 'nome', 'id');
    $busca  = trim((string) ($_GET['q'] ?? ''));
    $filtro = (string) ($_GET['f'] ?? '');
    $filtro = isset($pdvs[$filtro]) || in_array($filtro, ['gtin', 'ignorados'], true) ? $filtro : '';
    $ordem  = isset(sem_planograma_ordens()[$_GET['ordem'] ?? '']) ? (string) $_GET['ordem'] : 'recentes';

    $procurar = static function (array $itens) use ($busca): array {
        foreach (array_filter(explode(' ', normalizar_texto($busca)), 'strlen') as $w) {
            $itens = array_filter($itens, static fn (array $p): bool =>
                str_contains(normalizar_texto($p['nome'] . ' ' . $p['original'] . ' ' . $p['ean']), $w));
        }
        return $itens;
    };
    $achados  = $procurar($dados['fila']);
    $sem_gtin = static fn (array $p): bool => $p['ean'] === '';
    $contagem = ['' => count($achados), 'gtin' => count(array_filter($achados, $sem_gtin)), 'ignorados' => count($procurar($dados['ignorados']))];
    foreach ($pdvs as $id => $_) {
        $contagem[$id] = count(array_filter($achados, static fn (array $p): bool => isset($p['pdvs'][$id])));
    }
    $itens = match (true) {
        $filtro === 'ignorados' => $procurar($dados['ignorados']),
        $filtro === 'gtin'      => array_filter($achados, $sem_gtin),
        $filtro !== ''          => array_filter($achados, static fn (array $p): bool => isset($p['pdvs'][(int) $filtro])),
        default                 => $achados,
    };
    $itens = sem_planograma_ordenar($itens, $ordem);
    $sync  = q1('SELECT status FROM sync_estado WHERE fonte = ?', [sync_chave('loja')]);

    ver('sem_planograma', $dados + compact('pdvs', 'busca', 'filtro', 'ordem', 'contagem', 'itens', 'sync'), 'Sem planograma');
}

/** Ignorar, devolver a fila ou cadastrar o codigo de barras de um produto dela. */
function rota_api_sem_planograma_produto(array $u): void
{
    exigir_csrf();
    $c     = corpo_json();
    $id    = (int) ($c['produto'] ?? 0);
    $dados = sem_planograma_fila();
    $p     = $dados['fila'][$id] ?? $dados['ignorados'][$id] ?? null;
    if (!$p) {
        json_resposta(['ok' => false, 'msg' => 'Este produto não está mais na fila. Atualize a página.'], 404);
    }
    if (($c['acao'] ?? '') !== 'codigo') {
        sem_planograma_ignorar($id, ($c['acao'] ?? '') === 'ignorar', (int) $u['id']);
        json_resposta(['ok' => true]);
    }
    $ean = ean_normalizado((string) ($c['ean'] ?? ''));
    if ($p['ean'] !== '' || $ean === null) {
        json_resposta(['ok' => false, 'msg' => $ean === null ? 'Código inválido: use 8, 12, 13 ou 14 números.' : 'Este produto já tem código.'], 422);
    }
    if (!produto_definir_ean($id, $ean)) {
        $dono = produto_por_ean($ean);
        json_resposta(['ok' => false, 'msg' => 'Este código já é de “' . nome_exibir((string) ($dono['descricao'] ?? 'outro produto'))
            . '”. Se for o mesmo produto, corrija o código no item da nota.', 'nota' => $p['nota_id']], 409);
    }
    json_resposta(['ok' => true]);
}

function rota_loja(array $u): void
{
    $busca   = trim((string) ($_GET['q'] ?? ''));
    $ordem   = isset(catalogo_ordens()[$_GET['ordem'] ?? '']) ? (string) $_GET['ordem'] : 'nome';
    // "1" e o link antigo, de quando o filtro era so uma caixa de marcar.
    $estoque = (string) ($_GET['estoque'] ?? '');
    $estoque = $estoque === '1' ? 'com' : (isset(catalogo_estoques()[$estoque]) ? $estoque : '');
    $mostrar = max(PRODUTOS_POR_PAGINA, (int) ($_GET['n'] ?? 0));

    $pdvs   = loja_resumo();
    $pdv_id = (int) ($_GET['pdv'] ?? 0);
    $pdv_id = in_array($pdv_id, array_map('intval', array_column($pdvs, 'id')), true) ? $pdv_id : 0;
    if ($pdv_id > 0 && $estoque === 'diverge') {
        $estoque = ''; // a conta das notas e da empresa inteira, nao de um PDV
    }

    $vendidos = loja_vendidos_30_dias();

    $todos = catalogo_agrupar(
        loja_listar('', 0, 'nome', '', 100000),
        array_column(loja_listar('', $pdv_id, 'nome', 'baixo', 100000), 'id'),
        $vendidos,
        $pdv_id === 0 ? produtos_saldo_notas((int) $u['id']) : [],
        $pdv_id
    );
    // As categorias que existem, antes de qualquer filtro.
    $categorias = array_values(array_unique(array_filter(array_column($todos, 'categoria'))));
    sort($categorias);
    $categoria = in_array($_GET['cat'] ?? '', $categorias, true) ? (string) $_GET['cat'] : '';

    if ($busca !== '') {
        $achados = array_flip(array_map('catalogo_chave', loja_listar($busca, 0, 'nome', '', 100000)));
        $todos = array_intersect_key($todos, $achados);
    }
    if ($categoria !== '') {
        $todos = array_filter($todos, static fn (array $p): bool => $p['categoria'] === $categoria);
    }
    // Por vencimento so entra quem tem vencimento.
    if ($ordem === 'validade') {
        $todos = array_filter($todos, static fn (array $p): bool => $p['validade'] !== null);
    }
    $contagem = ['' => count($todos)];
    foreach (catalogo_estoques() as $chave => $_) {
        $contagem[$chave] = count(array_filter(array_column($todos, $chave)));
    }
    if ($estoque !== '') {
        $todos = array_filter($todos, static fn (array $p): bool => $p[$estoque]);
    }
    $achou    = count($todos);
    $produtos = array_slice(catalogo_ordenar($todos, $ordem), 0, $mostrar);
    $totais   = loja_totais('', $pdv_id);
    $sync     = q1('SELECT status FROM sync_estado WHERE fonte = ?', [sync_chave('loja')]);

    ver('loja_lista', compact('produtos', 'achou', 'contagem', 'totais', 'pdvs', 'pdv_id', 'busca', 'ordem', 'estoque',
        'categorias', 'categoria', 'sync'), 'Catálogo');
}

/**
 * A ficha de um produto vista do Catalogo: a mesma de Produtos, com o voltar
 * para ca. Produto da loja que nunca veio em nota abre com o que a loja sabe.
 */
function rota_catalogo_ficha(array $u, int $externo): void
{
    $l = q1(
        'SELECT li.ean, li.descricao, li.unidade, li.produto_id
           FROM loja_itens li JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE li.externo_produto_id = ? AND p.ativo = 1 AND ' . conta_sql('p.conta_id') . '
       ORDER BY li.produto_id IS NULL LIMIT 1',
        [$externo]
    );
    if (!$l) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Este produto não está mais no catálogo da loja.'], 'Não encontrado');
    }
    $produto = $l['produto_id'] ? q1('SELECT * FROM produtos WHERE id = ?', [$l['produto_id']]) : null;
    produto_ficha($u, $produto ?? ['id' => 0] + $l, ['/catalogo', 'Catálogo']);
}

/**
 * A entrada da aba Loja: o que ha em cada area e onde esta a pendencia. So
 * le, e cada numero sai da mesma funcao que a tela de destino usa.
 */
function rota_loja_mapa(array $u): void
{
    $pdvs = loja_resumo();
    $dados = ['tem_loja' => (bool) $pdvs,
              'sync' => q1('SELECT status FROM sync_estado WHERE fonte = ?', [sync_chave('vendas')]),
              'lojinha' => null];

    if ($pdvs) {
        $hoje = date('Y-m-d');
        $mes  = vendas_relatorio(['de' => date('Y-m-01'), 'ate' => $hoje, 'agrupar' => 'produto'])['resultado'];
        $alvo = metas_alvos(0, custos_parametros(), [], metas_de_todos_pdvs($hoje))['faturamento'];
        $fora = sem_planograma_fila();
        $fator = avisos_config()['fator_minimo'];
        $dados += [
            'vencidos'  => promocoes_vencidos(),
            'itens'     => array_sum(array_column($pdvs, 'itens')),
            'n_pdvs'    => count($pdvs),
            'baixo'     => count(loja_listar('', 0, 'nome', 'baixo')),
            'fora'      => $fora['lidos'] ? count($fora['fila']) : null,
            'fator'     => $fator,
            'margem'    => avisos_margem($fator)['total'],
            'hoje'      => (float) vendas_relatorio(['de' => $hoje, 'ate' => $hoje, 'agrupar' => 'dia'])['resultado']['receita'],
            'mes'       => (float) $mes['receita'],
            'meta'      => meta_progresso((float) $mes['receita'], $alvo, ...metas_dias($hoje)),
        ];
    }
    if (lojinha_menu() && lojinha_tabelas_ok()) {
        $dados['lojinha'] = lojinha_pendencias() + ['link' => lojinha_url('/empresa')];
    }
    ver('loja_mapa', $dados, 'Loja');
}

/**
 * O resumo de Promocoes vem depois da tela: saber o que ja esta no ar exige
 * perguntar ao TouchPay, e a entrada da Loja nao pode esperar por ele.
 */
function rota_api_loja_promocoes(array $u): void
{
    session_write_close(); // o painel lento nao pode prender o toque seguinte
    $hoje = date('Y-m-d');
    $tp   = promocoes_touchpay();
    json_resposta([
        'pedem' => count(promocoes_sugeridas((int) $u['id'])['sugeridas']),
        'no_ar' => $tp === null ? null : count(array_filter($tp, static fn (array $l): bool =>
            $l['valido'] && $l['inicio'] <= $hoje && $l['fim'] >= $hoje)),
    ]);
}

function rota_produto_detalhe(array $u, int $id): void
{
    $produto = q1('SELECT * FROM produtos WHERE id = ?', [$id]);
    if (!$produto) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Produto nao encontrado'], 'Nao encontrado');
    }
    produto_ficha($u, $produto, ['/produtos', 'Produtos']);
}

/** @param array{0:string,1:string} $volta de onde se veio: endereco e nome da lista */
function produto_ficha(array $u, array $produto, array $volta): void
{
    $id = (int) $produto['id'];
    $historico = $id > 0 ? produto_historico($id, (int) $u['id']) : [];
    if (!$historico && $volta[0] === '/produtos') {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Voce nao tem compras desse produto'], 'Nao encontrado');
    }
    $stats = produto_estatisticas($historico);
    // Mesma informacao que a tela de bipar mostra: por quanto a loja vende e
    // quanto tem em estoque agora.
    $loja = loja_por_ean($produto['ean'], $id ?: null);
    // Entradas e saidas desde a primeira compra: antes dela nao havia o que sair.
    $desde  = $historico ? (substr((string) end($historico)['emissao'], 0, 10) ?: null) : date('Y-m-d', strtotime('-30 days'));
    $vendas = produto_vendas($id, $produto['ean'], $desde);
    $nome   = nome_exibir((string) ($loja[0]['descricao'] ?? $produto['descricao']));
    ver('produto_detalhe', compact('produto', 'historico', 'stats', 'loja', 'vendas', 'desde', 'nome', 'volta'), $nome);
}

/**
 * Sugestao de promocao para um item do espelho que esta perto de vencer.
 *
 * O endereco e PDV + produto do TouchPay: a validade, o estoque e o preco sao
 * de UM ponto de venda, e a promocao tambem. Nao o id da linha do espelho,
 * que muda a cada sync (ver promocao_url()).
 */
function rota_promocao(array $u, int $pdv_id, int $produto_externo): void
{
    $dados = promocao_dados($pdv_id, $produto_externo, (int) $u['id']);
    if (!$dados) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Item nao encontrado na loja'], 'Nao encontrado');
    }
    $dados['outros'] = promocoes_nos_pdvs([$produto_externo])[$produto_externo] ?? [];
    ver('promocao', $dados, 'Promoção');
}

/**
 * A aba Promocoes: o que pede promocao agora, o que tem de sair da
 * prateleira, e o que o app ja criou no TouchPay.
 */
function rota_promocoes(array $u): void
{
    // A lista do TouchPay primeiro: as sugestoes usam a mesma (uma ida so)
    // para tirar quem ja esta em promocao.
    $tp    = promocoes_touchpay();
    $lista = promocoes_sugeridas((int) $u['id']);

    $hoje = date('Y-m-d');
    $valendo = $encerradas = [];
    if ($tp !== null) {
        $todas = promocoes_enriquecer($tp);
        $valendo = array_values(array_filter($todas, static fn ($l) => $l['valido'] && $l['fim'] >= $hoje));
        usort($valendo, static fn ($a, $b) => [$a['fim'], $a['produto']] <=> [$b['fim'], $b['produto']]);
        $limite = date('Y-m-d', strtotime('-30 days'));
        $encerradas = array_values(array_filter($todas,
            static fn ($l) => ($l['fim'] < $hoje || !$l['valido']) && $l['fim'] >= $limite));
    }

    $vendeu = static fn (array $l): array => $l + ['vendeu' => $l['pdv_id'] === 0 ? null : promocao_vendeu($l)];
    usort($encerradas, static fn ($a, $b) => $b['fim'] <=> $a['fim']);

    $busca = trim((string) ($_GET['criar'] ?? ''));
    ver('promocoes', [
        'busca'      => $busca,
        'achados'    => promocoes_buscar($busca),
        'pdvs'       => array_column(loja_resumo(), 'nome', 'id'),
        'contagem'   => promocoes_contagem_por_pdv($lista['sugeridas'], $lista['retirar']),
        'sugeridas'  => $lista['sugeridas'],
        'pausadas'   => $lista['pausadas'],
        'retirar'    => $lista['retirar'],
        'retirados'  => promocoes_retirados_hoje(),
        'nos_pdvs'   => promocoes_nos_pdvs(array_map(static fn ($a) => $a['item']['externo_produto_id'], $lista['sugeridas'])),
        'tp_ok'      => $tp !== null,
        'valendo'    => array_map($vendeu, $valendo),
        'encerradas' => array_map($vendeu, array_slice($encerradas, 0, 15)),
        // Com o painel respondendo, a lista de la ja mostra o que deu certo;
        // daqui so falta o que ele recusou. Fora do ar, o diario inteiro.
        'locais'     => $tp !== null ? promocoes_locais(20, true) : promocoes_locais(),
        'sync'       => q1('SELECT status FROM sync_estado WHERE fonte = ?', [sync_chave('loja')]),
    ], 'Promoções');
}

/** Descarta (ou devolve) as sugestoes marcadas: {itens: [{pdv, produto}], devolver}. */
function rota_api_promocao_descartar(array $u): void
{
    exigir_csrf();
    $c = corpo_json();
    $feitos = 0;
    foreach (array_slice((array) ($c['itens'] ?? []), 0, 100) as $i) {
        $feitos += (int) promocao_descartar($u, (int) ($i['pdv'] ?? 0), (int) ($i['produto'] ?? 0), !empty($c['devolver']));
    }
    json_resposta($feitos ? ['ok' => true] : ['ok' => false, 'erro' => 'Este item mudou na loja. Atualize a página.'], $feitos ? 200 : 422);
}

/** Cria a promocao no TouchPay. 409 quando o preco mudou desde que a tela abriu. */
function rota_api_promocao_criar(array $u): void
{
    exigir_csrf();
    try {
        $r = promocao_criar($u, corpo_json());
        json_resposta($r, $r['ok'] ? 200 : (($r['conflito'] ?? false) ? 409 : 422));
    } catch (TouchPayErro $e) {
        json_resposta(['ok' => false, 'erro' => $e->getMessage()], 502);
    } catch (Throwable $e) {
        // Erro daqui (banco, tipo, o que for): vai para o log inteiro e para a
        // tela em uma linha, em JSON — pagina de erro em HTML no meio de um
        // fetch so dizia "500" e mais nada.
        error_log('promocao_criar: ' . $e);
        json_resposta(['ok' => false, 'erro' => 'Erro no app: ' . $e->getMessage()], 500);
    }
}

function rota_produto_vincular_ean(array $u, int $id): void
{
    exigir_csrf();
    $ean = (string) ($_POST['ean'] ?? '');
    if (produto_definir_ean($id, $ean)) {
        flash('ok', 'EAN vinculado. Agora bipar esse codigo encontra este produto.');
    } else {
        flash('erro', 'Nao deu para vincular: codigo invalido ou ja usado por outro produto.');
    }
    redirecionar('/produtos/' . $id);
}

// =====================================================================
// Lancamento manual
// =====================================================================

function rota_manual(array $u, string $m): void
{
    if ($m !== 'POST') {
        $lojas = q('SELECT id, nome, cnpj, municipio, uf FROM estabelecimentos ORDER BY nome LIMIT 500');
        ver('manual', ['lojas' => $lojas], 'Nota manual');
    }

    exigir_csrf();

    $loja_id   = (int) ($_POST['loja_id'] ?? 0);
    $loja_nome = trim((string) ($_POST['loja_nome'] ?? ''));
    $cnpj      = so_digitos($_POST['cnpj'] ?? '');
    $municipio = trim((string) ($_POST['municipio'] ?? ''));
    $uf        = trim((string) ($_POST['uf'] ?? ''));
    $emissao   = data_mysql($_POST['emissao'] ?? '') ?? date('Y-m-d H:i:s');
    $itens_in  = is_array($_POST['itens'] ?? null) ? $_POST['itens'] : [];

    $itens = [];
    foreach ($itens_in as $it) {
        $desc = trim((string) ($it['descricao'] ?? ''));
        $vu   = num_br($it['valor_unitario'] ?? '');
        if ($desc === '' && $vu <= 0) {
            continue; // linha vazia do formulario
        }
        if ($desc === '') {
            flash('erro', 'Todo item precisa de descrição.');
            redirecionar('/manual');
        }
        $itens[] = $it;
    }

    if (!$itens) {
        flash('erro', 'Informe pelo menos um item.');
        redirecionar('/manual');
    }
    if ($loja_id <= 0 && $loja_nome === '') {
        flash('erro', 'Informe o fornecedor.');
        redirecionar('/manual');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $estab_id = $loja_id > 0
            ? $loja_id
            : estabelecimento_resolver($cnpj ?: null, $loja_nome, $municipio ?: null, $uf ?: null);

        $nota_id = inserir('notas', [
            'usuario_id'         => (int) $u['id'],
            'estabelecimento_id' => $estab_id,
            'emissao'            => $emissao,
            'origem'             => 'manual',
            'status'             => 'ok',
            'processado_em'      => date('Y-m-d H:i:s'),
        ]);

        $total = 0.0;
        $n = 0;
        foreach ($itens as $it) {
            $n++;
            $qtde = num_br($it['quantidade'] ?? 1);
            if ($qtde <= 0) {
                $qtde = 1.0;
            }
            $vu    = num_br($it['valor_unitario'] ?? 0);
            $vtot  = round($qtde * $vu, 2);
            $total += $vtot;

            $produto_id = produto_resolver([
                'descricao' => $it['descricao'] ?? '',
                'ean'       => $it['ean'] ?? null,
                'codigo'    => $it['codigo'] ?? null,
                'unidade'   => $it['unidade'] ?? null,
            ], $estab_id);

            inserir('itens', [
                'nota_id'            => $nota_id,
                'produto_id'         => $produto_id,
                'item_num'           => $n,
                'descricao_original' => mb_substr(trim((string) $it['descricao']), 0, 255),
                'cod_interno'        => mb_substr(trim((string) ($it['codigo'] ?? '')), 0, 60) ?: null,
                'ean_original'       => mb_substr(trim((string) ($it['ean'] ?? '')), 0, 20) ?: null,
                'quantidade'         => $qtde,
                'unidade'            => mb_substr(trim((string) ($it['unidade'] ?? '')), 0, 10) ?: null,
                'valor_unitario'     => $vu,
                'valor_total'        => $vtot,
                // Lancamento manual: o valor digitado ja e o que foi pago.
                'valor_total_liquido'    => $vtot,
                'valor_unitario_liquido' => $vu,
            ]);
        }

        exec_sql('UPDATE notas SET valor_produtos = ?, valor_total = ? WHERE id = ?', [$total, $total, $nota_id]);
        $pdo->commit();

        // O codigo do rascunho volta para a tela da nota apagar so ele do aparelho.
        $rascunho = preg_replace('/[^a-z0-9]/', '', (string) ($_POST['rascunho'] ?? '')) ?: '1';
        redirecionar('/notas/' . $nota_id . '?lancada=' . $rascunho);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('nota manual: ' . $ex->getMessage());
        flash('erro', 'Não consegui salvar a nota. Nada foi gravado, e o que você digitou continua aqui.');
        redirecionar('/manual');
    }
}

// =====================================================================
// Importar notas por planilha
// =====================================================================

function rota_importar_modelo(string $formato): never
{
    try {
        if ($formato === 'xlsx') {
            $corpo = planilha_modelo_xlsx();
            $tipo  = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } else {
            $corpo = planilha_modelo_csv();
            $tipo  = 'text/csv; charset=utf-8';
        }
    } catch (Throwable $ex) {
        flash('erro', $ex->getMessage());
        redirecionar('/importar');
    }
    header('Content-Type: ' . $tipo);
    header('Content-Disposition: attachment; filename="modelo-notas.' . $formato . '"');
    header('Content-Length: ' . strlen($corpo));
    header('Cache-Control: no-store');
    echo $corpo;
    exit;
}

/** GET: tela de envio. POST: le o arquivo e mostra a previa (nada e gravado ainda). */
function rota_importar(array $u, string $m): void
{
    if ($m !== 'POST') {
        ver('importar', ['previa' => null, 'erros' => []], 'Importar planilha');
    }

    exigir_csrf();
    $arq = $_FILES['arquivo'] ?? null;
    $erro_envio = null;
    if (!is_array($arq) || ($arq['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $erro_envio = 'Escolha um arquivo .xlsx ou .csv.';
    } elseif ($arq['error'] !== UPLOAD_ERR_OK) {
        $erro_envio = 'O envio falhou (código ' . (int) $arq['error'] . '). Tente de novo.';
    } elseif ($arq['size'] > PLANILHA_MAX_BYTES) {
        $erro_envio = 'Arquivo grande demais (máximo 2 MB).';
    }
    if ($erro_envio !== null) {
        flash('erro', $erro_envio);
        redirecionar('/importar');
    }

    try {
        $res = planilha_agrupar(planilha_ler($arq['tmp_name'], (string) $arq['name']));
    } catch (Throwable $ex) {
        flash('erro', $ex->getMessage());
        redirecionar('/importar');
    }

    // Quais notas ja estao no app (mesma chave, ja processada)
    foreach ($res['notas'] as &$nota) {
        $nota['existente'] = null;
        if ($nota['chave'] !== null) {
            $ja = q1(
                'SELECT id FROM notas WHERE usuario_id = ? AND chave = ? AND status = ?',
                [(int) $u['id'], $nota['chave'], 'ok']
            );
            $nota['existente'] = $ja ? (int) $ja['id'] : null;
        }
    }
    unset($nota);

    iniciar_sessao();
    $token = bin2hex(random_bytes(16));
    if (!$res['erros'] && $res['notas']) {
        $_SESSION['importacao'] = ['token' => $token, 'notas' => $res['notas']];
    } else {
        unset($_SESSION['importacao']);
    }

    ver('importar', [
        'previa' => $res['notas'],
        'erros'  => $res['erros'],
        'token'  => $token,
        'arquivo' => (string) $arq['name'],
    ], 'Importar planilha');
}

/** POST: grava o que a previa mostrou. */
function rota_importar_confirmar(array $u): void
{
    exigir_csrf();
    iniciar_sessao();
    $imp = $_SESSION['importacao'] ?? null;
    $token = (string) ($_POST['token'] ?? '');
    if (!is_array($imp) || $token === '' || !hash_equals((string) $imp['token'], $token)) {
        flash('erro', 'A prévia expirou. Envie a planilha de novo.');
        redirecionar('/importar');
    }
    unset($_SESSION['importacao']); // um clique duplo nao grava duas vezes

    $importadas = $ignoradas = $falhas = 0;
    $ultima = null;
    $msgs = [];
    foreach ($imp['notas'] as $nota) {
        $r = planilha_gravar($nota, (int) $u['id']);
        if ($r['status'] === 'importada') {
            $importadas++;
            $ultima = $r['nota_id'];
        } elseif ($r['status'] === 'ignorada') {
            $ignoradas++;
        } else {
            $falhas++;
            $msgs[] = $nota['rotulo'] . ': ' . $r['mensagem'];
        }
    }

    if ($importadas > 0) {
        $txt = $importadas . ' nota(s) importada(s)';
        if ($ignoradas > 0) {
            $txt .= ', ' . $ignoradas . ' já existia(m)';
        }
        flash('ok', $txt . '.');
    } elseif ($ignoradas > 0 && $falhas === 0) {
        flash('info', 'Nenhuma nota nova: as ' . $ignoradas . ' da planilha já estavam no app.');
    }
    foreach ($msgs as $msg) {
        flash('erro', 'Não gravei ' . $msg);
    }

    redirecionar($importadas === 1 && $ultima !== null && $falhas === 0 ? '/notas/' . $ultima : '/notas');
}

// =====================================================================
// API
// =====================================================================

function rota_api_nota_nova(array $u): void
{
    exigir_csrf();
    $dados = corpo_json();
    $qr = trim((string) ($dados['qrcode'] ?? ''));

    if ($qr === '') {
        json_resposta(['erro' => 'QR Code vazio'], 422);
    }
    if (chave_do_qrcode($qr) === null) {
        json_resposta([
            'erro' => 'Este não é o QR Code de um cupom fiscal. Procure o quadradinho impresso no fim do cupom.',
        ], 422);
    }
    if (stripos($qr, 'nfce.fazenda.sp.gov.br') === false) {
        json_resposta([
            'erro' => 'Por enquanto só leio cupons de São Paulo. Lance esta nota manualmente.',
        ], 422);
    }

    $r = nota_criar_pendente((int) $u['id'], $qr);

    if ($r['duplicada']) {
        $existente = q1('SELECT status FROM notas WHERE id = ?', [$r['nota_id']]);

        if ($existente && $existente['status'] === 'revisar') {
            json_resposta(['nota_id' => $r['nota_id'], 'duplicada' => false, 'ok' => true, 'erro' => null, 'revisar' => true]);
        }

        // Nota que travou em "processando" (ou deu erro) nao pode bloquear
        // uma nova tentativa: reabre e dispara de novo.
        if ($existente && $existente['status'] !== 'ok') {
            nota_reabrir($r['nota_id'], (int) $u['id']);
            $d = nota_coletar($r['nota_id'], $qr);
            json_resposta([
                'nota_id'    => $r['nota_id'],
                'duplicada'  => false,
                'reprocessa' => true,
                'ok'         => $d['ok'],
                'erro'       => $d['ok'] ? null : nota_erro_texto($d['erro']),
            ], $d['ok'] ? 202 : 502);
        }

        json_resposta([
            'nota_id'   => $r['nota_id'],
            'duplicada' => true,
            'mensagem'  => 'Essa nota já foi lançada.',
        ]);
    }

    $d = nota_coletar($r['nota_id'], $qr);
    json_resposta([
        'nota_id'   => $r['nota_id'],
        'duplicada' => false,
        'ok'        => $d['ok'],
        'erro'      => $d['ok'] ? null : nota_erro_texto($d['erro']),
    ], $d['ok'] ? 202 : 502);
}

function rota_api_nota_status(array $u, int $id): void
{
    $n = q1(
        'SELECT n.id, n.status, n.erro_msg, n.valor_total, est.nome AS loja,
                (SELECT COUNT(*) FROM itens i WHERE i.nota_id = n.id) AS itens
           FROM notas n
      LEFT JOIN estabelecimentos est ON est.id = n.estabelecimento_id
          WHERE n.id = ? AND n.usuario_id = ?',
        [$id, $u['id']]
    );
    if (!$n) {
        json_resposta(['erro' => 'nota nao encontrada'], 404);
    }
    json_resposta([
        'nota_id'  => (int) $n['id'],
        'status'   => $n['status'],
        'itens'    => (int) $n['itens'],
        'loja'     => $n['loja'],
        'total'    => $n['valor_total'] !== null ? (float) $n['valor_total'] : null,
        'erro_msg' => $n['status'] === 'erro' ? nota_erro_texto($n['erro_msg']) : null,
    ]);
}

function rota_api_produto(array $u): void
{
    $ean = (string) ($_GET['ean'] ?? '');
    $p = produto_por_ean($ean);
    if (!$p) {
        // Nunca comprado nao quer dizer desconhecido: a loja pode ter o
        // produto na prateleira, e o preco de venda ja ajuda.
        json_resposta([
            'encontrado' => false,
            'ean'        => ean_normalizado($ean),
            'loja'       => loja_resposta_api($ean, null),
            'custos'     => custos_variavel_atual(),
            'minimos'    => margens_minimos(),
        ]);
    }
    $hist  = produto_historico((int) $p['id'], (int) $u['id']);
    $stats = produto_estatisticas($hist);
    $loja  = loja_resposta_api($p['ean'], (int) $p['id']);
    // O custo que interessa na prateleira e o do que esta la, nao o da ultima
    // nota: ver produto_custo_estoque().
    $estoque = 0.0;
    foreach ($loja as $l) {
        $estoque += (float) ($l['estoque'] ?? 0);
    }
    $custo_estoque = produto_custo_estoque($hist, $estoque);
    if (!$hist) {
        json_resposta([
            'encontrado' => false,
            'ean'        => $p['ean'],
            'mensagem'   => 'Produto conhecido, mas voce ainda nao comprou.',
            'loja'       => $loja,
            'custos'     => custos_variavel_atual(),
            'minimos'    => margens_minimos(),
        ]);
    }
    json_resposta([
        'encontrado' => true,
        // Para a conta de "vale a pena comprar por X" acontecer na hora, sem
        // uma ida ao servidor por tecla digitada.
        'custos'     => custos_variavel_atual(),
        'minimos'    => margens_minimos(),
        'custo_estoque' => $custo_estoque + ['estoque' => $estoque],
        'produto_id' => (int) $p['id'],
        'descricao'  => $p['descricao'],
        'nome'       => $loja[0]['nome'] ?? nome_exibir((string) $p['descricao']),
        'miniatura'  => $loja[0]['miniatura'] ?? produto_miniatura(nome_exibir((string) $p['descricao']), null),
        'ean'        => $p['ean'],
        'url'        => '/produtos/' . $p['id'],
        'stats'      => $stats,
        'loja'       => $loja,
        'ultimas'    => array_map(static fn($h) => [
            'data'     => data_fmt($h['emissao']),
            'loja'     => $h['loja'] ?? '-',
            'unitario' => (float) $h['valor_unitario'],
            'qtd'      => (float) $h['quantidade'],
            'unidade'  => $h['unidade'],
            // Caixa aberta: o preco do outro lado, ja escrito.
            'outro'    => $h['preco_caixa'] === null ? null
                        : ($h['como_caixa']
                            ? moeda($h['preco_unidade']) . ' a unidade'
                            : 'caixa com ' . qtd_fmt($h['por_caixa']) . ': ' . moeda($h['preco_caixa'])),
        ], array_slice($hist, 0, 5)),
    ]);
}

/** Preco de venda e estoque da loja, no formato que a tela de bipar espera. */
function loja_resposta_api(?string $ean, ?int $produto_id): array
{
    $linhas = loja_por_ean($ean, $produto_id);
    $total  = array_sum(array_map('floatval', array_column($linhas, 'estoque')));
    return array_map(static fn($l) => [
        'pdv'        => $l['pdv'],
        'curto'      => pdv_curto((string) $l['pdv']),
        'externo'    => (int) $l['externo_produto_id'],
        'baixo'      => produto_estoque_baixo($l, $total),
        // Validade de quem esta zerado e de lote que ja saiu.
        'validade'   => (float) $l['estoque'] > 0 ? validade_estado($l['validade']) : null,
        'nome'       => nome_exibir((string) $l['descricao']),
        'miniatura'  => produto_miniatura(nome_exibir((string) $l['descricao']), $l['imagem']),
        'preco'      => $l['preco_venda'] === null ? null : (float) $l['preco_venda'],
        'estoque'    => (float) $l['estoque'],
        'reservado'  => (float) $l['reservado'],
        'descricao'  => $l['descricao'],
        'atualizado' => data_fmt($l['atualizado_em']),
    ], $linhas);
}

/** Dispara a sincronizacao do TouchPay. */
function rota_loja_sincronizar(array $u): void
{
    exigir_csrf();
    $r = sync_coletar_loja();
    json_resposta($r, $r['ok'] ? 200 : 422);
}

/** Quantos cards a tela Margens mostra por vez. */
const MARGENS_POR_PAGINA = 30;

/** Quais produtos estao com o preco baixo demais para pagar a conta: um card por produto. */
function rota_margens(): void
{
    $min    = margens_minimos();
    $linhas = margens_listar();
    $pdvs   = array_column($linhas, 'pdv_nome', 'pdv_id');
    asort($pdvs);
    $pdv_id = isset($pdvs[(int) ($_GET['pdv'] ?? 0)]) ? (int) $_GET['pdv'] : 0;
    if ($pdv_id) {
        $linhas = array_filter($linhas, static fn (array $l): bool => (int) $l['pdv_id'] === $pdv_id);
    }
    $todos  = margens_agrupar($linhas, loja_vendidos_30_dias(), $min, margens_ignorados());

    // "ok" e "acima2" eram os nomes de antes: endereco guardado continua abrindo.
    $filtro = ['ok' => 'saudavel', 'acima2' => ''][$_GET['filtro'] ?? ''] ?? (string) ($_GET['filtro'] ?? '');
    $ruins  = ['prejuizo', 'aperto', 'alerta'];
    if (!in_array($filtro, ['', ...$ruins, 'saudavel', 'sem_custo', 'ignorado', 'atencao', 'abaixo2'], true)) {
        $filtro = '';
    }
    $busca  = trim((string) ($_GET['q'] ?? ''));
    $ordem  = isset(margens_ordens()[$_GET['ordem'] ?? '']) ? (string) $_GET['ordem'] : ($filtro === 'sem_custo' ? 'giro' : 'fator');

    $achados = $todos;
    foreach (array_filter(explode(' ', normalizar_texto($busca)), 'strlen') as $w) {
        $achados = array_filter($achados, static fn (array $p): bool =>
            str_contains(normalizar_texto($p['nome'] . ' ' . $p['ean'] . ' ' . $p['codigo'] . ' ' . $p['categoria']), $w));
    }
    $itens = array_filter($achados, static fn (array $p): bool => match ($filtro) {
        ''        => true,
        'atencao' => in_array($p['faixa'], $ruins, true),
        // Fator com duas casas: 1,998 (preco arredondado em centavos) conta como 2x.
        'abaixo2' => $p['fator'] !== null && round($p['fator'], 2) < MARGEM_FATOR_ALVO,
        default   => $p['faixa'] === $filtro,
    });
    $achou = count($itens);
    $itens = array_slice(margens_ordenar($itens, $ordem), 0, max(MARGENS_POR_PAGINA, min(2000, (int) ($_GET['n'] ?? 0))));

    ver('margens', [
        'geral'      => margens_contagem($todos),
        'conta'      => margens_contagem($achados),
        'abaixo2'    => count(array_filter($achados, static fn (array $p): bool => $p['fator'] !== null && round($p['fator'], 2) < MARGEM_FATOR_ALVO)),
        'saude'      => margens_saude($todos),
        'menor'      => $todos ? min(array_map(static fn (array $p): float => $p['fator'] ?? INF, $todos)) : INF,
        'na_mao'     => count(array_filter($todos, static fn (array $p): bool => $p['faixa'] === 'sem_custo' && $p['estoque'] > 0)),
        'resolvidos' => margens_resolvidos($todos),
        'taxas'      => margens_taxas(),
        'fontes'     => margens_fontes(array_column($itens, 'produto_id')),
        'sync'       => q1('SELECT status FROM sync_estado WHERE fonte = ?', [sync_chave('loja')]),
    ] + compact('itens', 'min', 'filtro', 'busca', 'ordem', 'pdvs', 'pdv_id', 'achou'), 'Margens');
}

/** Itens de nota por nome, para achar de onde vem o custo de um produto. */
function rota_api_margens_notas(): void
{
    json_resposta(['ok' => true, 'itens' => margens_procurar_nota((string) ($_GET['q'] ?? ''))]);
}

/** Tirar da fila "sem custo", devolver, ou ligar o produto ao item de nota dele. */
function rota_api_margens_produto(array $u): void
{
    exigir_csrf();
    $c = corpo_json();
    $chave = (string) ($c['chave'] ?? '');
    $linha = current(array_filter(margens_listar(), static fn (array $l): bool => (string) $l['chave'] === $chave));
    if (!$linha) {
        json_resposta(['ok' => false, 'msg' => 'Este produto não está mais na prateleira. Atualize a página.'], 404);
    }
    if (($c['acao'] ?? '') === 'devolver') {
        exec_sql('DELETE FROM margens_ignorados WHERE conta_id = ? AND chave = ?', [(int) conta_atual(), $chave]);
        json_resposta(['ok' => true]);
    }
    if ($linha['custo'] !== null) {
        json_resposta(['ok' => false, 'msg' => 'Este produto já tem custo. Atualize a página.'], 409);
    }
    if (($c['acao'] ?? '') === 'ignorar') {
        exec_sql('INSERT IGNORE INTO margens_ignorados (conta_id, chave, usuario_id, criado_em) VALUES (?, ?, ?, ?)',
            [(int) conta_atual(), $chave, (int) $u['id'], date('Y-m-d H:i:s')]);
        json_resposta(['ok' => true]);
    }
    // Ligar: o produto da nota (sem codigo) ganha o codigo da prateleira.
    $id = (int) ($c['produto'] ?? 0);
    $p  = q1('SELECT p.ean FROM produtos p WHERE p.id = ? AND EXISTS (SELECT 1 FROM itens i JOIN notas n ON n.id = i.nota_id
              WHERE i.produto_id = p.id AND ' . conta_notas_sql('n.usuario_id') . ')', [$id]);
    if (!$p || (string) $p['ean'] !== '' || !$linha['ean']) {
        json_resposta(['ok' => false, 'msg' => 'Este item da nota já tem outro código. Corrija o código dentro da nota.'], 422);
    }
    if (!produto_definir_ean($id, (string) $linha['ean'])) {
        json_resposta(['ok' => false, 'msg' => 'O código deste produto já é de outro cadastro. Corrija o código dentro da nota.'], 409);
    }
    // O mesmo vinculo que a sincronizacao faz pelo codigo, sem esperar por ela.
    exec_sql('UPDATE loja_itens SET produto_id = ? WHERE ean = ? AND produto_id IS NULL', [$id, $linha['ean']]);
    json_resposta(['ok' => true]);
}

/**
 * Pede as duas coletas de uma vez — e o que o puxar-para-atualizar chama.
 *
 * Mesma trava do cron (`sync_disparar_pendentes`): puxar a tela dez vezes
 * seguidas nao vira dez idas ao TouchPay. Quando as duas fontes estao dentro
 * do intervalo, a resposta diz "nada a fazer" e o gesto so recarrega.
 */
function rota_api_sincronizar(array $u): void
{
    exigir_csrf();
    $corpo = corpo_json();

    // A janela so vem da tela de Vendas, que manda a que esta filtrada: e
    // assim que "reconferir este periodo" virou o mesmo gesto das outras
    // telas, em vez de um botao proprio.
    $r = sync_puxar(
        data_iso($corpo['de'] ?? null),
        data_iso($corpo['ate'] ?? null)
    );

    // `disparou` continua no corpo porque o gesto le esse campo para decidir
    // se vale a pena esperar antes de recarregar.
    json_resposta($r + ['disparou' => true]);
}

/**
 * O nome de um codigo de barras, para a tela Mercado.
 *
 * Tela de gondola: responde rapido ou nao responde. A consulta externa tem
 * quatro segundos de paciencia e, falhando, devolve nome nulo — o preco
 * continua sendo digitado do mesmo jeito.
 */
function rota_api_ean(array $u): void
{
    json_resposta(mercado_nome((string) ($_GET['codigo'] ?? ''), (int) $u['id']));
}

/**
 * Guarda o nome que a pessoa digitou para um codigo.
 *
 * E o degrau que faz a base ficar boa justamente nos produtos que ELA compra
 * — os de limpeza e os de padaria, que base de fora nenhuma tem.
 */
function rota_api_ean_gravar(array $u): void
{
    exigir_csrf();
    $corpo = corpo_json();

    $ean  = mercado_chave($corpo['codigo'] ?? '');
    $nome = trim((string) ($corpo['nome'] ?? ''));
    if ($ean === null || $nome === '') {
        json_resposta(['ok' => false, 'erro' => 'codigo ou nome faltando'], 422);
    }

    ean_nome_gravar($ean, $nome, 'usuario');
    json_resposta(['ok' => true, 'codigo' => $ean, 'nome' => $nome]);
}

/** Placar das duas importacoes, para a tela desenhar a barra de progresso. */
function rota_api_sync_estado(array $u): void
{
    json_resposta([
        'loja'   => sync_estado('loja'),
        'vendas' => sync_estado('vendas'),
    ]);
}

/** Relatorio de vendas: filtros livres e o que sobra depois dos custos. */
/**
 * Os filtros da secao Vendas. As duas telas leem os mesmos, entao trocar de
 * aba nao perde o periodo nem o PDV que a pessoa escolheu.
 */
function vendas_filtros_da_url(): array
{
    $periodos = vendas_periodos_tela();
    $texto = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $de  = data_iso($texto('de'));
    $ate = data_iso($texto('ate'));
    $periodo = $texto('periodo');
    if (!isset($periodos[$periodo])) {
        // Endereco so com datas (dashboard, favorito): o atalho igual acende; senao e escolhido a mao.
        $periodo = $de || $ate ? 'datas' : 'dias30';
        $de  ??= $ate;
        $ate ??= date('Y-m-d');
        foreach ($periodos as $k => [, $pde, $pate]) {
            if ($texto('periodo') === '' && $periodo === 'datas' && [$pde, $pate] === [$de, $ate]) {
                $periodo = $k;
            }
        }
    }
    if ($periodo !== 'datas') {
        [, $de, $ate] = $periodos[$periodo];
    } elseif ($de > $ate) {
        [$de, $ate] = [$ate, $de];
    }
    // Vale o nome de hoje e tambem uma grafia antiga guardada no endereco.
    $categoria = $texto('categoria');
    $grafias = [];
    if ($categoria !== '') {
        foreach (vendas_categorias() as $nome => $lista) {
            if (vendas_categoria_chave($nome) === vendas_categoria_chave($categoria)) {
                [$categoria, $grafias] = [$nome, $lista];
            }
        }
        $grafias = $grafias ?: [$categoria];
    }
    return [
        'periodo'   => $periodo,
        'de'        => $de,
        'ate'       => $ate,
        'pdv_id'    => (int) $texto('pdv_id'),
        'forma'     => $texto('forma'),
        'categoria' => $categoria,
        'categorias' => $grafias ?: null,
        'agrupar'   => isset(vendas_agrupamentos()[$texto('agrupar')]) ? $texto('agrupar') : 'produto',
        'ordem'     => $texto('ordem') === 'qtd' ? 'qtd' : 'valor',
        'por'       => $texto('por') === 'valor' ? 'valor' : '',
        'busca'     => $texto('q'),
        'origem'    => $texto('o') === 'inicio' ? 'inicio' : '',
    ];
}

/** O endereco de uma das duas telas com os filtros de agora e a troca pedida. */
function vendas_url(string $tela, array $f, array $troca = []): string
{
    $q = $troca + [
        'periodo' => $f['periodo'], 'de' => $f['de'], 'ate' => $f['ate'], 'pdv_id' => $f['pdv_id'], 'forma' => $f['forma'],
        'categoria' => $f['categoria'], 'agrupar' => $f['agrupar'] === 'produto' ? '' : $f['agrupar'], 'ordem' => $f['ordem'] === 'valor' ? '' : $f['ordem'],
        'por' => $f['por'], 'q' => $f['busca'], 'o' => $f['origem'],
    ];
    if ($q['periodo'] !== 'datas') {
        unset($q['de'], $q['ate']);
    }
    return $tela . '?' . http_build_query(array_filter($q, static fn ($v): bool => $v !== '' && $v !== 0 && $v !== null));
}

/** O que as duas telas de Vendas mostram no topo. */
function vendas_topo(array $f): array
{
    return [
        'f' => $f, 'pdvs' => array_map('nome_exibir', array_column(vendas_pdvs(), 'nome', 'id')), 'formas' => vendas_formas_rotulos(),
        'categorias' => array_keys(vendas_categorias()),
        'sync' => q1('SELECT status, atualizado_em FROM sync_estado WHERE fonte = ?', [sync_chave('vendas')]),
        // Antes disto nao ha venda baixada: periodo vazio la atras nao quer dizer que nao vendeu.
        'primeira' => (string) qv('SELECT DATE(MIN(v.data_hora)) FROM vendas v WHERE ' . conta_venda_sql('v.pdv_id')),
    ];
}

/** "Vendas", ou "Detalhes de hoje" para quem veio do "Ver detalhes" da capa. */
function vendas_titulo(array $f): string
{
    return $f['origem'] !== 'inicio' ? 'Vendas' : 'Detalhes ' . ([
        'hoje' => 'de hoje', 'ontem' => 'de ontem', 'semana' => 'da semana', 'mes' => 'de ' . mes_nome($f['de']),
        'passado' => 'de ' . mes_nome($f['de']), 'dias30' => 'dos últimos 30 dias',
    ][$f['periodo']] ?? 'do período');
}

/** As formas de pagamento com nome de gente, para os filtros e as listas. */
function vendas_formas_rotulos(): array
{
    return ['Debit' => 'Débito', 'Credit' => 'Crédito', 'Pix' => 'Pix', 'Voucher' => 'Voucher'];
}

/**
 * Cor de cada forma de pagamento no grafico do dashboard, em ordem fixa —
 * nunca por tamanho da fatia, senao o mix mudando de mes trocaria a cor de
 * quem o usuario decorou como "aquele verde e o Pix". Paleta categorica
 * validada (contraste CVD nos pares vizinhos) via a skill de dataviz.
 */
function vendas_formas_cores(): array
{
    return [
        'Debit'   => 'var(--grafico-1)',
        'Credit'  => 'var(--grafico-2)',
        'Pix'     => 'var(--grafico-3)',
        'Voucher' => 'var(--grafico-4)',
    ];
}

/** Quantas vendas a lista mostra por pagina. */
const VENDAS_TRANSACOES_POR_PAGINA = 40;

/**
 * Cada compra do periodo, com os produtos que sairam nela.
 *
 * O resumo responde "o que vende mais"; esta tela responde "o que saiu agora ha
 * pouco" e "o que essa pessoa levou junto".
 */
function rota_vendas_transacoes(array $u): void
{
    $f      = vendas_filtros_da_url();
    $dias   = vendas_transacoes_dias($f);
    $pag    = vendas_paginacao(array_sum(array_column($dias, 'n')), (int) ($_GET['p'] ?? 1), VENDAS_TRANSACOES_POR_PAGINA);
    $linhas = vendas_transacoes($f, $pag);
    $itens  = vendas_itens_das(array_column($linhas, 'id'));

    ver('vendas_transacoes', vendas_topo($f) + compact('linhas', 'itens', 'pag', 'dias'), vendas_titulo($f));
}

/** Quantas linhas o "O que vendeu" mostra por vez. */
const VENDAS_LINHAS_POR_VEZ = 20;

/**
 * O detalhamento de um periodo, um so para o app: chega-se por Loja > Vendas e
 * pelo "Ver detalhes" da capa.
 */
function rota_vendas(array $u): void
{
    $f    = vendas_filtros_da_url();
    $topo = vendas_topo($f);
    // A busca e so da lista de baixo: o resultado do periodo nao muda com ela.
    $r = vendas_relatorio(['busca' => ''] + $f);

    $linhas = $r['linhas'];
    foreach ($linhas as &$l) {
        $l['nome'] = vendas_grupo_rotulo($r['agrupar'], $l, $topo['formas']);
    }
    unset($l);
    if (in_array($r['agrupar'], ['dia', 'mes', 'hora', 'semana'], true)) {
        $sinal = in_array($r['agrupar'], ['dia', 'mes'], true) ? -1 : 1;
        usort($linhas, static fn (array $a, array $b): int => $sinal * strnatcmp((string) $a['grupo'], (string) $b['grupo']));
    }
    foreach ($linhas as $i => &$l) {
        $l['posicao'] = $i + 1;
    }
    unset($l);
    foreach (array_filter(explode(' ', normalizar_texto($f['busca'])), 'strlen') as $w) {
        $linhas = array_filter($linhas, static fn (array $l): bool => str_contains(normalizar_texto($l['nome'] . ' ' . $l['ean'] . ' ' . $l['grupo']), $w));
    }

    // Forma de pagamento, PDV e custo fixo sao da venda inteira: com categoria
    // filtrada, a conta honesta e so a dos itens.
    $por_pdv = [];
    $antes = $evolucao = null;
    if ($f['categoria'] === '') {
        foreach ($topo['pdvs'] as $id => $nome) {
            $por_pdv[$id] = ['nome' => $nome] + vendas_relatorio(['busca' => '', 'agrupar' => 'forma', 'pdv_id' => $id] + $f)['resultado'];
        }
        uasort($por_pdv, static fn (array $a, array $b): int => $b['receita'] <=> $a['receita']);
        $trecho = vendas_comparar_com($f['periodo'], $f['de'], $f['ate'], vendas_corte($topo['sync'], date('Y-m-d H:i:s')), date('Y-m-d'));
        if ($trecho) {
            $antes = vendas_total_entre($trecho[0], $trecho[1], ['pdv_id' => $f['pdv_id'], 'forma' => $f['forma']]) + ['nome' => $trecho[2]];
        }
        $evolucao = vendas_evolucao($f);
    }
    $achou  = count($linhas);
    $linhas = array_slice($linhas, 0, max(VENDAS_LINHAS_POR_VEZ, min(3000, (int) ($_GET['n'] ?? 0))));
    $n_vendas = $f['categoria'] === '' ? (int) $r['resultado']['vendas'] : array_sum(array_column(vendas_transacoes_dias(['busca' => ''] + $f), 'n'));

    ver('vendas_relatorio', $topo + compact('r', 'linhas', 'achou', 'por_pdv', 'antes', 'evolucao', 'n_vendas'), vendas_titulo($f));
}

/**
 * O pedaco que abre ao tocar num produto vendido (capa e tela de vendas):
 * em quais PDVs ele saiu e, com dias=1, em quais dias. Volta so o HTML do
 * miolo, sem layout — quem pede e o produto-vendido.js, que o encaixa
 * dentro da linha tocada.
 */
function rota_vendas_produto(array $u): void
{
    $grupo = (string) ($_GET['grupo'] ?? '');
    $f = [
        'de'     => data_iso($_GET['de'] ?? null),
        'ate'    => data_iso($_GET['ate'] ?? null),
        'pdv_id' => (int) ($_GET['pdv_id'] ?? 0),
        'forma'  => (string) ($_GET['forma'] ?? ''),
    ];
    $d = $grupo !== '' ? vendas_produto_onde_dobrar(vendas_produto_onde($grupo, $f)) : null;
    $com_dias = !empty($_GET['dias']);

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    require APP . '/views/_produto_vendido.php';
    exit;
}

/** Dashboard de vendas: KPIs principais + cards visuais. */
function rota_dashboard(array $u): void
{
    $periodos = vendas_periodos();
    $chave = $_GET['periodo'] ?? 'mes';
    $periodo = $periodos[$chave] ?? $periodos['mes'];
    [$rotulo, $de, $ate] = $periodo;

    $pdv_id = (int) ($_GET['pdv_id'] ?? 0);

    $f = ['de' => $de, 'ate' => $ate, 'agrupar' => 'produto'];
    if ($pdv_id) {
        $f['pdv_id'] = $pdv_id;
    }
    $r = vendas_relatorio($f);
    $res = $r['resultado'];

    // Comparação com período anterior (mesmo tamanho)
    $dias = (int) $res['dias'];
    $de_ant = date('Y-m-d', strtotime($de . ' -' . $dias . ' days'));
    $ate_ant = date('Y-m-d', strtotime($de . ' -1 day'));
    $r_ant = vendas_relatorio(['de' => $de_ant, 'ate' => $ate_ant, 'agrupar' => 'produto'] + ($pdv_id ? ['pdv_id' => $pdv_id] : []));
    $res_ant = $r_ant['resultado'];

    // Variações
    $var = static fn(float $atual, float $anterior): ?float => $anterior > 0 ? (($atual - $anterior) / $anterior * 100) : null;
    $variacao = [
        'receita'  => $var($res['receita'], $res_ant['receita']),
        'cmv'      => $var($res['cmv'], $res_ant['cmv']),
        'taxa'     => $var($res['taxa'], $res_ant['taxa']),
        'fixos'    => $var($res['fixos'], $res_ant['fixos']),
        'lucro'    => $var($res['lucro'], $res_ant['lucro']),
        'margem'   => $var($res['margem'], $res_ant['margem']),
        'vendas'   => $var($res['vendas'], $res_ant['vendas']),
    ];

    // Tudo que sai alem da mercadoria, num numero so: sem ele o leitor faz
    // "faturamento - mercadoria" e nao chega no lucro que esta ao lado.
    $outros = static fn(array $x): float => (float) $x['taxa'] + (float) $x['condominio']
        + (float) $x['franquia'] + (float) $x['imposto'] + (float) $x['fixos'];
    $custos_outros = $outros($res);
    $variacao['outros'] = $var($custos_outros, $outros($res_ant));

    // Top produtos por contribuição
    $top = array_slice($r['linhas'], 0, 5);

    // Formas de pagamento para mini cards e para o grafico
    $formas_map = vendas_formas_rotulos();
    $formas_cores = vendas_formas_cores();

    // Faturamento dia a dia do periodo, pro grafico de barras. So vale a
    // pena com mais de um dia — "Hoje" ja e um unico numero, os KPIs de cima
    // ja contam essa historia.
    $barras_dia = [];
    if ($dias > 1) {
        $r_dia = vendas_relatorio(['de' => $de, 'ate' => $ate, 'agrupar' => 'dia'] + ($pdv_id ? ['pdv_id' => $pdv_id] : []));
        $por_dia = [];
        foreach ($r_dia['linhas'] as $l) {
            $por_dia[(string) $l['grupo']] = (float) $l['receita'];
        }
        $barras_dia = grafico_alturas_diarias(grafico_serie_diaria($por_dia, $de, $ate));
    }

    $pdvs = vendas_pdvs();

    // As integracoes que moravam no pe da lista de notas.
    $touchpay = ['loja' => loja_resumo(), 'vendas' => vendas_resumo()];
    foreach (['loja', 'vendas'] as $fonte) {
        $touchpay['sync'][$fonte] = q1('SELECT status, mensagem, atualizado_em FROM sync_estado WHERE fonte = ?', [sync_chave($fonte)]);
    }

    ver('dashboard', compact(
        'touchpay',
        'res', 'res_ant', 'variacao', 'custos_outros', 'top', 'formas_map', 'formas_cores',
        'barras_dia', 'r', 'chave', 'rotulo', 'de', 'ate', 'periodos', 'pdv_id', 'pdvs'
    ), 'Dashboard');
}

/** Metas do mes: quanto entrou, quanto falta e se o ritmo chega la. */
function rota_metas(array $u): void
{
    $hoje = date('Y-m-d');
    $mes  = is_string($_GET['mes'] ?? null) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $_GET['mes']) ? min($_GET['mes'], date('Y-m')) : date('Y-m');
    $de    = $mes . '-01';
    $ate   = min(date('Y-m-t', strtotime($de)), $hoje);
    $corre = $mes === date('Y-m');

    $pdvs   = array_map('nome_exibir', array_column(vendas_pdvs(), 'nome', 'id'));
    $pdv_id = (int) ($_GET['pdv_id'] ?? 0);
    $pdv_id = isset($pdvs[$pdv_id]) ? $pdv_id : 0;
    $p      = custos_parametros();

    // Uma conta por recorte: a empresa (0) e cada PDV, sempre contra a meta dele.
    $contas = [];
    foreach ([0, ...array_keys($pdvs)] as $id) {
        $r = vendas_relatorio(['de' => $de, 'ate' => $ate, 'agrupar' => 'forma', 'pdv_id' => $id])['resultado'];
        [$dia, $no_mes] = metas_dias($ate);
        $alvos = metas_alvos($id, $p, metas_do_pdv($id), $id ? null : metas_de_todos_pdvs($ate));
        // PDV aberto no meio do mes: a meta vale so dos dias em que ele existia.
        $inaug = $id ? metas_inauguracao($id) : null;
        if ($id) {
            $ab = metas_abertura($inaug, $ate);
            $alvos['faturamento'] *= $ab['fracao'];
            $alvos['lucro']       *= $ab['fracao'];
            if ($ab['no_mes'] > 0) {
                [$dia, $no_mes] = [$ab['corridos'], $ab['no_mes']];
            }
        }
        $contas[$id] = [
            'nome'    => $pdvs[$id] ?? '',
            'fat'     => meta_situacao(meta_progresso($r['receita'], $alvos['faturamento'], $dia, $no_mes), $dia, $no_mes, $corre),
            'luc'     => meta_situacao(meta_progresso($r['lucro'], $alvos['lucro'], $dia, $no_mes), $dia, $no_mes, $corre),
            'propria' => $alvos['propria'], 'inaug' => $inaug, 'vendas' => (int) $r['vendas'], 'dia' => $dia, 'no_mes' => $no_mes,
        ];
    }
    $c = $contas[$pdv_id];

    $plano = [];
    foreach (['fat' => false, 'luc' => true] as $k => $lucro) {
        $plano[$k] = $c[$k]['tem_meta'] ? metas_breakdown_diario($c[$k]['meta'], $c[$k]['realizado'], $de, $ate, $pdv_id ?: null, $c['inaug'], $lucro)['diario'] : [];
    }

    // Mes anterior ate o mesmo ponto. Lucro nao tem corte por hora: compara
    // dias inteiros, ate ontem, dos dois lados.
    $sync  = q1('SELECT status, atualizado_em FROM sync_estado WHERE fonte = ?', [sync_chave('vendas')]);
    $antes = ['fat' => null, 'luc' => null];
    $trecho = vendas_comparar_com($corre ? 'mes' : 'passado', $de, $ate, vendas_corte($sync, date('Y-m-d H:i:s')), $hoje);
    if ($trecho) {
        $v = vendas_total_entre($trecho[0], $trecho[1], ['pdv_id' => $pdv_id]);
        $antes['fat'] = [$c['fat']['realizado'], $v['total'], $trecho[2]];
    }
    $ontem = $corre ? date('Y-m-d', strtotime('-1 day')) : $ate;
    if ($ontem >= $de) {
        $ini = date('Y-m-01', strtotime($de . ' -1 day'));
        $fim = $corre ? min(date('Y-m-t', strtotime($ini)), substr($ini, 0, 8) . substr($ontem, 8)) : date('Y-m-t', strtotime($ini));
        $lucro = static fn (string $d, string $a): float => (float) vendas_relatorio(['de' => $d, 'ate' => $a, 'agrupar' => 'forma', 'pdv_id' => $pdv_id])['resultado']['lucro'];
        if (vendas_total_entre($ini . ' 00:00:00', $fim . ' 23:59:59', ['pdv_id' => $pdv_id])['n'] > 0) {
            $antes['luc'] = [$corre ? $lucro($de, $ontem) : $c['luc']['realizado'], $lucro($ini, $fim),
                $corre ? 'De ' . data_fmt($ini) . ' a ' . data_fmt($fim) : mes_nome($ini) . ' inteiro'];
        }
    }

    // Ultimos 12 meses. "first day of": no dia 31, "-1 month" pularia setembro.
    $meses = [];
    for ($i = 0; $i < 12; $i++) {
        $d = date('Y-m', strtotime("first day of -$i months"));
        $meses[$d] = ucfirst(mes_nome($d . '-01')) . ' de ' . substr($d, 0, 4);
    }
    $meses += [$mes => ucfirst(mes_nome($de)) . ' de ' . substr($mes, 0, 4)];

    ver('metas', compact('mes', 'de', 'ate', 'corre', 'meses', 'pdvs', 'pdv_id', 'contas', 'c', 'plano', 'antes', 'sync') + [
        'empresa' => ['fat' => (float) $p['meta_faturamento'], 'luc' => (float) $p['meta_lucro']],
        'soma'    => metas_de_todos_pdvs($ate) !== [],
        'primeira' => (string) qv('SELECT DATE(MIN(v.data_hora)) FROM vendas v WHERE ' . conta_venda_sql('v.pdv_id')),
    ], 'Metas');
}

/**
 * Configuracoes: tudo que e botao e ajuste, junto e longe das telas de numero.
 * Cada aba grava na propria rota e volta para ela.
 */
function rota_config(array $u, string $metodo): void
{
    $aba = ['/config' => 'menu', '/config/sync' => 'sync', '/config/pdvs' => 'pdvs', '/config/pdvs/unificar' => 'unificar',
            '/config/metas' => 'metas', '/config/taxas' => 'taxas'][rota_atual()] ?? null;
    if ($aba === null) {
        http_response_code(404);
        ver('erro', ['codigo' => 404, 'mensagem' => 'Pagina nao encontrada'], 'Nao encontrado');
    }

    if ($metodo === 'POST') {
        exigir_csrf();

        // Dois PDVs que sempre foram o mesmo container viram um so. Nao tem
        // desfazer: o nome digitado e conferido aqui tambem, nao so na tela.
        if ($aba === 'unificar') {
            $de   = (int) ($_POST['de'] ?? 0);
            $para = (int) ($_POST['para'] ?? 0);
            $nome = array_column(loja_pdvs_todos(), 'nome', 'id')[$de] ?? '';
            if ($nome === '' || normalizar_texto((string) ($_POST['confirma'] ?? '')) !== normalizar_texto((string) $nome)) {
                flash('erro', 'Nada foi unificado: o nome digitado não é o do ponto de venda que some.');
                redirecionar('/config/pdvs/unificar?de=' . $de . '&para=' . $para);
            }
            $r = loja_pdvs_unificar($de, $para);
            flash($r['ok'] ? 'ok' : 'erro', $r['msg']);
            redirecionar('/config/pdvs/unificar');
        // Quais pontos de venda contam no app. Vem a lista dos marcados; quem
        // nao veio, desliga.
        } elseif ($aba === 'pdvs' && isset($_POST['pdvs_enviados'])) {
            $ligados = array_map('intval', (array) ($_POST['pdvs'] ?? []));
            $datas   = (array) ($_POST['inauguracao'] ?? []);
            foreach (loja_pdvs_todos() as $pdv) {
                loja_pdv_ativo((int) $pdv['id'], in_array((int) $pdv['id'], $ligados, true));
                if (array_key_exists($pdv['id'], $datas)) {
                    loja_pdv_inauguracao((int) $pdv['id'], (string) $datas[$pdv['id']]);
                }
            }
            flash('ok', 'Pontos de venda atualizados.');
        } elseif ($aba === 'metas' && (int) ($_POST['pdv_id'] ?? 0) > 0) {
            // Meta de um container so. Campo em branco apaga: o PDV passa a
            // nao ter meta, e nao a herdar a da empresa.
            $id = (int) $_POST['pdv_id'];
            $n = metas_salvar_pdv($id, $_POST);
            flash($n > 0 ? 'ok' : 'erro', $n > 0 ? 'Metas salvas.' : 'Nada para salvar.');
            redirecionar('/config/metas?pdv=' . $id);
        } elseif ($aba === 'taxas' && isset($_POST['previa'])) {
            json_resposta(config_taxas_previa($_POST));
        } elseif ($aba === 'taxas' && isset($_POST['imposto_ativo'])) {
            // O botao liga/desliga do imposto: so a chave, nada mais do formulario.
            if (!(conta_separada() && conta_atual() === null)) {
                $ativo = $_POST['imposto_ativo'] === '1';
                custos_imposto_definir($ativo);
                flash('ok', $ativo ? 'Imposto ligado: volta a entrar no lucro e nas margens.'
                                   : 'Imposto desligado: lucro e margens agora sem o Simples.');
            }
            redirecionar('/config/taxas');
        } elseif ($aba === 'taxas' && isset($_POST['excluir_vigencia'])) {
            // Desfaz uma troca de taxa: daquele dia em diante volta a anterior.
            custos_excluir_vigencia((int) $_POST['excluir_vigencia']);
            flash('ok', 'Mudança apagada. Aquele período volta à taxa anterior.');
            $id = (int) ($_POST['pdv_id'] ?? 0);
            redirecionar('/config/taxas' . ($id > 0 ? '?pdv=' . $id : ''));
        } elseif ($aba === 'taxas') {
            // Taxas e percentuais sobre a venda tem data: com "valem a partir
            // de", o que vendeu antes continua com a taxa velha. O resto
            // (fixos, CMV) segue pelo caminho de sempre. No PDV, campo em
            // branco apaga a excecao e devolve aquele custo ao padrao.
            $id = (int) ($_POST['pdv_id'] ?? 0);
            $desde = data_iso($_POST['desde'] ?? null);
            try {
                [$n, $resto] = custos_salvar_datadas($id, $_POST, $desde);
            } catch (PDOException $e) {
                // git pull feito e setup.php ainda nao: sem a tabela do historico.
                flash('erro', 'Falta criar a tabela do histórico de taxas: rode o setup.php e tente de novo.');
                redirecionar('/config/taxas' . ($id > 0 ? '?pdv=' . $id : ''));
            }
            $n += $id > 0 ? custos_salvar_pdv($id, $resto) : custos_salvar($resto);
            flash($n > 0 ? 'ok' : 'erro', $n > 0
                ? ($desde ? 'Salvo. As taxas novas valem a partir de ' . data_fmt($desde) . '.' : 'Salvo.')
                : 'Nada para salvar.');
            redirecionar('/config/taxas' . ($id > 0 ? '?pdv=' . $id : ''));
        } else {
            $n = custos_salvar($_POST);
            flash($n > 0 ? 'ok' : 'erro', $n > 0 ? 'Metas salvas.' : 'Nada para salvar.');
        }

        redirecionar(rota_atual());
    }

    $p          = custos_parametros();
    $pdvs       = loja_pdvs_todos();
    $unificados = loja_pdvs_unificados();

    // Qual PDV a aba Taxas esta editando. Zero e o padrao, que vale para todos
    // os que nao tem excecao. So PDV ativo entra: os desligados nao pagam nada
    // no app.
    $ativos    = array_column(array_filter($pdvs, static fn (array $x): bool => (int) $x['ativo'] === 1), 'nome', 'id');
    $pdv_taxas = (int) ($_GET['pdv'] ?? 0);
    $pdv_taxas = isset($ativos[$pdv_taxas]) ? $pdv_taxas : 0;
    $overrides = $pdv_taxas > 0 ? custos_overrides_pdv($pdv_taxas) : [];
    // O campo do PDV mostra o que vale hoje nele, datado ou nao: a excecao
    // sem data por baixo, a ultima mudanca datada ate hoje por cima.
    foreach (custos_chaves_datadas() as $chave) {
        $v = $pdv_taxas > 0 ? custos_vigencia_em(custos_vigencias(), $pdv_taxas, $chave, date('Y-m-d')) : null;
        if ($v !== null) {
            $overrides[$chave] = (float) $v['valor'];
        }
    }
    $mudancas = $aba === 'taxas' ? custos_vigencias_do($pdv_taxas) : [];
    // A aba Metas usa o mesmo seletor e a mesma chave de URL: e o mesmo
    // gesto de "estou editando este container".
    $metas_pdv = metas_do_pdv($pdv_taxas);
    // Imposto nao e por PDV (e por CNPJ) e nao e editavel (e calculado), entao
    // so aparece como informacao na aba padrao, nao na de cada container.
    $imposto = null;
    if ($aba === 'taxas' && $pdv_taxas === 0) {
        $rbt12 = custos_rbt12();
        $meses = custos_meses_atividade(custos_inicio_atividade(), date('Y-m-d'));
        $imposto = [
            'rbt12'       => $rbt12,
            'faixa'       => custos_faixa_simples($rbt12),
            'efetiva'     => custos_aliquota_efetiva_simples($rbt12),
            'proximidade' => custos_proximidade_faixa_simples($rbt12),
            'meses'       => $meses,
            // Com menos de 12 meses de atividade o RBT12 acima ja saiu
            // anualizado — a tela precisa avisar, senao o numero parece
            // maior do que a venda real do periodo.
            'anualizado'  => $meses < 12,
        ];
    }
    $loja   = loja_resumo();
    $sync   = ['loja' => sync_estado('loja'), 'vendas' => sync_estado('vendas')];
    $cron   = cron_formatar(q1('SELECT * FROM sync_estado WHERE fonte = ?', ['cron']));
    $no_cron  = conta_para_o_cron();
    $situacao = config_situacao_sync($cron, $sync, $no_cron === [null] || in_array(conta_atual(), $no_cron, true));

    // Conta nova: os campos de taxa e de meta abrem vazios, nao com zero.
    $passos = primeiros_passos();
    $taxas_novas = $passos !== null && !$passos['taxas']['feito'];
    $metas_novas = $passos !== null && !$passos['metas']['feito'];
    $dados = compact('aba', 'p', 'pdvs', 'unificados', 'loja', 'sync', 'cron', 'situacao', 'ativos', 'pdv_taxas', 'overrides',
        'mudancas', 'metas_pdv', 'imposto', 'taxas_novas', 'metas_novas');

    // As metas dos PDVs ativos, inteiras (sem a proporcao de quem abriu no meio do mes).
    $soma = ['meta_faturamento' => 0.0, 'meta_lucro' => 0.0];
    $com_meta = 0;
    foreach (array_keys($ativos) as $id) {
        $m = metas_do_pdv((int) $id);
        $com_meta += $m['meta_faturamento'] !== null || $m['meta_lucro'] !== null ? 1 : 0;
        $soma['meta_faturamento'] += (float) $m['meta_faturamento'];
        $soma['meta_lucro']       += (float) $m['meta_lucro'];
    }
    $dados += ['soma' => $soma, 'com_meta' => $com_meta];

    if ($aba === 'menu') {
        $conta = tp_conta_tabelas_ok() ? tp_conta_do_usuario((int) $u['id']) : null;
        $cofre = tp_cofre_ler((int) $u['id']);
        $dados['touchpay'] = $conta === null ? 'Não conectado'
            : ($cofre && tp_conta_confere($conta, $cofre['email']) ? 'Conectado neste aparelho' : 'Falta a senha neste aparelho');
        $dados['aviso']   = avisos_config();
        $dados['aparelhos'] = avisos_tabelas_ok() ? (int) qv('SELECT COUNT(*) FROM push_inscricoes WHERE conta_id = ?', [avisos_conta()]) : 0;
        $dados['com_taxa'] = count(array_filter(array_keys($ativos), static fn ($id): bool =>
            (bool) array_diff_key(custos_overrides_pdv((int) $id), metas_padrao()) || custos_vigencias_do((int) $id)));
    } elseif ($aba === 'sync') {
        $dados['hoje']   = vendas_relatorio(['de' => date('Y-m-d'), 'ate' => date('Y-m-d'), 'agrupar' => 'dia'])['resultado'];
        $dados['ultimo'] = sync_ultimo();
        $dados['vendas'] = vendas_resumo();
        $dados['ritmo']  = array_column(sync_fontes(), 'minutos', 'nome');
        // Com a senha no config.php o agendamento entra sozinho; sem, so com um token recente.
        $dados['sozinho'] = conta_legada() && tp_configurado();
    } elseif ($aba === 'metas') {
        $dados['mes_atual'] = config_resultado_mes($pdv_taxas);
        $dados['fracao'] = $pdv_taxas > 0 ? metas_abertura(metas_inauguracao($pdv_taxas), date('Y-m-d'))['fracao'] : 1.0;
    } elseif ($aba === 'unificar') {
        $dados['de']   = (int) ($_GET['de'] ?? 0);
        $dados['para'] = (int) ($_GET['para'] ?? 0);
        $dados['previa'] = loja_pdvs_unificar_previa($dados['de'], $dados['para']);
    }

    $titulo = ['sync' => 'Sincronizar', 'pdvs' => 'Pontos de venda', 'unificar' => 'Unificar pontos de venda',
               'metas' => 'Metas', 'taxas' => 'Taxas e custos'][$aba] ?? null;
    ver('config', $dados, ($titulo !== null ? $titulo . ' · ' : '') . 'Configurações');
}

/** Receita e lucro do mes corrente ate hoje, da mesma conta da aba Vendas. */
function config_resultado_mes(int $pdv_id = 0): array
{
    return vendas_relatorio(['de' => date('Y-m-01'), 'ate' => date('Y-m-d'), 'agrupar' => 'produto']
        + ($pdv_id > 0 ? ['pdv_id' => $pdv_id] : []))['resultado'];
}

/**
 * O que um salvar de Taxas faria no lucro deste mes, sem salvar.
 *
 * Nao ha segunda conta: grava pelo caminho de sempre dentro de uma transacao,
 * pergunta o lucro ao mesmo relatorio da aba Vendas e desfaz tudo.
 *
 * @return array{antes:float, depois:float, receita:float}
 */
function config_taxas_previa(array $post): array
{
    $pdv   = (int) ($post['pdv_id'] ?? 0);
    $antes = config_resultado_mes($pdv);
    db()->beginTransaction();
    try {
        if (isset($post['excluir_vigencia'])) {
            custos_excluir_vigencia((int) $post['excluir_vigencia']);
        } elseif (isset($post['imposto_ativo'])) {
            custos_imposto_definir($post['imposto_ativo'] === '1');
        } else {
            [, $resto] = custos_salvar_datadas($pdv, $post, data_iso($post['desde'] ?? null));
            $pdv > 0 ? custos_salvar_pdv($pdv, $resto) : custos_salvar($resto);
        }
        $depois = config_resultado_mes($pdv);
    } finally {
        db()->rollBack();
        custos_vigencias(true);
    }
    return ['antes' => round($antes['lucro'], 2), 'depois' => round($depois['lucro'], 2), 'receita' => round($antes['receita'], 2)];
}

/**
 * Dispara a coleta de vendas. Sem corpo, o proprio app decide a janela:
 * primeira carga puxa 12 meses, depois so o que falta.
 */
function rota_vendas_sincronizar(array $u): void
{
    exigir_csrf();
    $corpo = corpo_json();

    // Janela explicita: e o unico jeito de alcancar um buraco no meio do mes.
    // O sync automatico so volta 3 dias da ultima venda, entao lote perdido la
    // atras ficaria inalcancavel por mais que se clique em "buscar novas".
    $de  = data_iso($corpo['de'] ?? null);
    $ate = data_iso($corpo['ate'] ?? null);
    if ($de !== null && $ate !== null) {
        $r = sync_coletar_vendas($de, $ate);
        json_resposta($r, $r['ok'] ? 200 : 422);
    }

    $dias = (int) ($corpo['dias'] ?? 0);
    $r = $dias > 0
        ? sync_coletar_vendas(date('Y-m-d', strtotime('-' . $dias . ' days')), date('Y-m-d'))
        : sync_coletar_vendas();

    json_resposta($r, $r['ok'] ? 200 : 422);
}

/** Callback do fluxo de vendas. Mesmo token compartilhado dos outros fluxos. */
function rota_vendas_callback(): void
{
    $p = vendas_callback_normalizar(corpo_json());

    $esperado = (string) cfg('n8n_token');
    $recebido = $p['token'] !== '' ? $p['token'] : (string) ($_SERVER['HTTP_X_TOKEN'] ?? '');

    if ($esperado === '' || $esperado === 'TROQUE-ME' || !hash_equals($esperado, $recebido)) {
        json_resposta(['erro' => 'token invalido'], 401);
    }

    $r = vendas_processar_callback($p);
    json_resposta($r, $r['ok'] ? 200 : 422);
}

/** Callback do fluxo TouchPay. Mesmo token compartilhado do fluxo da NFC-e. */
function rota_loja_callback(): void
{
    $p = loja_callback_normalizar(corpo_json());

    $esperado = (string) cfg('n8n_token');
    $recebido = $p['token'] !== '' ? $p['token'] : (string) ($_SERVER['HTTP_X_TOKEN'] ?? '');

    if ($esperado === '' || $esperado === 'TROQUE-ME' || !hash_equals($esperado, $recebido)) {
        json_resposta(['erro' => 'token invalido'], 401);
    }

    $r = loja_processar_callback($p);
    json_resposta($r, $r['ok'] ? 200 : 422);
}

/** Callback do n8n. Autenticado pelo token compartilhado. */
function rota_callback(): void
{
    // Normaliza antes de autenticar: no formato achatado o token vem
    // repetido dentro das linhas, nao no envelope.
    $p = callback_normalizar(corpo_json());

    $esperado = (string) cfg('n8n_token');
    $recebido = $p['token'] !== '' ? $p['token'] : (string) ($_SERVER['HTTP_X_TOKEN'] ?? '');

    if ($esperado === '' || $esperado === 'TROQUE-ME' || !hash_equals($esperado, $recebido)) {
        json_resposta(['erro' => 'token invalido'], 401);
    }

    $r = nota_processar_callback($p, 'revisar'); // o n8n so traz nota lida pelo QR Code
    json_resposta($r, $r['ok'] ? 200 : 422);
}

/**
 * Configuracoes > TouchPay: cada usuario conecta a propria conta.
 *
 * O e-mail e a senha vao para um cookie cifrado neste aparelho; o banco so
 * guarda o vinculo usuario -> conta (app/touchpay_conta.php). Conectar testa o
 * login na hora: senha errada nao chega a ser guardada em lugar nenhum.
 */
function rota_config_touchpay(array $u, string $m): void
{
    $uid = (int) $u['id'];
    $tabelas_ok = tp_conta_tabelas_ok();
    $erro = null;
    $email_digitado = '';

    if ($m === 'POST') {
        exigir_csrf();
        $acao = (string) ($_POST['acao'] ?? '');

        if (!$tabelas_ok) {
            flash('erro', 'Falta criar as tabelas da conta TouchPay: rode o setup.php e tente de novo.');
            redirecionar('/config/touchpay');
        }

        if ($acao === 'conectar') {
            $email_digitado = trim((string) ($_POST['tp_email'] ?? ''));
            $senha = (string) ($_POST['tp_senha'] ?? '');
            try {
                $jwt = tp_entrar($email_digitado, $senha);
                $antes = tp_conta_do_usuario($uid);
                $conta_id = tp_conta_vincular($uid, $email_digitado);
                tp_cofre_gravar($email_digitado, $senha, $uid);
                // O login ja deu um token: guardado, o cron comeca a puxar a
                // loja desta conta na proxima passada, sem esperar outro toque.
                tp_token_guardar($conta_id, $jwt);
                flash('ok', $antes && $antes['conta_id'] !== $conta_id
                    ? 'Conta TouchPay trocada. O login funcionou e ficou guardado só neste aparelho.'
                    : 'Conectado. O login funcionou e ficou guardado só neste aparelho.');
                redirecionar('/config/touchpay');
            } catch (TouchPayErro $e) {
                $erro = $e->getMessage();
            } catch (RuntimeException $e) {
                $erro = $e->getMessage();
            }
            unset($senha);
        } elseif ($acao === 'testar') {
            $cofre = tp_cofre_ler($uid);
            if (!$cofre) {
                flash('erro', 'Este aparelho não tem a senha do TouchPay. Conecte de novo.');
            } else {
                try {
                    tp_entrar($cofre['email'], $cofre['senha']);
                    flash('ok', 'O TouchPay aceitou o login.');
                } catch (TouchPayErro $e) {
                    flash('erro', $e->getMessage());
                }
            }
            redirecionar('/config/touchpay');
        } elseif ($acao === 'esquecer') {
            tp_cofre_apagar();
            flash('ok', 'Senha apagada deste aparelho. Os outros aparelhos continuam conectados.');
            redirecionar('/config/touchpay');
        } elseif ($acao === 'desconectar') {
            tp_cofre_apagar();
            // O token guardado iria deixar o cron seguir por ate uma hora com a
            // conta de quem acabou de sair. Um socio na mesma conta renova o
            // dele no proximo toque.
            $vinculo = tp_conta_do_usuario($uid);
            if ($vinculo) {
                try {
                    exec_sql('DELETE FROM touchpay_tokens WHERE conta_id = ?', [$vinculo['conta_id']]);
                } catch (PDOException $e) {
                    // tabela ainda nao criada: nada a apagar
                }
            }
            tp_conta_desvincular($uid);
            flash('ok', 'Desconectado. A senha foi apagada deste aparelho.');
            redirecionar('/config/touchpay');
        }
    }

    $conta = $tabelas_ok ? tp_conta_do_usuario($uid) : null;
    $cofre = tp_cofre_ler($uid);
    // Cookie de uma conta e vinculo de outra (trocou de conta em outro
    // aparelho): este aparelho precisa da senha nova.
    $neste_aparelho = $conta && $cofre && tp_conta_confere($conta, $cofre['email']);

    ver('config_touchpay', [
        'tabelas_ok'     => $tabelas_ok,
        'conta'          => $conta,
        'neste_aparelho' => $neste_aparelho,
        'email'          => $neste_aparelho ? tp_email_mascarado($cofre['email']) : null,
        'outros'         => $conta ? max(0, tp_conta_usuarios($conta['conta_id']) - 1) : 0,
        'erro'           => $erro,
        'email_digitado' => $email_digitado,
        'autenticado_em' => $conta ? config_touchpay_token($conta['conta_id']) : null,
        'ultimo'         => sync_ultimo(),
    ], 'TouchPay · Configurações');
}

/** Quando o TouchPay aceitou o login desta conta pela ultima vez, ou null. */
function config_touchpay_token(int $conta_id): ?string
{
    try {
        return qv('SELECT criado_em FROM touchpay_tokens WHERE conta_id = ?', [$conta_id]) ?: null;
    } catch (PDOException $e) {
        return null; // tabela ainda nao criada
    }
}

// =====================================================================
// Avisos por notificacao
// =====================================================================

/** Configuracoes > Avisos: ligar, dias de validade, margem minima, teste. */
function rota_config_avisos(array $u, string $m): void
{
    $ok = avisos_tabelas_ok();
    if ($m === 'POST') {
        exigir_csrf();
        if (!$ok) {
            flash('erro', 'Falta criar as tabelas dos avisos: rode o setup.php e tente de novo.');
            redirecionar('/config/avisos');
        }
        $acao = (string) ($_POST['acao'] ?? 'salvar');
        if ($acao === 'testar') {
            $n = push_notificar(avisos_conta(), 'Alpha Market', 'Teste: as notificações estão funcionando.', '/config/avisos');
            flash($n > 0 ? 'ok' : 'erro', $n > 0 ? 'Teste enviado a ' . $n . ' aparelho(s).'
                : 'Nenhum aparelho recebeu. Ative as notificações neste aparelho primeiro.');
        } elseif ($acao === 'rodar') {
            $l = avisos_rodar(conta_atual(), true);
            flash('ok', $l ? 'Checagem feita. ' . implode(' · ', array_map(
                static fn (string $x): string => (string) preg_replace('/^aviso \w+: /', '', $x), $l))
                : 'Checagem feita: nada a avisar agora.');
        } elseif ($acao === 'remover') {
            exec_sql('DELETE FROM push_inscricoes WHERE id = ? AND conta_id = ?', [(int) ($_POST['id'] ?? 0), avisos_conta()]);
            flash('ok', 'Aparelho removido: ele não recebe mais os avisos.');
        } else {
            avisos_salvar(isset($_POST['ligado']), (int) ($_POST['dias_validade'] ?? 10),
                (float) str_replace(',', '.', (string) ($_POST['fator_minimo'] ?? '2')));
            if (avisos_por_tipo()) {
                avisos_salvar_tipos(isset($_POST['validade']), isset($_POST['margem']));
            }
            flash('ok', 'Avisos salvos.');
        }
        redirecionar('/config/avisos');
    }

    $cfg = avisos_config();
    $aparelhos = [];
    $publica = '';
    $validade = $margem = null;
    if ($ok) {
        $aparelhos = q('SELECT i.id, i.endpoint, i.endpoint_hash, i.enviado_em, i.criado_em, u.nome
                          FROM push_inscricoes i LEFT JOIN usuarios u ON u.id = i.usuario_id
                         WHERE i.conta_id = ? ORDER BY i.criado_em', [avisos_conta()]);
        $publica  = push_chave()['publica'];
        $validade = avisos_validade($cfg['dias_validade']);
        $margem   = avisos_margem($cfg['fator_minimo']);
    }
    ver('config_avisos', compact('ok', 'cfg', 'aparelhos', 'publica', 'validade', 'margem'), 'Avisos · Configurações');
}

/** Guarda a inscricao de push deste aparelho. */
function rota_api_push_inscrever(array $u): void
{
    exigir_csrf();
    if (!avisos_tabelas_ok()) {
        json_resposta(['ok' => false, 'erro' => 'Falta rodar o setup.php.'], 503);
    }
    $c = corpo_json();
    $endpoint = (string) ($c['endpoint'] ?? '');
    if (!str_starts_with($endpoint, 'https://') || strlen($endpoint) > 700) {
        json_resposta(['ok' => false, 'erro' => 'Inscrição inválida.'], 422);
    }
    exec_sql(
        'INSERT INTO push_inscricoes (conta_id, usuario_id, endpoint, endpoint_hash, criado_em) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE conta_id = VALUES(conta_id), usuario_id = VALUES(usuario_id)',
        [avisos_conta(), (int) $u['id'], $endpoint, hash('sha256', $endpoint), date('Y-m-d H:i:s')]
    );
    json_resposta(['ok' => true]);
}

/** Apaga a inscricao deste aparelho. */
function rota_api_push_cancelar(): void
{
    exigir_csrf();
    $endpoint = (string) (corpo_json()['endpoint'] ?? '');
    if ($endpoint !== '' && avisos_tabelas_ok()) {
        exec_sql('DELETE FROM push_inscricoes WHERE endpoint_hash = ?', [hash('sha256', $endpoint)]);
    }
    json_resposta(['ok' => true]);
}

/** O texto do ultimo aviso deste aparelho, para o service worker mostrar. Publica, por hash. */
function rota_api_push_mensagem(): void
{
    $h = (string) ($_GET['h'] ?? '');
    $l = preg_match('/^[0-9a-f]{64}$/', $h) && avisos_tabelas_ok()
        ? q1('SELECT titulo, corpo, url FROM push_inscricoes WHERE endpoint_hash = ?', [$h]) : null;
    header('Cache-Control: no-store');
    json_resposta([
        'titulo' => $l['titulo'] ?? 'Alpha Market',
        'corpo'  => $l['corpo'] ?? 'Há avisos novos.',
        'url'    => $l['url'] ?? '/',
    ]);
}
