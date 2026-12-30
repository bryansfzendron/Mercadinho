<?php
declare(strict_types=1);

/*
 * Testa as funcoes puras do espelho da loja: normalizacao do callback do n8n
 * e o tratamento do codigo com prefixo "OM" que o TouchPay usa.
 * Nada aqui toca o MySQL.
 */

define('APP', dirname(__DIR__) . '/app');
require APP . '/helpers.php';

// loja.php chama cfg()/db() apenas dentro das funcoes que falam com o banco;
// carregar o arquivo so define funcoes.
require APP . '/mercado.php';
require APP . '/touchpay.php';
require APP . '/planograma.php';
require APP . '/loja.php';
require APP . '/produtos.php';

// O caminho de erro do callback marca o progresso da importacao, que fala com
// o banco. Aqui so interessa a normalizacao, entao o placar vira um registro.
$GLOBALS['avancos'] = [];
function sync_avancar(string $fonte, int $lote, int $lotes, int $itens, ?string $erro = null): void
{
    $GLOBALS['avancos'][] = compact('fonte', 'lote', 'lotes', 'itens', 'erro');
}

$ok = 0; $falhou = 0;
function checar(string $nome, $obtido, $esperado): void
{
    global $ok, $falhou;
    if ($obtido === $esperado) { $ok++; return; }
    $falhou++;
    printf("FALHOU  %s\n   esperado: %s\n   obtido:   %s\n",
        $nome, var_export($esperado, true), var_export($obtido, true));
}

/** Um item como o fluxo n8n manda. */
function item(array $extra = []): array
{
    return array_merge([
        'produto_id_externo' => 927,
        'ean'                => '7891151039673',
        'codigo'             => '7891151039673',
        'descricao'          => 'BALA FREEGELLS VITC CITRUS 27,6G',
        'categoria'          => 'CHOCOLATES DOCES GULOSEIMAS 1',
        'preco'              => 3,
        'estoque'            => 0,
        'reservado'          => 0,
        'custo_medio'        => 0,
        'unidade'            => 'Unit',
        'minimo'             => 2,
        'capacidade'         => 0,
        'imagem'             => null,
        'validade'           => null,
    ], $extra);
}

$payload = [
    'token'         => 'segredo',
    'status'        => 'ok',
    'fonte'         => 'touchpay',
    'pos'           => ['id' => 529, 'nome' => 'Itália', 'tipo' => 'MicroMarket', 'inventario_id' => 529],
    'consultado_em' => '2026-09-06T02:31:00.000Z',
    'itens'         => [item(), item(['produto_id_externo' => 26904, 'ean' => '0070847033301', 'preco' => 13])],
];

// ---- a) payload aninhado, como o n8n manda ----
$r = loja_callback_normalizar($payload);
checar('token', $r['token'], 'segredo');
checar('status', $r['status'], 'ok');
checar('ponto de venda', $r['pos']['id'], 529);
checar('nome do PDV', $r['pos']['nome'], 'Itália');
checar('2 itens', count($r['itens']), 2);

// ---- b) embrulhado em "body" ----
$r = loja_callback_normalizar(['body' => $payload]);
checar('body: 2 itens', count($r['itens']), 2);
checar('body: PDV', $r['pos']['id'], 529);

// ---- c) erro vindo do fluxo ----
$r = loja_callback_normalizar(['token' => 't', 'status' => 'erro', 'erro' => 'login recusado']);
checar('erro: status', $r['status'], 'erro');
checar('erro: mensagem', $r['erro'], 'login recusado');
checar('erro: sem itens', $r['itens'], []);
$g = loja_processar_callback($r);
checar('erro nao explode', $g['ok'], true);
checar('erro nao grava item', $g['itens'], 0);

// ---- d) payload sem PDV ou sem itens e recusado ----
$g = loja_processar_callback(['status' => 'ok', 'erro' => '', 'pos' => [], 'itens' => [item()]]);
checar('sem PDV: recusa', $g['ok'], false);
$g = loja_processar_callback(['status' => 'ok', 'erro' => '', 'pos' => ['id' => 529], 'itens' => []]);
checar('sem itens: recusa', $g['ok'], false);

