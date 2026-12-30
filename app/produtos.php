<?php
declare(strict_types=1);

/**
 * Acha ou cria o estabelecimento. O CNPJ e a chave quando existe;
 * notas lancadas a mao podem nao ter, ai casa pelo nome.
 */
function estabelecimento_resolver(?string $cnpj, ?string $nome, ?string $municipio = null, ?string $uf = null): ?int
{
    $cnpj = so_digitos($cnpj);
    $cnpj = strlen($cnpj) === 14 ? $cnpj : null;
    $nome = decodificar_html($nome);
    $nome = $nome !== '' ? $nome : ($cnpj ? 'CNPJ ' . $cnpj : '');

    if ($nome === '' && $cnpj === null) {
        return null;
    }

    if ($cnpj !== null) {
        $id = qv('SELECT id FROM estabelecimentos WHERE cnpj = ?', [$cnpj]);
        if ($id) {
            // Completa dados que faltavam de um cadastro anterior. O nome so e
            // sobrescrito quando o atual e vazio ou o provisorio "CNPJ 123...",
            // gravado antes de a nota trazer a razao social.
            $atual = (string) qv('SELECT nome FROM estabelecimentos WHERE id = ?', [$id]);
            $provisorio = $atual === '' || str_starts_with($atual, 'CNPJ ');
            if ($nome !== '' && !str_starts_with($nome, 'CNPJ ') && $provisorio) {
                exec_sql('UPDATE estabelecimentos SET nome = ? WHERE id = ?', [mb_substr($nome, 0, 190), $id]);
            }
            exec_sql(
                'UPDATE estabelecimentos
                    SET municipio = COALESCE(municipio, ?),
                        uf        = COALESCE(uf, ?)
                  WHERE id = ?',
                [$municipio ?: null, $uf ?: null, $id]
            );
            return (int) $id;
        }
    } else {
        $id = qv(
            'SELECT id FROM estabelecimentos WHERE cnpj IS NULL AND nome = ? LIMIT 1',
            [$nome]
        );
        if ($id) {
            return (int) $id;
        }
    }

    try {
        return inserir('estabelecimentos', [
            'cnpj'      => $cnpj,
            'nome'      => mb_substr($nome, 0, 190),
            'municipio' => $municipio ? mb_substr($municipio, 0, 120) : null,
            'uf'        => $uf ? mb_substr(strtoupper($uf), 0, 2) : null,
        ]);
    } catch (PDOException $e) {
        // Corrida no indice unico de CNPJ: alguem inseriu antes
        if ($cnpj !== null) {
            $id = qv('SELECT id FROM estabelecimentos WHERE cnpj = ?', [$cnpj]);
            if ($id) {
                return (int) $id;
            }
        }
        throw $e;
    }
}

/**
 * Resolve (ou cria) o produto canonico de um item de nota.
 *
 * Ordem de identificacao:
 *   1. EAN, quando o emitente informou (chave global, funciona entre lojas)
 *   2. CNPJ da loja + codigo interno do produto (sempre existe, mas so vale la)
 *   3. Descricao normalizada (fallback)
 *
 * Sempre grava o alias loja+codigo, para que um EAN bipado no futuro
 * alcance compras que vieram SEM GTIN.
 *
 * @param array $item  chaves: descricao, ean, codigo, unidade
 */
