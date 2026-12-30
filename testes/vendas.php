<?php
declare(strict_types=1);

/*
 * Testa as funcoes puras das vendas do TouchPay: normalizacao do callback,
 * a data com fuso e a conta do valor unitario (que a API nao manda).
 * Nada aqui toca o MySQL.
 */

define('APP', dirname(__DIR__) . '/app');
require APP . '/helpers.php';

// vendas.php so define funcoes; cfg()/db() so aparecem dentro das que falam
// com o banco ou com a rede.
require APP . '/mercado.php';
require APP . '/touchpay.php';
require APP . '/planograma.php';
require APP . '/conta.php';
conta_separada_forcar(false);
require APP . '/vendas.php';

date_default_timezone_set('America/Sao_Paulo');

$ok = 0; $falhou = 0;
function checar(string $nome, $obtido, $esperado): void
{
    global $ok, $falhou;
    if ($obtido === $esperado) { $ok++; return; }
    $falhou++;
    printf("FALHOU  %s\n   esperado: %s\n   obtido:   %s\n",
        $nome, var_export($esperado, true), var_export($obtido, true));
}

/** Uma venda como o fluxo n8n manda. */
function venda(array $extra = []): array
{
    return array_merge([
        'id'              => 511241,
        'uuid'            => '112be6e6-6fd0-465e-93fc-463776699063',
        'data'            => '2026-09-06T11:43:16-03:00',
        'pdv_id'          => 628,
        'pdv_nome'        => 'Nature',
        'resultado'       => 'Ok',
        'forma_pagamento' => 'Debit',
        'bandeira'        => 'MASTERCARD',
        'valor_total'     => 23.45,
        'valor_pago'      => 23.45,
        'codigo'          => '19DCF7501FE94D4B9D6557CD18BA9C76',
        'itens'           => [item()],
    ], $extra);
}

function item(array $extra = []): array
{
    return array_merge([
        'produto_id_externo' => 26934,
        'ean'                => '7894900027013',
        'codigo'             => '7894900027013',
        'descricao'          => 'REFRIGERANTE PET COCA COLA 2 LT',
        'categoria'          => 'BEBIDAS 1',
        'quantidade'         => 1,
        'valor_total'        => 14.95,
    ], $extra);
}

// ---------------------------------------------------------------- callback
$p = vendas_callback_normalizar(['token' => 'x', 'vendas' => [venda()], 'lote' => 2, 'lotes' => 5]);
checar('token do callback', $p['token'], 'x');
checar('status padrao e ok', $p['status'], 'ok');
checar('conta as vendas', count($p['vendas']), 1);
checar('numero do lote', [$p['lote'], $p['lotes']], [2, 5]);

$embrulhado = vendas_callback_normalizar(['body' => ['token' => 'y', 'vendas' => [venda(), venda()]]]);
checar('aceita corpo embrulhado em body', [count($embrulhado['vendas']), $embrulhado['token']], [2, 'y']);

checar('lote vazio nao vira lixo', vendas_callback_normalizar(['token' => 'z'])['vendas'], []);
checar('status de erro chega inteiro',
    vendas_callback_normalizar(['status' => 'erro', 'erro' => 'deu ruim'])['erro'], 'deu ruim');

// ------------------------------------------------------------------- datas
checar('data com fuso vira horario local', venda_data_hora('2026-09-06T11:43:16-03:00'), '2026-09-06 11:43:16');
// O TouchPay manda -03:00; se um dia mandar UTC, a conversao tem que valer.
checar('data em UTC e convertida', venda_data_hora('2026-09-06T14:43:16Z'), '2026-09-06 11:43:16');
checar('data vazia e nula', venda_data_hora(''), null);
checar('data sem sentido e nula', venda_data_hora('nao e data'), null);

// -------------------------------------------------------------- normalizar
$n = venda_normalizar(venda());
checar('id externo', $n['venda']['externo_id'], 511241);
checar('data normalizada', $n['venda']['data_hora'], '2026-09-06 11:43:16');
checar('pdv externo', $n['venda']['pdv_externo_id'], 628);
checar('forma de pagamento', $n['venda']['forma_pagamento'], 'Debit');
checar('um item', count($n['itens']), 1);
checar('ean do item', $n['itens'][0]['ean'], '7894900027013');

