-- Mercadinho - schema MySQL 8 / MariaDB 10.4+
-- Aplicado pelo setup.php. Idempotente: pode rodar de novo sem quebrar.

CREATE TABLE IF NOT EXISTS usuarios (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome        VARCHAR(120)  NOT NULL,
    email       VARCHAR(190)  NOT NULL,
    senha_hash  VARCHAR(255)  NOT NULL,
    ativo       TINYINT(1)    NOT NULL DEFAULT 1,
    criado_em   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS estabelecimentos (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cnpj       VARCHAR(14)  NULL,
    nome       VARCHAR(190) NOT NULL,
    municipio  VARCHAR(120) NULL,
    uf         CHAR(2)      NULL,
    criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_estab_cnpj (cnpj),
    KEY ix_estab_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Produto "canonico". O EAN e a chave global quando existe; quando o emitente
-- manda SEM GTIN, o produto nasce sem EAN e e identificado pelos aliases.
CREATE TABLE IF NOT EXISTS produtos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ean            VARCHAR(14)  NULL,
    descricao      VARCHAR(255) NOT NULL,
    descricao_norm VARCHAR(255) NOT NULL,
    unidade        VARCHAR(10)  NULL,
    criado_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_produtos_ean (ean),
    KEY ix_produtos_norm (descricao_norm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Como cada loja chama o produto. E o que permite bipar um EAN e achar
-- compras antigas que vieram SEM GTIN naquela loja.
CREATE TABLE IF NOT EXISTS produto_aliases (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    produto_id         INT UNSIGNED NOT NULL,
    estabelecimento_id INT UNSIGNED NULL,
    cod_interno        VARCHAR(60)  NOT NULL,
    descricao_original VARCHAR(255) NULL,
    criado_em          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_alias_loja_cod (estabelecimento_id, cod_interno),
    KEY ix_alias_produto (produto_id),
    CONSTRAINT fk_alias_produto FOREIGN KEY (produto_id)
        REFERENCES produtos (id) ON DELETE CASCADE,
    CONSTRAINT fk_alias_estab FOREIGN KEY (estabelecimento_id)
        REFERENCES estabelecimentos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notas (
    id                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    usuario_id           INT UNSIGNED  NOT NULL,
    estabelecimento_id   INT UNSIGNED  NULL,
    chave                CHAR(44)      NULL,
    modelo               VARCHAR(5)    NULL,
    serie                VARCHAR(10)   NULL,
    numero               VARCHAR(20)   NULL,
    emissao              DATETIME      NULL,
    valor_produtos       DECIMAL(14,2) NULL,
    desconto_total       DECIMAL(14,2) NULL,
    valor_total          DECIMAL(14,2) NULL,
    origem               ENUM('qrcode','manual') NOT NULL DEFAULT 'qrcode',
    status               ENUM('pendente','processando','revisar','ok','erro') NOT NULL DEFAULT 'pendente',
    erro_msg             VARCHAR(500)  NULL,
    qr_url               TEXT          NULL,
    url_consulta         TEXT          NULL,
    html_gz              MEDIUMBLOB    NULL,
    criado_em            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processado_em        DATETIME      NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notas_usuario_chave (usuario_id, chave),
    KEY ix_notas_usuario_status (usuario_id, status),
    KEY ix_notas_emissao (emissao),
    CONSTRAINT fk_notas_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT fk_notas_estab FOREIGN KEY (estabelecimento_id)
        REFERENCES estabelecimentos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS itens (
    id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    nota_id            INT UNSIGNED  NOT NULL,
    produto_id         INT UNSIGNED  NULL,
    item_num           SMALLINT UNSIGNED NULL,
    descricao_original VARCHAR(255)  NOT NULL,
    cod_interno        VARCHAR(60)   NULL,
    ean_original       VARCHAR(20)   NULL,
    ncm                VARCHAR(10)   NULL,
    cest               VARCHAR(10)   NULL,
    cfop               VARCHAR(6)    NULL,
    quantidade         DECIMAL(14,4) NOT NULL DEFAULT 0,
    unidade            VARCHAR(10)   NULL,
    -- Valores "de tabela", como vem na nota
    valor_unitario     DECIMAL(14,4) NOT NULL DEFAULT 0,
    valor_total        DECIMAL(14,2) NOT NULL DEFAULT 0,
    desconto           DECIMAL(14,2) NOT NULL DEFAULT 0,
    -- Valores efetivamente pagos, ja descontados. E o que o historico usa:
    -- a pergunta do app e "quanto paguei", nao "quanto estava marcado".
    valor_total_liquido    DECIMAL(14,2) NOT NULL DEFAULT 0,
    valor_unitario_liquido DECIMAL(14,4) NOT NULL DEFAULT 0,
    -- Caixa aberta em unidades. O item em si (produto_id, quantidade, valores)
    -- fala da unidade que vai para a prateleira; estas colunas lembram a caixa
    -- que a nota trouxe, para ela continuar bipavel com o preco dela.
    -- caixa_produto_id fica NULL quando caixa e unidade sao o mesmo cadastro.
    caixa_produto_id   INT UNSIGNED  NULL,
    por_caixa          DECIMAL(14,4) NULL,
    caixa_unidade      VARCHAR(10)   NULL,
    -- "Esta certo" na tela de discrepancias: o item para de aparecer la.
    discrepancia_ok    DATETIME      NULL,
    PRIMARY KEY (id),
    KEY ix_itens_nota (nota_id),
    KEY ix_itens_produto (produto_id),
    KEY ix_itens_caixa (caixa_produto_id),
    CONSTRAINT fk_itens_nota FOREIGN KEY (nota_id)
        REFERENCES notas (id) ON DELETE CASCADE,
    CONSTRAINT fk_itens_produto FOREIGN KEY (produto_id)
        REFERENCES produtos (id) ON DELETE SET NULL,
    CONSTRAINT fk_itens_caixa FOREIGN KEY (caixa_produto_id)
        REFERENCES produtos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Espelho do TouchPay: preco de venda e estoque atual por ponto de venda.
-- Preenchido pelo fluxo n8n "TouchPay -> Mercadinho" via /api/loja/callback.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS loja_pdvs (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fonte         VARCHAR(20)  NOT NULL DEFAULT 'touchpay',
    -- A conta TouchPay dona deste PDV (touchpay_contas). Tudo da loja pende
    -- do PDV, entao e aqui que a loja de uma conta se separa da de outra.
    conta_id      INT UNSIGNED NULL,
    externo_id    INT UNSIGNED NOT NULL,
    nome          VARCHAR(120) NOT NULL,
    tipo          VARCHAR(40)  NULL,
    -- Zero tira o ponto de venda do app inteiro: catalogo, bipe, relatorio e
    -- metas. Existe porque um PDV pode estar na mesma conta do TouchPay sem
    -- ser do dono do app — o sync continua trazendo, a tela e que ignora.
    ativo         TINYINT(1)   NOT NULL DEFAULT 1,
    -- Dois PDVs que sempre foram o mesmo container (troca de dono, recadastro
    -- no TouchPay com id novo) viram um: o antigo aponta para o que ficou e
    -- some das telas. E lapide, nao DELETE, porque o sync resolve o PDV pelo
    -- externo_id — apagar a linha deixaria o proximo sync recriar o velho e
    -- voltar a partir o historico em dois.
    unificado_para INT UNSIGNED NULL,
    -- O planograma que esta valendo e o inventario deste PDV, do jeito que o
    -- TouchPay chama. Vem no callback do sync desde sempre; passaram a ser
    -- guardados quando a tela de repor precisou escrever de volta la.
    planograma_id INT UNSIGNED NULL,
    inventario_id INT UNSIGNED NULL,
    -- Quando este ponto de venda passou a ser seu (abriu, ou voce assumiu o
    -- container de outro dono). Venda de antes nao entra no RBT12 do Simples e
    -- o PDV nao paga custo fixo antes dela. NULL e a data padrao da empresa
    -- (custos_inicio_padrao()).
    inauguracao   DATE         NULL,
    atualizado_em DATETIME     NULL,
    criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pdv_fonte_externo (fonte, externo_id),
    KEY ix_pdv_conta (conta_id),
    KEY ix_pdv_unificado (unificado_para),
    CONSTRAINT fk_pdv_unificado FOREIGN KEY (unificado_para)
        REFERENCES loja_pdvs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS loja_itens (
    id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    pdv_id             INT UNSIGNED  NOT NULL,
    -- Amarra com o catalogo do Mercadinho quando o EAN e conhecido.
    produto_id         INT UNSIGNED  NULL,
    externo_produto_id INT UNSIGNED  NULL,
    ean                VARCHAR(14)   NULL,
    codigo             VARCHAR(60)   NULL,
    descricao          VARCHAR(255)  NOT NULL,
    categoria          VARCHAR(120)  NULL,
    -- NULL quando o produto nao esta no planograma ativo (sem preco de venda).
    preco_venda        DECIMAL(14,2) NULL,
    estoque            DECIMAL(14,3) NOT NULL DEFAULT 0,
    reservado          DECIMAL(14,3) NOT NULL DEFAULT 0,
    custo_medio        DECIMAL(14,4) NULL,
    minimo             DECIMAL(14,3) NULL,
    capacidade         DECIMAL(14,3) NULL,
    -- Quantas unidades o planograma pede naquele PDV: a fila do Repor e
    -- necessaria menos estoque.
    necessaria         DECIMAL(14,3) NULL,
    unidade            VARCHAR(10)   NULL,
    imagem             VARCHAR(500)  NULL,
    -- A validade que o TouchPay tem para ESTE item de inventario. E uma data
    -- so por item, e nao uma por lote: quando a gondola tem mistura, a que
    -- vale e a que vence primeiro.
    validade           DATE          NULL,
    atualizado_em      DATETIME      NULL,
    PRIMARY KEY (id),
    KEY ix_loja_itens_ean (ean),
    KEY ix_loja_itens_produto (produto_id),
    KEY ix_loja_itens_pdv (pdv_id),
    CONSTRAINT fk_loja_itens_pdv FOREIGN KEY (pdv_id)
        REFERENCES loja_pdvs (id) ON DELETE CASCADE,
    CONSTRAINT fk_loja_itens_produto FOREIGN KEY (produto_id)
        REFERENCES produtos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Vendas do TouchPay (GET /api/Transactions), uma linha por transacao e
-- uma por item vendido. Preenchido pelo fluxo n8n "TouchPay Vendas ->
-- Mercadinho" via /api/vendas/callback.
--
-- O par (fonte, externo_id) e unico: reimportar a mesma janela de datas
-- troca a venda no lugar em vez de duplicar.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS vendas (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    fonte           VARCHAR(20)     NOT NULL DEFAULT 'touchpay',
    externo_id      BIGINT UNSIGNED NOT NULL,
    uuid            VARCHAR(60)     NULL,
    -- NULL so se o PDV sumir do espelho; o callback cria o que faltar.
    pdv_id          INT UNSIGNED    NULL,
    data_hora       DATETIME        NOT NULL,
    -- "Ok" e a venda que valeu; o resto fica gravado para poder filtrar.
    resultado       VARCHAR(30)     NULL,
    forma_pagamento VARCHAR(30)     NULL,
    bandeira        VARCHAR(30)     NULL,
    valor_total     DECIMAL(14,2)   NOT NULL DEFAULT 0,
    valor_pago      DECIMAL(14,2)   NOT NULL DEFAULT 0,
    codigo          VARCHAR(60)     NULL,
    atualizado_em   DATETIME        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_venda_fonte_externo (fonte, externo_id),
    KEY ix_vendas_data (data_hora),
    KEY ix_vendas_pdv (pdv_id),
    CONSTRAINT fk_vendas_pdv FOREIGN KEY (pdv_id)
        REFERENCES loja_pdvs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS venda_itens (
    id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    venda_id           INT UNSIGNED  NOT NULL,
    -- Amarra com o catalogo do Mercadinho pelo EAN, igual ao espelho da loja.
    produto_id         INT UNSIGNED  NULL,
    externo_produto_id INT UNSIGNED  NULL,
    ean                VARCHAR(14)   NULL,
    codigo             VARCHAR(60)   NULL,
    descricao          VARCHAR(255)  NOT NULL,
    categoria          VARCHAR(120)  NULL,
    quantidade         DECIMAL(14,3) NOT NULL DEFAULT 1,
    -- O TouchPay manda o TOTAL da linha (item com quantidade 4 vem com o
    -- valor das 4). O unitario e conta nossa, guardada pronta para os
    -- relatorios nao terem que dividir toda vez.
    valor_total        DECIMAL(14,2) NOT NULL DEFAULT 0,
    valor_unitario     DECIMAL(14,4) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY ix_venda_itens_venda (venda_id),
    KEY ix_venda_itens_produto (produto_id),
    KEY ix_venda_itens_ean (ean),
    CONSTRAINT fk_venda_itens_venda FOREIGN KEY (venda_id)
        REFERENCES vendas (id) ON DELETE CASCADE,
    CONSTRAINT fk_venda_itens_produto FOREIGN KEY (produto_id)
        REFERENCES produtos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Parametros de custo do relatorio de vendas. Uma linha por parametro,
-- editavel na propria tela — taxa de maquininha muda com o faturamento e
-- com o fim da promocao, e o CMV padrao e so o palpite de quem ainda nao
-- tem nota daquele produto.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS custos_parametros (
    conta_id      INT UNSIGNED  NOT NULL,
    chave         VARCHAR(40)   NOT NULL,
    valor         DECIMAL(14,4) NOT NULL DEFAULT 0,
    atualizado_em DATETIME      NOT NULL,
    PRIMARY KEY (conta_id, chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Estado da ultima sincronizacao de cada fonte, para a tela poder mostrar
-- barra de progresso de verdade. Uma linha por fluxo: o PHP marca "rodando"
-- ao disparar e cada callback avanca o contador de lotes.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sync_estado (
    fonte         VARCHAR(20)  NOT NULL,
    status        VARCHAR(20)  NOT NULL DEFAULT 'rodando',
    lote          INT UNSIGNED NOT NULL DEFAULT 0,
    -- Zero enquanto o fluxo ainda nao disse quantos lotes serao.
    lotes         INT UNSIGNED NOT NULL DEFAULT 0,
    itens         INT UNSIGNED NOT NULL DEFAULT 0,
    mensagem      VARCHAR(255) NULL,
    iniciado_em   DATETIME     NOT NULL,
    atualizado_em DATETIME     NOT NULL,
    PRIMARY KEY (fonte)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Custo que difere de um ponto de venda para outro. A linha em
-- custos_parametros continua sendo o padrao; o que existir aqui manda
-- naquele PDV.
--
-- Container tem energia, internet e condominio proprios: parametrizar por um
-- so obrigava a somar tudo na mao e perdia o resultado por PDV.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS custos_pdv (
    pdv_id        INT UNSIGNED  NOT NULL,
    chave         VARCHAR(40)   NOT NULL,
    valor         DECIMAL(14,4) NOT NULL DEFAULT 0,
    atualizado_em DATETIME      NOT NULL,
    PRIMARY KEY (pdv_id, chave),
    CONSTRAINT fk_custos_pdv_pdv FOREIGN KEY (pdv_id)
        REFERENCES loja_pdvs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Taxa com data. Trocar de maquininha (ou renegociar condominio, franquia)
-- muda a taxa dali para frente: a linha diz "a partir de `desde`, a chave
-- vale `valor`" no padrao (pdv_id = 0) ou num PDV. O valor sem data, em
-- custos_parametros e custos_pdv, e o que valia antes da primeira mudanca.
-- Sem FK no pdv_id por causa do zero do padrao.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS custos_vigencias (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    conta_id      INT UNSIGNED  NOT NULL,
    pdv_id        INT UNSIGNED  NOT NULL DEFAULT 0,
    chave         VARCHAR(40)   NOT NULL,
    valor         DECIMAL(14,4) NOT NULL DEFAULT 0,
    desde         DATE          NOT NULL,
    criado_em     DATETIME      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vigencia (conta_id, pdv_id, chave, desde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Nome de um codigo de barras, para a tela Mercado (conferir a conta antes
-- do caixa). NAO e catalogo: nao vira produto, nao entra no espelho da loja
-- e nao aparece em relatorio nenhum — guarda nome, e so.
--
-- 'usuario' e o nome que a pessoa digitou para aquele codigo e ganha de
-- qualquer base externa; 'off' veio da Open Food Facts e serve de cache,
-- para o mesmo produto nao ser perguntado duas vezes.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ean_nomes (
    ean           VARCHAR(14)  NOT NULL,
    nome          VARCHAR(255) NOT NULL,
    fonte         VARCHAR(20)  NOT NULL DEFAULT 'off',
    atualizado_em DATETIME     NOT NULL,
    PRIMARY KEY (ean)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- O JWT do painel do TouchPay.
--
-- Uma linha so (id = 1). Fica no banco e nao na sessao do PHP porque o token
-- vale para o app inteiro: um login por hora, em vez de um por aparelho e por
-- aba. Quem repoe a gondola abre isto no celular, e o cron passa pelo mesmo
-- caminho.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS touchpay_sessao (
    id         TINYINT UNSIGNED NOT NULL DEFAULT 1,
    jwt        TEXT             NOT NULL,
    -- Ja com a folga: o `exp` do token menos dois minutos.
    expira_em  DATETIME         NOT NULL,
    criado_em  DATETIME         NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Nao e de gondola": produto comprado que nunca vai para o planograma (copo,
-- insumo, limpeza). Sai da fila do Sem planograma e pode voltar.
CREATE TABLE IF NOT EXISTS sem_planograma_ignorados (
    conta_id   INT UNSIGNED NOT NULL DEFAULT 0,
    produto_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL,
    criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (conta_id, produto_id),
    CONSTRAINT fk_spi_produto FOREIGN KEY (produto_id)
        REFERENCES produtos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Produto da gondola sem custo de nota que a pessoa tirou da fila de Margens
-- (feito em casa, consignado). `chave` e a de margens_listar(): EAN, codigo ou nome.
CREATE TABLE IF NOT EXISTS margens_ignorados (
    conta_id   INT UNSIGNED NOT NULL DEFAULT 0,
    chave      VARCHAR(255) NOT NULL,
    usuario_id INT UNSIGNED NULL,
    criado_em  DATETIME     NOT NULL,
    PRIMARY KEY (conta_id, chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Diario das alteracoes feitas NO TOUCHPAY pela tela de repor.
--
-- E a unica parte do app que escreve na loja de verdade: preco errado daqui
-- e preco errado cobrado do cliente no caixa. O painel deles nao diz quem
-- mexeu nem o que havia antes, entao fica aqui — uma linha por campo, com
-- de/para, porque planograma e estoque sao duas chamadas sem transacao entre
-- elas e quando uma metade cai e preciso saber qual foi.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS planograma_log (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id         INT UNSIGNED NULL,
    pdv_id             INT UNSIGNED NULL,
    planograma_id      INT UNSIGNED NULL,
    produto_externo_id INT UNSIGNED NULL,
    ean                VARCHAR(14)  NULL,
    descricao          VARCHAR(255) NULL,
    -- incluir | alterar | estoque | validade
    acao               VARCHAR(20)  NOT NULL,
    -- preco | necessaria | critico | estoque | validade
    campo              VARCHAR(30)  NULL,
    de                 VARCHAR(40)  NULL,
    para               VARCHAR(40)  NULL,
    ok                 TINYINT(1)   NOT NULL DEFAULT 1,
    erro               VARCHAR(255) NULL,
    criado_em          DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY ix_pglog_data (criado_em),
    KEY ix_pglog_pdv (pdv_id),
    CONSTRAINT fk_pglog_pdv FOREIGN KEY (pdv_id)
        REFERENCES loja_pdvs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Promocoes criadas pelo app no TouchPay (POST /api/discountProducts).
--
-- A promocao e um desconto com comeco e fim, e nao uma troca de preco: o
-- preco do planograma fica intacto e volta sozinho quando ela acaba. O
-- painel deles nao diz quem criou nem por que, entao fica aqui — com o preco
-- que valia na hora, para a lista mostrar de/por sem perguntar de novo.
-- Tentativa recusada tambem vira linha (ok = 0), igual ao planograma_log.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS promocoes (
    id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    usuario_id         INT UNSIGNED  NULL,
    pdv_id             INT UNSIGNED  NULL,
    produto_externo_id INT UNSIGNED  NOT NULL,
    ean                VARCHAR(14)   NULL,
    descricao          VARCHAR(255)  NULL,
    preco_base         DECIMAL(14,2) NOT NULL,
    percentual         DECIMAL(5,2)  NOT NULL,
    preco_promo        DECIMAL(14,2) NOT NULL,
    inicio             DATE          NOT NULL,
    fim                DATE          NOT NULL,
    -- A validade que motivou a promocao, quando houve.
    validade           DATE          NULL,
    -- O id do desconto do lado de la, quando a resposta trouxer.
    externo_id         INT UNSIGNED  NULL,
    ok                 TINYINT(1)    NOT NULL DEFAULT 1,
    erro               VARCHAR(255)  NULL,
    criado_em          DATETIME      NOT NULL,
    PRIMARY KEY (id),
    KEY ix_promo_fim (fim),
    KEY ix_promo_produto (pdv_id, produto_externo_id),
    CONSTRAINT fk_promo_pdv FOREIGN KEY (pdv_id)
        REFERENCES loja_pdvs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sugestao de promocao que a pessoa descartou: fora da fila ate `ate`, ou ate a
-- validade do item mudar (lote novo).
CREATE TABLE IF NOT EXISTS promocoes_descartadas (
    pdv_id             INT UNSIGNED NOT NULL,
    produto_externo_id INT UNSIGNED NOT NULL,
    validade           DATE         NOT NULL,
    ate                DATE         NOT NULL,
    usuario_id         INT UNSIGNED NULL,
    criado_em          DATETIME     NOT NULL,
    PRIMARY KEY (pdv_id, produto_externo_id),
    CONSTRAINT fk_promo_desc_pdv FOREIGN KEY (pdv_id)
        REFERENCES loja_pdvs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Repor em lote: planilha com varios produtos para o planograma.
--
-- O servidor corta requisicao em ~30s e o TouchPay so aceita uma chamada por
-- item, entao a tela grava UMA linha por requisicao e o estado de cada linha
-- vive aqui: e ele que torna a gravacao idempotente (linha gravada nunca roda
-- de novo, F5 ou clique duplo nao soma o estoque duas vezes) e que deixa
-- reenviar so as que falharam. O de/para de verdade continua no planograma_log.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS planograma_lotes (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id    INT UNSIGNED NOT NULL,
    pdv_padrao_id INT UNSIGNED NULL,
    -- De que nota veio, quando o lote nasceu do "Repor itens" da nota.
    nota_id       INT UNSIGNED NULL,
    arquivo       VARCHAR(190) NULL,
    criado_em     DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY ix_pglote_usuario (usuario_id, criado_em),
    KEY ix_pglote_nota (nota_id),
    CONSTRAINT fk_pglote_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT fk_pglote_nota FOREIGN KEY (nota_id)
        REFERENCES notas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS planograma_lote_linhas (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lote_id       INT UNSIGNED NOT NULL,
    linha         SMALLINT UNSIGNED NOT NULL,
    pdv_id        INT UNSIGNED NULL,
    codigo        VARCHAR(14)  NOT NULL,
    descricao     VARCHAR(255) NULL,
    -- A linha da planilha ja lida e validada (JSON).
    dados         TEXT         NOT NULL,
    -- O que a conferencia viu e vai mudar (JSON).
    plano         TEXT         NULL,
    -- planograma/cadastro = pronta para gravar (atualiza / inclui);
    -- sem_cadastro = nao existe no TouchPay; pendencia = falta preco;
    -- sem_mudanca = ja esta como a planilha pede; gravando = reservada.
    status        ENUM('pendente','planograma','cadastro','sem_cadastro','pendencia',
                       'sem_mudanca','gravando','gravada','erro') NOT NULL DEFAULT 'pendente',
    mensagem      VARCHAR(500) NULL,
    atualizado_em TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY ux_pglinha (lote_id, linha),
    CONSTRAINT fk_pglinha_lote FOREIGN KEY (lote_id)
        REFERENCES planograma_lotes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Conta TouchPay de cada usuario (Configuracoes > TouchPay).
--
-- Aqui NAO mora e-mail nem senha do TouchPay: os dois ficam num cookie
-- cifrado no aparelho de quem conectou (app/touchpay_conta.php). A conta e
-- identificada pelo HMAC do e-mail, com chave que so o servidor tem — da
-- para saber que dois usuarios usam a mesma conta (a mesma loja) sem que o
-- e-mail esteja no banco.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS touchpay_contas (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    chave      CHAR(64)     NOT NULL,
    criado_em  DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tpconta_chave (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuario_touchpay (
    usuario_id    INT UNSIGNED NOT NULL,
    conta_id      INT UNSIGNED NOT NULL,
    conectado_em  DATETIME     NOT NULL,
    PRIMARY KEY (usuario_id),
    KEY ix_utp_conta (conta_id),
    CONSTRAINT fk_utp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT fk_utp_conta FOREIGN KEY (conta_id) REFERENCES touchpay_contas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O token do TouchPay de cada conta (vale ~1 hora). Nao e a senha: e o que
-- deixa o cron sincronizar uma conta cuja senha so existe no celular do dono,
-- enquanto alguem usou o app ha pouco. Substitui touchpay_sessao, que era um
-- token so para o app inteiro.
CREATE TABLE IF NOT EXISTS touchpay_tokens (
    conta_id   INT UNSIGNED NOT NULL,
    jwt        TEXT         NOT NULL,
    -- Ja com a folga: o `exp` do token menos dois minutos.
    expira_em  DATETIME     NOT NULL,
    criado_em  DATETIME     NOT NULL,
    PRIMARY KEY (conta_id),
    KEY ix_tptoken_expira (expira_em),
    CONSTRAINT fk_tptoken_conta FOREIGN KEY (conta_id) REFERENCES touchpay_contas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Avisos por notificacao (Web Push). Ver app/avisos.php.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS push_chave (
    id         TINYINT UNSIGNED NOT NULL,
    publica    VARCHAR(120) NOT NULL,
    privada    TEXT         NOT NULL,
    criado_em  DATETIME     NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS push_inscricoes (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    conta_id      INT UNSIGNED  NOT NULL DEFAULT 0,
    usuario_id    INT UNSIGNED  NOT NULL,
    endpoint      VARCHAR(700)  NOT NULL,
    endpoint_hash CHAR(64)      NOT NULL,
    titulo        VARCHAR(160)  NULL,
    corpo         VARCHAR(400)  NULL,
    url           VARCHAR(200)  NULL,
    enviado_em    DATETIME      NULL,
    criado_em     DATETIME      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_push_endpoint (endpoint_hash),
    KEY ix_push_conta (conta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aviso_config (
    conta_id      INT UNSIGNED  NOT NULL DEFAULT 0,
    ligado        TINYINT(1)    NOT NULL DEFAULT 1,
    validade_ligada TINYINT(1)  NOT NULL DEFAULT 1,
    margem_ligada TINYINT(1)    NOT NULL DEFAULT 1,
    dias_validade SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    fator_minimo  DECIMAL(5,2)  NOT NULL DEFAULT 2.00,
    PRIMARY KEY (conta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aviso_envios (
    conta_id  INT UNSIGNED NOT NULL,
    tipo      VARCHAR(20)  NOT NULL,
    dia       DATE         NOT NULL,
    PRIMARY KEY (conta_id, tipo, dia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Lojinha da empresa (app/lojinha.php): produtos vendidos no trabalho,
-- fora do TouchPay. Quem compra entra por /empresa, sem login no app.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS lojinha_itens (
    id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    -- De onde veio, quando foi adicionado pelo catalogo do TouchPay.
    produto_id  INT UNSIGNED  NULL,
    descricao   VARCHAR(255)  NOT NULL,
    imagem      VARCHAR(500)  NULL,
    preco       DECIMAL(10,2) NOT NULL DEFAULT 0,
    -- Pode ficar negativo: a venda nunca e recusada, o negativo pede recontagem.
    estoque     INT           NOT NULL DEFAULT 0,
    ativo       TINYINT(1)    NOT NULL DEFAULT 1,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lojinha_clientes (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome        VARCHAR(120) NOT NULL,
    -- 55 + DDD + numero, como o wa.me quer.
    whatsapp    VARCHAR(15)  NOT NULL,
    -- Opcional: vai preenchido para o checkout da InfinitePay.
    email       VARCHAR(120) NULL,
    -- Sem uso desde 28/12/2026: todo cadastro ja anota na conta.
    aprovado    TINYINT(1)   NOT NULL DEFAULT 0,
    criado_em   DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lojinha_cli_zap (whatsapp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lojinha_pedidos (
    id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    cliente_id  INT UNSIGNED  NOT NULL,
    forma       VARCHAR(10)   NOT NULL,   -- pix | conta
    status      VARCHAR(12)   NOT NULL,   -- aberto | a_confirmar | pago | cancelado
    total       DECIMAL(10,2) NOT NULL,
    -- O txid do codigo Pix: ajuda a achar o pagamento no extrato.
    txid        VARCHAR(25)   NULL,
    criado_em   DATETIME      NOT NULL,
    -- Quando a pessoa tocou em "Ja paguei"; pago_em e quando o dono confirmou.
    avisou_em   DATETIME      NULL,
    pago_em     DATETIME      NULL,
    PRIMARY KEY (id),
    KEY ix_lojinha_ped_cli (cliente_id, status),
    KEY ix_lojinha_ped_status (status),
    CONSTRAINT fk_lojinha_ped_cli FOREIGN KEY (cliente_id) REFERENCES lojinha_clientes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nome e preco do momento da venda: mudar o preco depois nao reescreve a conta.
CREATE TABLE IF NOT EXISTS lojinha_pedido_itens (
    id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    pedido_id   INT UNSIGNED  NOT NULL,
    item_id     INT UNSIGNED  NULL,
    descricao   VARCHAR(255)  NOT NULL,
    qtd         INT           NOT NULL,
    preco       DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_lojinha_pi_pedido (pedido_id),
    KEY ix_lojinha_pi_item (item_id),
    CONSTRAINT fk_lojinha_pi_pedido FOREIGN KEY (pedido_id) REFERENCES lojinha_pedidos (id) ON DELETE CASCADE,
    CONSTRAINT fk_lojinha_pi_item FOREIGN KEY (item_id) REFERENCES lojinha_itens (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A chave Pix da lojinha, editada na aba Pix. Uma linha so (id = 1).
CREATE TABLE IF NOT EXISTS lojinha_config (
    id          TINYINT UNSIGNED NOT NULL,
    pix_tipo    VARCHAR(10)  NOT NULL,   -- cpf | celular | email | aleatoria
    -- Ja como o Pix espera: so digitos, +55..., e-mail minusculo ou a aleatoria.
    pix_chave   VARCHAR(77)  NOT NULL,
    pix_nome    VARCHAR(25)  NOT NULL,
    pix_cidade  VARCHAR(15)  NOT NULL,
    -- InfiniteTag, sem o $. Preenchida, o Pix passa a ser confirmado sozinho.
    infinite_tag VARCHAR(60) NOT NULL DEFAULT '',
    -- Chave de API (inchk_...), opcional: so com ela da para nao pedir endereco.
    infinite_chave VARCHAR(100) NOT NULL DEFAULT '',
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Um por aparelho que entrou na lojinha: sha256 do token (o cru fica so no
-- cookie). Apagar o cliente apaga os acessos.
CREATE TABLE IF NOT EXISTS lojinha_acessos (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id  INT UNSIGNED NOT NULL,
    token_hash  CHAR(64)     NOT NULL,
    criado_em   DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lojinha_acesso_token (token_hash),
    KEY ix_lojinha_acesso_cli (cliente_id),
    CONSTRAINT fk_lojinha_acesso_cli FOREIGN KEY (cliente_id) REFERENCES lojinha_clientes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada link de pagamento criado na InfinitePay (app/lojinha_infinitepay.php).
CREATE TABLE IF NOT EXISTS lojinha_cobrancas (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nsu             VARCHAR(25)  NOT NULL,   -- order_nsu, o nosso numero
    tag             VARCHAR(60)  NOT NULL,
    cliente_id      INT UNSIGNED NULL,
    tipo            VARCHAR(10)  NOT NULL,   -- compra | conta | teste
    centavos        INT UNSIGNED NOT NULL,
    -- compra: os itens com preco; conta: os ids dos pedidos.
    dados           TEXT         NOT NULL,
    url             TEXT         NULL,
    status          VARCHAR(10)  NOT NULL DEFAULT 'aberta',   -- aberta | paga | revisar
    nota            VARCHAR(255) NULL,
    transacao       VARCHAR(100) NULL,
    transacao_extra VARCHAR(100) NULL,
    slug            VARCHAR(100) NULL,
    meio            VARCHAR(20)  NULL,       -- pix | credit_card
    criado_em       DATETIME     NOT NULL,
    pago_em         DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lojinha_cob_nsu (nsu),
    UNIQUE KEY uq_lojinha_cob_transacao (transacao),
    KEY ix_lojinha_cob_status (status, pago_em),
    CONSTRAINT fk_lojinha_cob_cli FOREIGN KEY (cliente_id) REFERENCES lojinha_clientes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