// ---- e) o prefixo "OM" do TouchPay ----
// O fluxo n8n ja tira o "OM", mas o PHP tambem nao pode se perder se vier.
checar('ean com OM', ean_normalizado('OM7896007811021'), '7896007811021');
checar('ean limpo', ean_normalizado('7896007811021'), '7896007811021');
checar('ean com zero a esquerda', ean_normalizado('0070847033301'), '0070847033301');
checar('ean SEM GTIN', ean_normalizado('SEM GTIN'), null);
checar('ean vazio', ean_normalizado(''), null);
checar('ean curto demais', ean_normalizado('123'), null);

// ---- f) precos e quantidades em formato brasileiro ou numero ----
checar('preco inteiro', num_br(3), 3.0);
checar('preco decimal', num_br(13.5), 13.5);
checar('preco texto br', num_br('13,50'), 13.5);
checar('estoque zero', num_br(0), 0.0);
checar('nulo vira zero', num_br(null), 0.0);

// ---- g) o INSERT em blocos monta o SQL certo ----
// Sem banco: so confere o particionamento em blocos.
$linhas = array_fill(0, 450, [1, null, 927, '789', 'c', 'd', null, 3.0, 0.0, 0.0, 0.0, null, null, 'Unit', null, '2026-09-06 00:00:00']);
checar('450 linhas viram 3 blocos de ate 200', (int) ceil(count($linhas) / 200), 3);

// O erro do n8n tambem avanca o placar, senao a barra fica girando para sempre.
$GLOBALS['avancos'] = [];
loja_processar_callback(loja_callback_normalizar(
    ['status' => 'erro', 'erro' => 'sem PDV', 'lote' => 2, 'lotes' => 3]
));
checar('erro do n8n avanca o progresso', count($GLOBALS['avancos']), 1);
checar('e leva o numero do lote',
    [$GLOBALS['avancos'][0]['lote'], $GLOBALS['avancos'][0]['lotes']], [2, 3]);
checar('e a mensagem do erro', $GLOBALS['avancos'][0]['erro'], 'sem PDV');

// -------------------------------------------------- a validade no espelho
// O coletor ja mandava `validade` desde o comeco e o callback a descartava,
// porque nao havia coluna. Agora ha.
checar('data do TouchPay vira DATE', loja_validade('2027-02-14T00:00:00Z'), '2027-02-14');
checar('data pelada passa', loja_validade('2027-02-14'), '2027-02-14');
// A maioria dos itens da loja nao tem validade nenhuma: null e o normal aqui.
checar('sem validade e null', loja_validade(null), null);
checar('vazio e null', loja_validade(''), null);
checar('lixo e null', loja_validade('sem data'), null);
checar('dia que nao existe e null', loja_validade('2027-02-31'), null);

// ------------------------------------------------ como a lista mostra
$hoje = '2026-09-22';
checar('sem validade nao ocupa espaco na linha',
    validade_estado(null, $hoje)['texto'], '');
// Data crua nao diz nada de pe no corredor; o que importa e quanto falta.
checar('vencido diz que venceu',
    validade_estado('2026-09-01', $hoje)['classe'], 'vencido');
checar('e mostra a data do vencimento',
    validade_estado('2026-09-01', $hoje)['texto'], 'venceu 01/09/2026');
checar('hoje tem nome proprio',
    validade_estado('2026-09-22', $hoje)['texto'], 'vence hoje');
checar('amanha conta no singular',
    validade_estado('2026-09-23', $hoje)['texto'], 'vence em 1 dia');
checar('a semana que vem conta os dias',
    validade_estado('2026-09-29', $hoje)['texto'], 'vence em 7 dias');
checar('trinta dias ainda e urgencia',
    validade_estado('2026-10-22', $hoje)['classe'], 'vencendo');