function produto_resolver(array $item, ?int $estab_id): int
{
    $ean     = ean_normalizado($item['ean'] ?? null);
    $desc    = decodificar_html($item['descricao'] ?? '');
    $desc    = $desc !== '' ? mb_substr($desc, 0, 255) : 'SEM DESCRICAO';
    $norm    = normalizar_texto($desc);
    $unidade = mb_substr(trim((string) ($item['unidade'] ?? '')), 0, 10) ?: null;
    $cod     = mb_substr(trim((string) ($item['codigo'] ?? '')), 0, 60);

    $produto_id = null;

    if ($ean !== null) {
        $produto_id = qv('SELECT id FROM produtos WHERE ean = ?', [$ean]);

        if (!$produto_id && $norm !== '') {
            // Ja compramos esse produto antes, mas naquela vez veio SEM GTIN.
            // Agora que temos o EAN, adotamos o cadastro existente.
            $orfao = qv(
                'SELECT id FROM produtos WHERE ean IS NULL AND descricao_norm = ? LIMIT 1',
                [$norm]
            );
            if ($orfao) {
                exec_sql('UPDATE produtos SET ean = ? WHERE id = ?', [$ean, $orfao]);
                $produto_id = $orfao;
            }
        }
    }

    if (!$produto_id && $cod !== '' && $estab_id) {
        $produto_id = qv(
            'SELECT produto_id FROM produto_aliases WHERE estabelecimento_id = ? AND cod_interno = ?',
            [$estab_id, $cod]
        );
    }

    if (!$produto_id && $norm !== '') {
        $produto_id = qv(
            'SELECT id FROM produtos WHERE descricao_norm = ? ORDER BY (ean IS NULL) ASC, id ASC LIMIT 1',
            [$norm]
        );
    }

    if (!$produto_id) {
        try {
            $produto_id = inserir('produtos', [
                'ean'            => $ean,
                'descricao'      => $desc,
                'descricao_norm' => $norm,
                'unidade'        => $unidade,
            ]);
        } catch (PDOException $e) {
            $produto_id = $ean !== null ? qv('SELECT id FROM produtos WHERE ean = ?', [$ean]) : null;
            if (!$produto_id) {
                throw $e;
            }
        }
    }

    $produto_id = (int) $produto_id;

    if ($cod !== '' && $estab_id) {
        produto_alias_gravar($produto_id, $estab_id, $cod, $desc);
    }

    return $produto_id;
}

function produto_alias_gravar(int $produto_id, ?int $estab_id, string $cod, ?string $desc_original): void
{
    if ($cod === '' || !$estab_id) {
        return;
    }
    exec_sql(
        'INSERT INTO produto_aliases (produto_id, estabelecimento_id, cod_interno, descricao_original)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE produto_id = VALUES(produto_id)',
        [$produto_id, $estab_id, $cod, $desc_original ? mb_substr($desc_original, 0, 255) : null]
    );
}

/** Vincula um EAN a um produto que ainda nao tinha. Usado no cadastro manual. */
function produto_definir_ean(int $produto_id, string $ean): bool
{
    $ean = ean_normalizado($ean);
    if ($ean === null) {
        return false;
    }
    $dono = qv('SELECT id FROM produtos WHERE ean = ?', [$ean]);
    if ($dono && (int) $dono !== $produto_id) {
        return false; // ja pertence a outro produto
    }
    exec_sql('UPDATE produtos SET ean = ? WHERE id = ?', [$ean, $produto_id]);
    return true;
}

/** Busca um produto por EAN bipado, incluindo aliases. */
function produto_por_ean(string $ean_bruto): ?array
{
    $ean = ean_normalizado($ean_bruto);
    if ($ean === null) {
        return null;
    }
    return q1('SELECT * FROM produtos WHERE ean = ?', [$ean]);
}

/**
 * Historico de precos pagos de um produto, do mais recente para o mais antigo.
 *
 * Inclui as caixas abertas em que ele e a CAIXA: o item gravado fala da lata,
 * e historico_linha() devolve a linha na lingua da caixa — 1 CX a R$ 24,00 e
 * nao 12 UN a R$ 2,00. Assim bipar a caixa mostra o preco da caixa, e todo o
 * resto (estatisticas, custo do estoque) funciona sem saber que ela foi aberta.
 */
