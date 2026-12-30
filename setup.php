<?php
/**
 * Instalacao e diagnostico do Alpha Market.
 *
 *   https://mercadinho.bryanzendron.com.br/setup.php?token=SEU-SETUP-TOKEN
 *
 * Mostra o que esta faltando no ambiente, cria as tabelas e o primeiro usuario.
 * Depois de instalar, apague este arquivo ou troque o setup_token.
 */
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

$cfg_existe = is_file(__DIR__ . '/app/config.php');
$erro_fatal = null;

if ($cfg_existe) {
    try {
        require __DIR__ . '/app/bootstrap.php';
    } catch (Throwable $e) {
        $erro_fatal = $e->getMessage();
    }
}

/** Nomes das tabelas do banco atual (SHOW TABLES devolve a coluna com nome variavel). */
function listar_tabelas(): array
{
    $nomes = [];
    foreach (q('SHOW TABLES') as $linha) {
        $nomes[] = (string) reset($linha);
    }
    return $nomes;
}

/**
 * As tabelas que o schema.sql cria, lidas DO PROPRIO schema.sql.
 *
 * Isto ja foi uma lista escrita na mao aqui dentro, e a lista e o arquivo
 * andaram separados: `touchpay_sessao` e `planograma_log` entraram no schema
 * e ninguem lembrou de acrescenta-las aqui. O efeito e traicoeiro — o botao
 * de criar o que falta some, o setup diz que esta tudo certo, e o erro so
 * aparece semanas depois na tela que dependia da tabela.
 *
 * Lendo do arquivo nao ha duas listas para manter em dia. Se a leitura
 * falhar (arquivo movido, permissao), cai no minimo conhecido em vez de
 * devolver vazio: lista vazia diria "nao falta nada", que e o pior erro
 * possivel para esta tela.
 */
function tabelas_do_schema(): array
{
    $sql = @file_get_contents(dirname(__FILE__) . '/sql/schema.sql');
    if (is_string($sql)
        && preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?/i', $sql, $m)
        && count($m[1]) >= 10
    ) {
        return array_values(array_unique($m[1]));
    }
    return ['usuarios', 'estabelecimentos', 'produtos', 'produto_aliases', 'notas', 'itens',
            'loja_pdvs', 'loja_itens', 'vendas', 'venda_itens', 'custos_parametros',
            'custos_pdv', 'sync_estado', 'ean_nomes', 'touchpay_sessao', 'planograma_log'];
}

/**
 * Colunas acrescentadas depois da primeira versao. O schema.sql cria tabela
 * nova ja completa; aqui e o caminho de quem instalou antes.
 */
