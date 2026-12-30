<?php
declare(strict_types=1);

define('APP', dirname(__DIR__) . '/app');
require APP . '/helpers.php';
require APP . '/produtos.php';
require APP . '/notas.php';

$ok = 0; $falhou = 0;

function checar(string $nome, $obtido, $esperado): void
{
    global $ok, $falhou;
    if ($obtido === $esperado) {
        $ok++;
        return;
    }
    $falhou++;
    printf("FALHOU  %s\n   esperado: %s\n   obtido:   %s\n",
        $nome, var_export($esperado, true), var_export($obtido, true));
}

// ---- num_br: valores como a SEFAZ manda ----
checar('num_br 1.234,56',  num_br('1.234,56'), 1234.56);
checar('num_br 0,99',      num_br('0,99'), 0.99);
checar('num_br 12',        num_br('12'), 12.0);
checar('num_br float',     num_br(3.5), 3.5);
checar('num_br vazio',     num_br(''), 0.0);
checar('num_br null',      num_br(null), 0.0);
checar('num_br R$ 15,90',  num_br('R$ 15,90'), 15.90);
checar('num_br ponto dec', num_br('7.25'), 7.25);
checar('num_br milhar',    num_br('1.234.567,89'), 1234567.89);

// ---- data_mysql ----
checar('data br completa', data_mysql('05/09/2026 19:32:11'), '2026-09-05 19:32:11');
checar('data br sem hora', data_mysql('05/09/2026'), '2026-09-05 00:00:00');
checar('data iso',         data_mysql('2026-09-05 19:32:11'), '2026-09-05 19:32:11');
checar('data vazia',       data_mysql(''), null);
checar('data lixo',        data_mysql('nao e data'), null);
// A emissao da NFC-e vem com o fuso colado: sem cortar, o strtotime lia
// 04/09 como 9 de abril.
checar('data br com fuso',     data_mysql('04/09/2026 22:26:38-03:00'), '2026-09-04 22:26:38');
checar('data br fuso sem seg', data_mysql('04/09/2026 22:26-03:00'), '2026-09-04 22:26:00');
checar('data iso com fuso',    data_mysql('2026-09-04T22:26:38-03:00'), '2026-09-04 22:26:38');
checar('data com Z',           data_mysql('04/09/2026 22:26:38Z'), '2026-09-04 22:26:38');

// ---- normalizar_texto ----
checar('norm acentos',   normalizar_texto('Pão de Açúcar'), 'PAO DE ACUCAR');
checar('norm pontuacao', normalizar_texto('ARROZ 5KG - TIPO 1'), 'ARROZ 5KG TIPO 1');
checar('norm entidade',  normalizar_texto('D&amp;#39;ORO'), 'D ORO');
checar('norm espacos',   normalizar_texto('  LEITE    INTEGRAL '), 'LEITE INTEGRAL');

// ---- decodificar_html: a armadilha da entidade dupla ----
checar('entidade dupla', decodificar_html('D&amp;#39;ORO'), "D'ORO");
checar('entidade simples', decodificar_html('CAF&Eacute;'), 'CAFÉ');
checar('texto limpo', decodificar_html('ARROZ'), 'ARROZ');

// ---- ean_normalizado ----
checar('ean 13',        ean_normalizado('7891000315507'), '7891000315507');
checar('ean SEM GTIN',  ean_normalizado('SEM GTIN'), null);
checar('ean semgtin',   ean_normalizado('SEMGTIN'), null);
checar('ean vazio',     ean_normalizado(''), null);
checar('ean zeros',     ean_normalizado('0000000000000'), null);
checar('ean curto',     ean_normalizado('12345'), null);
checar('ean 8',         ean_normalizado('12345670'), '12345670');
checar('ean com traco', ean_normalizado('789-1000-315507'), '7891000315507');

// ---- chave_do_qrcode: a nota real 28048 da memoria ----
$chave = '35260946029724000673651010000280481783880108';
$qr = 'https://www.nfce.fazenda.sp.gov.br/qrcode?p=' . $chave . '|2|1|1|A1B2C3D4E5F6';
checar('chave via QR', chave_do_qrcode($qr), $chave);
checar('chave crua',   chave_do_qrcode($chave), $chave);
checar('chave curta',  chave_do_qrcode('https://x/qrcode?p=123|2|1'), null);
checar('sem chave',    chave_do_qrcode('https://exemplo.com'), null);