function produto_historico(int $produto_id, int $usuario_id): array
{
    // A ordem importa: os "?" do SELECT e do JOIN vem antes dos do WHERE.
    $linhas = q(
        'SELECT i.quantidade, i.unidade, i.valor_unitario, i.valor_total, i.desconto,
                i.valor_unitario_liquido, i.valor_total_liquido,
                i.descricao_original, i.por_caixa, i.caixa_unidade,
                (i.caixa_produto_id <=> ?) AS como_caixa,
                po.id AS outro_id, po.descricao AS outro_descricao, po.ean AS outro_ean,
                n.id AS nota_id, n.emissao, n.origem,
                est.nome AS loja, est.municipio, est.uf
           FROM itens i
           JOIN notas n ON n.id = i.nota_id
      LEFT JOIN estabelecimentos est ON est.id = n.estabelecimento_id
      LEFT JOIN produtos po ON po.id = CASE WHEN i.caixa_produto_id <=> ?
                                            THEN i.produto_id ELSE i.caixa_produto_id END
          WHERE (i.produto_id = ? OR i.caixa_produto_id = ?)
            AND n.usuario_id = ? AND n.status = ?
       ORDER BY n.emissao DESC, n.id DESC
          LIMIT 200',
        [$produto_id, $produto_id, $produto_id, $produto_id, $usuario_id, 'ok']
    );
    return array_map('historico_linha', $linhas);
}

/**
 * Uma linha do historico vista do produto que pediu. Funcao pura.
 *
 * Caixa aberta guarda o item na unidade (12 UN a R$ 2,00) e a caixa ao lado
 * (por_caixa = 12, caixa_unidade = CX). Quem olha pela caixa (como_caixa) ve
 * a linha convertida: quantidade em caixas e unitario de caixa. Os totais nao
 * mudam — e a mesma compra.
 *
 * Toda linha de caixa aberta ganha os dois precos, `preco_caixa` e
 * `preco_unidade`, para a tela mostrar o outro lado sem refazer a conta.
 */
function historico_linha(array $h): array
{
    $f = (float) ($h['por_caixa'] ?? 0);
    $h['como_caixa'] = (bool) ($h['como_caixa'] ?? false) && $f > 0;
    if ($f <= 0) {
        $h['preco_caixa'] = $h['preco_unidade'] = null;
        return $h;
    }

    $un = (float) $h['valor_unitario_liquido'];
    $h['preco_unidade'] = round($un, 4);
    $h['preco_caixa']   = round($un * $f, 4);

    if ($h['como_caixa']) {
        $h['quantidade']             = round((float) $h['quantidade'] / $f, 4);
        $h['unidade']                = $h['caixa_unidade'] ?: 'CX';
        $h['valor_unitario']         = round((float) $h['valor_unitario'] * $f, 4);
        $h['valor_unitario_liquido'] = $h['preco_caixa'];
    }
    return $h;
}

/**
 * Nome para a unidade que nasce ao abrir uma caixa. A descricao da nota e da
 * caixa ("REFRI CX C/12") e serviria mal para a lata; o nome que a loja ja da
 * para aquele codigo e melhor, e o que voce mesmo digitou no Mercado tambem.
 */
function produto_nome_unidade(string $ean, string $fallback): string
{
    $nome = qv(
        'SELECT li.descricao
           FROM loja_itens li
           JOIN loja_pdvs p ON p.id = li.pdv_id
          WHERE li.ean = ? AND p.ativo = 1 AND p.unificado_para IS NULL AND ' . conta_sql('p.conta_id') . '
          LIMIT 1',
        [$ean]
    );
    if (!$nome) {
        $nome = qv('SELECT nome FROM ean_nomes WHERE ean = ?', [$ean]);
    }
    return $nome ? (string) $nome : $fallback;
}

/**
 * Estatisticas do historico sobre o valor unitario **liquido** — o que foi
 * de fato pago, ja com o desconto do item abatido.
 */