function migracoes(): array
{
    return [
        'loja_pdvs' => [
            'ativo'          => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER tipo',
            'unificado_para' => 'INT UNSIGNED NULL AFTER ativo',
            'planograma_id'  => 'INT UNSIGNED NULL AFTER unificado_para',
            'inventario_id'  => 'INT UNSIGNED NULL AFTER planograma_id',
            'inauguracao'    => 'DATE NULL AFTER inventario_id',
        ],
        'aviso_config' => [
            'validade_ligada' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER ligado',
            'margem_ligada'   => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER validade_ligada',
        ],
        'loja_itens' => [
            'validade' => 'DATE NULL AFTER imagem',
            'necessaria' => 'DECIMAL(14,3) NULL AFTER capacidade',
        ],
        'itens' => [
            'valor_total_liquido'    => 'DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER desconto',
            'valor_unitario_liquido' => 'DECIMAL(14,4) NOT NULL DEFAULT 0 AFTER valor_total_liquido',
            // O ALTER aceita varias clausulas: o indice da caixa vem junto com
            // a coluna, senao instalacao antiga ficaria sem ele para sempre.
            'caixa_produto_id'       => 'INT UNSIGNED NULL AFTER valor_unitario_liquido,'
                                      . ' ADD KEY ix_itens_caixa (caixa_produto_id)',
            'por_caixa'              => 'DECIMAL(14,4) NULL AFTER caixa_produto_id',
            'caixa_unidade'          => 'VARCHAR(10) NULL AFTER por_caixa',
            // "Esta certo" na tela de discrepancias: o item para de aparecer.
            'discrepancia_ok'        => 'DATETIME NULL AFTER caixa_unidade',
        ],
        // De que nota veio o lote ("Repor itens" da nota). Indice e FK vem junto
        // com a coluna pelo mesmo motivo da caixa acima.
        'planograma_lotes' => [
            'nota_id' => 'INT UNSIGNED NULL AFTER pdv_padrao_id,'
                       . ' ADD KEY ix_pglote_nota (nota_id),'
                       . ' ADD CONSTRAINT fk_pglote_nota FOREIGN KEY (nota_id)'
                       . ' REFERENCES notas (id) ON DELETE SET NULL',
        ],
        // Quando a pessoa tocou em "Ja paguei".
        'lojinha_pedidos' => [
            'avisou_em' => 'DATETIME NULL AFTER criado_em',
        ],
        'lojinha_clientes' => [
            'email' => 'VARCHAR(120) NULL AFTER whatsapp',
        ],
        'lojinha_config' => [
            'infinite_tag' => "VARCHAR(60) NOT NULL DEFAULT '' AFTER pix_cidade",
            'infinite_chave' => "VARCHAR(100) NOT NULL DEFAULT '' AFTER infinite_tag",
        ],
    ];
}

/**
 * Separar a loja por conta TouchPay (fase 2).
 *
 * Nao entra em migracoes() porque nao e so acrescentar coluna: os dados de
 * hoje tem de ir para uma conta (a do e-mail do config.php) e duas chaves
 * mudam para levar a conta junto. Cada passo confere se ja foi feito, entao
 * rodar de novo nao estraga nada.
 *
 * @return string[] o que foi feito
 */
function separar_por_conta(int $conta_id): array
{
    $feito = [];
    $passos = [
        ['loja_pdvs', 'ALTER TABLE loja_pdvs ADD COLUMN conta_id INT UNSIGNED NULL AFTER fonte, ADD KEY ix_pdv_conta (conta_id)'],
        ['custos_parametros', 'ALTER TABLE custos_parametros ADD COLUMN conta_id INT UNSIGNED NULL FIRST'],
        ['custos_vigencias', 'ALTER TABLE custos_vigencias ADD COLUMN conta_id INT UNSIGNED NULL AFTER id'],
    ];
    foreach ($passos as [$tabela, $sql]) {
        if (!coluna_existe($tabela, 'conta_id')) {
            db()->exec($sql);
            $feito[] = 'Coluna ' . $tabela . '.conta_id criada.';
        }
    }
    foreach (['loja_pdvs', 'custos_parametros', 'custos_vigencias'] as $tabela) {
        $n = exec_sql('UPDATE ' . $tabela . ' SET conta_id = ? WHERE conta_id IS NULL', [$conta_id]);
        if ($n > 0) {
            $feito[] = $n . ' linha(s) de ' . $tabela . ' foram para a conta ' . $conta_id . '.';
        }
    }
    // Taxa e meta padrao: uma por conta, e nao mais uma para o app inteiro.
    $pk = q('SHOW KEYS FROM custos_parametros WHERE Key_name = ?', ['PRIMARY']);
    if (count($pk) < 2) {
        db()->exec('ALTER TABLE custos_parametros MODIFY conta_id INT UNSIGNED NOT NULL,'
                 . ' DROP PRIMARY KEY, ADD PRIMARY KEY (conta_id, chave)');
        $feito[] = 'Chave de custos_parametros agora e (conta, chave).';
    }
    $uq = q('SHOW KEYS FROM custos_vigencias WHERE Key_name = ?', ['uq_vigencia']);
    if (!in_array('conta_id', array_column($uq, 'Column_name'), true)) {
        db()->exec('ALTER TABLE custos_vigencias MODIFY conta_id INT UNSIGNED NOT NULL,'
                 . ' DROP INDEX uq_vigencia, ADD UNIQUE KEY uq_vigencia (conta_id, pdv_id, chave, desde)');
        $feito[] = 'Chave de custos_vigencias agora leva a conta.';
    }
    return $feito;
}