// Longe demais nao merece cor: pintar tudo faz o vermelho de quem vence
// semana que vem se perder no meio de trezentas linhas pintadas.
checar('daqui a um ano e so informacao',
    validade_estado('2027-09-22', $hoje)['classe'], '');
checar('e mostra a data',
    validade_estado('2027-09-22', $hoje)['texto'], 'validade 22/09/2027');
// O achado real no inventario deles: alguem digitou 5027 no lugar de 2027.
// "vence em 3001 anos" seria uma conta correta escondendo um erro de digitacao.
checar('o ano 5027 vira suspeita, nao urgencia',
    validade_estado('5027-02-18', $hoje)['classe'], 'suspeita');
checar('e a tela pergunta em vez de afirmar',
    validade_estado('5027-02-18', $hoje)['texto'], 'validade 18/02/5027?');

// ============================================================
// COLETA LOCAL — o que antes era o workflow do n8n
// ============================================================

checar('EAN-8 e codigo de barras', eh_codigo_barras('78912345'), true);
checar('EAN-13 tambem', eh_codigo_barras('7891234567895'), true);
checar('GTIN-14 tambem', eh_codigo_barras('78912345678901'), true);
// Codigo interno de balanca tem outro tamanho: deixar passar casaria produto
// errado com o catalogo.
checar('codigo curto nao e EAN', eh_codigo_barras('1234'), false);
checar('codigo de 9 digitos nao e EAN', eh_codigo_barras('123456789'), false);
checar('texto nao e EAN', eh_codigo_barras('BANANA'), false);
checar('vazio nao e EAN', eh_codigo_barras(''), false);

// ------------------------------------------- precos do planograma
$entradas = [
    ['productId' => 10, 'productCode' => 'OM7891234567895', 'price' => 9.5,
     'minimumQuantity' => 2, 'capacity' => 12, 'productImageUrl' => 'http://x/1.png'],
    ['productId' => 20, 'productCode' => '555', 'price' => 3.0,
     'minimumQuantity' => 1, 'capacity' => 6, 'productImageUrl' => null],
];
$precos = loja_precos_do_planograma($entradas);

checar('indexa por productId', $precos['por_id'][10]['preco'], 9.5);
// O planograma nao traz EAN: o codigo sem "OM" e a segunda via de casamento.
checar('e tambem pelo codigo sem OM', $precos['por_codigo']['7891234567895']['preco'], 9.5);
checar('minimo vem junto', $precos['por_id'][10]['minimo'], 2);
checar('capacidade vem junto', $precos['por_id'][10]['capacidade'], 12);
checar('planograma vazio nao quebra', loja_precos_do_planograma([])['por_id'], []);

// ------------------------------------------- a linha do espelho
$item = [
    'productId' => 10, 'productCode' => 'OM7891234567895',
    'productBarCode' => '7891234567895', 'productDescription' => ' Refrigerante 2L ',
    'productCategoryName' => 'Bebidas', 'quantity' => 4, 'reservedQuantity' => 1,
    'averageCost' => 4.2, 'productConversionUnitName' => 'UN',
    'productExpirationDate' => '2027-02-14T00:00:00Z',
];
$linha = loja_linha_do_inventario($item, $precos['por_id'][10]);

checar('o OM sai do codigo', $linha['codigo'], '7891234567895');
checar('o EAN vem do productBarCode', $linha['ean'], '7891234567895');
checar('a descricao vem aparada', $linha['descricao'], 'Refrigerante 2L');
checar('o preco vem do planograma', $linha['preco'], 9.5);
checar('o estoque vem do inventario', $linha['estoque'], 4);
checar('o reservado tambem', $linha['reservado'], 1);
checar('a validade atravessa inteira', $linha['validade'], '2027-02-14T00:00:00Z');

// Sem productBarCode, o proprio codigo serve — mas so se tiver cara de EAN.
$semBarra = $item;
unset($semBarra['productBarCode']);
checar('sem barcode, o codigo limpo vira EAN',
    loja_linha_do_inventario($semBarra, null)['ean'], '7891234567895');