// ---- formatacao ----
checar('moeda',   moeda(1234.5), 'R$ 1.234,50');
// Data de filtro: so AAAA-MM-DD que existe. O resto nao chega ao SQL.
checar('data iso',            data_iso('2026-09-06'), '2026-09-06');
checar('data iso com espaco', data_iso(' 2026-09-06 '), '2026-09-06');
checar('dia que nao existe',  data_iso('2026-02-30'), null);
checar('mes que nao existe',  data_iso('2026-13-01'), null);
checar('formato errado',      data_iso('06/09/2026'), null);
checar('data vazia',          data_iso(''), null);
checar('data nula',           data_iso(null), null);
checar('injecao nao passa',   data_iso("2026-09-06' OR '1"), null);
checar('fator',        fator_fmt(1.94, 1.0),  '1,94');
checar('fator arredonda', fator_fmt(3.99, 2.06), '1,94');
checar('fator abaixo do custo', fator_fmt(0.85, 1.0), '0,85');
checar('qtd 2',   qtd_fmt(2.0), '2');
checar('qtd 1,5', qtd_fmt(1.5), '1,5');
checar('qtd 0,25', qtd_fmt(0.25), '0,25');
checar('cnpj',    cnpj_fmt('46029724000673'), '46.029.724/0006-73');

// ------------------------------------------- custo do que esta na prateleira
// "Quanto custou da ultima vez" nao e "quanto vale o que eu tenho": quem
// comprou 12 a R$ 1,00 depois de 6 a R$ 0,80 e tem 15 na prateleira nao tem
// 15 a R$ 1,00.
function compra(float $unitario, float $qtd): array
{
    return ['valor_unitario_liquido' => $unitario, 'quantidade' => $qtd];
}
$hist = [compra(1.00, 12), compra(0.80, 6), compra(0.70, 20)];

$c = produto_custo_estoque($hist, 15.0);
// 12 a 1,00 + 3 a 0,80 = 14,40 / 15 = 0,96
checar('custo por camada',        $c['custo'], 0.96);
checar('cobriu o estoque todo',   $c['coberto'], 15.0);
checar('usou duas notas',         $c['notas'], 2);
checar('marcado como completo',   $c['completo'], true);

// Estoque menor que a ultima compra: so a camada de cima conta.
checar('estoque dentro da ultima nota', produto_custo_estoque($hist, 5.0)['custo'], 1.00);
// Estoque exatamente igual a ultima nota.
checar('estoque igual a ultima nota', produto_custo_estoque($hist, 12.0)['custo'], 1.00);

// Historico curto demais: vale para a parte coberta, e avisa.
$curto = produto_custo_estoque([compra(1.00, 4)], 10.0);
checar('historico curto cobre so o que da', $curto['coberto'], 4.0);
checar('e avisa que nao fechou',            $curto['completo'], false);
checar('mas o custo da parte vale',         $curto['custo'], 1.00);

// Sem estoque nao ha custo de estoque — a tela cai no ultimo preco pago.
checar('sem estoque nao ha custo',   produto_custo_estoque($hist, 0.0)['custo'], null);
checar('estoque negativo tambem',    produto_custo_estoque($hist, -3.0)['custo'], null);
checar('sem historico nao ha custo', produto_custo_estoque([], 10.0)['custo'], null);

// Linha suja na nota (valor ou quantidade zerada) nao entra na media.
$sujo = produto_custo_estoque([compra(0.0, 5), compra(2.00, 10), compra(1.00, 0)], 4.0);
checar('linha sem valor e ignorada', $sujo['custo'], 2.00);

// Fracionado (granel) tambem fecha.
checar('quantidade fracionada', produto_custo_estoque([compra(10.0, 1.5)], 1.5)['custo'], 10.0);

// ------------------------------------------------------------------ hora
checar('hora sai sem a data', hora_fmt('2026-09-19 08:29:00'), '08:29');
checar('meia-noite nao vira vazio', hora_fmt('2026-09-19 00:05:00'), '00:05');
checar('sem data nao inventa hora', hora_fmt(null), '-');
checar('lixo no lugar da data nao vira 01/01/1970', hora_fmt('nao e data'), '-');