function separacao_pendente(): bool
{
    foreach (['loja_pdvs', 'custos_parametros', 'custos_vigencias'] as $t) {
        if (!coluna_existe($t, 'conta_id')) {
            return true;
        }
    }
    $pk = q('SHOW KEYS FROM custos_parametros WHERE Key_name = ?', ['PRIMARY']);
    $uq = q('SHOW KEYS FROM custos_vigencias WHERE Key_name = ?', ['uq_vigencia']);
    return count($pk) < 2 || !in_array('conta_id', array_column($uq, 'Column_name'), true)
        || (int) qv('SELECT COUNT(*) FROM loja_pdvs WHERE conta_id IS NULL') > 0;
}

function coluna_existe(string $tabela, string $coluna): bool
{
    return (int) qv(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$tabela, $coluna]
    ) > 0;
}

/** A nota lida pelo QR Code espera a conferencia em "revisar" antes de valer. */
function status_revisar_existe(): bool
{
    return str_contains((string) qv(
        'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        ['notas', 'status']
    ), "'revisar'");
}

function migracoes_pendentes(): array
{
    $faltando = [];
    foreach (migracoes() as $tabela => $colunas) {
        foreach ($colunas as $coluna => $definicao) {
            if (!coluna_existe($tabela, $coluna)) {
                $faltando[] = [$tabela, $coluna, $definicao];
            }
        }
    }
    return $faltando;
}

function linha(string $rotulo, bool $ok, string $detalhe = '', bool $aviso = false): void
{
    $classe = $ok ? 'ok' : ($aviso ? 'aviso' : 'falha');
    $icone  = $ok ? '&#10003;' : ($aviso ? '!' : '&#10007;');
    echo '<tr class="' . $classe . '"><td class="ic">' . $icone . '</td><td>'
       . htmlspecialchars($rotulo) . '</td><td class="det">'
       . htmlspecialchars($detalhe) . '</td></tr>';
}