// O que a API NAO manda: o unitario. Item de quantidade 4 vem com o valor
// das 4 — dividir e obrigacao nossa.
$q4 = venda_normalizar(venda(['itens' => [item(['quantidade' => 4, 'valor_total' => 15.56])]]));
checar('total da linha preservado', $q4['itens'][0]['valor_total'], 15.56);
checar('unitario calculado', $q4['itens'][0]['valor_unitario'], 3.89);

// Quantidade zero ou ausente nao pode virar divisao por zero.
$q0 = venda_normalizar(venda(['itens' => [item(['quantidade' => 0, 'valor_total' => 7.5])]]));
checar('quantidade zero vira 1', $q0['itens'][0]['quantidade'], 1.0);
checar('unitario sem divisao por zero', $q0['itens'][0]['valor_unitario'], 7.5);

// Item sem codigo de barras: EAN nulo, mas a linha entra.
$semEan = venda_normalizar(venda(['itens' => [item(['ean' => '', 'codigo' => ''])]]));
checar('ean vazio vira nulo', $semEan['itens'][0]['ean'], null);
checar('codigo vazio vira nulo', $semEan['itens'][0]['codigo'], null);
checar('item sem ean ainda entra', count($semEan['itens']), 1);

// Venda sem id ou sem data nao tem como ser gravada nem reimportada.
checar('venda sem id e descartada', venda_normalizar(venda(['id' => 0])), null);
checar('venda sem data e descartada', venda_normalizar(venda(['data' => ''])), null);

// Venda negada entra: o relatorio e que decide filtrar.
checar('resultado preservado', venda_normalizar(venda(['resultado' => 'Denied']))['venda']['resultado'], 'Denied');

// Venda sem item nenhum e valida (acontece em transacao cancelada).
checar('venda sem item nao quebra', venda_normalizar(venda(['itens' => []]))['itens'], []);

// Texto com entidade HTML e campo comprido, como no resto do app.
$longo = venda_normalizar(venda(['itens' => [item(['descricao' => 'CAF&Eacute; ' . str_repeat('A', 300)])]]));
checar('entidade html decodificada', mb_substr($longo['itens'][0]['descricao'], 0, 5), 'CAFÉ ');
checar('descricao cortada em 255', mb_strlen($longo['itens'][0]['descricao']), 255);

// ------------------------------------------------------------------- lote
$lote = vendas_normalizar_lote([venda(), venda(['id' => 511242])]);
checar('lote com duas vendas', count($lote), 2);

// A mesma venda duas vezes acontece quando entra transacao nova no meio da
// paginacao. Duplicata no lote derrubaria o INSERT inteiro pela chave unica.
$repetida = vendas_normalizar_lote([venda(), venda(), venda(['id' => 511242])]);
checar('venda repetida entra uma vez so', count($repetida), 2);
checar('a repetida mantem os dados', $repetida[0]['venda']['externo_id'], 511241);

$sujo = vendas_normalizar_lote([venda(), 'nao e array', venda(['id' => 0]), []]);
checar('lote ignora lixo', count($sujo), 1);
checar('lote so de lixo fica vazio', vendas_normalizar_lote(['x', []]), []);

// ------------------------------------------------------------ filtro SQL
// PDV desligado sai do relatorio; venda orfa (sem PDV) fica, senao o
// dinheiro dela sumia da conta sem ninguem ver.
[$onde, $args] = vendas_filtro_sql([]);
checar('so venda que valeu', strpos($onde, 'v.resultado') !== false, true);
checar('corta PDV desligado', strpos($onde, 'lp.ativo = 1') !== false, true);
checar('venda sem PDV continua entrando', strpos($onde, 'v.pdv_id IS NULL') !== false, true);
checar('sem filtro extra so o resultado vai como parametro', $args, ['Ok']);