// ---- nome_exibir: caixa alta do TouchPay vira nome de gente ler ----
checar('acento, ligacao e peso', nome_exibir('FILE DE PEITO DE FRANGO SADIA 1KG'), 'Filé de Peito de Frango Sadia 1kg');
checar('acento que ja veio', nome_exibir('REFRIGERANTE LATA 350ML GUARANÁ ANTÁRCTICA'), 'Refrigerante Lata 350ml Guaraná Antárctica');
checar('o que tem minuscula fica como veio', nome_exibir("Bolo de Pote Donna's Doceria 1 unidade"), "Bolo de Pote Donna's Doceria 1 unidade");
checar('sigla, litro e decimal', nome_exibir('LEITE UHT ITALAC 1,5L  41,5G'), 'Leite UHT Italac 1,5L 41,5g');
checar('abreviacao com barra', nome_exibir('SORVETE C/ AMORA'), 'Sorvete c/ Amora');
checar('na ponta nao e ligacao', nome_exibir('VITAMINA A'), 'Vitamina A');
checar('apostrofo e palavra com numero', nome_exibir("KIT TUC'S H2O"), "Kit Tuc's H2O");
checar('LT e litro', nome_exibir('COCA COLA ZERO 2 LT'), 'Coca Cola Zero 2L');
checar('todo em minusculas', nome_exibir('molho kisabor 200g billy jack'), 'Molho Kisabor 200g Billy Jack');
checar('PDV', nome_exibir('RESIDENCIAL ITALIA'), 'Residencial Italia');
checar('dia e mes', dia_mes_extenso('2026-12-30'), '30 de dezembro');

// ---- tela Produtos: alertas de um produto ----
$pr = ['id' => 1, 'nome' => 'Queijo', 'ultima_compra' => '2026-11-01 10:00:00', 'custo' => 10.0];
$lj = [
    ['pdv_id' => 3, 'pdv' => 'A', 'preco_venda' => '19.60', 'estoque' => '7.000', 'minimo' => '2.000'],
    ['pdv_id' => 5, 'pdv' => 'B', 'preco_venda' => '17.90', 'estoque' => '1.000', 'minimo' => '2.000'],
    ['pdv_id' => 6, 'pdv' => 'C', 'preco_venda' => '19.60', 'estoque' => '0.000', 'minimo' => '2.000'],
];
$r = produto_resumir($pr, $lj, [], 0, '2026-12-30');
checar('menor preco, estoque somado e valor a custo', [$r['preco'], $r['estoque'], $r['valor']], [17.9, 8.0, 80.0]);
checar('1,79x e margem baixa', $r['margem'], true);
checar('preco diverge entre PDVs', $r['divergente'], true);
checar('so B esta baixo: zero nao conta', array_column($r['criticos'], 'pdv'), ['B']);
$sem = static fn (float ...$e): array => array_column(produto_resumir($pr, array_map(static fn (float $x, int $i): array =>
    ['pdv_id' => $i, 'pdv' => 'P' . $i, 'preco_venda' => '10', 'estoque' => $x, 'minimo' => 0], $e, array_keys($e)), [])['criticos'], 'pdv');
checar('sem minimo: ultima unidade do PDV', $sem(1.0, 2.0, 5.0), ['P0']);
checar('sem minimo: duas ultimas do total', $sem(2.0, 0.0, 0.0), ['P0']);
checar('sem minimo: tres num PDV nao e baixo', $sem(3.0, 0.0), []);
checar('sem venda, comprado ha mais de 30 dias: parado', $r['parado'], true);
checar('vendeu em algum PDV: nao esta parado', produto_resumir($pr, $lj, [5], 0, '2026-12-30')['parado'], false);
checar('compra recente nao esta parada', produto_resumir(['ultima_compra' => '2026-12-20'] + $pr, $lj, [], 0, '2026-12-30')['parado'], false);
$r = produto_resumir($pr, $lj, [5], 3, '2026-12-30');
checar('por PDV: preco, estoque e alerta de la', [$r['preco'], $r['estoque'], $r['baixo'], $r['margem']], [19.6, 7.0, false, false]);
checar('por PDV: vendeu em outro, aqui esta parado', $r['parado'], true);
checar('por PDV: a divergencia olha todos', $r['divergente'], true);
$r = produto_resumir(['custo' => null] + $pr, [], [], 0, '2026-12-30');
checar('fora das lojas e sem custo: sem alerta nenhum', [$r['preco'], $r['fator'], $r['baixo'], $r['parado'], $r['margem'], $r['divergente']], [null, null, false, false, false, false]);
$l3 = [['nome' => 'b', 'vistas' => [1], 'fator' => 2.0, 'estoque' => 1.0], ['nome' => 'Á', 'vistas' => [1], 'fator' => null, 'estoque' => 5.0], ['nome' => 'c', 'vistas' => [1], 'fator' => 1.5, 'estoque' => 0.0]];
checar('menor margem, sem fator no fim', array_column(produtos_ordenar($l3, 'margem_asc'), 'nome'), ['c', 'b', 'Á']);
checar('maior margem, sem fator no fim', array_column(produtos_ordenar($l3, 'margem'), 'nome'), ['b', 'c', 'Á']);
checar('nome ignora acento e caixa', array_column(produtos_ordenar($l3, 'nome'), 'nome'), ['Á', 'b', 'c']);
checar('ultima compra mantem a ordem do banco', array_column(produtos_ordenar($l3, 'compra'), 'nome'), ['b', 'Á', 'c']);

