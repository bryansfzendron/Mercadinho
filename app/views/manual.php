<?php
/**
 * Lancar nota manual, em dois passos na mesma tela: preencher e revisar. So o
 * "Salvar nota" da revisao envia o formulario.
 *
 * O codigo de barras de cada item traz o nome junto, pela mesma cascata da
 * tela Mercado (app/mercado.php, /assets/ean-nome.js). O nome que vier e so um
 * rascunho do campo: vale o que estiver escrito ali na hora de salvar.
 *
 * O que se digita fica guardado no aparelho (assets/manual.js) e so sai quando
 * a nota e gravada: a tela dela apaga o rascunho pelo codigo.
 *
 * @var array $lojas fornecedores ja cadastrados
 */
$ean_inicial = ean_normalizado($_GET['ean'] ?? '') ?? '';
$fornecedores = array_map(static fn (array $l): array => [
    'id'   => (int) $l['id'],
    'nome' => (string) $l['nome'],
    'cnpj' => (string) $l['cnpj'],
    'onde' => implode(' · ', array_filter([
        $l['cnpj'] ? 'CNPJ ' . cnpj_fmt($l['cnpj']) : '',
        implode('/', array_filter([nome_exibir((string) $l['municipio']), $l['uf']])),
    ])),
], $lojas);
$ufs = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];
?>
<div class="pr mn">
<a class="voltar" href="/notas" id="mn-voltar">← Notas</a>
<div class="gs-ola">
    <h1 id="mn-titulo" tabindex="-1">Lançar nota manual</h1>
    <p id="mn-sub">Para cupons sem QR Code, feiras, açougue: qualquer compra que você queira no histórico.
        Tem várias notas? <a href="/importar">Importe por planilha</a>.</p>
</div>

<div class="gs-alerta mn-rascunho" id="mn-rascunho" role="status" hidden><?= icone('relogio') ?>
    <span></span><button type="button" class="vt-link" id="mn-descartar">Descartar</button></div>

<form method="post" action="/manual" id="form-manual" autocomplete="off" novalidate
      data-usuario="<?= (int) usuario_atual()['id'] ?>" data-ean="<?= e($ean_inicial) ?>">
    <?= csrf_campo() ?>
    <input type="hidden" name="rascunho" value="">
    <input type="hidden" name="loja_id" value="0">

    <div id="mn-preencher">
        <section class="cartao">
            <h2>Compra</h2>
            <p class="gs-sub">Campos com * são obrigatórios.</p>
            <div class="mn-campo">
                <label for="mn-forn">Fornecedor *</label>
                <input type="text" name="loja_nome" id="mn-forn" maxlength="190" placeholder="Ex.: Mercado do Zé" aria-describedby="mn-forn-dica" aria-controls="mn-forn-lista">
                <ul class="sugestoes" id="mn-forn-lista" hidden></ul>
                <p class="mn-dica" id="mn-forn-dica"></p>
                <p class="mn-falta" hidden></p>
            </div>
            <details id="mn-novo">
                <summary>CNPJ e cidade do fornecedor (opcional)</summary>
                <div class="mn-campo">
                    <label for="mn-cnpj">CNPJ (opcional)</label>
                    <input type="text" name="cnpj" id="mn-cnpj" inputmode="numeric" maxlength="18" placeholder="00.000.000/0000-00">
                    <p class="mn-falta" hidden></p>
                </div>
                <div class="mn-duas">
                    <div class="mn-campo"><label for="mn-cidade">Município (opcional)</label>
                        <input type="text" name="municipio" id="mn-cidade" maxlength="120" placeholder="São Paulo"></div>
                    <div class="mn-campo"><label for="mn-uf">UF (opcional)</label>
                        <select name="uf" id="mn-uf"><option value="">—</option><?php foreach ($ufs as $uf): ?><option><?= $uf ?></option><?php endforeach; ?></select></div>
                </div>
            </details>
            <div class="mn-campo mn-data">
                <label for="mn-emissao">Data da compra *</label>
                <input type="datetime-local" name="emissao" id="mn-emissao" value="<?= date('Y-m-d\TH:i') ?>" aria-describedby="mn-emissao-dica">
                <p class="mn-dica" id="mn-emissao-dica">Já veio com agora. Se a compra foi em outro dia, troque.</p>
                <p class="mn-falta" hidden></p>
            </div>
        </section>

        <h2 class="mn-secao">Itens</h2>
        <div id="itens"></div>
        <button type="button" id="add" class="botao botao-alt">+ Adicionar item</button>
    </div>

    <div id="mn-revisao" hidden></div>

    <div class="mn-fixa">
        <p><span id="mn-rotulo">Total da nota</span><strong id="previa" aria-live="polite">R$ 0,00</strong></p>
        <button type="button" class="botao" id="mn-revisar">Revisar e salvar</button>
        <button type="submit" class="botao" id="mn-salvar" hidden>Salvar nota</button>
    </div>
</form>

<div class="mn-desfazer" id="mn-desfazer" role="status" hidden><span></span><button type="button">Desfazer</button></div>
</div>

<dialog class="cf-dialogo" id="mn-dialogo" aria-labelledby="mn-dialogo-t">
    <h2 id="mn-dialogo-t">Descartar este lançamento?</h2>
    <p>O que você digitou sai deste aparelho e não dá para recuperar.</p>
    <button type="button" class="botao" data-ficar>Continuar lançando</button>
    <button type="button" class="botao botao-alt" data-descartar>Descartar</button>
</dialog>
<datalist id="mn-unidades"><option>UN</option><option>KG</option><option>CX</option><option>PCT</option><option>FD</option><option>L</option></datalist>
<script type="application/json" id="mn-fornecedores"><?= json_encode($fornecedores, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

<script src="/assets/scanner.js?v=4"></script>
<script src="/assets/camera.js?v=1"></script>
<script src="/assets/ean-nome.js?v=2"></script>
<script src="/assets/manual.js?v=1" defer></script>