[$onde2, $args2] = vendas_filtro_sql(['de' => '2026-09-01', 'ate' => '2026-09-06', 'pdv_id' => 3, 'forma' => 'Pix']);
checar('datas viram inicio e fim do dia',
    [$args2[1], $args2[2]], ['2026-09-01 00:00:00', '2026-09-06 23:59:59']);
checar('pdv e forma entram como parametro', [$args2[3], $args2[4]], [3, 'Pix']);
checar('nada do filtro vai concatenado no SQL', strpos($onde2, '2026-09-01'), false);
// A capa manda pdv_id = 0 quando o filtro esta em "todos": tem que ser igual
// a nao filtrar, e nao "v.pdv_id = 0", que zeraria o cartao.
checar('pdv 0 e todos os PDVs', vendas_filtro_sql(['pdv_id' => 0]), vendas_filtro_sql([]));

// A transacao e no bolo, entao a categoria filtra pela compra que levou algo
// dela — um EXISTS contra os itens, nao um join que multiplicaria a linha.
[$ondeCat, $argsCat] = vendas_transacoes_filtro(['categoria' => 'BEBIDAS']);
checar('categoria vira EXISTS contra os itens', strpos($ondeCat, 'EXISTS') !== false, true);
checar('categoria entra como parametro', end($argsCat), 'BEBIDAS');
checar('sem categoria nao filtra', vendas_transacoes_filtro([])[0], vendas_filtro_sql([])[0]);

// -------------------------------------------------- lista de transacoes
// A paginacao e onde mora o erro de um: pagina zero, pagina alem do fim e
// lista vazia precisam todas devolver algo que a tela saiba desenhar.
checar('grafias da mesma categoria', array_map('vendas_categoria_chave', ['BEBIDAS 1', 'Bebidas', 'CHOCOLATES DOCES E GOLOSEIMAS', 'CHOCOLATES, DOCES E GULOSEIMAS', 'SALGADINHOS e APERITIVOS']),
    ['BEBIDAS', 'BEBIDAS', 'CHOCOLATES DOCES GULOSEIMAS', 'CHOCOLATES DOCES GULOSEIMAS', 'SALGADINHOS APERITIVOS']);
checar('juntas guardam as duas grafias', array_values(vendas_categorias_juntar(['BEBIDAS', 'FRIOS', 'BEBIDAS 1'])), [['BEBIDAS', 'BEBIDAS 1'], ['FRIOS']]);
checar('filtro por varias grafias', vendas_transacoes_filtro(['categorias' => ['BEBIDAS', 'BEBIDAS 1']])[1], ['Ok', 'BEBIDAS', 'BEBIDAS 1']);

$pt = vendas_periodos_tela('2026-12-30');
checar('dia 30: mes e 30 dias tem as mesmas datas, com chaves proprias', [$pt['mes'][1], $pt['dias30'][1]], ['2026-12-01', '2026-12-01']);
checar('semana comeca no domingo', $pt['semana'][1], '2026-12-27');
checar('mes passado inteiro', array_slice($pt['passado'], 1), ['2026-11-01', '2026-11-30']);
checar('dia 31 nao pula o mes passado', array_slice(vendas_periodos_tela('2026-12-31')['passado'], 1), ['2026-11-01', '2026-11-30']);
$cmp = static fn (string $k, string $de, string $ate, ?string $c = '2026-12-30 14:47:00'): ?array => vendas_comparar_com($k, $de, $ate, $c, '2026-12-30');
checar('hoje contra ontem ate a mesma hora', array_slice($cmp('hoje', '2026-12-30', '2026-12-30'), 0, 2), ['2026-12-29 00:00:00', '2026-12-29 14:47:00']);
checar('ontem contra anteontem inteiro', array_slice($cmp('ontem', '2026-12-29', '2026-12-29'), 0, 2), ['2026-12-28 00:00:00', '2026-12-28 23:59:59']);
checar('mes passado contra o anterior inteiro', array_slice($cmp('passado', '2026-11-01', '2026-11-30'), 0, 2), ['2026-10-01 00:00:00', '2026-10-31 23:59:59']);
checar('30 dias contra os 30 antes, na mesma hora', array_slice($cmp('dias30', '2026-12-01', '2026-12-30'), 0, 2), ['2026-11-01 00:00:00', '2026-11-30 14:47:00']);
checar('sem coleta boa nao compara o que ainda corre', $cmp('hoje', '2026-12-30', '2026-12-30', null), null);
checar('mas o fechado compara', $cmp('ontem', '2026-12-29', '2026-12-29', null) !== null, true);
checar('recorte por extenso', [periodo_extenso('2026-12-01', '2026-12-30'), periodo_extenso('2026-11-28', '2026-12-04'), periodo_extenso('2026-12-30', '2026-12-30'), periodo_extenso('2025-12-30', '2026-01-02')],
    ['1 a 30 de dezembro de 2026', '28 de novembro a 4 de dezembro de 2026', '30 de dezembro de 2026', '30 de dezembro de 2025 a 2 de janeiro de 2026']);