function produto_estatisticas(array $historico): array
{
    $precos = [];
    foreach ($historico as $h) {
        $p = (float) $h['valor_unitario_liquido'];
        if ($p > 0) {
            $precos[] = $p;
        }
    }
    if (!$precos) {
        return ['n' => 0];
    }
    return [
        'n'      => count($precos),
        'ultimo' => $precos[0],
        'min'    => min($precos),
        'max'    => max($precos),
        'media'  => array_sum($precos) / count($precos),
    ];
}

/**
 * O custo das unidades que estao na prateleira AGORA, e nao o da ultima nota.
 *
 * O ultimo preco pago responde "quanto custou da ultima vez"; a pergunta do
 * bipe e outra: "quanto vale o que eu tenho". Se voce comprou 12 a R$ 1,00 e
 * antes 6 a R$ 0,80, e tem 15 na prateleira, o custo delas nao e R$ 1,00 —
 * sao 12 a 1,00 e 3 a 0,80.
 *
 * Anda do mais novo para o mais velho ate cobrir a quantidade em estoque, e
 * faz a media ponderada. E o custo da ultima camada, que e como estoque de
 * mercearia funciona na pratica: o que entrou por ultimo esta na frente.
 *
 * @param array $historico saida de produto_historico(), do mais novo ao mais velho
 * @param float $estoque   unidades em estoque hoje
 * @return array{custo:?float, coberto:float, notas:int, completo:bool}
 */
function produto_custo_estoque(array $historico, float $estoque): array
{
    $vazio = ['custo' => null, 'coberto' => 0.0, 'notas' => 0, 'completo' => false];
    if ($estoque <= 0) {
        return $vazio;
    }

    $falta = $estoque;
    $soma  = 0.0;
    $notas = 0;

    foreach ($historico as $h) {
        $unitario = (float) ($h['valor_unitario_liquido'] ?? 0);
        $qtd      = (float) ($h['quantidade'] ?? 0);
        if ($unitario <= 0 || $qtd <= 0) {
            continue;
        }

        // A ultima camada pode cobrir so parte do que resta.
        $usa = min($qtd, $falta);
        $soma  += $usa * $unitario;
        $falta -= $usa;
        $notas++;

        if ($falta <= 0.0001) {
            break;
        }
    }

    $coberto = $estoque - max(0.0, $falta);
    if ($coberto <= 0) {
        return $vazio;
    }

    return [
        // Media ponderada do que deu para cobrir. Quando o historico nao
        // alcanca o estoque inteiro (compra antiga fora das notas escaneadas),
        // o custo vale para a parte coberta e `completo` avisa.
        'custo'    => round($soma / $coberto, 4),
        'coberto'  => round($coberto, 3),
        'notas'    => $notas,
        'completo' => $falta <= 0.0001,
    ];
}

/**
 * Qual produto responde por um EAN digitado a mao na correcao de um item.
 *
 * Diferente de produto_resolver(): la o EAN e uma pista entre tres, aqui ele
 * manda. Quando o produto atual do item ja carrega OUTRO GTIN ele nao pode ser
 * reaproveitado — a caixa e a lata sao produtos distintos, com precos e
 * historicos proprios —, entao nasce um cadastro novo.
 *
 * @param ?int $produto_atual produto vinculado ao item hoje, se houver
 * @return int id do produto que passa a valer
 */
function produto_do_ean(string $ean, ?int $produto_atual, string $descricao, ?string $unidade): int
{
    $dono = qv('SELECT id FROM produtos WHERE ean = ?', [$ean]);
    if ($dono) {
        return (int) $dono;
    }

    // O produto atual nasceu SEM GTIN: agora ele ganha o codigo e todo o
    // historico ja gravado nele passa a responder ao bipe.
    if ($produto_atual !== null) {
        $tem = qv('SELECT ean FROM produtos WHERE id = ?', [$produto_atual]);
        if ($tem === null || (string) $tem === '') {
            exec_sql('UPDATE produtos SET ean = ? WHERE id = ?', [$ean, $produto_atual]);
            return $produto_atual;
        }
    }

    $desc = mb_substr($descricao, 0, 255) ?: 'SEM DESCRICAO';
    return inserir('produtos', [
        'ean'            => $ean,
        'descricao'      => $desc,
        'descricao_norm' => normalizar_texto($desc),
        'unidade'        => $unidade,
    ]);
}