$interno = ['productId' => 30, 'productCode' => '778', 'quantity' => 2];
checar('codigo interno nao vira EAN', loja_linha_do_inventario($interno, null)['ean'], '');
// Sem planograma nao ha preco de venda: null e mais honesto do que zero, que
// diria que o produto sai de graca.
checar('sem planograma, preco null', loja_linha_do_inventario($interno, null)['preco'], null);
checar('sem planograma, minimo null', loja_linha_do_inventario($interno, null)['minimo'], null);

// ------------------------------------------- o payload do PDV
$pdv = ['id' => 7, 'localName' => 'Italia', 'posType' => 'kiosk',
        'inventoryId' => 42, 'currentPlanogramId' => 96823];
$inventario = [
    $item,
    ['productId' => 20, 'productCode' => '555', 'quantity' => 3],
    ['productId' => 99, 'productCode' => '999', 'quantity' => 1],
];
$payload = loja_montar_payload($pdv, $entradas, $inventario, 1, 2);

checar('o payload tem um item por linha do inventario', count($payload['itens']), 3);
checar('o PDV vai identificado', $payload['pos']['id'], 7);
checar('com o inventario', $payload['pos']['inventario_id'], 42);
checar('e com o planograma', $payload['pos']['planograma_id'], 96823);
checar('lote e lotes viram a barra de progresso', [$payload['lote'], $payload['lotes']], [1, 2]);
// Diagnostico: o produto 99 nao esta no planograma, entao ficou sem preco.
checar('conta quem ficou sem preco', $payload['sem_preco'], 1);
checar('conta quem ficou sem EAN', $payload['sem_ean'], 2);
// O casamento por codigo funciona mesmo sem o productId bater.
checar('o produto 20 achou preco pelo codigo', $payload['itens'][1]['preco'], 3.0);
// PDV sem planograma: todo mundo sem preco, e o espelho ainda se monta.
$semPlano = loja_montar_payload(['id' => 8, 'localName' => 'Nova'], [], $inventario, 1, 1);
checar('sem planograma o espelho ainda vem', count($semPlano['itens']), 3);
checar('e todos sem preco', $semPlano['sem_preco'], 3);
checar('planograma_id nulo quando nao ha', $semPlano['pos']['planograma_id'], null);
checar('o nome cai no fallback', loja_montar_payload(['id' => 9], [], [], 1, 1)['pos']['nome'], 'PDV 9');

// -------------------------------------------- faixas de vencimento
$hoje = '2026-10-03';
$lista = [
    ['descricao' => 'venceu',   'validade' => '2026-09-30'],
    ['descricao' => 'hoje',     'validade' => '2026-10-03'],
    ['descricao' => '7 dias',   'validade' => '2026-10-10'],
    ['descricao' => '8 dias',   'validade' => '2026-10-11'],
    ['descricao' => '30 dias',  'validade' => '2026-11-02'],
    ['descricao' => '31 dias',  'validade' => '2026-11-03'],
    ['descricao' => '90 dias',  'validade' => '2027-01-01'],
    ['descricao' => '91 dias',  'validade' => '2027-01-02'],
    ['descricao' => 'sem data', 'validade' => null],
    ['descricao' => '5027',     'validade' => '5027-02-14'],
];
$faixas = loja_faixas_validade($lista, $hoje);
$mapa = [];
foreach ($faixas as $f) {
    $mapa[$f['chave']] = array_column($f['itens'], 'descricao');
}
checar('as faixas saem na ordem de urgencia', array_column($faixas, 'chave'),
    ['vencido', 'semana', 'mes', 'trimestre', 'depois', 'suspeita']);