$pg = vendas_paginacao(137, 1, 50);
checar('primeira pagina comeca em 1', $pg['de'], 1);
checar('e termina em 50', $pg['ate'], 50);
checar('137 em 50 dao 3 paginas', $pg['paginas'], 3);
checar('offset da primeira e zero', $pg['offset'], 0);

$ultima = vendas_paginacao(137, 3, 50);
checar('ultima pagina comeca em 101', $ultima['de'], 101);
checar('e para no total, nao no multiplo', $ultima['ate'], 137);
checar('offset da terceira', $ultima['offset'], 100);

// Pagina inventada na URL nao pode virar lista vazia sem explicacao.
checar('pagina alem do fim volta para a ultima', vendas_paginacao(137, 99, 50)['pagina'], 3);
checar('pagina zero vira a primeira', vendas_paginacao(137, 0, 50)['pagina'], 1);
checar('pagina negativa tambem', vendas_paginacao(137, -5, 50)['pagina'], 1);

// Sem venda nenhuma continua havendo uma pagina: a que diz "nenhuma compra".
$vazia = vendas_paginacao(0, 1, 50);
checar('lista vazia tem uma pagina', $vazia['paginas'], 1);
checar('e nao finge que ha um primeiro', $vazia['de'], 0);
checar('nem um ultimo', $vazia['ate'], 0);

// Exatamente um multiplo nao pode gerar uma pagina extra vazia.
checar('100 em 50 dao 2 paginas', vendas_paginacao(100, 1, 50)['paginas'], 2);

// Os itens da pagina chegam numa consulta so e sao dobrados por compra.
$dobrado = vendas_itens_por_venda([
    ['venda_id' => 7, 'descricao' => 'COCA 350ML', 'valor_total' => 5.0],
    ['venda_id' => 7, 'descricao' => 'TRIDENT', 'valor_total' => 3.5],
    ['venda_id' => 9, 'descricao' => 'AGUA 500ML', 'valor_total' => 3.0],
]);
checar('duas compras na pagina', count($dobrado), 2);
checar('a primeira levou dois itens', count($dobrado[7]), 2);
checar('a segunda levou um', count($dobrado[9]), 1);
checar('e o item certo', $dobrado[9][0]['descricao'], 'AGUA 500ML');
// Compra sem item nao inventa chave: a tela decide o que dizer.
checar('compra sem item nao aparece', isset($dobrado[3]), false);
checar('lista vazia da mapa vazio', vendas_itens_por_venda([]), []);

// -------------------------------------------- a semana da tela de inicio
// 19/09/2026 e um sabado: a semana dele vai do domingo 13 ate ele mesmo.
checar('sabado fecha a propria semana', vendas_semana('2026-09-19'), ['2026-09-13', '2026-09-19']);
checar('domingo abre a semana e nao cai na anterior', vendas_semana('2026-09-13'), ['2026-09-13', '2026-09-19']);
checar('quarta no meio devolve o mesmo par', vendas_semana('2026-09-16'), ['2026-09-13', '2026-09-19']);
// Virada de mes: a semana atravessa e as duas pontas ficam em meses diferentes.
checar('semana que atravessa o mes nao se quebra', vendas_semana('2026-10-01'), ['2026-09-27', '2026-10-03']);