/**
 * Produtos da base que batem com um nome digitado, cada um com o codigo de
 * barras — o caminho de volta do "codigo -> nome" da nota manual.
 *
 * Duas fontes, so com codigo de barras (sem ele nao ha o que sugerir):
 *  - as notas desta pessoa, com o preco da ultima compra;
 *  - o catalogo da loja da conta dela no TouchPay.
 * Cada palavra digitada tem de aparecer no nome, em qualquer ordem; a
 * collation da tabela ja ignora acento e maiuscula.
 *
 * @return array<int, array{nome:string, ean:string, ultimo:?float, fonte:string}>
 */
function produtos_sugerir(string $busca, int $usuario_id, int $limite = 8): array
{
    $palavras = produtos_palavras($busca);
    if (!$palavras) {
        return [];
    }

    $onde_nota = [];
    $args_nota = [$usuario_id, 'ok'];
    $onde_loja = [];
    $args_loja = [];
    foreach ($palavras as $w) {
        $curinga = '%' . $w . '%';
        $onde_nota[] = '(p.descricao LIKE ? OR i.descricao_original LIKE ?)';
        array_push($args_nota, $curinga, $curinga);
        $onde_loja[] = 'li.descricao LIKE ?';
        $args_loja[] = $curinga;
    }

    // Da mais nova para a mais velha: o primeiro de cada codigo e o preco que vale.
    $das_notas = q(
        'SELECT p.descricao AS nome, p.ean, i.valor_unitario_liquido AS ultimo
           FROM itens i
           JOIN notas n    ON n.id = i.nota_id
           JOIN produtos p ON p.id = i.produto_id
          WHERE n.usuario_id = ? AND n.status = ? AND p.ean IS NOT NULL AND p.ean <> \'\'
            AND ' . implode(' AND ', $onde_nota) . '
       ORDER BY n.emissao DESC, n.id DESC
          LIMIT 300',
        $args_nota
    );
    $da_loja = q(
        'SELECT li.descricao AS nome, li.ean
           FROM loja_itens li
           JOIN loja_pdvs pv ON pv.id = li.pdv_id
          WHERE li.ean IS NOT NULL AND li.ean <> \'\' AND ' . conta_sql('pv.conta_id') . '
            AND ' . implode(' AND ', $onde_loja) . '
          LIMIT 300',
        $args_loja
    );

    return produtos_sugestoes_juntar($das_notas, $da_loja, $busca, $limite);
}

/** As palavras de uma busca, sem as de uma letra so (o "e" de "arroz e feijao"). Funcao pura. */
function produtos_palavras(string $busca): array
{
    $palavras = preg_split('/\s+/u', trim($busca)) ?: [];
    $palavras = array_filter($palavras, static fn (string $w): bool => mb_strlen($w) >= 2);
    return array_slice(array_values(array_unique($palavras)), 0, 6);
}

/**
 * Um produto por codigo de barras, na ordem que a tela mostra. Funcao pura.
 *
 * O nome da nota ganha do da loja (e como voce compra), e o que voce ja
 * comprou vem antes do que so esta na prateleira. Dentro disso, quem comeca
 * com o que foi digitado sobe.
 */
