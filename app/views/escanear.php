<?php
/**
 * Escanear nota: le o QR Code do cupom, importa pela SEFAZ e leva para a
 * revisao (a propria ficha da nota, em "a revisar"). Nada vale antes dela.
 */
?>
<div class="pr mn">
<a class="voltar" href="/notas">← Notas</a>
<div class="gs-ola">
    <h1>Escanear nota</h1>
    <p>Aponte para o QR Code do cupom. A nota é importada automaticamente, e <strong>você confere os itens antes de confirmar</strong>.</p>
</div>

<div id="estado" class="mn-estado" role="status" hidden></div>
<div id="camera"></div>

<a class="gs-alerta mn-atalho" href="/manual"><?= icone('nota') ?><span>Prefere digitar, ou o cupom não tem QR Code?</span><b>Lançar nota manual</b></a>
</div>

<script src="/assets/scanner.js?v=4"></script>
<script src="/assets/camera.js?v=1"></script>
<script>
(function () {
    const CSRF   = <?= json_encode(csrf_token()) ?>;
    const estado = document.getElementById('estado');
    let enviando = false;

    /** Mensagem com os proximos passos: [rotulo, endereco ou funcao]. */
    function msg(tipo, titulo, texto, acoes) {
        estado.hidden = false;
        estado.className = 'mn-estado mn-' + tipo;
        estado.innerHTML = '<b></b><p></p><div></div>';
        estado.querySelector('b').textContent = titulo;
        estado.querySelector('p').textContent = texto || '';
        (acoes || []).forEach(([rotulo, destino], i) => {
            const a = document.createElement(typeof destino === 'string' ? 'a' : 'button');
            if (typeof destino === 'string') a.href = destino;
            else { a.type = 'button'; a.addEventListener('click', destino); }
            a.className = 'botao' + (i ? ' botao-alt' : '');
            a.textContent = rotulo;
            estado.querySelector('div').appendChild(a);
        });
        estado.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    const camera = Camera.montar(document.getElementById('camera'), {
        tipo: 'qr',
        automatica: true,
        aoLer(link, falta) {
            if (enviando) return;
            if (falta) {
                msg('erro', 'Não reconheci este QR Code', falta + ' O QR Code certo fica no fim do cupom.', [['Lançar nota manual', '/manual']]);
                return;
            }
            enviar(link);
        },
    });

    function falhou(titulo, texto, link) {
        enviando = false;
        camera.retomar();
        msg('erro', titulo, texto, [['Tentar de novo', () => enviar(link)], ['Lançar nota manual', '/manual']]);
    }

    async function enviar(link) {
        enviando = true;
        camera.pausar('QR Code lido');
        msg('info', 'Buscando a nota na SEFAZ…', 'Leva alguns segundos. Depois você confere os itens.');
        try {
            const r = await fetch('/api/notas', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify({ qrcode: link })
            });
            const d = await Resposta.ler(r);
            if (d.duplicada) {
                enviando = false;
                camera.retomar();
                msg('ok', 'Esta nota já foi lançada', 'Não lancei de novo. Você pode abrir a nota ou apontar para outro cupom.', [['Ver a nota', '/notas/' + d.nota_id]]);
                return;
            }
            if (d.revisar) { location.href = '/notas/' + d.nota_id; return; }
            if (!r.ok || d.erro) { falhou('Não deu para importar a nota', d.erro || 'Tente de novo ou lance manualmente.', link); return; }
            acompanhar(d.nota_id, link);
        } catch (e) {
            falhou('Não deu para importar a nota', e.http
                ? 'O app não respondeu como devia. Tente de novo em alguns minutos.'
                : 'Parece que a internet caiu. Confira a conexão e tente de novo.', link);
        }
    }

    function acompanhar(id, link) {
        const comeco = Date.now();
        const timer = setInterval(async () => {
            let d = null;
            try { d = await Resposta.ler(await fetch('/api/notas/' + id + '/status')); } catch (e) { /* tenta de novo */ }
            if (d && (d.status === 'revisar' || d.status === 'ok')) {
                clearInterval(timer);
                location.href = '/notas/' + id;
            } else if (d && d.status === 'erro') {
                clearInterval(timer);
                falhou('Não deu para importar a nota', d.erro_msg, link);
            } else if (Date.now() - comeco > 90000) {
                clearInterval(timer);
                enviando = false;
                camera.retomar();
                msg('erro', 'A SEFAZ está demorando', 'A nota ficou guardada em Notas, em “A conferir”. Você pode acompanhar por lá.', [['Ver a nota', '/notas/' + id], ['Lançar nota manual', '/manual']]);
            }
        }, 2000);
    }

    // Voltar da revisao pelo historico traz a pagina congelada no meio do envio.
    window.addEventListener('pageshow', (ev) => { if (ev.persisted) location.reload(); });
})();
</script>
