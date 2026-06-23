// Funcoes globais compartilhadas entre todas as paginas

const API = {
    base: '/api',

    async req(endpoint, opcoes = {}) {
        const resp = await fetch(this.base + endpoint, {
            headers: { 'Content-Type': 'application/json' },
            ...opcoes,
        });
        return resp.json();
    },

    get(endpoint)         { return this.req(endpoint); },
    post(endpoint, corpo) { return this.req(endpoint, { method: 'POST',   body: JSON.stringify(corpo) }); },
    put(endpoint, corpo)  { return this.req(endpoint, { method: 'PUT',    body: JSON.stringify(corpo) }); },
    del(endpoint)         { return this.req(endpoint, { method: 'DELETE' }); },
};

// Formata data/hora para pt-BR
function formatarDataHora(iso) {
    const d = new Date(iso);
    return d.toLocaleString('pt-BR', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}

function formatarData(iso) {
    if (!iso) return '';
    const [a, m, d] = iso.split('-');
    return `${d}/${m}/${a}`;
}

function formatarCPF(cpf) {
    const n = cpf.replace(/\D/g, '');
    return n.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
}

function formatarTelefone(tel) {
    const n = tel.replace(/\D/g, '');
    if (n.length === 11) return n.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
    return n.replace(/(\d{2})(\d{4})(\d{4})/, '($1) $2-$3');
}

// Exibe uma mensagem de alerta dentro de um container
function exibirAlerta(containerEl, mensagem, tipo = 'erro') {
    containerEl.innerHTML = `<div class="alerta alerta-${tipo}" role="alert">${mensagem}</div>`;
    containerEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function limparAlerta(containerEl) {
    containerEl.innerHTML = '';
}

// Mascara de CPF em tempo real
function mascaraCPF(input) {
    input.addEventListener('input', () => {
        let v = input.value.replace(/\D/g, '').slice(0, 11);
        if (v.length > 9)      v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{0,2})/, '$1.$2.$3-$4');
        else if (v.length > 6) v = v.replace(/(\d{3})(\d{3})(\d{0,3})/, '$1.$2.$3');
        else if (v.length > 3) v = v.replace(/(\d{3})(\d{0,3})/, '$1.$2');
        input.value = v;
    });
}

// Mascara de telefone
function mascaraTelefone(input) {
    input.addEventListener('input', () => {
        let v = input.value.replace(/\D/g, '').slice(0, 11);
        if (v.length > 6) v = v.replace(/(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3');
        else if (v.length > 2) v = v.replace(/(\d{2})(\d{0,5})/, '($1) $2');
        input.value = v;
    });
}

// Tag de perfil formatada
function tagPerfil(perfil, prioridadeMedica) {
    if (prioridadeMedica || prioridadeMedica === 1) {
        return '<span class="tag tag-prioridade">Prioridade Médica</span>';
    }
    const mapa = {
        idoso:      ['tag-idoso',      'Idoso'],
        gestante:   ['tag-gestante',   'Gestante'],
        deficiente: ['tag-deficiente', 'P.c. Deficiência'],
        geral:      ['tag-geral',      'Público Geral'],
    };
    const [classe, label] = mapa[perfil] || ['tag-geral', perfil];
    return `<span class="tag ${classe}">${label}</span>`;
}

// Verifica sessao ativa e redireciona se necessario
async function verificarSessao(tipoeEsperado) {
    const res = await API.get('/auth.php?acao=sessao');
    if (!res.ok || res.dados.tipo !== tipoeEsperado) {
        const destino = tipoeEsperado === 'sistema' ? '/admin/' : '/login.html';
        window.location.href = destino;
        return null;
    }
    return res.dados;
}

// Link do WhatsApp com mensagem pre-formatada
function linkWhatsApp(telefone, mensagem) {
    const tel = telefone.replace(/\D/g, '');
    const num = tel.startsWith('55') ? tel : '55' + tel;
    return `https://wa.me/${num}?text=${encodeURIComponent(mensagem)}`;
}

// Inicializa o botao de audio (definido em speech.js)
document.addEventListener('DOMContentLoaded', () => {
    const btn = document.getElementById('btn-audio');
    if (btn && window.Speech) {
        window.Speech.iniciar(btn);
    }
});