function produtos_sugestoes_juntar(array $das_notas, array $da_loja, string $busca, int $limite = 8): array
{
    $por_ean = [];
    foreach ($das_notas as $l) {
        $ean = (string) $l['ean'];
        if ($ean === '' || isset($por_ean[$ean])) {
            continue;
        }
        $por_ean[$ean] = ['nome' => (string) $l['nome'], 'ean' => $ean,
                          'ultimo' => $l['ultimo'] === null ? null : (float) $l['ultimo'], 'fonte' => 'nota'];
    }
    foreach ($da_loja as $l) {
        $ean = (string) $l['ean'];
        if ($ean === '' || isset($por_ean[$ean])) {
            continue;
        }
        $por_ean[$ean] = ['nome' => (string) $l['nome'], 'ean' => $ean, 'ultimo' => null, 'fonte' => 'loja'];
    }

    $inicio = mb_strtolower(trim($busca));
    $lista = array_values($por_ean);
    usort($lista, static function (array $a, array $b) use ($inicio): int {
        $fa = $a['fonte'] === 'nota' ? 0 : 1;
        $fb = $b['fonte'] === 'nota' ? 0 : 1;
        if ($fa !== $fb) {
            return $fa <=> $fb;
        }
        $ca = str_starts_with(mb_strtolower($a['nome']), $inicio) ? 0 : 1;
        $cb = str_starts_with(mb_strtolower($b['nome']), $inicio) ? 0 : 1;
        return $ca <=> $cb ?: strcmp($a['nome'], $b['nome']);
    });
    return array_slice($lista, 0, $limite);
}

// ---------------------------------------------------------------------
// A tela Produtos: o que esta acabando, parado ou perdendo margem
// ---------------------------------------------------------------------

/** Fator (na loja / custo) abaixo disto e margem baixa. */
const PRODUTO_MARGEM_BAIXA = 1.80;
/** Sem compra e sem venda ha mais dias que isto, com estoque: parado. */
const PRODUTO_DIAS_SEM_GIRO = 30;
const PRODUTOS_POR_PAGINA = 50;

/**
 * Este PDV esta com estoque baixo? Funcao pura.
 *
 * Vale o minimo cadastrado no TouchPay; sem ele, a ultima unidade do PDV ou as
 * duas ultimas do total. Zero fica de fora: la ele nao quer dizer que acabou
 * (item com zero continua vendendo).
 */
function produto_estoque_baixo(array $l, float $total): bool
{
    $minimo = (float) ($l['minimo'] ?? 0);
    return (float) $l['estoque'] > 0
        && (float) $l['estoque'] <= ($minimo > 0 ? $minimo : ($total <= 2 ? 2 : 1));
}

/**
 * Junta num produto comprado o que a tela mostra dele. Funcao pura.
 *
 * Com um PDV escolhido, preco, estoque e alertas sao os daquele PDV; so a
 * divergencia de preco continua olhando todos, porque um PDV sozinho nao
 * diverge de nada.
 *
 * @param array      $p       id, ultima_compra e custo (ultimo valor pago, ou null)
 * @param array      $lojas   uma linha por PDV: pdv_id, pdv, preco_venda, estoque, minimo
 * @param array<int> $vendeu  PDVs em que saiu nos ultimos PRODUTO_DIAS_SEM_GIRO dias
 */