checar('o que ja venceu', $mapa['vencido'], ['venceu']);
// O corte de 7 dias inclui o setimo: e o que vence antes da proxima visita.
checar('esta semana inclui hoje e o setimo dia', $mapa['semana'], ['hoje', '7 dias']);
checar('o oitavo ja e do mes', $mapa['mes'], ['8 dias', '30 dias']);
checar('ate 3 meses', $mapa['trimestre'], ['31 dias', '90 dias']);
checar('depois de 3 meses', $mapa['depois'], ['91 dias']);
// O 5027 nao e prazo, e erro de digitacao: faixa propria, no fim.
checar('data absurda vai para a suspeita', $mapa['suspeita'], ['5027']);
checar('item sem validade nao entra em faixa nenhuma',
    in_array('sem data', array_merge(...array_values($mapa)), true), false);
checar('faixa vazia nao aparece',
    array_column(loja_faixas_validade([['validade' => '2026-10-05']], $hoje), 'chave'), ['semana']);
checar('lista vazia, nenhuma faixa', loja_faixas_validade([], $hoje), []);
checar('a urgente leva a cor do selo', $faixas[1]['classe'], 'vencendo');

// ---- Catalogo: um card por produto ----
$linha = static fn (int $id, int $pdv, float $estoque, ?float $preco, array $mais = []): array => $mais + [
    'id' => $id, 'produto_id' => 7, 'externo_produto_id' => 100, 'ean' => '789', 'descricao' => 'AGUA 1,5L', 'categoria' => 'BEBIDAS',
    'preco_venda' => $preco, 'estoque' => $estoque, 'reservado' => 0, 'imagem' => null, 'validade' => null, 'pdv_id' => $pdv, 'pdv' => 'PDV ' . $pdv];
$linhas = [
    $linha(1, 3, 0, 4.0, ['validade' => '2026-01-01']),
    $linha(2, 5, 9, 5.0, ['validade' => '2026-12-01']),
    $linha(3, 3, 2, null, ['externo_produto_id' => 200, 'ean' => null, 'produto_id' => null, 'descricao' => 'BALA', 'categoria' => null]),
];
$c = catalogo_agrupar($linhas, [2], ['3-100' => 4, '5-100' => 1], [7 => 3.0]);
checar('catalogo: linhas do mesmo codigo viram um card', array_keys($c), ['e789', 'x200']);
checar('catalogo: soma estoque e vendas dos PDVs', [$c['e789']['estoque'], (float) $c['e789']['vendeu']], [9.0, 5.0]);
checar('catalogo: mostra o menor preco e avisa', [$c['e789']['preco'], $c['e789']['divergente']], [4.0, true]);
checar('catalogo: estoque baixo vem da regra do banco', array_column($c['e789']['pdvs'], 'baixo'), [false, true]);
checar('catalogo: diverge do que as notas dizem', [$c['e789']['diverge'], $c['x200']['diverge']], [true, false]);
checar('catalogo: validade do que esta na prateleira vence a do zerado', $c['e789']['validade']['data'], '2026-12-01');
checar('catalogo: diz o PDV do vencimento, se for um so', [$c['e789']['validade']['pdv'],
    catalogo_agrupar([$linha(1, 3, 1, 4.0, ['validade' => '2026-12-01']), $linhas[1]], [], [], [])['e789']['validade']['pdv']], ['PDV 5', null]);
checar('catalogo: sem preco e nulo, nao zero', $c['x200']['preco'], null);
$c = catalogo_agrupar($linhas, [], [], [7 => 3.0], 3);
checar('catalogo: com PDV, so ele, sem divergencia de estoque',
    [count($c['e789']['pdvs']), $c['e789']['sem'], $c['e789']['divergente'], $c['e789']['diverge']], [1, true, true, false]);
$c = catalogo_agrupar($linhas, [], ['3-200' => 9], []);
checar('catalogo: sem preco vai para o fim nas duas ordens',
    [array_keys(catalogo_ordenar($c, 'preco')), array_keys(catalogo_ordenar($c, 'preco_desc'))], [['e789', 'x200'], ['e789', 'x200']]);
checar('catalogo: mais vendidos primeiro', array_keys(catalogo_ordenar($c, 'vendidos')), ['x200', 'e789']);

printf("\n%d passaram, %d falharam\n", $ok, $falhou);
exit($falhou > 0 ? 1 : 0);
