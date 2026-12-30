/*
 * O botao Bipar da lojinha (catalogo de quem compra e Produtos do dono).
 * Marcacao em app/views/_lojinha_bipe.php; a leitura e do scanner.js.
 */
window.lojinhaBipe = function (aoBipar) {
    'use strict';
    var btn = document.getElementById('lj-bipar'), caixa = document.getElementById('lj-camera');
    var msg = document.getElementById('lj-bipe'), desfazer = document.getElementById('lj-desfazer');
    var leitor = null, vez = 0, ultimo = '', quando = 0;

    // Cada leitor devolve o codigo americano com ou sem zero na frente.
    function chave(c) { return String(c).replace(/\D/g, '').replace(/^0+/, ''); }

    /** opcoes: { erro: true } ou { desfazer: funcao } */
    function dizer(texto, opcoes) {
        opcoes = opcoes || {};
        msg.firstElementChild.textContent = texto;
        msg.hidden = !texto;
        msg.classList.toggle('lj-bipe-erro', !!opcoes.erro);
        desfazer.hidden = !opcoes.desfazer;
        desfazer.onclick = opcoes.desfazer || null;
    }

    function lido(codigo) {
        // Produto parado na mira e lido sem parar: so conta de novo depois de sair dela.
        var agora = Date.now(), repetido = codigo === ultimo && agora - quando < 4000;
        ultimo = codigo; quando = agora;
        if (!repetido) aoBipar(codigo);
    }

    function fechar() {
        vez++;
        if (leitor) leitor.parar();
        leitor = null;
        caixa.classList.add('oculto');
        caixa.classList.remove('ligada');
        btn.querySelector('span').textContent = 'Bipar';
        btn.setAttribute('aria-expanded', 'false');
    }

    async function abrir() {
        var minha = ++vez;
        ultimo = '';
        caixa.classList.remove('oculto');
        btn.querySelector('span').textContent = 'Fechar';
        btn.setAttribute('aria-expanded', 'true');
        dizer('Abrindo a câmera…');
        caixa.scrollIntoView({ block: 'nearest' });   // a busca pode estar fixa, com a pagina rolada
        try {
            var l = await Scanner.iniciar(caixa.querySelector('video'), Scanner.BARRAS, function (c) { if (minha === vez) lido(c); });
            if (minha !== vez) { l.parar({ liberar: btn.getAttribute('aria-expanded') !== 'true' }); return; }   // fechou enquanto abria
            leitor = l;
            caixa.classList.add('ligada');
            if (!ultimo) dizer('Aponte para o código de barras.');
        } catch (e) {
            if (minha !== vez) return;
            fechar();
            dizer(e.semPermissao ? 'Sem permissão para usar a câmera. Libere nas configurações do navegador.' : e.message, { erro: true });
        }
    }

    btn.addEventListener('click', function () {
        if (btn.getAttribute('aria-expanded') === 'true') { fechar(); dizer(''); } else { abrir(); }
    });
    window.addEventListener('pagehide', fechar);
    document.addEventListener('visibilitychange', function () { if (document.hidden && leitor) { fechar(); dizer(''); } });

    return {
        chave: chave, dizer: dizer, fechar: fechar,
        semDesfazer: function () { desfazer.hidden = true; },
        /** Vibra e pisca a mira: o codigo valeu. */
        leu: function () {
            if (navigator.vibrate) navigator.vibrate(60);
            caixa.classList.add('leu');
            setTimeout(function () { caixa.classList.remove('leu'); }, 500);
        },
    };
};