function produto_resumir(array $p, array $lojas, array $vendeu, int $pdv_id = 0, ?string $hoje = null): array
{
    $vistas = $pdv_id > 0
        ? array_values(array_filter($lojas, static fn (array $l): bool => (int) $l['pdv_id'] === $pdv_id))
        : $lojas;
    $precos = static fn (array $ls): array => array_map('floatval',
        array_filter(array_column($ls, 'preco_venda'), static fn ($v): bool => (float) $v > 0));

    $preco   = $precos($vistas) ? min($precos($vistas)) : null;
    $custo   = (float) ($p['custo'] ?? 0) > 0 ? (float) $p['custo'] : null;
    $fator   = $preco !== null && $custo !== null ? $preco / $custo : null;
    $estoque = array_sum(array_map('floatval', array_column($vistas, 'estoque')));
    $saiu    = $pdv_id > 0 ? in_array($pdv_id, $vendeu, true) : (bool) $vendeu;
    $limite  = date('Y-m-d', strtotime(($hoje ?? date('Y-m-d')) . ' -' . PRODUTO_DIAS_SEM_GIRO . ' days'));

    $criticos = array_values(array_filter($vistas, static fn (array $l): bool => produto_estoque_baixo($l, $estoque)));

    return [
        'lojas'      => $lojas,
        'vistas'     => $vistas,
        'preco'      => $preco,
        'custo'      => $custo,
        'fator'      => $fator,
        'estoque'    => $estoque,
        'valor'      => $estoque * ($custo ?? 0),
        'criticos'   => $criticos,
        'baixo'      => (bool) $criticos,
        'parado'     => $estoque > 0 && !$saiu && substr((string) $p['ultima_compra'], 0, 10) < $limite,
        // Duas casas, como na tela de Margens: 1,798 aparece como 1,80 e nao e baixa.
        'margem'     => $fator !== null && round($fator, 2) < PRODUTO_MARGEM_BAIXA,
        'divergente' => count(array_unique(array_map(static fn (float $v): string => number_format($v, 2), $precos($lojas)))) > 1,
    ] + $p;
}

/** Os filtros da tela: chave na URL => [rotulo, campo de produto_resumir()]. */
function produtos_filtros(): array
{
    return [
        'baixo'      => ['Estoque baixo', 'baixo'],
        'parado'     => ['Sem giro', 'parado'],
        'margem'     => ['Margem baixa', 'margem'],
        'divergente' => ['Preço divergente', 'divergente'],
    ];
}

/** As ordens da tela: chave na URL => rotulo. */
function produtos_ordens(): array
{
    return [
        'compra'      => 'última compra',
        'nome'        => 'nome (A–Z)',
        'estoque'     => 'maior estoque',
        'estoque_asc' => 'menor estoque',
        'margem'      => 'maior margem',
        'margem_asc'  => 'menor margem',
    ];
}

/** Ordena a lista; quem nao tem o valor vai para o fim. Funcao pura. */
function produtos_ordenar(array $lista, string $ordem): array
{
    if ($ordem === 'nome') {
        usort($lista, static fn (array $a, array $b): int => normalizar_texto($a['nome']) <=> normalizar_texto($b['nome']));
        return $lista;
    }
    $campo = ['estoque' => 'estoque', 'estoque_asc' => 'estoque', 'margem' => 'fator', 'margem_asc' => 'fator'][$ordem] ?? null;
    if ($campo === null) {
        return $lista; // ja vem do banco pela ultima compra
    }
    $sinal = str_ends_with($ordem, '_asc') ? 1 : -1;
    // Fora das lojas nao e "estoque zero": nao ha o que ordenar.
    $valor = static fn (array $p) => $p['vistas'] ? $p[$campo] : null;
    usort($lista, static function (array $a, array $b) use ($valor, $sinal): int {
        [$x, $y] = [$valor($a), $valor($b)];
        return $x === null || $y === null ? ($x === null) <=> ($y === null) : $sinal * ($x <=> $y);
    });
    return $lista;
}