// ------------------------------- os produtos vendidos, por dia e na semana
$cru = [
    // Sabado: o refrigerante fatura mais; o chocolate vende mais unidades.
    ['dia' => '2026-09-19', 'grupo' => '789', 'produto_id' => 0,  'descricao' => 'REFRIGERANTE 2L',
     'quantidade' => 1, 'total' => 7.50, 'vendas' => 1],
    ['dia' => '2026-09-19', 'grupo' => '790', 'produto_id' => 8,  'descricao' => 'KIT KAT',
     'quantidade' => 3, 'total' => 5.97, 'vendas' => 3],
    // Sexta: so o chocolate, e aqui ele ja esta ligado ao catalogo.
    ['dia' => '2026-09-18', 'grupo' => '790', 'produto_id' => 8,  'descricao' => 'KIT KAT',
     'quantidade' => 2, 'total' => 3.98, 'vendas' => 2],
    // O mesmo refrigerante, noutro dia, ainda sem vinculo.
    ['dia' => '2026-09-18', 'grupo' => '789', 'produto_id' => 12, 'descricao' => 'REFRIGERANTE 2L',
     'quantidade' => 1, 'total' => 7.50, 'vendas' => 1],
];
$dobrado = vendas_produtos_dobrar($cru);

checar('cada dia vira uma lista', count($dobrado['2026-09-19']), 2);
checar('so os dias entram — o periodo e outra funcao', array_keys($dobrado),
    ['2026-09-19', '2026-09-18']);
checar('dentro do dia, quem faturou mais vem primeiro',
    $dobrado['2026-09-19'][0]['grupo'], '789');
checar('o limite corta a lista do dia', count(vendas_produtos_dobrar($cru, 1)['2026-09-19']), 1);
checar('sem venda nenhuma nao sobra dia nenhum', vendas_produtos_dobrar([]), []);

/** A linha de um produto dentro de uma lista ja junta. */
$linha_de = static fn (array $lista, string $grupo): array =>
    array_values(array_filter($lista, static fn (array $l): bool => $l['grupo'] === $grupo))[0];

$semana = vendas_produtos_juntar($cru, '2026-09-13', '2026-09-19');
checar('o mesmo produto em dois dias vira uma linha so no periodo', count($semana), 2);
checar('o periodo soma o faturamento dos dias', $semana[0]['total'], 15.0);
checar('o periodo soma a quantidade dos dias', $linha_de($semana, '790')['quantidade'], 5.0);
checar('o periodo soma as vendas dos dias', $linha_de($semana, '790')['vendas'], 5);
// O refrigerante nasceu sem vinculo no sabado e ganhou id na sexta: a linha do
// periodo tem que levar o id que existe, senao o link para a ficha some.
checar('produto vinculado em qualquer dia leva o id para o periodo',
    $linha_de($semana, '789')['produto_id'], 12);
checar('o limite corta a lista do periodo',
    count(vendas_produtos_juntar($cru, '2026-09-13', '2026-09-19', 1)), 1);

// A janela e de verdade: as mesmas linhas cruas servem a semana e ao mes, e
// cada uma so pode somar os dias que lhe pertencem.
$so_sexta = vendas_produtos_juntar($cru, '2026-09-18', '2026-09-18');
checar('dia fora da janela nao entra na soma', $linha_de($so_sexta, '790')['quantidade'], 2.0);
checar('janela vazia devolve lista vazia', vendas_produtos_juntar($cru, '2026-08-01', '2026-08-31'), []);

