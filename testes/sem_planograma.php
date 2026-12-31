<?php
/**
 * A fila do Sem planograma agrupada por produto: so funcoes puras, sem banco.
 *
 *   php testes/sem_planograma.php
 */
require __DIR__ . '/../app/bootstrap.php';

$ok = 0;
$falhou = 0;
function checar(string $nome, $obtido, $esperado): void
{
    global $ok, $falhou;
    if ($obtido === $esperado) {
        $ok++;
        return;
    }
    $falhou++;
    echo "FALHOU  $nome\n   esperado: " . var_export($esperado, true) . "\n   obtido:   " . var_export($obtido, true) . "\n";
}
$p = static fn (int $id, ?string $ean, string $nome, array $mais = []): array => $mais + ['id' => $id, 'ean' => $ean, 'descricao' => $nome,
    'vezes' => 1, 'ultima' => '2026-12-18 10:00:00', 'custo' => '0.9900', 'qtd' => '12.0000', 'nota_id' => '7', 'item_id' => '70', 'ref_preco' => null, 'ref_pdv' => null];
$g = static fn (int $id, string $nome, array $itens): array => ['pdv' => ['id' => $id, 'nome' => $nome], 'sincronizado' => true, 'total' => count($itens), 'itens' => $itens];
$agua = $p(1, '789', 'AGUA S GAS', ['ref_preco' => 2.5, 'ref_pdv' => 'RESIDENCIAL ITALIA']);
$copo = $p(2, null, 'COPAO (350ML)', ['ultima' => '2026-09-01 10:00:00', 'qtd' => '100']);
$cafe = $p(3, '790', 'CAFE CAPPU', ['custo' => '17.90', 'qtd' => '1', 'ultima' => '2026-12-20 10:00:00']);
$loja = [['ean' => '789', 'produto_id' => null, 'descricao' => 'AGUA LEVISSIMA 510ML', 'categoria' => 'Bebidas', 'imagem' => 'x.webp', 'estoque' => '9', 'pdv_id' => 3, 'pdv' => 'RESIDENCIAL ITALIA']];
$f = sem_planograma_agrupar([$g(5, 'MIRANTE', [$agua, $copo, $cafe]), $g(6, 'RESIDENCIAL SANTINON', [$agua, $copo, $cafe])],
    $loja, ['790' => 'Cappuccino 3 Corações'], ['5-790' => true], [7 => 'ASSAI'], '2026-12-30');

checar('um registro por produto', array_keys($f), [1, 2, 3]);
checar('com os PDVs onde falta', $f[1]['pdvs'], [5 => 'Mirante', 6 => 'Santinon']);
checar('ja incluido pelo app nao volta naquele PDV', $f[3]['pdvs'], [6 => 'Santinon']);
checar('nome, foto e categoria do cadastro da loja', [$f[1]['nome'], $f[1]['imagem'], $f[1]['categoria']], [nome_exibir('AGUA LEVISSIMA 510ML'), 'x.webp', 'Bebidas']);
checar('sem a loja, o nome guardado do codigo', $f[3]['nome'], nome_exibir('Cappuccino 3 Corações'));
checar('sugestao: igual ao outro mercado', [$f[1]['preco'], $f[1]['ref_pdv']], [2.5, 'Italia']);
checar('sugestao: 2x o custo', [$f[3]['preco'], $f[3]['ref_pdv']], [35.8, null]);
checar('leva ao item da ultima nota', [$f[1]['nota_id'], $f[1]['item_id']], [7, 70]);
checar('idade da nota', [$f[1]['dias'], $f[2]['dias']], [12, 120]);
checar('ordem: compra mais recente', array_column(sem_planograma_ordenar($f, 'recentes'), 'id'), [3, 1, 2]);
checar('ordem: valor parado', array_column(sem_planograma_ordenar($f, 'valor'), 'id'), [2, 3, 1]);

$nomes = ['111' => 'ENERGETICO MONSTER ENERGY ZERO 473ML', '222' => 'CERVEJA SPATEN PURO MALTE 473 ML'];
checar('parecido: todas as palavras do nome', sem_planograma_parecido('Cerveja Spaten Puro Malte 473 ml', '999', $nomes)['ean'] ?? null, '222');
checar('o proprio codigo nao e parecido', sem_planograma_parecido('Cerveja Spaten Puro Malte', '222', $nomes), null);
checar('uma palavra so nao basta', sem_planograma_parecido('Monster 473ml', '', $nomes), null);
checar('outro sabor nao e o mesmo', sem_planograma_parecido('Energetico Monster Mango 473ml', '', $nomes), null);

echo "\n$ok passaram, $falhou falharam\n";
exit($falhou ? 1 : 0);