/** A foto do produto por cima das iniciais: sem foto, ou com ela fora do ar, ficam as iniciais. */
function produto_miniatura(string $nome, ?string $imagem): string
{
    $palavras = preg_split('/[^\p{L}\p{N}]+/u', $nome, -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $iniciais = mb_strtoupper(mb_substr($palavras[0], 0, 1) . mb_substr($palavras[1] ?? '', 0, 1));
    return '<span class="pr-foto pr-cor-' . crc32($palavras[0]) % 5 . '" aria-hidden="true">' . e($iniciais)
         . ($imagem ? '<img src="' . e($imagem) . '" alt="" loading="lazy" decoding="async" onerror="this.remove()">' : '') . '</span>';
}

/** "RESIDENCIAL SANTINON" -> "Santinon", para caber na linha. */
function pdv_curto(string $nome): string
{
    return (string) preg_replace('/^Residencial /u', '', nome_exibir($nome));
}

/** Vendas de um produto desde uma data: o total de unidades e as mais recentes. */
function produto_vendas(int $produto_id, ?string $ean, ?string $desde, int $limite = 10): array
{
    [$onde, $args] = vendas_filtro_sql(['de' => $desde]);
    $onde .= ' AND (vi.produto_id = ?' . ($ean ? ' OR vi.ean = ?' : '') . ')';
    array_push($args, $produto_id, ...($ean ? [$ean] : []));
    $de = ' FROM venda_itens vi JOIN vendas v ON v.id = vi.venda_id LEFT JOIN loja_pdvs p ON p.id = v.pdv_id WHERE ' . $onde;
    return [
        'total'  => (float) qv('SELECT COALESCE(SUM(vi.quantidade), 0)' . $de, $args),
        'linhas' => q('SELECT v.data_hora, p.nome AS pdv, vi.quantidade, vi.valor_total' . $de
            . ' ORDER BY v.data_hora DESC, vi.id DESC LIMIT ' . $limite, $args),
    ];
}

/**
 * Quanto de cada produto comprado deveria haver: o que entrou nas notas menos
 * o que saiu desde a primeira compra. E o "Deveria ter" da ficha, de todos os
 * produtos de uma vez.
 *
 * @return array<int,float> por produto_id
 */
function produtos_saldo_notas(int $usuario_id): array
{
    $saldo = $desde = [];
    // A caixa aberta conta para a unidade e, dividida, para a caixa (historico_linha).
    foreach (q(
        'SELECT x.produto_id, SUM(x.entrou) AS entrou, MIN(x.dia) AS desde
           FROM (SELECT i.produto_id, i.quantidade AS entrou, DATE(n.emissao) AS dia
                   FROM itens i JOIN notas n ON n.id = i.nota_id
                  WHERE n.usuario_id = ? AND n.status = ? AND i.produto_id IS NOT NULL
                    AND NOT (i.caixa_produto_id <=> i.produto_id)
                 UNION ALL
                 SELECT i.caixa_produto_id, CASE WHEN i.por_caixa > 0 THEN ROUND(i.quantidade / i.por_caixa, 4) ELSE i.quantidade END, DATE(n.emissao)
                   FROM itens i JOIN notas n ON n.id = i.nota_id
                  WHERE n.usuario_id = ? AND n.status = ? AND i.caixa_produto_id IS NOT NULL) x
       GROUP BY x.produto_id',
        [$usuario_id, 'ok', $usuario_id, 'ok']
    ) as $l) {
        $saldo[(int) $l['produto_id']] = (float) $l['entrou'];
        $desde[(int) $l['produto_id']] = (string) $l['desde'];
    }

    // Venda sem o vinculo ainda traz o codigo de barras, como em produto_vendas().
    $por_ean = array_column(q("SELECT id, ean FROM produtos WHERE ean <> ''"), 'id', 'ean');
    [$onde, $args] = vendas_filtro_sql([]);
    foreach (q(
        'SELECT vi.produto_id, vi.ean, DATE(v.data_hora) AS dia, SUM(vi.quantidade) AS saiu
           FROM venda_itens vi JOIN vendas v ON v.id = vi.venda_id
          WHERE ' . $onde . '
       GROUP BY vi.produto_id, vi.ean, DATE(v.data_hora)',
        $args
    ) as $l) {
        foreach (array_unique([(int) $l['produto_id'], (int) ($por_ean[$l['ean']] ?? 0)]) as $id) {
            if (isset($saldo[$id]) && $l['dia'] >= $desde[$id]) {
                $saldo[$id] -= (float) $l['saiu'];
            }
        }
    }
    return $saldo;
}