// ------------------------- onde e quando um produto saiu (ao tocar nele)
$onde = vendas_produto_onde_dobrar([
    ['dia' => '2026-10-16', 'pdv_id' => 5, 'pdv' => 'MIRANTE',  'produto_id' => 0,  'descricao' => 'KIT KAT',
     'quantidade' => 1, 'total' => 2.00, 'vendas' => 1],
    ['dia' => '2026-10-17', 'pdv_id' => 3, 'pdv' => 'ITALIA',   'produto_id' => 8,  'descricao' => 'KIT KAT',
     'quantidade' => 2, 'total' => 4.00, 'vendas' => 2],
    ['dia' => '2026-10-17', 'pdv_id' => 5, 'pdv' => 'MIRANTE',  'produto_id' => 8,  'descricao' => 'KIT KAT',
     'quantidade' => 3, 'total' => 6.00, 'vendas' => 2],
]);
checar('um total por PDV, quem vendeu mais primeiro', array_column($onde['pdvs'], 'pdv'), ['MIRANTE', 'ITALIA']);
checar('o PDV soma os seus dias', $onde['pdvs'][0]['quantidade'], 4.0);
checar('o PDV conta em quantos dias vendeu', $onde['pdvs'][0]['dias'], 2);
checar('os dias vem do mais novo para o mais antigo', array_column($onde['dias'], 'dia'),
    ['2026-10-17', '2026-10-17', '2026-10-16']);
checar('no mesmo dia, quem faturou mais primeiro', $onde['dias'][0]['pdv'], 'MIRANTE');
checar('o total bate com a soma dos PDVs', $onde['quantidade'], 6.0);
checar('o produto leva o id que existe, mesmo vindo zero no primeiro dia', $onde['produto_id'], 8);
checar('sem venda nao ha PDV nem dia', vendas_produto_onde_dobrar([])['pdvs'], []);

// --------------------------- custo e contribuicao na lista da capa
// A capa passou a mostrar o mesmo que a aba de vendas: quanto custou e o
// que sobrou. A conta nao e refeita aqui — vendas_produtos_custear() traduz
// a lista e entrega para vendas_agrupar(), que e onde a regra mora.
$semana = vendas_produtos_juntar($cru, '2026-09-13', '2026-09-19');

// O KIT KAT (produto 8) tem custo de nota: R$ 0,80 a unidade, 5 vendidas na
// semana. O refrigerante do grupo 789 aparece com produto_id 0 num dia e 12
// no outro, e o 12 nao tem nota — entao ele cai no percentual padrao.
$custos = [8 => 0.80];
$comCusto = vendas_produtos_custear($semana, $custos, 50.0, 10.0);

$kit  = $linha_de($comCusto, '790');
$refri = $linha_de($comCusto, '789');

checar('custo de nota: 5 unidades a 0,80', $kit['custo'], 4.0);
checar('e a linha se diz vinda de nota', $kit['com_nota'], true);
// 9,95 de receita, 4,00 de custo, menos 10% do faturamento = 4,955. Conferir
// na terceira casa de proposito: 4,955 em float cai logo ABAIXO do meio, e
// arredondar para centavo aqui testaria o float, nao a conta.
checar('contribuicao tira o custo e os percentuais',
    round($kit['contribuicao'], 3), 4.955);
checar('o fator e quantas vezes a venda cobre o custo',
    round($kit['fator'], 2), 2.49);

// Sem nota, o custo vira o percentual padrao: 50% de 15,00.
checar('sem nota, o custo e o percentual padrao', $refri['custo'], 7.5);
checar('e a linha avisa que e estimativa', $refri['com_nota'], false);

// A ORDEM e a do faturamento, nao a da margem: a lista tem de continuar
// acompanhando o grafico logo acima dela.
checar('a ordem da capa nao se mexe',
    array_column($comCusto, 'grupo'), array_column($semana, 'grupo'));

// Os campos originais continuam la — a tela ainda desenha total e unitario.
checar('o total sobrevive', $kit['total'], 9.95);
checar('a descricao sobrevive', $kit['descricao'], 'KIT KAT');
checar('o produto_id sobrevive, para o link', $kit['produto_id'], 8);

