// Web Speech API - leitura em voz alta do conteudo principal da pagina

window.Speech = (() => {
    const synth = window.speechSynthesis;
    let utterancia = null;
    let lendo = false;

    function textoPagina() {
        const alvo = document.getElementById('conteudo-principal')
            || document.querySelector('main')
            || document.body;

        // Coleta texto de elementos visiveis e semanticamente relevantes
        const seletores = 'h1, h2, h3, p, label, .alerta, td, th, .card-horario';
        const elementos = alvo.querySelectorAll(seletores);
        const partes = [];

        elementos.forEach(el => {
            const texto = el.textContent.trim();
            if (texto && el.offsetParent !== null) {
                partes.push(texto);
            }
        });

        return partes.join('. ');
    }

    function parar() {
        if (synth.speaking) synth.cancel();
        lendo = false;
    }

    function iniciar(btn) {
        if (!synth) {
            btn.hidden = true;
            return;
        }

        btn.addEventListener('click', () => {
            if (lendo) {
                parar();
                btn.textContent = 'Ouvir pagina';
                btn.classList.remove('ativo');
                btn.setAttribute('aria-label', 'Ativar leitura em voz alta');
                return;
            }

            const texto = textoPagina();
            if (!texto) return;

            utterancia = new SpeechSynthesisUtterance(texto);
            utterancia.lang = 'pt-BR';
            utterancia.rate = 0.92;
            utterancia.pitch = 1;

            utterancia.onend = () => {
                lendo = false;
                btn.textContent = 'Ouvir pagina';
                btn.classList.remove('ativo');
                btn.setAttribute('aria-label', 'Ativar leitura em voz alta');
            };

            utterancia.onerror = () => {
                lendo = false;
                btn.classList.remove('ativo');
            };

            synth.speak(utterancia);
            lendo = true;
            btn.textContent = 'Parar audio';
            btn.classList.add('ativo');
            btn.setAttribute('aria-label', 'Parar leitura em voz alta');
        });

        // Cancela ao navegar para outra pagina
        window.addEventListener('beforeunload', parar);
    }

    return { iniciar, parar };
})();