// ---- tela Notas ----
checar('sigla, S/A e S.A.', [fornecedor_exibir('WMS SUPERMERCADOS DO BRASIL LTDA'), fornecedor_exibir('SENDAS DISTRIBUIDORA S/A'), fornecedor_exibir('ATACADAO S.A.')],
    ['WMS Supermercados do Brasil Ltda', 'Sendas Distribuidora S/A', 'Atacadao S.A.']);
checar('fornecedor ja escrito fica como veio', fornecedor_exibir('Seu Vitor - doces'), 'Seu Vitor - doces');
checar('unidades', array_map('unidade_exibir', ['UND9', 'UN', 'PCT9', 'CXT8', 'La', '1', null, 'KG']), ['un', 'un', 'pct', 'cx', 'lata', 'un', 'un', 'kg']);
$per = notas_periodos('2026-12-10');
checar('mes corrente contra o anterior ate o mesmo dia', [$per['mes']['de'], $per['mes']['antes_de'], $per['mes']['antes_ate'], $per['mes']['contra']], ['2026-12-01', '2026-11-01', '2026-11-10', 'novembro até o dia 10']);
$per = notas_periodos('2027-01-31');
checar('virada de ano', [$per['mes']['titulo'], $per['passado']['titulo'], $per['passado']['ate'], $per['passado']['antes_ate']], ['janeiro/2027', 'dezembro/2026', '2026-12-31', '2026-11-30']);
checar('31 contra mes de 30 dias', array_slice(notas_periodos('2026-12-31')['mes'], 5), ['antes_ate' => '2026-11-30', 'contra' => 'novembro']);
checar('manual sem suspeita nao e pendencia', nota_selo(['status' => 'ok', 'origem' => 'manual'], 0), ['chave' => 'manual', 'rotulo' => 'Manual', 'pendente' => false]);
checar('nota lida pelo QR espera revisao', nota_selo(['status' => 'revisar', 'origem' => 'qrcode'], 0), ['chave' => 'conferir', 'rotulo' => 'A revisar', 'pendente' => true]);
checar('erro da SEFAZ sem jargao', (bool) preg_match('/HTTP|curl|VIEWSTATE|n8n/', nota_erro_texto('Falha ao falar com a SEFAZ: curl HTTP 502') . nota_erro_texto('o n8n nao devolveu nenhum item') . nota_erro_texto(null)), false);
checar('selos pendentes', [nota_selo(['status' => 'ok', 'origem' => 'qrcode'], 2)['rotulo'], nota_selo(['status' => 'processando', 'origem' => 'qrcode'], 0)['rotulo'], nota_selo(['status' => 'erro', 'origem' => 'qrcode'], 0)['pendente']], ['A conferir', 'Processando', true]);
$ns = [['id' => 1, 'quando' => '2026-12-04 12:00:00', 'valor_total' => '5', 'fornecedor' => 'B'], ['id' => 2, 'quando' => '2026-12-04 12:00:00', 'valor_total' => '9', 'fornecedor' => 'Á'], ['id' => 3, 'quando' => '2026-12-01 00:00:00', 'valor_total' => null, 'fornecedor' => 'c']];
checar('mesma hora desempata pelo id', array_column(notas_ordenar($ns, 'data'), 'id'), [2, 1, 3]);
checar('mesma ordem, venha como vier', array_column(notas_ordenar(array_reverse($ns), 'data'), 'id'), [2, 1, 3]);
checar('valor e fornecedor', [array_column(notas_ordenar($ns, 'maior'), 'id'), array_column(notas_ordenar($ns, 'fornecedor'), 'id')], [[2, 1, 3], [2, 1, 3]]);
$it = static fn (int $id, ?int $p, string $d, float $q, float $b, float $x, string $u = 'UN'): array => ['id' => $id, 'produto_id' => $p, 'descricao_original' => $d, 'quantidade' => $q, 'valor_total' => $b, 'desconto' => $x, 'valor_total_liquido' => $b - $x, 'unidade' => $u, 'por_caixa' => null];
$g = nota_itens_agrupar([$it(1, 7, 'TRENTO', 2, 4, 1), $it(2, 8, 'TRENTO', 1, 2, 0), $it(3, 7, 'TRENTO', 3, 6, 0, 'UND9'), $it(4, null, 'SACOLA', 1, 1, 0), $it(5, null, 'SACOLA', 1, 1, 0), $it(6, 7, 'TRENTO', 1, 20, 0, 'CX')]);
checar('junta o mesmo produto, e so ele', array_map(static fn (array $x): array => array_column($x['linhas'], 'id'), $g), [[1, 3], [2], [4], [5], [6]]);
checar('soma do grupo', [$g[0]['quantidade'], $g[0]['bruto'], $g[0]['desconto'], $g[0]['liquido']], [5.0, 10.0, 1.0, 9.0]);
checar('mesmo nome com codigo diferente', array_column($g, 'homonimo'), [true, true, false, false, true]);