// ---------------------------------------------------------------------
// Autorizacao: so exige token quando ja existe config
// ---------------------------------------------------------------------
$autorizado = true;
if ($cfg_existe && !$erro_fatal) {
    $esperado = (string) cfg('setup_token');
    $recebido = (string) ($_GET['token'] ?? '');
    $autorizado = $esperado !== '' && hash_equals($esperado, $recebido);
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup · Alpha Market</title>
<style>
  body { font: 15px/1.5 system-ui, sans-serif; max-width: 780px; margin: 2rem auto; padding: 0 1rem; color: #1b2019; }
  h1 { font-size: 1.4rem; } h2 { font-size: 1.05rem; margin-top: 2rem; }
  table { border-collapse: collapse; width: 100%; margin: 1rem 0; }
  td { padding: .4rem .5rem; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
  .ic { width: 1.6rem; font-weight: 700; text-align: center; }
  tr.ok .ic { color: #15803d; } tr.falha .ic { color: #b91c1c; } tr.aviso .ic { color: #b45309; }
  .det { color: #6b7280; font-size: .85rem; }
  pre { background: #f3f4f6; padding: .8rem; border-radius: 8px; overflow-x: auto; font-size: .85rem; }
  .caixa { border: 1px solid #e5e7eb; border-radius: 10px; padding: 1rem; margin: 1rem 0; }
  .erro { color: #b91c1c; } .bom { color: #15803d; }
  input { padding: .5rem; width: 100%; margin: .2rem 0 .8rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 1rem; }
  button { padding: .6rem 1.2rem; background: #14532d; color: #fff; border: 0; border-radius: 6px; font-size: 1rem; cursor: pointer; }
  code { background: #f3f4f6; padding: .1rem .3rem; border-radius: 4px; }
</style>
</head>
<body>
<h1>Setup do Alpha Market</h1>

<?php if (!$cfg_existe): ?>
    <div class="caixa">
        <p class="erro"><strong>Falta o arquivo <code>app/config.php</code>.</strong></p>
        <p>No SSH da Hostinger, dentro da pasta do site:</p>
        <pre>cp app/config.example.php app/config.php
nano app/config.php</pre>
        <p>Preencha banco, <code>n8n_token</code> e <code>setup_token</code>, depois recarregue esta página.</p>
        <p>Para gerar tokens aleatórios:</p>
        <pre>php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"</pre>
    </div>
    </body></html>
<?php exit; endif; ?>

<?php if ($erro_fatal): ?>
    <div class="caixa">
        <p class="erro"><strong>Erro ao carregar a aplicação:</strong></p>
        <pre><?= htmlspecialchars($erro_fatal) ?></pre>
    </div>
    </body></html>
<?php exit; endif; ?>

<?php if (!$autorizado): ?>
    <div class="caixa">
        <p class="erro">Token inválido.</p>
        <p>Acesse com <code>/setup.php?token=SEU-SETUP-TOKEN</code>
           (o valor de <code>setup_token</code> no <code>app/config.php</code>).</p>
    </div>
    </body></html>
<?php exit; endif; ?>

<h2>Ambiente</h2>
<table>
<?php
linha('PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>='), 'requer 8.1 ou superior');
foreach (['pdo_mysql', 'curl', 'mbstring', 'json', 'zlib', 'zip', 'dom'] as $ext) {
    linha('Extensão ' . $ext, extension_loaded($ext));
}
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
linha('HTTPS ativo', $https, 'a câmera do navegador só funciona em https', !$https);
linha('Tempo máximo de execução: ' . ini_get('max_execution_time') . 's',
      (int) ini_get('max_execution_time') === 0 || (int) ini_get('max_execution_time') >= 30,
      'o disparo ao n8n é assíncrono e a consulta local leva poucos segundos: 30s bastam');
?>
</table>

<h2>Configuração</h2>
<table>
<?php
linha('base_url: ' . cfg('base_url'), (string) cfg('base_url') !== '');
linha('n8n_webhook: ' . cfg('n8n_webhook'), (string) cfg('n8n_webhook') !== '');
$tok = (string) cfg('n8n_token');
linha('n8n_token definido', $tok !== '' && $tok !== 'TROQUE-ME', 'segredo compartilhado com o n8n');
linha('nfce_modo: ' . nfce_modo(), true, nfce_modo() === 'local'
    ? 'a nota fiscal é consultada na SEFAZ por este servidor'
    : 'a nota fiscal passa pelo n8n — teste a SEFAZ abaixo antes de trocar para local');
$stok = (string) cfg('setup_token');
linha('setup_token trocado', $stok !== '' && $stok !== 'TROQUE-ME-TAMBEM');
linha('debug', (bool) cfg('debug'), cfg('debug') ? 'ligado — desligue quando estabilizar' : 'desligado', (bool) cfg('debug'));
?>
</table>

<h2>Banco de dados</h2>
<?php
$db_ok = false;
$tabelas = [];
try {
    db();
    $db_ok = true;
    $tabelas = listar_tabelas();
} catch (Throwable $e) {
    echo '<div class="caixa"><p class="erro">Não conectou:</p><pre>'
       . htmlspecialchars($e->getMessage()) . '</pre>'
       . '<p>Confira host, nome do banco, usuário e senha em <code>app/config.php</code>. '
       . 'Na Hostinger o host costuma ser <code>localhost</code> e o nome vem prefixado, '
       . 'tipo <code>u123456789_mercadinho</code>.</p></div>';
}

if ($db_ok) {
    $esperadas = tabelas_do_schema();
    $faltando  = array_diff($esperadas, $tabelas);

    // ---- aplicar schema ----
    if (($_POST['acao'] ?? '') === 'schema') {
        $sql = file_get_contents(__DIR__ . '/sql/schema.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', (string) $sql);
        $comandos = array_filter(array_map('trim', explode(';', $sql)));
        $feitos = 0;
        try {
            foreach ($comandos as $c) {
                db()->exec($c);
                $feitos++;
            }
            echo '<p class="bom">Schema aplicado (' . $feitos . ' comandos).</p>';
            $tabelas = listar_tabelas();
            $faltando = array_diff($esperadas, $tabelas);
        } catch (Throwable $e) {
            echo '<div class="caixa"><p class="erro">Falhou no comando ' . ($feitos + 1) . ':</p><pre>'
               . htmlspecialchars($e->getMessage()) . '</pre></div>';
        }
    }

    echo '<table>';
    linha('Conexão com ' . cfg('db_nome'), true, cfg('db_host'));
    foreach ($esperadas as $t) {
        linha('Tabela ' . $t, in_array($t, $tabelas, true));
    }
    echo '</table>';

    if ($faltando) {
        echo '<form method="post"><input type="hidden" name="acao" value="schema">'
           . '<button type="submit">Criar as tabelas que faltam</button></form>';
    }

    // ---- migracoes de coluna (instalacoes anteriores) ----
    if (!$faltando) {
        if (($_POST['acao'] ?? '') === 'migrar') {
            try {
                foreach (migracoes_pendentes() as [$tabela, $coluna, $definicao]) {
                    db()->exec('ALTER TABLE ' . $tabela . ' ADD COLUMN ' . $coluna . ' ' . $definicao);
                    echo '<p class="bom">Coluna ' . htmlspecialchars($tabela . '.' . $coluna) . ' criada.</p>';
                }
                if (!status_revisar_existe()) {
                    db()->exec("ALTER TABLE notas MODIFY status ENUM('pendente','processando','revisar','ok','erro') NOT NULL DEFAULT 'pendente'");
                    echo '<p class="bom">Situação "a revisar" criada nas notas.</p>';
                }
                // Preenche o liquido dos itens que ja estavam gravados.
                $n = exec_sql(
                    'UPDATE itens
                        SET valor_total_liquido = GREATEST(valor_total - desconto, 0),
                            valor_unitario_liquido = CASE WHEN quantidade > 0
                                THEN GREATEST(valor_total - desconto, 0) / quantidade
                                ELSE GREATEST(valor_total - desconto, 0) END
                      WHERE valor_total_liquido = 0 AND valor_total > 0'
                );
                echo '<p class="bom">' . $n . ' item(ns) recalculado(s) com o desconto abatido.</p>';
            } catch (Throwable $e) {
                echo '<div class="caixa"><p class="erro">' . htmlspecialchars($e->getMessage()) . '</p></div>';
            }
        }

        $pendentes = migracoes_pendentes();
        echo '<h2>Migrações</h2><table>';
        foreach (migracoes() as $tabela => $colunas) {
            foreach ($colunas as $coluna => $_) {
                linha('Coluna ' . $tabela . '.' . $coluna, coluna_existe($tabela, $coluna));
            }
        }
        linha('Situação "a revisar" nas notas', status_revisar_existe());
        echo '</table>';
        if ($pendentes || !status_revisar_existe()) {
            echo '<form method="post"><input type="hidden" name="acao" value="migrar">'
               . '<button type="submit">Aplicar migrações e recalcular os líquidos</button></form>';
        }
    }

    // ---- separar a loja por conta TouchPay (fase 2) ----
    if (!$faltando && !migracoes_pendentes()) {
        echo '<h2>Loja por conta TouchPay</h2>';
        $chave_ok = !in_array(trim((string) cfg('touchpay_cofre_chave', '')), ['', 'TROQUE-ME'], true);
        $conta = $chave_ok ? conta_sync() : null;
        if (!$chave_ok) {
            echo '<div class="caixa"><p class="erro">Defina <code>touchpay_cofre_chave</code> no config.php '
               . '(um texto longo e aleatório) e <strong>não troque mais</strong>: é dela que sai a identidade '
               . 'de cada conta. Depois reconecte a sua conta em Configurações &gt; TouchPay e volte aqui.</p></div>';
        } elseif ($conta === null) {
            echo '<div class="caixa"><p class="erro">Defina <code>touchpay_email</code> no config.php: '
               . 'é a conta que fica com a loja de hoje.</p></div>';
        } else {
            if (($_POST['acao'] ?? '') === 'separar') {
                try {
                    foreach (separar_por_conta($conta) as $msg) {
                        echo '<p class="bom">' . htmlspecialchars($msg) . '</p>';
                    }
                } catch (Throwable $e) {
                    echo '<div class="caixa"><p class="erro">' . htmlspecialchars($e->getMessage()) . '</p></div>';
                }
            }
            $ligados = q('SELECT u.nome, u.email FROM usuario_touchpay ut
                            JOIN usuarios u ON u.id = ut.usuario_id
                           WHERE ut.conta_id = ? ORDER BY u.nome', [$conta]);
            echo '<table>';
            linha('A loja de hoje fica com a conta do touchpay_email do config.php', true, 'conta ' . $conta);
            linha('Usuários do app ligados a essa conta', (bool) $ligados,
                $ligados ? implode(', ', array_map(static fn ($u) => $u['nome'] . ' <' . $u['email'] . '>', $ligados))
                         : 'nenhum: conecte em Configurações > TouchPay antes, com o mesmo e-mail');
            $pendente = separacao_pendente();
            linha('Loja separada por conta', !$pendente);
            echo '</table>';
            if ($pendente) {
                echo '<p>Depois disto, cada usuário só vê a loja da conta TouchPay que conectou. '
                   . 'Quem não conectou vê a Loja vazia.</p>';
                if (!$ligados) {
                    echo '<p class="erro"><strong>Ninguém veria a loja de hoje.</strong> Conecte a sua conta '
                       . 'em Configurações &gt; TouchPay com o e-mail do config.php e volte aqui.</p>';
                } else {
                    echo '<form method="post"><input type="hidden" name="acao" value="separar">'
                       . '<button type="submit">Separar a loja por conta</button></form>';
                }
            }
        }
    }

    // ---- primeiro usuario ----
    if (!$faltando) {
        $qtd = (int) qv('SELECT COUNT(*) FROM usuarios');

        if (($_POST['acao'] ?? '') === 'usuario') {
            $nome  = trim((string) ($_POST['nome'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $senha = (string) ($_POST['senha'] ?? '');
            if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 8) {
                echo '<p class="erro">Preencha nome, e-mail válido e senha de pelo menos 8 caracteres.</p>';
            } else {
                try {
                    criar_usuario($nome, $email, $senha);
                    echo '<p class="bom">Usuário criado. <a href="/login">Ir para o login</a></p>';
                    $qtd++;
                } catch (Throwable $e) {
                    echo '<p class="erro">' . htmlspecialchars($e->getMessage()) . '</p>';
                }
            }
        }

        echo '<h2>Usuários</h2>';
        echo '<p>' . $qtd . ' cadastrado(s).</p>';
        echo '<div class="caixa"><form method="post">'
           . '<input type="hidden" name="acao" value="usuario">'
           . '<label>Nome<input name="nome" required></label>'
           . '<label>E-mail<input name="email" type="email" required></label>'
           . '<label>Senha (mín. 8)<input name="senha" type="password" required></label>'
           . '<button type="submit">Criar usuário</button></form></div>';
    }
}

// ---- teste do n8n ----
if (($_POST['acao'] ?? '') === 'n8n') {
    $ch = curl_init((string) cfg('n8n_webhook'));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['teste' => true, 'token' => cfg('n8n_token')]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    echo '<h2>Teste do n8n</h2><pre>HTTP ' . $http . "\n"
       . ($err ? 'erro: ' . htmlspecialchars($err) . "\n" : '')
       . htmlspecialchars(substr((string) $resp, 0, 800)) . '</pre>';
    echo '<p class="det">HTTP 200 ou 404 "webhook not registered" já provam que o servidor '
       . 'alcança o n8n. 404 costuma significar que o workflow está inativo ou em modo de teste.</p>';
}

// ---- teste da SEFAZ ----
// Responde a unica pergunta que decide o nfce_modo: o firewall da SEFAZ aceita
// o IP desta hospedagem? Consulta e extrai, mas nao grava nada.
if (($_POST['acao'] ?? '') === 'sefaz') {
    $qr = trim((string) ($_POST['qrcode'] ?? ''));
    $inicio = microtime(true);
    try {
        $html  = sefaz_consultar($qr);
        $dados = sefaz_extrair($html, chave_do_qrcode($qr) ?? '', $qr);
        $ms = (int) round((microtime(true) - $inicio) * 1000);
        $primeiro = $dados['itens'][0];
        echo '<h2>Teste da SEFAZ</h2><pre class="bom">OK em ' . $ms . ' ms — '
           . number_format(strlen($html), 0, ',', '.') . " bytes\n"
           . htmlspecialchars($dados['nota']['emitente'] . ' · total ' . $dados['nota']['valor_total_nota']) . "\n"
           . count($dados['itens']) . " itens; o 1º: "
           . htmlspecialchars($primeiro['descricao'] . ' · EAN ' . ($primeiro['ean'] ?: '—')) . '</pre>';
        echo '<p class="det">Este servidor passa pelo firewall da SEFAZ. Pode pôr '
           . '<code>\'nfce_modo\' => \'local\'</code> no <code>app/config.php</code>.</p>';
    } catch (Throwable $e) {
        $ms = (int) round((microtime(true) - $inicio) * 1000);
        echo '<h2>Teste da SEFAZ</h2><pre class="erro">FALHOU em ' . $ms . " ms\n"
           . htmlspecialchars($e->getMessage()) . '</pre>';
        echo '<p class="det">"Request Rejected" é o firewall da SEFAZ. Ele também bloqueia o IP '
           . 'por uns 10 minutos depois de muitas consultas seguidas: espere e tente uma vez. '
           . 'Se continuar recusando, mantenha <code>nfce_modo</code> em <code>n8n</code>.</p>';
    }
}

// Sugere o QR Code da ultima nota, para o teste nao exigir um cupom em maos.
$qr_sugerido = '';
try {
    $qr_sugerido = (string) (q1('SELECT qr_url FROM notas WHERE qr_url IS NOT NULL ORDER BY id DESC LIMIT 1')['qr_url'] ?? '');
} catch (Throwable $e) {
    // Banco ainda nao instalado: o campo fica vazio.
}
?>

<h2>Conectividade</h2>
<form method="post">
    <input type="hidden" name="acao" value="n8n">
    <button type="submit">Testar chamada ao n8n</button>
</form>

<form method="post" class="caixa">
    <input type="hidden" name="acao" value="sefaz">
    <label>QR Code de uma NFC-e de SP
        <input name="qrcode" required value="<?= htmlspecialchars($qr_sugerido) ?>"
               placeholder="https://www.nfce.fazenda.sp.gov.br/qrcode?p=...">
    </label>
    <button type="submit">Testar consulta à SEFAZ</button>
    <p class="det">Consulta a nota direto deste servidor, sem o n8n, e não grava nada.</p>
</form>

<h2>Quando terminar</h2>
<p>Esta página fica protegida pelo <code>setup_token</code>. Troque-o por uma string longa
   e aleatória — apagar o arquivo não adianta, o próximo <code>git pull</code> traz de volta:</p>
<pre>php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"</pre>
<p>E desligue o <code>debug</code> no <code>app/config.php</code> quando o app estabilizar.</p>

</body>
</html>