// Custo zero nao tem fator: dividir por zero seria inventar um numero.
$deGraca = vendas_produtos_custear(
    [['grupo' => 'X', 'descricao' => 'Brinde', 'produto_id' => 3,
      'quantidade' => 1, 'total' => 0.0, 'vendas' => 1]],
    [3 => 0.0], 0.0, 10.0
);
checar('sem custo nao ha fator', $deGraca[0]['fator'], null);

checar('lista vazia devolve lista vazia', vendas_produtos_custear([], $custos, 50.0, 10.0), []);

// Com o custo venda a venda vindo do banco, a capa soma o dos dias e nao olha
// o "custo de hoje": o mapa diz 114,50, mas os pacotes sairam a 2,29.
$custeado = [
    ['dia' => '2026-10-30', 'grupo' => 'L', 'produto_id' => 76, 'descricao' => 'LAMEN',
     'quantidade' => 2, 'total' => 9.56, 'vendas' => 2, 'custo_nota' => '4.58', 'receita_sem_nota' => '0'],
    ['dia' => '2026-10-31', 'grupo' => 'L', 'produto_id' => 76, 'descricao' => 'LAMEN',
     'quantidade' => 1, 'total' => 4.78, 'vendas' => 1, 'custo_nota' => '2.29', 'receita_sem_nota' => '0'],
    ['dia' => '2026-10-31', 'grupo' => 'B', 'produto_id' => 0, 'descricao' => 'BOLO',
     'quantidade' => 1, 'total' => 10.0, 'vendas' => 1, 'custo_nota' => null, 'receita_sem_nota' => '10'],
];
$mes = vendas_produtos_custear(vendas_produtos_juntar($custeado, '2026-10-01', '2026-10-31'), [76 => 114.50], 50.0, 0.0);
checar('o periodo soma o custo de cada dia', round($linha_de($mes, 'L')['custo'], 2), 6.87);
checar('e o custo de hoje nao entra', $linha_de($mes, 'L')['com_nota'], true);
checar('sem compra nenhuma fica no padrao', round($linha_de($mes, 'B')['custo'], 2), 5.0);
checar('e nao se diz de nota', $linha_de($mes, 'B')['com_nota'], false);

// ============================================================
// COLETA LOCAL — o que antes era o workflow do n8n
// ============================================================

// A armadilha que custou caro descobrir: price e paymentAmount do ITEM sao o
// TOTAL da linha, nao o unitario. Item com quantidade 4 veio com price 15,56
// (3,89 cada). Somar paymentAmount bate com o total da transacao em 1000 de
// 1000 casos; multiplicar por quantidade erra em 213.
$item = [
    'productId' => 8, 'productCode' => 'OM7891234567895',
    'productDescription' => ' KIT KAT ', 'productCategoryName' => 'Doces',
    'quantity' => 4, 'price' => 15.56, 'paymentAmount' => 15.56,
];
$li = vendas_item_da_transacao($item);

checar('valor_total e o total da linha, nao o unitario', $li['valor_total'], 15.56);
checar('o OM sai do codigo', $li['codigo'], '7891234567895');
checar('e vira EAN quando tem cara de EAN', $li['ean'], '7891234567895');
checar('a descricao vem aparada', $li['descricao'], 'KIT KAT');
checar('a quantidade atravessa', $li['quantidade'], 4);

// Sem paymentAmount, vale o price — ainda como total da linha.
$semPagamento = $item;
unset($semPagamento['paymentAmount']);
checar('sem paymentAmount, cai no price',
    vendas_item_da_transacao($semPagamento)['valor_total'], 15.56);
// Codigo interno nao vira EAN: casaria produto errado com o catalogo.
checar('codigo interno nao vira EAN',
    vendas_item_da_transacao(['productCode' => '778', 'quantity' => 1])['ean'], '');
// Item sem quantidade e um item: uma unidade.
checar('sem quantidade, vale um',
    vendas_item_da_transacao(['productCode' => '778'])['quantidade'], 1);