// ---- Loja ----
$prog = static fn (float $feito, float $meta): array => ['tem_meta' => $meta > 0, 'batida' => $meta > 0 && $feito >= $meta, 'projecao' => $feito * 2, 'meta' => $meta];
checar('selo da meta', array_map('meta_selo', [$prog(10, 0), $prog(10, 10), $prog(5, 10), $prog(4, 10)]),
    [null, ['ok', '✓ Batida'], ['ok', '✓ No ritmo'], ['atencao', 'Atenção']]);

// ---- Configuracoes ----
$cron_ok = ['nunca' => false, 'atrasado' => false, 'minutos' => 3, 'quando' => '2026-12-30 11:40:00', 'mensagem' => null, 'erro' => false];
$fontes  = static fn (string $l = 'ok', string $v = 'ok'): array => ['loja' => ['status' => $l, 'mensagem' => null], 'vendas' => ['status' => $v, 'mensagem' => 'login recusado']];
$sit = static fn (array $c, array $f, bool $a = true): array => array_slice(array_values(config_situacao_sync($c, $f, $a)), 0, 2);
checar('automatica em dia', $sit($cron_ok, $fontes()), ['ok', 'Automática funcionando']);
checar('nunca passou nunca e "ok"', $sit(['nunca' => true] + $cron_ok, $fontes()), ['atencao', 'Automática não configurada']);
checar('parada', $sit(['atrasado' => true] + $cron_ok, $fontes()), ['atencao', 'Automática parada desde 30/12/2026 11:40']);
checar('conta sem token', $sit($cron_ok, $fontes(), false)[0], 'atencao');
checar('falha da fonte vence o agendamento em dia', $sit($cron_ok, $fontes('ok', 'erro')), ['erro', 'A última busca de vendas falhou']);
checar('passo a passo so quando falta configurar', [config_situacao_sync($cron_ok, $fontes(), true)['passos'], config_situacao_sync(['nunca' => true] + $cron_ok, $fontes(), true)['passos']], [false, true]);
$mud = config_mudancas([['chave' => 'taxa_pix', 'desde' => '2027-01-10'], ['chave' => 'taxa_pix', 'desde' => '2026-12-01'], ['chave' => 'taxa_debito', 'desde' => '2026-10-17'], ['chave' => 'taxa_pix', 'desde' => '2026-10-17']], '2026-12-30');
checar('mudancas: por vir, valendo, encerrada', array_column($mud, 'estado'), ['programada', 'valendo', 'valendo', 'encerrada']);
checar('ate a vespera da proxima', array_column($mud, 'ate'), [null, '2027-01-09', null, '2026-11-30']);
checar('mudanca que comeca hoje ja vale', config_mudancas([['chave' => 'x', 'desde' => '2026-12-30']], '2026-12-30')[0]['estado'], 'valendo');
checar('valor com unidade', [config_valor('taxa_pix', 0.75), config_valor('fixo_energia', 1300)], ['0,75%', moeda(1300)]);

printf("\n%d passaram, %d falharam\n", $ok, $falhou);
exit($falhou > 0 ? 1 : 0);