// --------------------------------------------------- a transacao
$t = [
    'id' => 555, 'uuid' => 'abc-123', 'date' => '2026-09-22T11:15:00',
    'pointOfSaleId' => 7, 'pointOfSaleLocalName' => 'Italia',
    'result' => 'approved', 'paymentMethod' => 'credit', 'cardBrand' => 'visa',
    'totalPrice' => 19.55, 'paymentAmount' => 19.55,
    'friendlyTransactionCode' => 'A1B2',
    'items' => [$item, ['productCode' => '555', 'quantity' => 1, 'paymentAmount' => 3.99]],
    // Produtos que o cliente pegou e devolveu a gondola: nao entram em items
    // nem no total pago, e soma-los faria a venda fechar por valor que
    // ninguem cobrou.
    'subtractedItems' => [['productCode' => '999', 'quantity' => 1, 'paymentAmount' => 5.0]],
];
$v = vendas_venda_da_transacao($t);

checar('a venda leva o id', $v['id'], 555);
checar('e o pdv', $v['pdv_id'], 7);
checar('com o nome do pdv', $v['pdv_nome'], 'Italia');
checar('a forma de pagamento atravessa', $v['forma_pagamento'], 'credit');
checar('o valor pago tambem', $v['valor_pago'], 19.55);
checar('dois itens, e so os dois', count($v['itens']), 2);
// A soma das linhas tem de fechar com o total da transacao.
checar('as linhas somam o total pago',
    round(array_sum(array_column($v['itens'], 'valor_total')), 2), 19.55);

// Sem paymentAmount na transacao, vale o totalPrice.
$semPago = $t;
unset($semPago['paymentAmount']);
checar('sem paymentAmount, cai no totalPrice', vendas_venda_da_transacao($semPago)['valor_pago'], 19.55);
// Nome do PDV ausente cai no fallback, senao a venda ficaria orfa.
checar('sem nome, o PDV vira "PDV n"',
    vendas_venda_da_transacao(['pointOfSaleId' => 3])['pdv_nome'], 'PDV 3');
checar('transacao sem itens nao quebra', vendas_venda_da_transacao(['id' => 1])['itens'], []);

// ------------------------------------------- a comparacao da tela de inicio
$t = vendas_trechos_anteriores('2026-12-30 10:30:00');
checar('ontem so ate a mesma hora', $t['hoje'], ['2026-12-29 00:00:00', '2026-12-29 10:30:00']);
checar('semana passada do domingo ate a mesma quarta', $t['semana'], ['2026-12-20 00:00:00', '2026-12-23 10:30:00']);
checar('mes passado ate o mesmo dia', $t['mes'], ['2026-11-01 00:00:00', '2026-11-30 10:30:00']);
$t = vendas_trechos_anteriores('2026-03-31 09:00:00');
checar('dia 31 contra fevereiro: o mes inteiro', $t['mes'], ['2026-02-01 00:00:00', '2026-02-28 23:59:59']);
$t = vendas_trechos_anteriores('2027-01-01 08:00:00');
checar('virada do ano', $t['mes'], ['2026-12-01 00:00:00', '2026-12-01 08:00:00']);
checar('virada do ano, ontem', $t['hoje'], ['2026-12-31 00:00:00', '2026-12-31 08:00:00']);

checar('alta', vendas_variacao(120.0, 100.0), 20);
checar('queda', vendas_variacao(75.0, 100.0), -25);
checar('sem base nao ha comparacao', vendas_variacao(50.0, 0.0), null);

$agora = '2026-12-30 15:00:00';
checar('vale a hora da coleta', vendas_corte(['status' => 'ok', 'atualizado_em' => '2026-12-30 14:55:00'], $agora), '2026-12-30 14:55:00');
checar('coletando agora', vendas_corte(['status' => 'rodando', 'atualizado_em' => $agora], $agora), $agora);
checar('coleta que falhou nao compara', vendas_corte(['status' => 'erro', 'atualizado_em' => $agora], $agora), null);
checar('coleta de ontem nao compara', vendas_corte(['status' => 'ok', 'atualizado_em' => '2026-12-29 23:55:00'], $agora), null);

printf("\n%d passaram, %d falharam\n", $ok, $falhou);
exit($falhou > 0 ? 1 : 0);
